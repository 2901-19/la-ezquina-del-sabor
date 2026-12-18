<?php

namespace App\Services\Impresion;

/**
 * Impresora de red por el puerto raw 9100 (o el que se configure).
 *
 * El canal sin driver ni Windows: la impresora tiene su IP y PHP le abre un
 * socket de verdad. Sirve para la máquina de la cocina si se compra un modelo
 * con LAN, y para probar el resto de la cola sin hardware, porque un socket
 * local de escucha hace de impresora en los tests.
 */
final class RedImpresora implements TransporteImpresion
{
    public const PUERTO_RAW = 9100;

    public function __construct(
        private string $host,
        private int $puerto = self::PUERTO_RAW,
        private float $espera = 3.0,
    ) {}

    public function enviar(string $bytes): void
    {
        if ($bytes === '') {
            return;
        }

        $host = trim($this->host);
        $puerto = $this->puerto;

        if ($host === '' || $puerto < 1 || $puerto > 65535) {
            throw new ImpresionFallo("Destino de red no válido: {$host}:{$puerto}");
        }

        $error = 0;
        $mensaje = '';

        // Timeout corto: una impresora apagada no puede congelar el mostrador.
        $socket = @fsockopen($host, $puerto, $error, $mensaje, (int) ceil($this->espera));

        if ($socket === false) {
            throw new ImpresionFallo("No se pudo conectar con {$host}:{$puerto}: ".($mensaje ?: "código {$error}"));
        }

        stream_set_timeout($socket, (int) ceil($this->espera));

        $restante = $bytes;

        while ($restante !== '') {
            $pedazo = strlen($restante) > 1024 ? substr($restante, 0, 1024) : $restante;
            $n = @fwrite($socket, $pedazo);

            if ($n === false || $n === 0) {
                fclose($socket);

                throw new ImpresionFallo("La impresora de red {$host}:{$puerto} cortó la recepción.");
            }

            $restante = substr($restante, $n);
        }

        fclose($socket);
    }

    public function identificador(): string
    {
        return 'red';
    }

    public function descripcion(): string
    {
        return "{$this->host}:{$this->puerto}";
    }
}
