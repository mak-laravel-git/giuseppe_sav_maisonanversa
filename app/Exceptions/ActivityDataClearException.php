<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Clearing the activity data refused to run or rolled itself back. The message
 * is shown to the operator as-is.
 */
class ActivityDataClearException extends RuntimeException {}
