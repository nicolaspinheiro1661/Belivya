<?php

namespace App\Services\MercadoPago;

use RuntimeException;

/**
 * Mercado Pago rejected a request or could not be reached.
 */
class MercadoPagoException extends RuntimeException {}
