<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\ProductRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Product requests: importers ask for a product, exporters accept or decline.
 * Role checks are done by the route middleware.
 */
class RequestController extends Controller
{
    public function importirRequestForm()
    {
        $requests = ProductRequest::where('importir_user_id', Auth::id())
            ->with(['eksportir', 'product'])->orderByDesc('created_at')->get();

        return view('requestimportir', [
            'pendingRequests' => $requests->where('status', ProductRequest::STATUS_PENDING),
            'approvedRequests' => $requests->whereIn('status', [ProductRequest::STATUS_APPROVED, ProductRequest::STATUS_FULFILLED]),
            'rejectedRequests' => $requests->where('status', ProductRequest::STATUS_REJECTED),
        ]);
    }

    public function storeImportirRequest(Request $request)
    {
        $data = $request->validate(['request_text' => 'required|string|min:5|max:1000']);

        $productRequest = ProductRequest::create($data + [
            'importir_user_id' => Auth::id(),
            'status' => ProductRequest::STATUS_PENDING,
        ]);

        return response()->json(['success' => true, 'message' => 'Request sent!', 'id' => $productRequest->id]);
    }

    public function eksportirRequestList()
    {
        return view('requesteksportir', [
            'pendingRequests' => ProductRequest::openFor(Auth::id())->with('importir')->orderByDesc('created_at')->get(),
            'myRequests' => ProductRequest::where('eksportir_user_id', Auth::id())
                ->with(['importir', 'product'])->orderByDesc('updated_at')->get(),
        ]);
    }

    public function approveRequest(Request $request, $requestId)
    {
        $data = $request->validate([
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'product_id')->where('user_id', Auth::id())],
        ]);
        $productRequest = ProductRequest::findOrFail($requestId);

        if (!$productRequest->approve(Auth::id(), $data['product_id'] ?? null)) {
            return $this->alreadyProcessed();
        }

        Notification::createNotification(
            $productRequest->importir_user_id,
            'Request Accepted',
            'Exporter ' . Auth::user()->name . ' accepted your product request.',
            Notification::TYPE_REQUEST_APPROVED,
            $productRequest->id,
            'product_request'
        );

        return response()->json(['success' => true, 'message' => 'Request accepted. Add the product so the importer can order it.']);
    }

    /**
     * Declining only hides the request for this exporter: others can still accept it
     */
    public function rejectRequest($requestId)
    {
        $productRequest = ProductRequest::findOrFail($requestId);

        if ($productRequest->status !== ProductRequest::STATUS_PENDING) {
            return $this->alreadyProcessed();
        }

        $productRequest->declinedBy()->syncWithoutDetaching([Auth::id()]);

        return response()->json(['success' => true, 'message' => 'Request declined. It is no longer in your list.']);
    }

    /**
     * An importer can withdraw their own request
     */
    public function deleteRequest($requestId)
    {
        ProductRequest::where('importir_user_id', Auth::id())->findOrFail($requestId)->delete();

        return response()->json(['success' => true, 'message' => 'Request deleted.']);
    }

    private function alreadyProcessed()
    {
        return response()->json(['success' => false, 'message' => 'This request has already been handled.'], 409);
    }
}
