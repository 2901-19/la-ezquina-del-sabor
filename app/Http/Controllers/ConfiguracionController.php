<?php

namespace App\Http\Controllers;

use App\Http\Requests\Sistema\ActualizarDatosNegocioRequest;
use App\Http\Requests\Sistema\ActualizarImpresoraRequest;
use App\Http\Requests\Sistema\ActualizarPreciosRequest;
use App\Http\Requests\Sistema\ActualizarPuntosRequest;
use App\Http\Requests\Sistema\ActualizarTasaRequest;
use App\Models\Configuracion;
use App\Services\ConfiguracionService;

class ConfiguracionController extends Controller
{
    public function index()
    {
        $configs = Configuracion::pluck('valor', 'clave')->toArray();

        return view('sistema.configuracion', compact('configs'));
    }

    public function actualizarDatosNegocio(ActualizarDatosNegocioRequest $request, ConfiguracionService $configuracion)
    {
        $configuracion->actualizarDatosNegocio($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Datos del negocio actualizados exitosamente.',
        ]);
    }

    public function actualizarTasa(ActualizarTasaRequest $request, ConfiguracionService $configuracion)
    {
        $tasa = (float) $request->validated('tasa_bcv');
        $tasaCambio = $configuracion->actualizarTasa($tasa);

        return response()->json([
            'success' => true,
            'message' => 'Tasa BCV actualizada exitosamente.',
            'data' => ['tasa_actualizada' => $tasaCambio, 'tasa_bcv' => $tasa],
        ]);
    }

    public function actualizarImpresora(ActualizarImpresoraRequest $request, ConfiguracionService $configuracion)
    {
        $configuracion->actualizarImpresora($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Configuración de impresora actualizada exitosamente.',
        ]);
    }

    public function actualizarPrecios(ActualizarPreciosRequest $request, ConfiguracionService $configuracion)
    {
        $configuracion->actualizarPrecios((float) $request->validated('margen_default'));

        return response()->json([
            'success' => true,
            'message' => 'Parámetros de precios actualizados exitosamente.',
        ]);
    }

    public function actualizarPuntos(ActualizarPuntosRequest $request, ConfiguracionService $configuracion)
    {
        $configuracion->actualizarPuntos($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Puntos de fidelización actualizados exitosamente.',
        ]);
    }
}
