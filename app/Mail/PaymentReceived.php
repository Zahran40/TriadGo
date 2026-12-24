<?php

namespace App\Mail;

use App\Models\CheckoutOrder;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "Your payment was successful", sent to the buyer once Midtrans has confirmed the payment
 */
class PaymentReceived extends Mailable
{
    public function __construct(public CheckoutOrder $order)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Payment successful: order {$this->order->order_id}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.payment-received', text: 'emails.payment-received-text');
    }
}
