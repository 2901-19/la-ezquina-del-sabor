<?php

namespace App\Services;

/**
 * Documento de ticket térmico: única fuente de verdad del contenido.
 *
 * Se construye con los métodos de la clase y se renderiza a texto plano (ESC/POS)
 * o a HTML desde la misma lista de líneas. Ningún formato debe agregar
 * contenido: si algo no está en el documento, no se imprime ni se muestra.
 */
final class DocumentoTicket
{
    /** @var list<array<string, mixed>> */
    private array $lineas = [];

    /** Nombre o enunciado principal, centrado y en negrita. */
    public function titulo(string $texto): self
    {
        return $this->agregar('titulo', ['texto' => $texto]);
    }

    /** Línea centrada secundaria (bajo el título). */
    public function subtitulo(string $texto): self
    {
        return $this->agregar('subtitulo', ['texto' => $texto]);
    }

    /** Línea centrada que debe leerse a distancia (número de comanda). */
    public function destacado(string $texto): self
    {
        return $this->agregar('destacado', ['texto' => $texto]);
    }

    /** Número de documento: `Comanda #012` en texto, etiqueta + valor en HTML. */
    public function numero(string $etiqueta, string $valor): self
    {
        return $this->agregar('numero', ['etiqueta' => $etiqueta, 'valor' => $valor]);
    }

    /** Campo etiqueta/valor. Se omite si el valor viene vacío. */
    public function meta(string $etiqueta, ?string $valor): self
    {
        if ($valor === null || trim($valor) === '') {
            return $this;
        }

        return $this->agregar('meta', ['etiqueta' => $etiqueta, 'valor' => $valor]);
    }

    /**
     * Separador horizontal. `fuerte` marca cabeceras y cierres.
     */
    public function separador(bool $fuerte = false): self
    {
        return $this->agregar('separador', ['estilo' => $fuerte ? 'fuerte' : 'suave']);
    }

    /**
     * Línea de producto.
     *
     * @param  string|null  $etiqueta  Tipo de consumo u otro marcador (se imprime entre corchetes).
     * @param  string|null  $monto  Importe alineado a la derecha.
     * @param  string|null  $nota  Indicación del producto, en una línea aparte.
     */
    public function item(string $texto, ?string $etiqueta = null, ?string $monto = null, ?string $nota = null): self
    {
        return $this->agregar('item', [
            'texto' => $texto,
            'etiqueta' => $etiqueta,
            'monto' => $monto,
            'nota' => ($nota !== null && trim($nota) !== '') ? trim($nota) : null,
        ]);
    }

    /** Encabezado de bloque (p. ej. `>>> LLEVAR`). */
    public function bloque(string $texto): self
    {
        return $this->agregar('bloque', ['texto' => $texto]);
    }

    /** Fila de total con importe a la derecha. */
    public function total(string $etiqueta, string $valor, bool $destacado = false): self
    {
        return $this->agregar('total', [
            'etiqueta' => $etiqueta,
            'valor' => $valor,
            'destacado' => $destacado,
        ]);
    }

    /** Campo libre `Etiqueta: valor`. */
    public function nota(string $etiqueta, ?string $valor): self
    {
        if ($valor === null || trim($valor) === '') {
            return $this;
        }

        return $this->agregar('nota', ['etiqueta' => $etiqueta, 'valor' => trim($valor)]);
    }

    /** Texto plano a la izquierda. */
    public function texto(string $texto): self
    {
        return $this->agregar('texto', ['texto' => $texto]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lineas(): array
    {
        return $this->lineas;
    }

    public function vacio(): bool
    {
        return $this->lineas === [];
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function agregar(string $tipo, array $datos): self
    {
        $this->lineas[] = ['tipo' => $tipo] + $datos;

        return $this;
    }
}
