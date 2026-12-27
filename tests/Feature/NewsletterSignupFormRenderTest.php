<?php

test('newsletter form renders without shared validation errors', function () {
    $html = view('partials._newsletter-signup-form', ['placement' => 'sidebar'])->render();

    expect($html)->toContain('name="email"');
});

test('guest weekly sidebar signup starts blank even after a previous submission', function () {
    session()->flashInput(['source' => 'sidebar', 'email' => 'previous@example.org']);
    $html = view('partials._newsletter-signup-form', ['placement' => 'sidebar', 'weeklySidebar' => true])->render();

    expect($html)->toContain('type="email" value=""', 'placeholder="name@example.com"')
        ->not->toContain('previous@example.org');
});
