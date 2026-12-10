<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Compra;
use App\Models\MateriaPrima;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Receta;
use Illuminate\Database\Eloquent\Builder;

class PapeleraController extends Controller
{
    /** @var array<string, array{modelo: class-string, etiqueta: string}> */
    private const TIPOS = [
        'productos' => ['modelo' => Producto::class, 'etiqueta' => 'Productos'],
        'recetas' => ['modelo' => Receta::class, 'etiqueta' => 'Recetas'],
        'clientes' => ['modelo' => Cliente::class, 'etiqueta' => 'Clientes'],
        'materias-primas' => ['modelo' => MateriaPrima::class, 'etiqueta' => 'Materias primas'],
        'compras' => ['modelo' => Compra::class, 'etiqueta' => 'Compras'],
        'mermas' => ['modelo' => MovimientoInventario::class, 'etiqueta' => 'Mermas'],
    ];

    public function index()
    {
        return view('sistema.papelera', ['tipos' => self::TIPOS]);
    }

    public function data(string $tipo)
    {
        [$modelo, $consulta] = $this->resolver($tipo);

        $registros = $consulta->orderByDesc('deleted_at')->limit(200)->get()->map(function ($registro) use ($tipo) {
            return [
                'id' => $registro->id,
                'titulo' => $this->titulo($tipo, $registro),
                'detalle' => $this->detalle($tipo, $registro),
                'fecha' => $registro->deleted_at?->format('d/m/Y H:i'),
            ];
        });

        return response()->json(['success' => true, 'data' => $registros]);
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
        $registro->forceDelete();

        return response()->json(['success' => true, 'message' => 'Registro eliminado definitivamente.']);
    }

    /**
     * @return array{0: class-string, 1: Builder}
     */
    private function resolver(string $tipo): array
    {
        abort_unless(isset(self::TIPOS[$tipo]), 404, 'Tipo de registro no válido.');

        $modelo = self::TIPOS[$tipo]['modelo'];
        $consulta = $modelo::onlyTrashed();

        if ($tipo === 'mermas') {
            $consulta->where('tipo_movimiento', 'merma');
        }

        return [$modelo, $consulta];
    }

    private function titulo(string $tipo, $registro): string
    {
        return match ($tipo) {
            'clientes' => $registro->nombre.' · '.($registro->telefono ?? 'sin teléfono'),
            'materias-primas' => $registro->nombre.' ('.$registro->unidad_medida.')',
            'compras' => 'Compra #'.$registro->id,
            'mermas' => 'Merma #'.$registro->id,
            default => (string) $registro->nombre,
        };
    }

    private function detalle(string $tipo, $registro): string
    {
        return match ($tipo) {
            'compras' => 'Total: $ '.number_format((float) $registro->total, 2, ',', '.'),
            'mermas' => number_format((float) $registro->cantidad_movimiento, 2, ',', '.').' · '.$registro->nota,
            'materias-primas' => 'Stock: '.number_format((float) $registro->stock_actual, 2, ',', '.'),
            default => (string) $registro->descripcion,
        };
    }
}
