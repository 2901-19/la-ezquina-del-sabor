<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;

class AuditoriaService
{
    /**
     * Registra una acción del usuario autenticado (si hay sesión).
     */
    public static function registrarAccion(string $accion, Model $entidad, ?array $datosExtra = null): ?Auditoria
    {
        $usuario = auth()->user();

        if (! $usuario instanceof Usuario) {
            return null;
        }

        return self::registrar($usuario, $accion, $entidad, $datosExtra);
    }

    public static function registrar(
        Usuario $usuario,
        string $accion,
        Model $entidad,
        ?array $datosExtra = null,
    ): Auditoria {
        $datos = $entidad->getChanges();

        if ($datosExtra) {
            $datos = array_merge($datos, $datosExtra);
        }

        return Auditoria::create([
            'usuario_id' => $usuario->id,
            'accion' => $accion,
            'entidad' => class_basename($entidad),
            'entidad_id' => $entidad->getKey(),
            'datos_json' => $datos ?: null,
            'fecha' => now(),
        ]);
    }
}
