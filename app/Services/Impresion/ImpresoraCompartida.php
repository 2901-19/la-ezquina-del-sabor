<?php

namespace App\Services\Impresion;

/**
 * Impresora del sistema (Windows compartido o CUPS), como en Factus.
 *
 * Es el canal que no depende del navegador: PHP escribe el archivo de bytes en
 * el recurso de la impresora y el spooler del sistema la lleva al papel. Para
 * una MPT-II por USB basta instalarla con el driver `Generic / Text Only`
 * (o `Generic Thermal Printer`) y compartirle con un nombre corto.
 */
final class ImpresoraCompartida implements TransporteImpresion
{
    public function __construct(private string $nombre, private ?string $equipo = null) {}

    /**
     * Recurso donde copiar: `\\equipo\nombre` en red, `\\localhost\nombre`
     * cuando la impresora está compartida en la misma caja.
     */
    public function recurso(): string
    {
        $nombre = trim($this->nombre);

        if ($nombre === '') {
            throw new ImpresionFallo('No hay impresora compartida configurada.');
        }

        if (str_starts_with($nombre, '\\\\')) {
            return $nombre;
        }

        if (str_starts_with($nombre, 'smb://')) {
            return $nombre;
        }

        if (! preg_match('/^[\w .\-]{1,63}$/', $nombre)) {
            throw new ImpresionFallo("Nombre de impresora no válido: {$nombre}");
        }

        $equipo = trim((string) $this->equipo);

        return '\\\\'.($equipo !== '' ? $equipo : 'localhost').'\\'.$nombre;
    }

    /**
     * Comando para equipos fuera de Windows, donde `copy()` no ve el recurso.
     *
     * @return list<string>
     */
    public function comandoSmb(string $archivo): array
    {
        return ['smbclient', $this->recurso(), '-N', '-m', 'SMB2', '-c', "print {$archivo}"];
    }

    public function enviar(string $bytes): void
    {
        if ($bytes === '') {
            return;
        }

        $recurso = $this->recurso();

        if (PHP_OS_FAMILY === 'Windows') {
            $this->escribirPorCopy($bytes, $recurso);

            return;
        }

        if (str_starts_with($recurso, 'smb://')) {
            $this->escribirPorSmbclient($bytes, $recurso);

            return;
        }

        throw new ImpresionFallo(
            'Fuera de Windows la impresora compartida necesita la ruta smb:// (o usa el puerto serie).',
        );
    }

    /**
     * `copy()` de PHP manda el archivo crudo al recurso: es lo que hace
     * `WindowsPrintConnector` y evita depender de `net use`.
     */
    private function escribirPorCopy(string $bytes, string $recurso): void
    {
        $archivo = $this->temporal($bytes);

        try {
            if (! @copy($archivo, $recurso)) {
                $error = error_get_last()['message'] ?? 'sin más detalles';

                throw new ImpresionFallo("No se pudo enviar a {$recurso}: {$error}");
            }
        } finally {
            @unlink($archivo);
        }
    }

    private function escribirPorSmbclient(string $bytes, string $recurso): void
    {
        $archivo = $this->temporal($bytes);

        try {
            $comando = $this->comandoSmb($archivo);
            $salida = [];
            $codigo = 1;

            exec(implode(' ', array_map('escapeshellarg', $comando)), $salida, $codigo);

            if ($codigo !== 0) {
                throw new ImpresionFallo("smbclient rechazó imprimir en {$recurso} (código {$codigo}).");
            }
        } finally {
            @unlink($archivo);
        }
    }

    private function temporal(string $bytes): string
    {
        $archivo = tempnam(sys_get_temp_dir(), 'ticket-');

        if ($archivo === false || file_put_contents($archivo, $bytes) === false) {
            throw new ImpresionFallo('No se pudo preparar el archivo del ticket.');
        }

        return $archivo;
    }

    public function identificador(): string
    {
        return 'compartida';
    }

    public function descripcion(): string
    {
        return $this->nombre;
    }
}
