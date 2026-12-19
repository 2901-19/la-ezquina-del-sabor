<?php

namespace App\Services;

use App\Models\Configuracion;
use Illuminate\Support\Facades\DB;

class ConfiguracionService
{
    public function actualizarDatosNegocio(array $datos): void
    {
        DB::transaction(function () use ($datos) {
            $this->guardarCampos(['nombre_negocio', 'telefono_negocio', 'direccion_negocio'], $datos, 'datos_negocio');
        });
    }

    public function actualizarTasa(float $tasa): bool
    {
        $tasaAnterior = Configuracion::obtener('tasa_bcv');
        $tasaCambio = (float) $tasaAnterior !== $tasa;

        DB::transaction(function () use ($tasa, $tasaAnterior, $tasaCambio) {
            $datos = ['tasa_bcv' => $tasa];

            if ($tasaCambio) {
                $datos['tasa_bcv_actualizada_en'] = now()->toDateTimeString();
            }

            $this->guardarCampos(['tasa_bcv', 'tasa_bcv_actualizada_en'], $datos, 'tasa', [
                'tasa_anterior' => $tasaAnterior,
                'tasa_nueva' => $tasa,
            ]);
        });

        if ($tasaCambio) {
            app(RecetaCostoService::class)->recalcularTodo();
        }

        return $tasaCambio;
    }

    public function actualizarImpresora(array $datos): void
    {
        DB::transaction(function () use ($datos) {
            $this->guardarCampos([
                'impresora_tipo',
                'impresora_nombre',
                'impresora_equipo',
                'impresora_puerto',
                'impresora_host',
                'impresora_puerto_red',
                'ancho_papel',
            ], $datos, 'impresora');
        });
    }

    public function actualizarPrecios(float $margenDefault): void
    {
        DB::transaction(function () use ($margenDefault) {
            Configuracion::guardar('params_precios', json_encode([
                'margen_default' => $margenDefault,
            ]));

            $entidad = Configuracion::where('clave', 'params_precios')->firstOrFail();
            AuditoriaService::registrarAccion('actualizar_configuracion', $entidad, [
                'seccion' => 'precios',
                'margen_default' => $margenDefault,
            ]);
        });
    }

    public function actualizarPuntos(array $datos): void
    {
        DB::transaction(function () use ($datos) {
            $this->guardarCampos(['regla_puntos', 'puntos_valor_usd'], $datos, 'puntos');
        });
    }

    /**
     * @param  list<string>  $claves
     */
    private function guardarCampos(array $claves, array $valores, string $seccion, array $extra = []): void
    {
        $guardadas = [];

        foreach ($claves as $clave) {
            if (array_key_exists($clave, $valores)) {
                Configuracion::guardar($clave, $valores[$clave]);
                $guardadas[] = $clave;
            }
        }

        if ($guardadas === []) {
            return;
        }

        $entidad = Configuracion::where('clave', $guardadas[0])->firstOrFail();
        AuditoriaService::registrarAccion('actualizar_configuracion', $entidad, array_merge([
            'seccion' => $seccion,
        ], $extra));
    }
}
