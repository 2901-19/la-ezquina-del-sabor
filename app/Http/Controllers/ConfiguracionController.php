<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use App\Services\AuditoriaService;
use App\Services\RecetaCostoService;
use Illuminate\Http\Request;

class ConfiguracionController extends Controller
{
    public function index()
    {
        $configs = Configuracion::pluck('valor', 'clave')->toArray();

        return view('sistema.configuracion', compact('configs'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'tasa_bcv' => 'required|numeric|min:0',
            'nombre_negocio' => 'required|string|max:255',
            'telefono_negocio' => 'nullable|string|max:50',
            'direccion_negocio' => 'nullable|string|max:255',
            'logo_path' => 'nullable|string|max:255',
            'impresora_activa' => 'required|in:0,1',
            'impresora_nombre' => 'nullable|string|max:100',
            'impresora_puerto' => 'nullable|string|max:30',
            'impresora_tipo' => 'sometimes|in:ninguna,compartida,red,serie',
            'impresora_equipo' => 'nullable|string|max:63',
            'impresora_host' => 'nullable|string|max:63',
            'impresora_puerto_red' => 'nullable|integer|min:1|max:65535',
            'ancho_papel' => 'nullable|in:58,80',
            'regla_puntos' => 'required|integer|min:0',
            'puntos_valor_usd' => 'required|numeric|min:0',
            'margen_default' => 'required|numeric|min:0|max:100',
        ]);

        // El margen se guarda dentro del JSON de parámetros para conservar el
        // formato que lee PrecioService.
        Configuracion::guardar('params_precios', json_encode([
            'margen_default' => (float) $validated['margen_default'],
        ]));

        unset($validated['margen_default']);

        $tasaAnterior = Configuracion::obtener('tasa_bcv');

        foreach ($validated as $clave => $valor) {
            Configuracion::guardar($clave, $valor);
        }

        AuditoriaService::registrarAccion('actualizar_configuracion', Configuracion::where('clave', 'tasa_bcv')->firstOrFail(), [
            'tasa_anterior' => $tasaAnterior,
            'tasa_nueva' => $validated['tasa_bcv'],
        ]);

        $tasaCambio = (float) $tasaAnterior !== (float) $validated['tasa_bcv'];

        if ($tasaCambio) {
            Configuracion::guardar('tasa_bcv_actualizada_en', now()->toDateTimeString());
            app(RecetaCostoService::class)->recalcularTodo();
        }

        return response()->json([
            'success' => true,
            'message' => 'Configuración actualizada exitosamente.',
            'data' => ['tasa_actualizada' => $tasaCambio, 'tasa_bcv' => (float) $validated['tasa_bcv']],
        ]);
    }
}
