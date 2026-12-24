@props(['label'])
<div {{ $attributes->merge(['class' => 'flex justify-between gap-4 py-1.5']) }}>
    <dt class="text-gray-500">{{ $label }}</dt>
    <dd class="font-medium text-right text-blue-900 break-words min-w-0">{{ $slot }}</dd>
</div>
