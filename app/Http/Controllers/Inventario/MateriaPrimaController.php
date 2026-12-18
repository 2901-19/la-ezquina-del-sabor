<?php

namespace App\Http\Controllers\Inventario;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventario\StoreMateriaPrimaRequest;
use App\Http\Requests\Inventario\UpdateMateriaPrimaRequest;
use App\Models\MateriaPrima;
use App\Services\StockService;
use Illuminate\Http\Request;

class MateriaPrimaController extends Controller
{
    public function index(Request $request)
    {
        $alertas = app(StockService::class)->alertas();

        return view('inventario.materias-primas', [
            'materiasPrimas' => MateriaPrima::orderBy('nombre')->get(),
            'criticas' => $alertas['criticos'],
            'bajas' => $alertas['bajos'],
            'totalMaterias' => $alertas['total'],
        ]);
    }

    public function show(MateriaPrima $materias_prima)
    {
        $materias_prima->estado_stock = app(StockService::class)->estadoStock($materias_prima);

        return response()->json(['success' => true, 'data' => $materias_prima]);
    }

    public function data(Request $request)
    {
        $query = MateriaPrima::query();

        if ($request->filled('estado_stock')) {
            $this->filtrarPorEstado($query, $request->estado_stock);
        }

        return datatables()->eloquent($query)
            ->addColumn('estado_stock', fn ($mp) => app(StockService::class)->estadoStock($mp))
            ->addColumn('paquetes', function ($mp) {
                if (! $mp->unidades_por_paquete) {
                    return '—';
                }

                return number_format((float) $mp->stock_actual / (float) $mp->unidades_por_paquete, 2);
            })
            ->editColumn('stock_actual', function ($mp) {
                $estado = app(StockService::class)->estadoStock($mp);

                return '<span class="stock '.$estado.'">'.number_format($mp->stock_actual, 2).'</span>';
            })
            ->editColumn('costo_unitario_usd', fn ($mp) => '$ '.number_format($mp->costo_unitario_usd, 2))
            ->addColumn('acciones', function ($mp) {
                return '
                    <div class="row-actions">
                        <button class="icon-btn" data-act="ver-materia" data-id="'.$mp->id.'" title="Ver detalle">
                            <i class="bi bi-eye"></i>
                        </button>
                        <button class="icon-btn" data-act="movimientos" data-id="'.$mp->id.'" data-nombre="'.e($mp->nombre).'" title="Movimientos">
                            <i class="bi bi-clock-history"></i>
                        </button>
                        <button class="icon-btn" data-act="editar" data-id="'.$mp->id.'" title="Editar">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button class="icon-btn del" data-act="borrar" data-id="'.$mp->id.'" data-url="'.route('inventario.materias-primas.destroy', $mp->id).'" title="Eliminar">
                            <i class="bi bi-trash3"></i>
                        </button>
                    </div>
                ';
            })
            ->rawColumns(['stock_actual', 'acciones'])
            ->make(true);
    }

    private function filtrarPorEstado($query, string $estado): void
    {
        $critico = fn ($q) => $q->where('stock_actual', '<=', 0)
            ->orWhere(fn ($q2) => $q2->where('stock_minimo', '>', 0)
                ->whereRaw('stock_actual <= stock_minimo * 0.5'));

        $bajo = fn ($q) => $q->where('stock_minimo', '>', 0)
            ->where('stock_actual', '>', 0)
            ->whereRaw('stock_actual > stock_minimo * 0.5')
            ->whereRaw('stock_actual <= stock_minimo * 1.5');

        if ($estado === 'critico') {
            $query->where($critico);
        } elseif ($estado === 'bajo') {
            $query->where($bajo);
        } elseif ($estado === 'optimo') {
            $query->where(function ($q) use ($critico, $bajo) {
                $q->whereNot($critico)->whereNot($bajo);
            });
        }
    }

    public function alertas()
    {
        return response()->json(['success' => true, 'data' => app(StockService::class)->alertas()]);
    }

    public function store(StoreMateriaPrimaRequest $request)
    {
        MateriaPrima::create($request->validated());

        return response()->json(['success' => true, 'message' => 'Materia prima creada exitosamente.']);
    }

    public function update(UpdateMateriaPrimaRequest $request, MateriaPrima $materias_prima)
    {
        $materias_prima->update($request->validated());

        return response()->json(['success' => true, 'message' => 'Materia prima actualizada exitosamente.']);
    }

    public function destroy(MateriaPrima $materias_prima)
    {
        $enReceta = $materias_prima->recetaDetalles()
            ->whereHas('receta')
            ->exists();

        if ($enReceta) {
            return response()->json([
                'success' => false,
                'message' => 'No se puede eliminar la materia prima porque está en una receta.',
            ], 409);
        }

        $materias_prima->delete();

        return response()->json(['success' => true, 'message' => 'Materia prima eliminada exitosamente.']);
    }
}
