<?php

namespace App\Services\Impresion;

/**
 * Medida del papel: convierte el contenido en líneas que caben en el ticket.
 *
 * Vive aparte de los renderizadores para que el texto plano, el ESC/POS y el
 * HTML partan del mismo conteo de columnas. Si dos implementaciones miden
 * distinto, el papel se desborda.
 */
final class LayoutDocumento
{
    public function __construct(private int $ancho) {}

    public function ancho(): int
    {
        return $this->ancho;
    }

    /**
     * @return list<string>
     */
    public function envolver(string $texto, string $sangria = ''): array
    {
        $texto = trim($texto);

        if ($texto === '') {
            return [];
        }

        $disponible = max(8, $this->ancho - mb_strlen($sangria));
        $lineas = [];

        while (mb_strlen($texto) > $disponible) {
            $corte = mb_strrpos(mb_substr($texto, 0, $disponible), ' ');
            $corte = $corte === false ? $disponible : $corte + 1;
            $lineas[] = $sangria.rtrim(mb_substr($texto, 0, $corte));
            $texto = ltrim(mb_substr($texto, $corte));
        }

        $lineas[] = $sangria.$texto;

        return $lineas;
    }

    /**
     * Centra recortando a una línea: una segunda línea centrada se leería como
     * otro campo.
     *
     * @return list<string>
     */
    public function centrar(string $texto): array
    {
        $texto = trim($texto);

        if ($texto === '') {
            return [];
        }

        $texto = mb_substr($texto, 0, $this->ancho);

        return [str_repeat(' ', max(0, (int) floor(($this->ancho - mb_strlen($texto)) / 2))).$texto];
    }

    /**
     * Etiqueta a la izquierda e importe pegado al margen derecho.
     */
    public function fila(string $izquierda, string $derecha): string
    {
        $espacios = max(1, $this->ancho - mb_strlen($izquierda) - mb_strlen($derecha));

        return mb_substr($izquierda, 0, $this->ancho - mb_strlen($derecha) - 1)
            .str_repeat(' ', $espacios)
            .$derecha;
    }

    public function separador(string $estilo = 'suave'): string
    {
        $caracter = match ($estilo) {
            'fuerte' => '=',
            'astros' => '*',
            default => '-',
        };

        return str_repeat($caracter, $this->ancho);
    }
}
