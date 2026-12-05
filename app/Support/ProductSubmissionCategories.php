<?php

namespace App\Support;

use App\Models\Category;
use Illuminate\Support\Collection;

final class ProductSubmissionCategories
{
    private static function queries(): array
    {
        return [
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
        $groups = collect(self::queries())
            ->map(function ($query, $group) use ($curated) {
                if ($curated && $group === 'bestForCategories') {
                    return collect();
                }

                $categories = $query->availableForSubmission($curated && $group !== 'pricingCategories')->get();
                if ($group === 'pricingCategories') {
                    $categories->loadCount('products');
                    $categories = $categories->sort(function ($a, $b) {
                        return ($b->products_count <=> $a->products_count)
                            ?: strcasecmp($a->name, $b->name)
                            ?: ($a->id <=> $b->id);
                    })->values();
                }

                return $categories->map(self::option(...));
            })
            ->all();

        return [
            'regularCategories' => self::softwareCategories($curated),
            ...$groups,
            'useCaseCategories' => self::useCases($curated),
        ];
    }

    public static function softwareCategories(bool $curated): Collection
    {
        return Category::whereHas('types', fn ($types) => $types->whereIn('name', CategoryTypeRegistry::namesFor(CategoryTypeRegistry::SOFTWARE)))
            ->availableForSubmission($curated)
            ->orderBy('name')
            ->get()
            ->map(self::option(...));
    }

    public static function useCases(bool $curated): Collection
    {
        return Category::whereHas('types', fn ($types) => $types->whereIn('name', CategoryTypeRegistry::namesFor(CategoryTypeRegistry::USE_CASE)))
            ->availableForSubmission($curated)
            ->when($curated, fn ($options) => $options->whereIn('categories.slug', array_keys(BroadUseCases::GROUPS)))
            ->orderBy('name')
            ->get()
            ->map(self::option(...));
    }

    private static function option(Category $category): array
    {
        return ['id' => $category->id, 'name' => $category->submission_name];
    }
}
