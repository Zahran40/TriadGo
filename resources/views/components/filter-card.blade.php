@props(['href', 'label', 'count', 'active' => false])
<a href="{{ $href }}" @if ($active) aria-current="true" @endif
    class="product p-4 rounded-lg shadow-sm border-2 text-center transition-colors {{ $active ? 'border-blue-500' : 'border-gray-200 hover:border-blue-300' }}">
    <span class="block text-2xl font-bold text-blue-800">{{ $count }}</span>
    <span class="block text-sm text-gray-500">{{ $label }}</span>
</a>
