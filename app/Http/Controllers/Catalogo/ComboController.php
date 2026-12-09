<?php

namespace App\Http\Controllers\Catalogo;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogo\StoreComboRequest;
use App\Http\Requests\Catalogo\UpdateComboRequest;
use App\Models\Categoria;
use App\Models\Producto;
use App\Services\ComboService;
use App\Services\TasaBcvService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ComboController extends Controller
{
    public function __construct(private ComboService $combos) {}

    public function index(Request $request)
    {
        $categorias = Categoria::where('activa', true)->orderBy('nombre')->get();
        $productos = Producto::where('es_combo', false)
            ->where('activo', true)
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'precio_usd']);
        $tasaBcv = app(TasaBcvService::class)->getTasaActual();

        return view('catalogo.combos', compact('categorias', 'productos', 'tasaBcv'));
    }

    public function data(Request $request)
    {
        $tasaBcv = app(TasaBcvService::class)->getTasaActual();

        return datatables()->eloquent(
            Producto::where('es_combo', true)->with('categoria')->withCount('comboDetalles')
        )
            ->addColumn('descuento', fn (Producto $combo) => (float) $this->combos->descuentoDe($combo))
            ->addColumn('precio_bs', fn (Producto $combo) => round((float) $combo->precio_usd * $tasaBcv, 2))
            ->addColumn('acciones', function (Producto $combo) {
                return '
                    <div class="row-actions">
                        <button class="icon-btn" data-act="editar" data-id="'.$combo->id.'" title="Editar">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button class="icon-btn del" data-act="borrar" data-id="'.$combo->id.'" data-url="'.route('catalogo.combos.destroy', $combo->id).'" title="Eliminar">
                            <i class="bi bi-trash3"></i>
                        </button>
                    </div>
                ';
            })
            ->rawColumns(['acciones'])
            ->make(true);
    }

    public function show(Producto $combo)
    {
        if (! $combo->es_combo) {
            return response()->json(['success' => false, 'message' => 'El producto no es un combo.'], 404);
        }

        $combo->load(['categoria', 'comboDetalles.componenteProducto']);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $combo->id,
                'nombre' => $combo->nombre,
                'categoria_id' => $combo->categoria_id,
                'categoria' => $combo->categoria,
                'porcentaje_descuento' => $this->combos->descuentoDe($combo),
                'suma_componentes' => $this->combos->sumaComponentes($combo),
                'precio_usd' => (float) $combo->precio_usd,
                'activo' => (bool) $combo->activo,
                'componentes' => $combo->comboDetalles->map(fn ($detalle) => [
                    'producto_id' => $detalle->componente_producto_id,
                    'nombre' => $detalle->componenteProducto?->nombre,
                    'precio_usd' => (float) ($detalle->componenteProducto?->precio_usd ?? 0),
                    'cantidad' => $detalle->cantidad,
                ])->values(),
            ],
        ]);
    }

    public function store(StoreComboRequest $request)
    {
        $combo = DB::transaction(function () use ($request) {
            $combo = Producto::create([
                'categoria_id' => $request->categoria_id,
                'nombre' => $request->nombre,
                'tipo_precio' => 'definido',
                'precio_usd' => 0,
                'es_combo' => true,
                'activo' => true,
            ]);

            $this->combos->sincronizar($combo, $request->componentes, (float) $request->porcentaje_descuento);

            return $combo;
        });

        return response()->json([
            'success' => true,
            'message' => 'Combo creado exitosamente.',
            'data' => ['id' => $combo->id, 'precio_usd' => (float) $combo->precio_usd],
        ]);
    }

    public function update(UpdateComboRequest $request, Producto $combo)
    {
        if (! $combo->es_combo) {
            return response()->json(['success' => false, 'message' => 'El producto no es un combo.'], 404);
        }

        DB::transaction(function () use ($request, $combo) {
            $combo->update([
                'categoria_id' => $request->categoria_id,
                'nombre' => $request->nombre,
                'activo' => $request->boolean('activo', true),
            ]);

            $this->combos->sincronizar($combo, $request->componentes, (float) $request->porcentaje_descuento);
        });

        return response()->json([
            'success' => true,
            'message' => 'Combo actualizado exitosamente.',
            'data' => ['id' => $combo->id, 'precio_usd' => (float) $combo->precio_usd],
        ]);
    }

    public function destroy(Producto $combo)
    {
        if (! $combo->es_combo) {
            return response()->json(['success' => false, 'message' => 'El producto no es un combo.'], 404);
        }

        $combo->delete();

        return response()->json(['success' => true, 'message' => 'Combo eliminado exitosamente.']);
    }
}
