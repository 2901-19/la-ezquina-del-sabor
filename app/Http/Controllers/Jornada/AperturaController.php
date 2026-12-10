<?php

namespace App\Http\Controllers\Jornada;

use App\Http\Controllers\Controller;
use App\Models\Configuracion;
use App\Models\Jornada;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AperturaController extends Controller
{
    public function show()
    {
        $jornadaAbierta = Jornada::where('estado', 'abierta')->first();

        return view('jornada.apertura', compact('jornadaAbierta'));
    }

    public function abrir(Request $request)
    {
        $request->validate([
            'tasa_bcv' => 'required|numeric',
            'monto_inicial' => 'required|numeric',
        ]);

        if (Jornada::where('estado', 'abierta')->exists()) {
            return back()->withErrors(['jornada' => 'Ya hay una jornada abierta.']);
        }

        DB::transaction(function () use ($request) {
            Jornada::create([
                'usuario_apertura_id' => auth()->id(),
                'fecha_apertura' => now(),
                'tasa_bcv_apertura' => $request->tasa_bcv,
                'monto_inicial' => $request->monto_inicial,
                'estado' => 'abierta',
                'ultimo_numero_comanda' => 0,
            ]);

            // Única fuente de tasa: la jornada fija la tasa que usan comandas,
            // tickets y cierre.
            Configuracion::guardar('tasa_bcv', (float) $request->tasa_bcv);
            Configuracion::guardar('tasa_bcv_actualizada_en', now()->toDateTimeString());
        });

        return redirect()->route('dashboard');
    }
}
