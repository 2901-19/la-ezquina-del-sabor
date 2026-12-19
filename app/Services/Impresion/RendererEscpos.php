<?php

namespace App\Services\Impresion;

use App\Services\DocumentoTicket;

/**
 * Renderer ESC/POS: convierte el documento en los bytes que entiende la
 * impresora térmica.
 *
 * Es el formato canónico del módulo (docs/plan_impresion.md §4): lo mismo que
 * devuelve el endpoint `?formato=escpos` es lo que escribe el worker en el
 * puerto serie. El énfasis (número en doble alto, cantidad en negrita) solo
 * existe aquí, porque el texto plano y el HTML lo heredan del papel o del CSS.
 */
final class RendererEscpos
{
    private const ESC = "\x1b";

    private const GS = "\x1d";

    /** `\n` avanza y `\r` devuelve el cursor: la MPT-II cierra así la línea. */
    private const SALTO = "\n\r";

    /**
     * Nº de tabla de códigos para CP850 en la MPT-II (posición 2 de la tabla
     * `mpt` de `@point-of-sale/codepage-encoder`).
     */
    private const CODEPAGE_CP850 = 2;

    private int $ancho;

    private LayoutDocumento $layout;

    public function __construct(int $ancho = 32)
    {
        $this->ancho = $ancho;
        $this->layout = new LayoutDocumento($ancho);
    }

    /**
     * Bytes listos para enviar al transporte.
     */
    public function render(DocumentoTicket $documento): string
    {
        $lineas = $this->lineas($documento);
        $bytes = self::ESC.'@';
        $bytes .= self::ESC.'t'.chr(self::CODEPAGE_CP850);

        if ($lineas === []) {
            return $bytes;
        }

        foreach ($lineas as $linea) {
            if (($linea['alimentar'] ?? 0) > 0) {
                $bytes = $this->fijarEstilo($bytes, $this->estiloBase())
                    .str_repeat(self::SALTO, (int) $linea['alimentar']);

                continue;
            }

            $bytes = $this->fijarEstilo($bytes, $linea);

            foreach ($linea['segmentos'] as $segmento) {
                if ($segmento['negrita'] !== $linea['negrita']) {
                    $bytes .= self::ESC.'E'.($segmento['negrita'] ? "\x01" : "\x00");
                }

                $bytes .= $this->codificar((string) $segmento['texto']);

                if ($segmento['negrita'] !== $linea['negrita']) {
                    $bytes .= self::ESC.'E'.($linea['negrita'] ? "\x01" : "\x00");
                }
            }

            $bytes .= self::SALTO;
        }

        return $this->fijarEstilo($bytes, $this->estiloBase());
    }

    /**
     * Líneas físicas con su estilo, sin relleno de centrado (lo hace la
     * impresora). Cada línea cabe en el papel; las dobles caben en la mitad.
     *
     * @return list<array<string, mixed>>
     */
    public function lineas(DocumentoTicket $documento): array
    {
        $ancho = $documento->papel() ?? $this->ancho;

        if ($ancho !== $this->ancho) {
            $this->ancho = $ancho;
            $this->layout = new LayoutDocumento($ancho);
        }

        $lineas = [];

        foreach ($documento->lineas() as $linea) {
            switch ($linea['tipo']) {
                case 'sello':
                    $lineas[] = $this->filaFija(mb_strtoupper((string) $linea['texto']), [
                        'negrita' => true, 'subrayado' => true, 'centrado' => true,
                    ]);

                    break;

                case 'titulo':
                    $lineas[] = $this->filaFija((string) $linea['texto'], ['negrita' => true, 'centrado' => true]);

                    break;

                case 'destacado':
                    $lineas[] = $this->filaFija((string) $linea['texto'], [
                        'negrita' => true, 'centrado' => true, 'tamano' => 2,
                    ]);

                    break;

                case 'subtitulo':
                    $lineas[] = $this->filaFija((string) $linea['texto'], ['centrado' => true]);

                    break;

                case 'numero':
                    $lineas[] = $this->filaFija($linea['etiqueta'].' '.$linea['valor'], ['negrita' => true]);

                    break;

                case 'meta':
                case 'nota':
                case 'texto':
                    $texto = $linea['tipo'] === 'texto'
                        ? (string) $linea['texto']
                        : $linea['etiqueta'].': '.$linea['valor'];

                    foreach ($this->layout->envolver($texto) as $parte) {
                        $lineas[] = $this->filaFija($parte, ['negrita' => $linea['tipo'] === 'nota']);
                    }

                    break;

                case 'separador':
                    $lineas[] = $this->filaFija($this->layout->separador((string) $linea['estilo']), []);

                    break;

                case 'corte':
                    $lineas[] = array_merge($this->estiloBase(), [
                        'segmentos' => [],
                        'alimentar' => max(1, (int) $linea['lineas']),
                    ]);

                    break;

                case 'bloque':
                    $lineas[] = $this->filaFija('>>> '.mb_strtoupper((string) $linea['texto']), [
                        'negrita' => true, 'subrayado' => true,
                    ]);

                    break;

                case 'item':
                    $texto = ($linea['cantidad'] !== null ? $linea['cantidad'].'x ' : '').(string) $linea['texto'];
                    $negrita = (bool) ($linea['negrita'] ?? false);

                    if ($linea['etiqueta'] !== null) {
                        $texto .= ' ['.$linea['etiqueta'].']';
                    }

                    if ($linea['monto'] !== null) {
                        $lineas[] = $this->filaFija($this->layout->fila($texto, (string) $linea['monto']), ['negrita' => $negrita]);
                    } else {
                        foreach ($this->layout->envolver($texto) as $i => $parte) {
                            $lineas[] = $i === 0 && $linea['cantidad'] !== null && ! $negrita
                                ? $this->filaCantidad((int) $linea['cantidad'], $parte)
                                : $this->filaFija($parte, ['negrita' => $negrita]);
                        }
                    }

                    if ($linea['nota'] !== null) {
                        foreach ($this->layout->envolver('> '.$linea['nota'], '   ') as $parte) {
                            $lineas[] = $this->filaFija($parte, []);
                        }
                    }

                    break;

                case 'total':
                    $lineas[] = $this->filaFija(
                        $this->layout->fila((string) $linea['etiqueta'], (string) $linea['valor']),
                        ['negrita' => (bool) $linea['destacado']],
                    );

                    break;
            }
        }

        return $lineas;
    }

