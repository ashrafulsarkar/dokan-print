<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

/**
 * A new order was refused: suspended shop, expired subscription or monthly allowance
 * used up. A validation error, so the customer page shows the message where it submits.
 */
class OrderLimitReached extends ValidationException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(validator([], []));
        $this->validator->errors()->add('order', __('billing.refusal.'.$reason));
    }
}
