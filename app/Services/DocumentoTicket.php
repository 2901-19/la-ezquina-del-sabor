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

    /** Ancho del papel con el que se construyó (para reimprimir igual). */
    private ?int $ancho = null;

    public function ancho(int $ancho): self
    {
        $this->ancho = $ancho;

        return $this;
    }

    public function papel(): ?int
    {
        return $this->ancho;
    }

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

        return $this->agregar('meta', ['etiqueta' => $etiqueta, 'valor' => trim($valor)]);
    }

    /**
     * Separador horizontal. `fuerte` marca cabeceras y cierres; `astros` es el
     * marco de un aviso (p. ej. ADICIONAL), lo bastante distinto del resto del
     * ticket para que cocina no lo confunda con un pedido nuevo.
     */
    public function separador(bool|string $tipo = false): self
    {
        $estilo = match (true) {
            $tipo === 'astros' => 'astros',
            $tipo === true => 'fuerte',
            default => 'suave',
        };

        return $this->agregar('separador', ['estilo' => $estilo]);
    }

    /**
     * Línea de producto. La cantidad va aparte porque en cocina debe imprimirse
     * en negrita (y en el texto plano se compone como `2x`).
     *
     * @param  string|null  $etiqueta  Marcador opcional (se imprime entre corchetes).
     * @param  string|null  $monto  Importe alineado a la derecha.
     * @param  string|null  $nota  Indicación del producto, en una línea aparte.
     * @param  array{detalle_id?: int}  $referencia  Metadato para poder comparar este
     *                                               documento con el siguiente (no se imprime).
     * @param  bool  $negrita  Imprime cantidad y producto completos en negrita (cocina).
     */
    public function item(string $texto, ?int $cantidad = null, ?string $etiqueta = null, ?string $monto = null, ?string $nota = null, array $referencia = [], bool $negrita = false): self
    {
        return $this->agregar('item', [
            'texto' => trim($texto),
            'cantidad' => $cantidad,
            'detalle_id' => isset($referencia['detalle_id']) ? (int) $referencia['detalle_id'] : null,
            'etiqueta' => ($etiqueta !== null && trim($etiqueta) !== '') ? trim($etiqueta) : null,
            'monto' => $monto,
            'nota' => ($nota !== null && trim($nota) !== '') ? trim($nota) : null,
            'negrita' => $negrita,
        ]);
    }

    /** Encabezado de bloque (p. ej. `>>> DELIVERY`). */
    public function bloque(string $texto): self
    {
        return $this->agregar('bloque', ['texto' => mb_strtoupper(trim($texto))]);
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

    /** Avance de papel para poder cortar a mano (la MPT-II no tiene cuchilla). */
    public function corte(): self
    {
        return $this->agregar('corte', ['lineas' => 3]);
    }

    /** Texto plano a la izquierda. */
    public function texto(string $texto): self
    {
        return $this->agregar('texto', ['texto' => $texto]);
    }

    /**
     * Sello de reimpresión (`DUPLICADO 21:55`), justo debajo del encabezado
     * destacado: el número sigue siendo lo primero que se lee y el sello lo
     * distingue de un pedido nuevo (plan §6.3).
     */
    public function sello(string $texto): self
    {
        $linea = ['tipo' => 'sello', 'texto' => mb_strtoupper($texto)];
        $encabezado = 0;

        foreach ($this->lineas as $i => $existente) {
            if (in_array($existente['tipo'] ?? '', ['titulo', 'destacado', 'subtitulo', 'separador'], true)) {
                $encabezado = $i + 1;
            } else {
                break;
            }
        }

        array_splice($this->lineas, $encabezado, 0, [$linea]);

        return $this;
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
     * Snapshot para guardar en la cola: se reimprime exactamente lo impreso.
     *
     * @return array{ancho: int|null, lineas: list<array<string, mixed>>}
     */
    public function snapshot(): array
    {
        return ['ancho' => $this->ancho, 'lineas' => $this->lineas];
    }

    /**
     * @param  array{ancho?: int|null, lineas?: list<array<string, mixed>>}  $datos
     */
    public static function desdeSnapshot(array $datos): self
    {
        $documento = new self;
        $documento->ancho = isset($datos['ancho']) ? (int) $datos['ancho'] : null;

        foreach ($datos['lineas'] ?? [] as $linea) {
            if (is_array($linea) && isset($linea['tipo'])) {
                $documento->lineas[] = $linea;
            }
        }

        return $documento;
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
