<?php

namespace App\Services;

/** Midtrans did not accept the payment; the message can be shown to the customer */
class PaymentRefused extends \RuntimeException
{
}
