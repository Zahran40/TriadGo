@extends('layouts.app')

@section('title', 'Importer Requests')

@section('content')
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-blue-800">Importer Requests</h1>
        <p class="text-gray-500 mt-2">Products that importers are looking for. Accept a request if you can supply it, then add the product.</p>
    </div>

    <h2 class="text-xl font-semibold text-blue-800 mb-4">Open requests ({{ $pendingRequests->count() }})</h2>
    <div class="space-y-4 mb-10">
        @forelse ($pendingRequests as $item)
            <x-card>
                <p class="text-blue-900 break-words">{{ $item->request_text }}</p>
                <p class="text-sm text-gray-500 mt-2">
                    {{ $item->importir->name ?? 'Importer' }}{{ $item->importir?->country ? ', ' . $item->importir->country : '' }} &middot; {{ $item->created_at->format('d M Y') }}
                </p>
                <div class="flex flex-wrap gap-3 mt-4">
                    <button type="button" data-request="{{ $item->id }}" data-action="approve" class="px-6 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold transition-colors">Accept</button>
                    <button type="button" data-request="{{ $item->id }}" data-action="reject" class="px-6 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-lg font-semibold transition-colors">Not for me</button>
                </div>
            </x-card>
        @empty
            <x-card><p class="text-gray-500">There are no open requests at the moment.</p></x-card>
        @endforelse
    </div>

    <h2 class="text-xl font-semibold text-blue-800 mb-4">Accepted by you ({{ $myRequests->count() }})</h2>
    <div class="space-y-4">
        @forelse ($myRequests as $item)
            <x-card>
                <div class="flex justify-between gap-4">
                    <p class="text-blue-900 break-words min-w-0">{{ $item->request_text }}</p>
                    <x-status :value="$item->status" />
                </div>
                <p class="text-sm text-gray-500 mt-2 break-words">
                    {{ $item->importir->name ?? 'Importer' }} &middot; {{ $item->importir->email ?? '-' }} &middot; {{ $item->importir->phone ?? '-' }}
                </p>
                @if ($item->product)
                    <p class="text-sm mt-3">Linked product:
                        <a href="{{ route('product.detail', $item->product->product_id) }}" class="text-blue-600 hover:underline font-medium">{{ $item->product->product_name }}</a>
                    </p>
                @else
                    <a href="{{ route('formeksportir', ['request' => $item->id]) }}" class="inline-block mt-4 px-6 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold transition-colors">Add Product for This Request</a>
                @endif
            </x-card>
        @empty
            <x-card><p class="text-gray-500">Requests you accept appear here.</p></x-card>
        @endforelse
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-request]').forEach((button) => button.addEventListener('click', () => {
            const accept = button.dataset.action === 'approve';
            site.confirm(accept ? 'Accept this request?' : 'Hide this request?',
                accept ? 'You will see the contact details of the importer and can add the product.' : 'It disappears from your list. Other exporters can still accept it.'
            ).then((yes) => {
                if (!yes) return;
                site.send(`/eksportir/requests/${button.dataset.request}/${button.dataset.action}`)
                    .then(() => location.reload())
                    .catch((error) => site.error(error.message).then(() => location.reload()));
            });
        }));
    </script>
@endpush
