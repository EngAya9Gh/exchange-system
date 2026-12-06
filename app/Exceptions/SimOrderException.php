<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Business-rule failure while placing/processing a SIM order.
 * The message is already translated and safe to show to the user;
 * the code ("insufficient_balance", "package_unavailable", …) is for the partner API.
 */
class SimOrderException extends RuntimeException
{
    /** @param int|null $orderId the order it is about (duplicate_order: the earlier same order) */
    public function __construct(string $message = '', public readonly string $errorCode = 'order_error', public readonly ?int $orderId = null)
    {
        parent::__construct($message);
    }
}
