<?php

namespace Database\Seeders;

use App\Models\Configuracion;
use Illuminate\Database\Seeder;

class ConfiguracionSeeder extends Seeder
{
    public function run(): void
    {
        $configs = [
            // Tasa BCV
            'tasa_bcv' => (string) config('negocio.tasa_bcv_fallback'),

            // Datos del negocio
            'nombre_negocio' => 'La Esquina del Sabor',
            'telefono_negocio' => '0412-1234567',
            'direccion_negocio' => 'Av. Principal, Caracas',
            'logo_path' => 'images/logo.png',

            // Impresora
            'impresora_activa' => '0',
            'impresora_nombre' => '',
            'impresora_tipo' => 'ninguna',
            'impresora_equipo' => '',
            'impresora_puerto' => '',
            'impresora_host' => '',
            'impresora_puerto_red' => '9100',
            'ancho_papel' => '58',

            // Regla de puntos
            'regla_puntos' => '1',
            'puntos_valor_usd' => '0.10',

            // Parámetros de precios
            'params_precios' => '{"margen_default": 30}',
        ];

        foreach ($configs as $clave => $valor) {
            Configuracion::updateOrCreate(['clave' => $clave], ['valor' => $valor]);
        }
    }
}
