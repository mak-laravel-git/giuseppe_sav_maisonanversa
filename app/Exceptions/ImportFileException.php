<?php

namespace App\Exceptions;

use App\Enums\DataImportFailure;
use RuntimeException;
use Throwable;

/**
 * An uploaded import file that cannot be used at all.
 */
class ImportFileException extends RuntimeException
{
    /**
     * @param  array<string, string|int>  $parameters
     */
    public function __construct(
        public readonly DataImportFailure $failure,
        public readonly array $parameters = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($failure->value, 0, $previous);
    }
}
