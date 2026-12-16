<?php

namespace App\Services\Impresion;

use RuntimeException;

/**
 * La impresión falló: puerto ausente, impresora apagada o escritura truncada.
 *
 * Se captura siempre en la capa de cola. Un fallo de papel nunca puede revertir
 * una comanda ni devolver un 500 al cobro (plan de impresión, decisión 8).
 */
class ImpresionFallo extends RuntimeException {}
