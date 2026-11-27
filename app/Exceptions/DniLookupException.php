<?php

namespace App\Exceptions;

use Exception;
use Throwable;

class DniLookupException extends Exception
{
    /**
     * @param  int  $responseStatus  Estado HTTP que debe devolver el endpoint local.
     * @param  string|null  $apiCode  Código estable devuelto por el proveedor.
     */
    public function __construct(
        string $message,
        public readonly int $responseStatus = 502,
        public readonly ?string $apiCode = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
