<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only accept payment notifications that were really sent by Midtrans.
 * signature_key = sha512(order_id + status_code + gross_amount + server_key)
 */
class VerifyMidtransSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $serverKey = (string) config('midtrans.server_key');
        $signature = $request->input('signature_key');
        $parts = [$request->input('order_id'), $request->input('status_code'), $request->input('gross_amount')];

        $valid = $serverKey !== ''
            && is_string($signature)
            && count(array_filter($parts, 'is_scalar')) === 3
            && hash_equals(hash('sha512', implode('', $parts) . $serverKey), $signature);

        if (!$valid) {
            Log::warning('Midtrans notification rejected: invalid signature', ['ip' => $request->ip()]);

            return response()->json(['status_code' => '403', 'status_message' => 'Invalid signature'], 403);
        }

        return $next($request);
    }
}
