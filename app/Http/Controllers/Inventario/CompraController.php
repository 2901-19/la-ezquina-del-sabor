<?php

namespace App\Http\Controllers\Inventario;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventario\StoreCompraRequest;
use App\Models\Compra;
use App\Models\CompraDetalle;
use App\Models\MateriaPrima;
use App\Models\MovimientoInventario;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompraController extends Controller
{
    public function store(StoreCompraRequest $request)
    {
        return DB::transaction(function () use ($request) {
            $validated = $request->validated();
            $mp = MateriaPrima::findOrFail($validated['materia_prima_id']);
            $modo = $validated['modo_cantidad'] ?? 'unidad';

            if ($modo === 'paquete') {
                $unidadesPorPaquete = (float) $mp->unidades_por_paquete;

                if ($unidadesPorPaquete <= 0) {
                    throw ValidationException::withMessages([
                        'cantidad_paquetes' => 'Configura las unidades por paquete en la materia prima antes de comprar por paquete.',
                    ]);
                }

                $cantidadPaquetes = (float) $validated['cantidad_paquetes'];
                $precioPaquete = (float) $validated['precio_paquete'];
                $cantidad = round($cantidadPaquetes * $unidadesPorPaquete, 2);
                $costoUnitario = round($precioPaquete / $unidadesPorPaquete, 2);
                $costoTotal = round($cantidadPaquetes * $precioPaquete, 2);
            } else {
                $cantidad = (float) $validated['cantidad'];
                $costoUnitario = (float) $validated['costo_unitario_usd'];
                $costoTotal = round($cantidad * $costoUnitario, 2);
                $cantidadPaquetes = null;
                $precioPaquete = null;
            }

            $compra = Compra::create([
                'fecha_compra' => $validated['fecha_compra'] ?? now(),
                'total' => $costoTotal,
                'nota' => $validated['nota'] ?? null,
            ]);

            CompraDetalle::create([
                'compra_id' => $compra->id,
                'materia_prima_id' => $validated['materia_prima_id'],
                'modo_cantidad' => $modo,
                'cantidad' => $cantidad,
                'cantidad_paquetes' => $cantidadPaquetes,
                'precio_paquete' => $precioPaquete,
                'costo_unitario' => $costoUnitario,
                'costo_total' => $costoTotal,
            ]);

            $mp->increment('stock_actual', $cantidad);
            $mp->update(['costo_unitario_usd' => $costoUnitario]);

            MovimientoInventario::create([
                'materia_prima_id' => $validated['materia_prima_id'],
                'compra_id' => $compra->id,
                'fecha_movimiento' => now(),
                'costo_unitario' => $costoUnitario,
                'cantidad_movimiento' => $cantidad,
                'tipo_movimiento' => 'entrada',
                'nota' => $validated['nota'] ?? null,
            ]);

            $estado = app(StockService::class)->estadoStock($mp->fresh());

            return response()->json([
                'success' => true,
                'message' => 'Compra registrada exitosamente.',
                'data' => [
                    'cantidad' => $cantidad,
                    'costo_unitario' => $costoUnitario,
                    'costo_total' => $costoTotal,
                    'modo_cantidad' => $modo,
                ],
                'advertencias' => $estado === 'optimo' ? [] : [
                    $mp->nombre.' sigue con stock '.$estado.' ('.$mp->fresh()->stock_actual.' '.$mp->unidad_medida.').',
                ],
            ]);
        });
    }

    public function show(Compra $compra)
    {
        $compra->load('compraDetalles.materiaPrima');

        return response()->json(['success' => true, 'data' => $compra]);
    }

    public function data(Request $request)
    {
        $query = Compra::with('compraDetalles.materiaPrima')->orderByDesc('fecha_compra');

        if ($request->filled('desde')) {
            $query->whereDate('fecha_compra', '>=', $request->date('desde'));
        }

        if ($request->filled('hasta')) {
            $query->whereDate('fecha_compra', '<=', $request->date('hasta'));
        }

        $resumen = [
            'compras' => (clone $query)->count(),
            'total_usd' => round((float) (clone $query)->sum('total'), 2),
        ];

        return datatables()->eloquent($query)
            ->addColumn('fecha_compra', fn ($compra) => $compra->fecha_compra->format('d/m/Y'))
            ->editColumn('total', fn ($compra) => '$ '.number_format($compra->total, 2))
            ->addColumn('materia_prima', function ($compra) {
                return $compra->compraDetalles->pluck('materiaPrima.nombre')->implode(', ');
            })
            ->addColumn('acciones', function ($compra) {
                return '<div class="row-actions"><button class="icon-btn" data-act="ver-compra" data-id="'.$compra->id.'" title="Ver detalle"><i class="bi bi-eye"></i></button></div>';
            })
            ->rawColumns(['acciones'])
            ->with('resumen', $resumen)
            ->make(true);
    }
}
