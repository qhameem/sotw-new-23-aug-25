@props(['title'])
<section {{ $attributes->class(['product-section']) }}>
    <h2 class="product-section-title">{{ $title }}</h2>
    <div class="product-section-body">{{ $slot }}</div>
</section>
