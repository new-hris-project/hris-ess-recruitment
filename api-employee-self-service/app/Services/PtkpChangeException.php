<?php

namespace App\Services;

use RuntimeException;

/** A PTKP request that is refused; the message is shown to the employee, the code is the HTTP status. */
class PtkpChangeException extends RuntimeException
{
}
