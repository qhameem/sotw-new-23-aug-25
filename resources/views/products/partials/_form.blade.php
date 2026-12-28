<div id="product-submit-app" data-launch-calendar="{{ json_encode(\App\Services\LaunchCapacity::calendar()) }}" x-ignore
     data-display-data="{{ json_encode($displayData ?? []) }}"
     data-regular-categories="{{ json_encode($regularCategories ?? []) }}"
     data-use-case-categories="{{ json_encode($useCaseCategories ?? []) }}"
     data-best-for-categories="{{ json_encode($bestForCategories ?? []) }}"
     data-pricing-categories="{{ json_encode($pricingCategories ?? []) }}"
     data-platform-categories="{{ json_encode($platformCategories ?? []) }}"
     data-all-tech-stacks-data="{{ json_encode($allTechStacksData ?? []) }}"
     data-product="{{ json_encode($product ?? null) }}"
     data-all-categories="{{ json_encode($allCategories ?? []) }}"
     data-types="{{ json_encode($types ?? []) }}"
     data-selected-use-case-categories="{{ json_encode($selectedUseCaseCategories ?? []) }}"
     data-selected-best-for-categories="{{ json_encode($selectedBestForCategories ?? []) }}"
     data-selected-platform-categories="{{ json_encode($selectedPlatformCategories ?? []) }}"
     data-is-admin="true">
</div>
