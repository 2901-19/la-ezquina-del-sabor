<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Configuracion extends Model
{
    protected $table = 'configuracion';

    protected $fillable = ['clave', 'valor'];

    public static function obtener(string $clave, $default = null)
    {
        $config = static::where('clave', $clave)->first();

        return $config ? $config->valor : $default;
    }

    /**
     * @return array{nombre: string, telefono: string, direccion: string}
     */
    public static function datosNegocio(): array
    {
        $nombre = trim((string) static::obtener('nombre_negocio', ''));

        return [
            'nombre' => $nombre !== '' ? $nombre : 'La Esquina del Sabor',
            'telefono' => trim((string) static::obtener('telefono_negocio', '')),
            'direccion' => trim((string) static::obtener('direccion_negocio', '')),
        ];
    }

    public static function guardar(string $clave, $valor)
    {
        static::updateOrCreate(['clave' => $clave], ['valor' => $valor]);
    }
}
