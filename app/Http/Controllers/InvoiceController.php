<?php

namespace App\Http\Controllers;

use App\Models\CheckoutOrder;
use Illuminate\Support\Facades\Auth;

class InvoiceController extends Controller
{
    /**
     * Show the invoice to the buyer, an admin, or an exporter who sold an item in it
     */
    public function show($order_id)
    {
        $user = Auth::user();
        $order = CheckoutOrder::where('order_id', $order_id)->firstOrFail();
        abort_unless($order->isVisibleTo($user), 404);

        if ($user->role === 'impor' && !in_array($order->status, ['paid', 'refunded'])) {
            return redirect()->route('transactions.show', $order_id)
                ->with('error', 'The invoice is available once the order has been paid.');
        }

        return view('invoice', compact('order'));
    }
}
