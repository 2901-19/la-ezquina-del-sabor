<?php

namespace App\Http\Controllers\Clientes;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\TarjetaRegalo;
use App\Services\TarjetaRegaloService;
use Illuminate\Http\Request;

class TarjetaRegaloController extends Controller
{
    public function index()
    {
        return view('clientes.tarjetas');
    }

    public function data()
    {
        return datatables()->eloquent(
            TarjetaRegalo::with('cliente')->orderByDesc('id')
        )
            ->addColumn('cliente_nombre', fn (TarjetaRegalo $t) => $t->cliente?->nombre ?? '—')
            ->editColumn('valor_usd', fn (TarjetaRegalo $t) => '$ '.number_format((float) $t->valor_usd, 2, ',', '.'))
            ->editColumn('saldo_usd', fn (TarjetaRegalo $t) => '$ '.number_format((float) $t->saldo_usd, 2, ',', '.'))
            ->editColumn('fecha_emision', fn (TarjetaRegalo $t) => $t->fecha_emision?->format('d/m/Y') ?? '—')
            ->rawColumns([])
            ->make(true);
    }

    public function store(Request $request, TarjetaRegaloService $tarjetas)
    {
        $validated = $request->validate([
            'cliente_id' => 'required|exists:clientes,id',
            'puntos' => 'required|integer|min:1',
            'fecha_expiracion' => 'nullable|date|after:today',
        ], [
            'cliente_id.required' => 'Debes seleccionar un cliente.',
            'puntos.required' => 'Indica cuántos puntos canjear.',
            'puntos.min' => 'Debes canjear al menos un punto.',
        ]);

        $cliente = Cliente::findOrFail($validated['cliente_id']);
        $tarjeta = $tarjetas->emitir($cliente, (int) $validated['puntos'], $validated['fecha_expiracion'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Tarjeta emitida: '.$tarjeta->codigo,
            'data' => $tarjeta,
        ]);
    }

    public function consultar(Request $request, TarjetaRegaloService $tarjetas)
    {
        $request->validate(['codigo' => 'required|string']);

        $tarjeta = $tarjetas->consultar($request->string('codigo')->toString());

        if (! $tarjeta) {
            return response()->json(['success' => false, 'message' => 'Tarjeta no encontrada.'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $tarjeta->id,
                'codigo' => $tarjeta->codigo,
                'saldo_usd' => (float) $tarjeta->saldo_usd,
                'estado' => $tarjeta->estado,
                'cliente' => $tarjeta->cliente?->nombre,
            ],
        ]);
    }
}
