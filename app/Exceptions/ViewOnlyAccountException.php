<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * «للاطلاع فقط»: something tried to record a transfer, an order, a deposit or a bill payment for an account that
 * registered by itself and is not activated yet. Every screen and service refuses earlier; this is the last line.
 */
class ViewOnlyAccountException extends AccessDeniedHttpException
{
    public function __construct()
    {
        parent::__construct(__('messages.view_only_blocked'));
    }
}
