<?php

namespace App\Services\Impresion;

/**
 * Transporte que no escribe en ningún hardware.
 *
 * Es el estado por defecto de una instalación nueva: sin puerto configurado la
 * cola acumula y la pantalla de impresora lo dice, en vez de intentar abrir un
 * dispositivo que no existe en cada cobro.
 */
final class TransporteNulo implements TransporteImpresion
{
    public function enviar(string $bytes): void
    {
        throw new ImpresionFallo('No hay impresora configurada: define el puerto en Ajustes → Impresora.');
    }

    public function identificador(): string
    {
        return 'nulo';
    }

    public function descripcion(): string
    {
        return 'sin impresora';
    }
}
