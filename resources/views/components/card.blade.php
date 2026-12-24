@props(['title' => null])
<section {{ $attributes->merge(['class' => 'product rounded-lg shadow-sm p-6']) }}>
    @if ($title)
        <h2 class="text-xl font-semibold text-blue-800 mb-4">{{ $title }}</h2>
    @endif
    {{ $slot }}
</section>
