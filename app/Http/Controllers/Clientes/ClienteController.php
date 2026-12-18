<?php

namespace App\Http\Controllers\Clientes;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clientes\StoreClienteRequest;
use App\Http\Requests\Clientes\UpdateClienteRequest;
use App\Models\Cliente;
use App\Services\PuntosService;
use Illuminate\Http\Request;

class ClienteController extends Controller
{
    public function index(Request $request)
    {
        $clientes = Cliente::latest()->paginate(15);

        return view('clientes.index', compact('clientes'));
    }

    public function data(Request $request)
    {
        $consulta = Cliente::query()
            ->withCount('comandas')
            ->withSum(
                ['creditos as saldo_pendiente' => fn ($query) => $query->where('estado', 'pendiente')],
                'saldo_pendiente_usd'
            );

        return datatables()->eloquent($consulta)
            ->addColumn('compras', fn ($cliente) => (int) $cliente->comandas_count)
            ->addColumn('saldo', fn ($cliente) => (float) ($cliente->saldo_pendiente ?? 0))
            ->addColumn('acciones', function ($cliente) {
                return '
                    <div class="row-actions">
                        <button class="icon-btn" data-act="ficha" data-id="'.$cliente->id.'" title="Ficha">
                            <i class="bi bi-person-vcard"></i>
                        </button>
                        <button class="icon-btn" data-act="editar" data-id="'.$cliente->id.'" title="Editar">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button class="icon-btn" data-act="borrar" data-id="'.$cliente->id.'" title="Eliminar">
                            <i class="bi bi-trash3"></i>
                        </button>
                    </div>
                ';
            })
            ->rawColumns(['acciones'])
            ->make(true);
    }

    public function store(StoreClienteRequest $request)
    {
        Cliente::create($request->validated());

        return response()->json(['success' => true, 'message' => 'Cliente creado exitosamente.']);
    }

    public function opciones()
    {
        return response()->json([
            'success' => true,
            'data' => Cliente::orderBy('nombre')
                ->get(['id', 'nombre', 'telefono', 'puntos_acumulados']),
        ]);
    }

    public function show(Cliente $cliente)
    {
        return response()->json(['success' => true, 'data' => $cliente]);
    }

    /**
     * Ficha completa del cliente: compras, créditos, puntos y tarjetas.
     */
    public function ficha(Cliente $cliente)
    {
        $cliente->load([
            'comandas' => fn ($q) => $q->latest('id')->limit(10),
            'creditos' => fn ($q) => $q->latest('id')->limit(10),
            'historialPuntos' => fn ($q) => $q->latest('id')->limit(20),
            'tarjetasRegalo' => fn ($q) => $q->latest('id')->limit(10),
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'cliente' => $cliente,
                'puntos' => (int) $cliente->puntos_acumulados,
                'valor_puntos_usd' => app(PuntosService::class)->valorEnUsd((int) $cliente->puntos_acumulados),
                'saldo_credito' => round((float) $cliente->creditos->where('estado', '!=', 'pagado')->sum('saldo_pendiente_usd'), 2),
                'comandas' => $cliente->comandas,
                'creditos' => $cliente->creditos,
                'historial' => $cliente->historialPuntos,
                'tarjetas' => $cliente->tarjetasRegalo,
            ],
        ]);
    }

    public function update(UpdateClienteRequest $request, Cliente $cliente)
    {
        $cliente->update($request->validated());

        return response()->json(['success' => true, 'message' => 'Cliente actualizado exitosamente.']);
    }

    public function destroy(Cliente $cliente)
    {
        $saldo = (float) $cliente->creditos()->sum('saldo_pendiente_usd');

        if ($saldo > 0) {
            return response()->json([
                'success' => false,
                'message' => 'No se puede eliminar el cliente porque tiene un crédito pendiente ($ '.number_format($saldo, 2, ',', '.').').',
            ], 409);
        }

        $cliente->delete();

        return response()->json(['success' => true, 'message' => 'Cliente eliminado exitosamente.']);
    }
}
