<?php

namespace App\Exceptions;

/**
 * The action is allowed only with the supervisor PIN (e.g. a large
 * discount). The client asks for the PIN and retries the same request.
 */
class SupervisorPinRequired extends OrderException
{
}