    /**
     * Los bytes del papel son CP850; lo que la tabla no tenga sale como `?`.
     */
    private function codificar(string $texto): string
    {
        return mb_convert_encoding($texto, 'CP850', 'UTF-8');
    }

    /**
     * @param  array<string, bool|int>  $estilo
     * @return array<string, mixed>
     */
    private function filaFija(string $texto, array $estilo): array
    {
        $linea = array_merge($this->estiloBase(), $estilo);
        $tamano = max(1, (int) $linea['tamano']);

        // En doble alto cada carácter ocupa dos columnas: si no se recorta, la
        // impresora parte la línea y el número se lee partido.
        $texto = mb_substr(trim($texto), 0, intdiv($this->ancho, $tamano));

        $linea['segmentos'] = [['texto' => $texto, 'negrita' => (bool) $linea['negrita']]];

        return $linea;
    }

    /**
     * Cantidad en negrita y el resto del nombre normal, en la misma línea.
     *
     * @return array<string, mixed>
     */
    private function filaCantidad(int $cantidad, string $resto): array
    {
        $linea = $this->estiloBase();
        $prefijo = $cantidad.'x ';

        if (! str_starts_with($resto, $prefijo)) {
            $linea['segmentos'] = [['texto' => $resto, 'negrita' => false]];

            return $linea;
        }

        $linea['segmentos'] = [
            ['texto' => $prefijo, 'negrita' => true],
            ['texto' => mb_substr($resto, mb_strlen($prefijo)), 'negrita' => false],
        ];

        return $linea;
    }

    /**
     * @return array<string, mixed>
     */
    private function estiloBase(): array
    {
        return [
            'segmentos' => [],
            'negrita' => false,
            'subrayado' => false,
            'centrado' => false,
            'tamano' => 1,
            'alimentar' => 0,
        ];
    }

    /**
     * Fija el estilo de la línea. Se escriben siempre los cuatro comandos, en vez
     * de comparar con la línea anterior: el estado de la impresora puede haber
     * quedado raro tras un corte de energía y un inicio explícito cuesta 12 bytes.
     *
     * @param  array<string, mixed>  $linea
     */
    private function fijarEstilo(string $bytes, array $linea): string
    {
        $bytes .= self::ESC.'E'.(($linea['negrita'] ?? false) ? "\x01" : "\x00");
        $bytes .= self::ESC.'-'.(($linea['subrayado'] ?? false) ? "\x01" : "\x00");
        $bytes .= self::ESC.'a'.(($linea['centrado'] ?? false) ? "\x01" : "\x00");

        $tamano = max(1, min(8, (int) ($linea['tamano'] ?? 1)));
        $codigo = $tamano === 1 ? "\x00" : chr((($tamano - 1) << 4) | ($tamano - 1));

        return $bytes.self::GS.'!'.$codigo;
    }
}
