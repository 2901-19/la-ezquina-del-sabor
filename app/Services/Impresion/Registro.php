<?php

namespace App\Services\Impresion;

/**
 * Guarda lo que se envió, sin tocar hardware. Único transporte usado en tests.
 */
final class Registro implements TransporteImpresion
{
    /** @var list<string> */
    public array $enviados = [];

    public function __construct(private ?string $fallaCon = null) {}

    public function enviar(string $bytes): void
    {
        if ($this->fallaCon !== null) {
            throw new ImpresionFallo($this->fallaCon);
        }

        $this->enviados[] = $bytes;
    }

    public function identificador(): string
    {
        return 'manual';
    }

    public function descripcion(): string
    {
        return 'registro';
    }

    /**
     * @return list<string>
     */
    public function textos(): array
    {
        return array_map(fn (string $bytes) => mb_convert_encoding($bytes, 'UTF-8', 'CP850'), $this->enviados);
    }

    public function ultimoTexto(): string
    {
        $textos = $this->textos();

        return $textos === [] ? '' : end($textos);
    }
}
