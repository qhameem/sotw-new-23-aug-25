<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomCategorySubmission;
use App\Models\Category;
use App\Models\TechStack;
use App\Support\CategoryTypeRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CustomCategorySubmissionController extends Controller
{
    public function index()
    {
        $submissions = CustomCategorySubmission::with('product.user')
            ->where('status', 'pending')
            ->orderBy('created_at', 'desc')
            ->get();

        return view('admin.custom_category_submissions.index', compact('submissions'));
    }

    public function approve(Request $request, CustomCategorySubmission $submission)
    {
        $request->validate([
            'slug' => 'required|string|unique:categories,slug,' . ($submission->type === 'tech_stack' ? 'tech_stacks' : ''),
            'description' => 'required|string',
            'meta_description' => 'required|string',
        ]);

        if (in_array($submission->type, ['category', 'use_case', 'best_for', 'platform'], true)) {
            // Create the actual category in the database
            $newCategory = Category::create([
                'name' => $submission->name,
                'slug' => $request->slug,
                'description' => $request->description,
                'meta_description' => $request->meta_description,
            ]);

            $typeNames = match ($submission->type) {
                'use_case' => CategoryTypeRegistry::namesFor(CategoryTypeRegistry::USE_CASE),
                'best_for' => CategoryTypeRegistry::namesFor(CategoryTypeRegistry::BEST_FOR),
                'platform' => CategoryTypeRegistry::namesFor(CategoryTypeRegistry::PLATFORM),
                default => [CategoryTypeRegistry::SOFTWARE_NAME],
            };

            $type = \App\Models\Type::whereIn('name', $typeNames)->first();
            if ($type) {
                $newCategory->types()->attach($type->id);
            }

            // Associate the new category with the product
            $submission->product->syncListingCategories([$newCategory->id], false);

            // Auto-approve identical pending submissions
            $duplicates = CustomCategorySubmission::where('type', $submission->type)
                ->whereRaw('LOWER(name) = ?', [strtolower(trim($submission->name))])
                ->where('status', 'pending')
                ->where('id', '!=', $submission->id)
                ->get();

            foreach ($duplicates as $duplicate) {
                $duplicate->product->syncListingCategories([$newCategory->id], false);
                $duplicate->update(['status' => 'approved']);
            }

        } elseif ($submission->type === 'tech_stack') {
            // Create the actual tech stack in the database
            $newTechStack = TechStack::create([
                'name' => $submission->name,
                'slug' => $request->slug,
            ]);

            // Associate the new tech stack with the product
            $submission->product->techStacks()->attach($newTechStack->id);

            // Auto-approve identical pending submissions
            $duplicates = CustomCategorySubmission::where('type', 'tech_stack')
                ->whereRaw('LOWER(name) = ?', [strtolower(trim($submission->name))])
                ->where('status', 'pending')
                ->where('id', '!=', $submission->id)
                ->get();

            foreach ($duplicates as $duplicate) {
                $duplicate->product->techStacks()->attach($newTechStack->id);
                $duplicate->update(['status' => 'approved']);
            }
        }

        // Update the submission status to approved
        $submission->update(['status' => 'approved']);

        return redirect()->back()->with('success', 'Custom category approved successfully.');
    }

    public function reject(CustomCategorySubmission $submission)
    {
        $discarded = CustomCategorySubmission::whereKey($submission->id)
            ->where('status', 'pending')
            ->update(['status' => 'rejected']);

        if (! $discarded) {
            return back()->with('error', 'This custom category is no longer pending.');
        }

        return back()->with('success', 'Custom category discarded.');
    }
}
