<?php

namespace App\Services\Impresion;

use RuntimeException;

/**
 * La impresión falló: puerto ausente, impresora apagada o escritura truncada.
 *
 * Se captura siempre en la capa de cola. Un fallo de papel nunca puede revertir
 * una comanda ni devolver un 500 al cobro (plan de impresión, decisión 8).
 */
class ImpresionFallo extends RuntimeException
{
    /**
     * Motivo de un `fopen`/`copy` que devolvió `false`, con la salida más probable.
     *
     * El `@` de PHP se lleva el diagnóstico y la cola termina guardando «sin más
     * detalles», que es exactamente el mensaje que no le dice nada a quien está de
     * frente a la impresora apagada. Aquí se traduce el error del sistema
     * operativo a lo que hay que hacer.
     */
    public static function alAbrir(string $objetivo, ?string $motivo, string $accion = 'abrir'): self
    {
        $pista = match (true) {
            $motivo === null || $motivo === '' => '',
            str_contains($motivo, 'Permission denied') => ' El usuario que corre PHP no tiene permiso sobre el dispositivo: agregarlo al grupo del puerto (`uucp` en Arch, `dialout` en Debian/Ubuntu) y reiniciar la sesión.',
            str_contains($motivo, 'No such device or address') => ' El enlace Bluetooth está caído o la impresora apagada: `sudo rfcomm bind 0 <MAC> 1` con la impresora encendida.',
            str_contains($motivo, 'No such file or directory') => ' No existe ese puerto: revisar el nombre en Sistema → Configuración → Impresora.',
            str_contains($motivo, 'Device or resource busy') => ' Otro proceso tiene el puerto abierto (un `cat`, un monitor o una petición anterior colgada).',
            str_contains($motivo, 'Is a directory') => ' Eso no es un archivo ni un puerto.',
            str_contains($motivo, 'Host is down') || str_contains($motivo, 'Connection refused') => ' La impresora no responde por red: encenderla y verificar la IP.',
            default => '',
        };

        return new self("No se pudo {$accion} {$objetivo}: ".($motivo ?: 'sin más detalles').'.'.$pista);
    }

    /**
     * Ejecuta una operación de canal capturando el diagnóstico de PHP, que con `@`
     * se pierde.
     *
     * @return array{0: mixed, 1: string|null}
     */
    public static function operar(callable $operacion): array
    {
        $motivo = null;

        set_error_handler(function (int $nivel, string $mensaje) use (&$motivo): bool {
            $motivo = $mensaje;

            return true;
        });

        try {
            $resultado = $operacion();
        } finally {
            restore_error_handler();
        }

        return [$resultado, $motivo];
    }
}
