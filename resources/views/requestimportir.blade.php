@extends('layouts.app')

@section('title', 'Product Requests')

@section('content')
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-blue-800">Product Requests</h1>
        <p class="text-gray-500 mt-2">Can't find a product in the catalog? Describe it here and exporters will see your request.</p>
    </div>

    <x-card title="New request" class="mb-8">
        <form id="requestForm">
            <label for="request_text" class="block text-gray-700 mb-2">What are you looking for?</label>
            <textarea id="request_text" name="request_text" rows="4" required minlength="5" maxlength="1000"
                class="w-full px-4 py-2 border border-gray-300 rounded-lg mb-4"
                placeholder="Example: Premium arabica coffee from Indonesia, at least 500 kg per month"></textarea>
            <button type="submit" class="px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold transition-colors">Send Request</button>
        </form>
    </x-card>

    @foreach (['Waiting for an exporter' => $pendingRequests, 'Accepted' => $approvedRequests, 'Rejected' => $rejectedRequests] as $title => $requests)
        @continue($requests->isEmpty() && $title === 'Rejected')
        <x-card :title="$title . ' (' . $requests->count() . ')'" class="mb-6">
            @forelse ($requests as $item)
                <div class="flex flex-col sm:flex-row justify-between gap-4 py-4 {{ $loop->first ? '' : 'border-t border-gray-200' }}">
                    <div class="min-w-0">
                        <p class="text-blue-900 break-words">{{ $item->request_text }}</p>
                        <p class="text-sm text-gray-500 mt-1">
                            Sent {{ $item->created_at->format('d M Y, H:i') }}
                            @if ($item->eksportir) &middot; Accepted by {{ $item->eksportir->name }} @endif
                        </p>
                        @if ($item->product?->status === 'approved')
                            <a href="{{ route('detailproductimportir', $item->product->product_id) }}" class="text-blue-600 hover:underline font-medium text-sm">View {{ $item->product->product_name }}</a>
                        @elseif ($item->status !== 'pending' && $item->status !== 'rejected')
                            <p class="text-sm text-gray-500">The exporter is preparing the product. You will get a notification when it is in the catalog.</p>
                        @endif
                    </div>
                    <div class="flex items-start gap-3">
                        <x-status :value="$item->status" />
                        @if ($item->status === 'pending')
                            <button type="button" data-delete="{{ $item->id }}" class="text-red-600 hover:underline text-sm">Delete</button>
                        @endif
                    </div>
                </div>
            @empty
                <p class="text-gray-500">Nothing here yet.</p>
            @endforelse
        </x-card>
    @endforeach
@endsection

@push('scripts')
    <script>
        document.getElementById('requestForm').addEventListener('submit', (e) => {
            e.preventDefault();
            const button = e.target.querySelector('button');
            button.disabled = true;
            site.send(@js(route('importir.request.store')), { request_text: e.target.request_text.value })
                .then((data) => site.success(data.message)).then(() => location.reload())
                .catch((error) => { button.disabled = false; site.error(error.message); });
        });
        document.querySelectorAll('[data-delete]').forEach((button) => button.addEventListener('click', () => {
            site.confirm('Delete this request?', 'Exporters will no longer see it.').then((yes) => {
                if (yes) site.send(`/requests/${button.dataset.delete}`, null, 'DELETE').then(() => location.reload()).catch((error) => site.error(error.message));
            });
        }));
    </script>
@endpush
