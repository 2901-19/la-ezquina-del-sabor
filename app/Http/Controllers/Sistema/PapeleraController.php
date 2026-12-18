<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\MateriaPrima;
use App\Models\Producto;
use App\Models\Receta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class PapeleraController extends Controller
{
    /** @var array<string, array{modelo: class-string, etiqueta: string}> */
    private const TIPOS = [
        'productos' => ['modelo' => Producto::class, 'etiqueta' => 'Productos'],
        'recetas' => ['modelo' => Receta::class, 'etiqueta' => 'Recetas'],
        'clientes' => ['modelo' => Cliente::class, 'etiqueta' => 'Clientes'],
        'materias-primas' => ['modelo' => MateriaPrima::class, 'etiqueta' => 'Materias primas'],
    ];

    private const POR_PAGINA = 25;

    public function index()
    {
        return view('sistema.papelera', ['tipos' => self::TIPOS]);
    }

    public function data(Request $request, string $tipo)
    {
        [, $consulta] = $this->resolver($tipo);

        $pagina = $consulta->orderByDesc('deleted_at')
            ->paginate(self::POR_PAGINA, ['*'], 'page', max(1, (int) $request->query('page', 1)));

        $registros = $pagina->getCollection()->map(function ($registro) use ($tipo) {
            return [
                'id' => $registro->id,
                'titulo' => $this->titulo($tipo, $registro),
                'detalle' => $this->detalle($tipo, $registro),
                'fecha' => $registro->deleted_at?->format('d/m/Y H:i'),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $registros,
            'meta' => [
                'current_page' => $pagina->currentPage(),
                'last_page' => $pagina->lastPage(),
                'per_page' => $pagina->perPage(),
                'total' => $pagina->total(),
                'from' => $pagina->firstItem(),
                'to' => $pagina->lastItem(),
            ],
        ]);
    }

    public function restaurar(string $tipo, int $id)
    {
        [$modelo] = $this->resolver($tipo);

        $registro = $modelo::onlyTrashed()->findOrFail($id);
        $registro->restore();

        return response()->json(['success' => true, 'message' => 'Registro restaurado.']);
    }

    public function purgar(string $tipo, int $id)
    {
        [$modelo] = $this->resolver($tipo);

        $registro = $modelo::onlyTrashed()->findOrFail($id);

        if ($motivo = $this->motivoNoPurgable($tipo, $registro)) {
            return response()->json([
                'success' => false,
                'message' => $motivo,
            ], 409);
        }

        $registro->forceDelete();

        return response()->json(['success' => true, 'message' => 'Registro eliminado definitivamente.']);
    }

    /**
     * El borrado definitivo solo se permite si el registro nunca se usó. Si
     * tiene histórico, se conserva (la papelera solo lo oculta).
     */
    private function motivoNoPurgable(string $tipo, $registro): ?string
    {
        return match ($tipo) {
            'productos' => $this->motivoProducto($registro),
            'clientes' => $this->motivoCliente($registro),
            'materias-primas' => $this->motivoMateriaPrima($registro),
            'recetas' => Producto::withTrashed()->where('receta_id', $registro->id)->exists()
                ? 'La receta está referenciada por un producto.'
                : null,
            default => null,
        };
    }

    private function motivoProducto(Producto $producto): ?string
    {
        if ($producto->comandaDetalles()->exists()) {
            return 'El producto tiene ventas registradas y no se puede eliminar definitivamente.';
        }

        if ($producto->comboComponentes()->exists()) {
            return 'El producto es componente de un combo y no se puede eliminar definitivamente.';
        }

        return null;
    }

    private function motivoCliente(Cliente $cliente): ?string
    {
        if ($cliente->creditos()->exists()) {
            return 'El cliente tiene créditos registrados y no se puede eliminar definitivamente.';
        }

        if ($cliente->comandas()->exists()) {
            return 'El cliente tiene comandas registradas y no se puede eliminar definitivamente.';
        }

        return null;
    }

    private function motivoMateriaPrima(MateriaPrima $materia): ?string
    {
        if ($materia->movimientosInventario()->exists()) {
            return 'La materia prima tiene movimientos de inventario y no se puede eliminar definitivamente.';
        }

        if ($materia->recetaDetalles()->exists()) {
            return 'La materia prima está en una receta y no se puede eliminar definitivamente.';
        }

        if ($materia->compraDetalles()->exists()) {
            return 'La materia prima tiene compras registradas y no se puede eliminar definitivamente.';
        }

        return null;
    }

    /**
     * @return array{0: class-string, 1: Builder}
     */
    private function resolver(string $tipo): array
    {
        abort_unless(isset(self::TIPOS[$tipo]), 404, 'Tipo de registro no válido.');

        $modelo = self::TIPOS[$tipo]['modelo'];

        return [$modelo, $modelo::onlyTrashed()];
    }

    private function titulo(string $tipo, $registro): string
    {
        return match ($tipo) {
            'clientes' => $registro->nombre.' · '.($registro->telefono ?? 'sin teléfono'),
            'materias-primas' => $registro->nombre.' ('.$registro->unidad_medida.')',
            default => (string) $registro->nombre,
        };
    }

    private function detalle(string $tipo, $registro): string
    {
        return match ($tipo) {
            'materias-primas' => 'Stock: '.number_format((float) $registro->stock_actual, 2, ',', '.'),
            default => (string) $registro->descripcion,
        };
    }
}
