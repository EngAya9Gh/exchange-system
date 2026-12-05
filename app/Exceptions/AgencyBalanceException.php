<?php

namespace App\Exceptions;

use RuntimeException;

/** A balance move inside an agency that cannot be done; the message is safe to show to the agency owner. */
class AgencyBalanceException extends RuntimeException
{
}
