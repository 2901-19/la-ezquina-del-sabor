<?php

namespace App\Services\Impresion;

/**
 * Canal físico por el que salen los bytes de un ticket.
 *
 * El renderer produce bytes; el transporte los entrega. Ninguno de los dos sabe
 * del otro: la cola de `impresiones` tampoco. Así el worker de Windows, el
 * puerto serie del navegador y los tests comparten el mismo documento.
 */
interface TransporteImpresion
{
    /**
     * @throws ImpresionFallo si el canal no se puede abrir o la escritura se corta
     */
    public function enviar(string $bytes): void;

    /** Valor de `impresiones.transporte`: serie | webserial | manual | nulo. */
    public function identificador(): string;

    /** Cómo se muestra el canal en pantalla. */
    public function descripcion(): string;
}
