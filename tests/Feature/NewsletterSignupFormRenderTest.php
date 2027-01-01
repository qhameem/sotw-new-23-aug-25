<?php

test('newsletter form renders without shared validation errors', function () {
    $html = view('partials._newsletter-signup-form', ['placement' => 'sidebar'])->render();

    expect($html)->toContain('name="email"');
});

test('directory rows use the responsive newsletter form', function (string $placement) {
    $html = view('partials._newsletter-signup-form', compact('placement'))->render();

    expect($html)->toContain('weekly-signup-copy', 'name="source" value="'.$placement.'"');
})->with(['home_top', 'weekly_list', 'catalog_list', 'category_list']);
