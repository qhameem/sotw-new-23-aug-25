<?php

namespace App\Support;

use App\Models\Category;

final class ProductSubmissionCategories
{
    private static function queries(): array
    {
        return [
            'regularCategories' => Category::whereHas('types', function ($query) {
                $query->whereIn('name', CategoryTypeRegistry::namesFor(CategoryTypeRegistry::SOFTWARE));
            })->orderBy('name'),
            'useCaseCategories' => Category::whereHas('types', function ($query) {
                $query->whereIn('name', CategoryTypeRegistry::namesFor(CategoryTypeRegistry::USE_CASE));
            })->orderBy('name'),
            'pricingCategories' => Category::whereHas('types', function ($query) {
                $query->whereIn('name', CategoryTypeRegistry::namesFor(CategoryTypeRegistry::PRICING));
            })->orderBy('name'),
            'bestForCategories' => Category::whereHas('types', function ($query) {
                $query->whereIn('name', CategoryTypeRegistry::namesFor(CategoryTypeRegistry::BEST_FOR));
            })->orderBy('name'),
            'platformCategories' => Category::whereHas('types', function ($query) {
                $query->whereIn('name', CategoryTypeRegistry::namesFor(CategoryTypeRegistry::PLATFORM));
            })->orderBy('name'),
        ];
    }

    public static function load(bool $curated): array
    {
        return collect(self::queries())
            ->map(function ($query, $group) use ($curated) {
                if ($curated && $group === 'bestForCategories') {
                    return collect();
                }

                $categories = $query->availableForSubmission($curated && $group !== 'pricingCategories')->when($curated && $group === 'useCaseCategories', fn ($options) => $options
                    ->whereIn('categories.slug', array_keys(BroadUseCases::GROUPS)))->get();
                if ($group === 'pricingCategories') {
                    $categories->loadCount('products');
                    $categories = $categories->sort(function ($a, $b) {
                        return ($b->products_count <=> $a->products_count)
                            ?: strcasecmp($a->name, $b->name)
                            ?: ($a->id <=> $b->id);
                    })->values();
                }

                return $categories->map(fn (Category $category) => [
                    'id' => $category->id,
                    'name' => $category->submission_name,
                ]);
            })
            ->all();
    }
}
