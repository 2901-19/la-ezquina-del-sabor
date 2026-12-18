<?php

namespace App\Http\Controllers\Jornada;

use App\Http\Controllers\Controller;
use App\Models\Jornada;
use App\Services\CierreJornadaService;
use App\Services\TasaBcvService;
use Illuminate\Http\Request;

class CierreController extends Controller
{
    public function show(CierreJornadaService $service)
    {
        $jornadaAbierta = Jornada::where('estado', 'abierta')->first();
        $resumen = $jornadaAbierta ? $service->resumen($jornadaAbierta) : null;

        return view('jornada.cierre', compact('jornadaAbierta', 'resumen'));
    }

    public function resumen(CierreJornadaService $service)
    {
        $jornada = Jornada::where('estado', 'abierta')->first();

        if (! $jornada) {
            return response()->json(['success' => false, 'message' => 'No hay jornada abierta.'], 404);
        }

        return response()->json(['success' => true, 'data' => $service->resumen($jornada)]);
    }

    public function cerrar(Request $request, CierreJornadaService $service)
    {
        $validated = $request->validate([
            'monto_final' => 'required|numeric|min:0',
            'tasa_bcv_cierre' => 'nullable|numeric|min:0',
        ], [
            'monto_final.required' => 'Indica el monto final contado en caja.',
            'monto_final.min' => 'El monto final no puede ser negativo.',
        ]);

        $jornada = Jornada::where('estado', 'abierta')->firstOrFail();

        $jornada = $service->cerrar(
            $jornada,
            (float) $validated['monto_final'],
            isset($validated['tasa_bcv_cierre'])
                ? (float) $validated['tasa_bcv_cierre']
                : (float) app(TasaBcvService::class)->getTasaActual(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Jornada cerrada correctamente.',
                'data' => $jornada->resumen_cierre_json,
            ]);
        }

        return redirect()->route('dashboard')->with('success', 'Jornada cerrada correctamente.');
    }
}
