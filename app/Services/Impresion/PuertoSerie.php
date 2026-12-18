<?php

namespace App\Services\Impresion;

/**
 * Puerto serie raw (Windows `\\.\COMn`, Linux `/dev/ttyUSBn` o `/dev/rfcomm0`).
 *
 * Es el transporte de producción en la PC de caja: la MPT-II se ve como un
 * puerto COM por USB o por Bluetooth SPP y Laravel le escribe bytes ESC/POS
 * directo, sin controladores de Windows de por medio. Se abre y se cierra en
 * cada trabajo para que la impresora se pueda apagar entre comandas.
 *
 * La velocidad no se ajusta desde PHP: en Windows la fija el administrador de
 * dispositivos y en Bluetooth SPP no aplica. Ver docs/RUNBOOK.md.
 */
final class PuertoSerie implements TransporteImpresion
{
    private const MAX_PUERTO = 32;

    public function __construct(private string $puerto, private int $chunk = 256) {}

    /**
     * Acepta `COM3`, `\\\\.\\COM3` o una ruta de dispositivo (`/dev/rfcomm0`).
     */
    public static function normalizar(string $puerto): string
    {
        $puerto = trim($puerto);

        if ($puerto === '') {
            throw new ImpresionFallo('No hay puerto configurado.');
        }

        if (str_starts_with($puerto, '\\\\.\\') || str_starts_with($puerto, '/')) {
            return $puerto;
        }

        if (! preg_match('/^COM(\d{1,4})$/i', $puerto, $coincidencias)) {
            throw new ImpresionFallo("Puerto no reconocido: {$puerto}");
        }

        if ((int) $coincidencias[1] > self::MAX_PUERTO) {
            throw new ImpresionFallo("Puerto fuera de rango: {$puerto}");
        }

        return '\\\\.\\COM'.$coincidencias[1];
    }

    public function enviar(string $bytes): void
    {
        if ($bytes === '') {
            return;
        }

        $ruta = self::normalizar($this->puerto);

        // PHP configura el DTR/RTS al abrir un COM en Windows; con `ignore` no
        // reinicia la impresora ni espera un handshake que la MPT-II no hace.
        if (DIRECTORY_SEPARATOR === '\\') {
            ini_set('comm.dtr', 'ignore');
            ini_set('comm.rts', 'ignore');
        }

        // `ImpresionFallo::operar()` captura el diagnóstico real: con `@` PHP se lo
        // lleva y la cola guardaba un «sin más detalles» inútil en el mostrador.
        [$manejador, $motivo] = ImpresionFallo::operar(fn () => fopen($ruta, 'wb'));

        if ($manejador === false) {
            throw ImpresionFallo::alAbrir($ruta, $motivo);
        }

        stream_set_write_buffer($manejador, 0);

        $restante = $bytes;
        $escrito = 0;

        while ($restante !== '') {
            $pedazo = strlen($restante) > $this->chunk ? substr($restante, 0, $this->chunk) : $restante;
            $n = @fwrite($manejador, $pedazo);

            if ($n === false || $n === 0) {
                fclose($manejador);

                throw new ImpresionFallo("La impresora dejó de recibir en {$ruta} ({$escrito} bytes enviados).");
            }

            $restante = substr($restante, $n);
            $escrito += $n;
        }

        @fflush($manejador);
        fclose($manejador);
    }

    public function identificador(): string
    {
        return 'serie';
    }

    public function descripcion(): string
    {
        return $this->puerto;
    }
}
