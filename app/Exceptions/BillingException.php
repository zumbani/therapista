<?php

namespace App\Exceptions;

use Exception;

/** A billing rule was not met. The message is safe to show to the person. */
class BillingException extends Exception {}
