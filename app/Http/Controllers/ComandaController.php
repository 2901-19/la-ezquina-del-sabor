<?php

namespace App\Http\Controllers;

use App\Http\Requests\Comandas\CobrarComandaRequest;
use App\Http\Requests\Comandas\StoreComandaRequest;
use App\Http\Requests\Comandas\UpdateComandaRequest;
use App\Models\Cliente;
use App\Models\Comanda;
use App\Models\ComandaDetalle;
use App\Models\Jornada;
use App\Models\Producto;
use App\Services\ComandaService;
use App\Services\ImpresionService;
use App\Services\PagoService;
use App\Services\TasaBcvService;
use Illuminate\Http\Request;

class ComandaController extends Controller
{
    public function __construct(
        private ComandaService $comandas,
        private ImpresionService $impresiones,
    ) {}

    /**
     * POS de toma de pedido.
     */
    public function index()
    {
        $productos = Producto::where('activo', true)
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'precio_usd', 'es_combo']);
        $clientes = Cliente::orderBy('nombre')->get(['id', 'nombre', 'telefono']);
        $jornadaAbierta = Jornada::where('estado', 'abierta')->exists();
        $tasaBcv = app(TasaBcvService::class)->getTasaActual();

        return view('comandas.index', compact('productos', 'clientes', 'jornadaAbierta', 'tasaBcv'));
    }

    /**
     * Listado de comandas (pedidos activos / histórico).
     */
    public function pedidos(Request $request)
    {
        return view('comandas.pedidos', [
            'estado' => $request->string('estado')->toString(),
            'productos' => Producto::where('activo', true)
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'precio_usd', 'es_combo']),
        ]);
    }

    public function data(Request $request)
    {
        // El select va antes del withSum: select() reemplaza las columnas y
        // descartaría la subconsulta del total pagado.
        $comandas = Comanda::with('cliente')
            ->select('id', 'numero_correlativo_diario', 'cliente_id', 'nombre_cliente_temporal', 'estado_comanda', 'total_usd', 'total_ve', 'fecha_creacion')
            ->withSum('pagos', 'monto_usd')
            ->orderByDesc('fecha_creacion');

        if ($request->filled('estado')) {
            $comandas->where('estado_comanda', $request->string('estado'));
        }

        if ($request->filled('desde')) {
            $comandas->whereDate('fecha_creacion', '>=', $request->date('desde'));
        }

        if ($request->filled('hasta')) {
            $comandas->whereDate('fecha_creacion', '<=', $request->date('hasta'));
        }

        return datatables()->eloquent($comandas)
            ->filterColumn('cliente_id', function ($query, $keyword) {
                $query->where(function ($q) use ($keyword) {
                    $q->whereHas('cliente', fn ($cliente) => $cliente->where('nombre', 'ilike', "%{$keyword}%"))
                        ->orWhere('nombre_cliente_temporal', 'ilike', "%{$keyword}%");
                });
            })
            ->addColumn('cliente', function (Comanda $comanda) {
                return $comanda->cliente?->nombre
                    ?? $comanda->nombre_cliente_temporal
                    ?? 'Sin cliente';
            })
            ->addColumn('acciones', function (Comanda $comanda) {
                $acciones = '<button class="icon-btn" data-act="ver" data-id="'.$comanda->id.'" title="Ver"><i class="bi bi-eye"></i></button>';

                if (auth()->user()?->can('permiso', 'marcar_entrega') && ! in_array($comanda->estado_comanda, ['cerrada', 'anulada'], true)) {
                    $acciones .= '<button class="icon-btn" data-act="entregar-comanda" data-id="'.$comanda->id.'" title="Entregar"><i class="bi bi-check2-square"></i></button>';
                }

                $saldoPendiente = round((float) $comanda->total_usd - (float) $comanda->pagos_sum_monto_usd, 2);

                if (auth()->user()?->can('permiso', 'cobrar') && $comanda->estado_comanda !== 'anulada' && $saldoPendiente > 0.004) {
                    $acciones .= '<button class="icon-btn" data-act="cobrar-comanda" data-id="'.$comanda->id.'" title="Cobrar"><i class="bi bi-cash-coin"></i></button>';
                }

                if (auth()->user()?->can('permiso', 'editar_comanda') && ! in_array($comanda->estado_comanda, ['cerrada', 'anulada'], true)) {
                    $acciones .= '<button class="icon-btn" data-act="editar-comanda" data-id="'.$comanda->id.'" title="Editar"><i class="bi bi-pencil"></i></button>';
                }

                if (auth()->user()?->can('permiso', 'anular_comanda') && in_array($comanda->estado_comanda, ['montar', 'entrega', 'cobrar'], true)) {
                    $acciones .= '<button class="icon-btn" data-act="anular-comanda" data-id="'.$comanda->id.'" title="Anular"><i class="bi bi-x-circle"></i></button>';
                }

                if (auth()->user()?->can('permiso', 'imprimir_comanda')) {
                    $acciones .= '<a class="icon-btn" href="'.route('tickets.comanda', $comanda->id).'" target="_blank" rel="noopener" title="Ver comanda"><i class="bi bi-printer"></i></a>';

                    if ($comanda->estado_comanda !== 'anulada') {
                        $acciones .= '<button class="icon-btn" data-act="reimprimir-comanda" data-id="'.$comanda->id.'" title="Reimprimir (DUPLICADO)"><i class="bi bi-printer-fill"></i></button>';
                    }

                    if ($comanda->estado_comanda === 'cerrada') {
                        $acciones .= '<a class="icon-btn" href="'.route('tickets.venta', $comanda->id).'" target="_blank" rel="noopener" title="Ticket de venta"><i class="bi bi-receipt"></i></a>';
                    }
                }

                return '<div class="row-actions">'.$acciones.'</div>';
            })
            ->rawColumns(['acciones'])
            ->make(true);
    }

    public function editar(UpdateComandaRequest $request, Comanda $comanda)
    {
        $comanda = $this->comandas->editar(
            $comanda,
            $request->validated(),
            $request->input('lineas', [])
        );

        // Lo agregado después de imprimir sale como ADICIONAL, con solo la
        // diferencia: cocina no debe volver a preparar lo que ya tiene.
        $adicional = $this->impresiones->imprimirAdicional($comanda);
        $resumen = $adicional === null ? null : $this->impresiones->resumen($adicional);

        $mensaje = 'Comanda #'.$comanda->numero_correlativo_diario.' actualizada.';

        if ($resumen !== null) {
            $mensaje .= match ($resumen['estado']) {
                'impresa' => ' Adicional enviado a cocina.',
                'pendiente' => ' Adicional pendiente: no hay canal de impresión configurado.',
                default => ' AVISO: no se pudo imprimir el adicional ('.$resumen['motivo'].').',
            };
        }

        return response()->json([
            'success' => true,
            'message' => $mensaje,
            'data' => [
                'estado' => $comanda->estado_comanda,
                'total_usd' => (float) $comanda->total_usd,
                'total_ve' => (float) $comanda->total_ve,
                'impresion' => $resumen,
            ],
        ]);
    }

    public function anular(Comanda $comanda)
    {
        $comanda = $this->comandas->anular($comanda);

        return response()->json([
            'success' => true,
            'message' => 'Comanda #'.$comanda->numero_correlativo_diario.' anulada. El número no se reutiliza.',
            'data' => ['estado' => $comanda->estado_comanda],
        ]);
    }

    public function show(Comanda $comanda)
    {
        $comanda->load([
            'cliente',
            'usuario.rol',
            'comandaDetalles.producto',
            'pagos',
        ]);

        return response()->json($comanda);
    }

    public function store(StoreComandaRequest $request)
    {
        $comanda = $this->comandas->crearComandaConLineas(
            $request->validated(),
            $request->input('lineas', [])
        );

        // Fuera de la transacción: la comanda ya es un hecho. Si la impresora
        // está apagada se avisa y queda en la cola, pero el pedido no se pierde.
        $impresion = $this->impresiones->imprimirCocina($comanda);
        $resumen = $this->impresiones->resumen($impresion);

        return response()->json([
            'success' => true,
            'message' => 'Comanda #'.$comanda->numero_correlativo_diario.' creada exitosamente.'
                .match ($resumen['estado']) {
                    'impresa' => ' Enviada a la impresora.',
                    'pendiente' => ' Pendiente: no hay canal de impresión configurado.',
                    default => ' AVISO: no se pudo imprimir ('.$resumen['motivo'].').',
                },
            'data' => [
                'id' => $comanda->id,
                'numero' => (int) $comanda->numero_correlativo_diario,
                'total_usd' => (float) $comanda->total_usd,
                'total_ve' => (float) $comanda->total_ve,
                'impresion' => $resumen,
            ],
        ]);
    }

    public function cambiarEstado(Request $request, Comanda $comanda)
    {
        $validated = $request->validate([
            'estado' => 'required|in:montar,entrega,cobrar,cerrada',
        ]);

        $comanda = $this->comandas->cambiarEstado($comanda, $validated['estado']);

        return response()->json([
            'success' => true,
            'message' => 'Comanda #'.$comanda->numero_correlativo_diario.' ahora está en '.$comanda->estado_comanda.'.',
            'data' => [
                'estado' => $comanda->estado_comanda,
                'faltantes_stock' => $comanda->getAttribute('faltantes_stock') ?? [],
            ],
        ]);
    }

    public function entregarLinea(Comanda $comanda, ComandaDetalle $linea)
    {
        $linea = $this->comandas->marcarLineaEntregada($comanda, $linea);

        return response()->json([
            'success' => true,
            'message' => 'Producto entregado.',
            'data' => ['id' => $linea->id, 'entregado' => $linea->entregado],
        ]);
    }

    public function buscar(Request $request)
    {
        $texto = trim($request->string('q')->toString());

        if ($texto === '') {
            return response()->json(['success' => true, 'data' => []]);
        }

        $comandas = Comanda::with('cliente')
            ->whereNotIn('estado_comanda', ['cerrada', 'anulada'])
            ->where(function ($query) use ($texto) {
                if (ctype_digit($texto)) {
                    $query->where('numero_correlativo_diario', (int) $texto);
                }

                $query->orWhere('nombre_cliente_temporal', 'ilike', "%{$texto}%")
                    ->orWhere('descripcion_cliente', 'ilike', "%{$texto}%")
                    ->orWhereHas('cliente', fn ($cliente) => $cliente->where('nombre', 'ilike', "%{$texto}%"));
            })
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (Comanda $comanda) => [
                'id' => $comanda->id,
                'numero' => $comanda->numero_correlativo_diario,
                'cliente' => $comanda->cliente?->nombre ?? $comanda->nombre_cliente_temporal ?? 'Sin cliente',
                'estado' => $comanda->estado_comanda,
                'total_usd' => (float) $comanda->total_usd,
            ]);

        return response()->json(['success' => true, 'data' => $comandas]);
    }

    public function cobrar(CobrarComandaRequest $request, Comanda $comanda)
    {
        $comanda = $this->comandas->cobrar($comanda, $request->input('pagos', []));

        $message = $comanda->estado_comanda === 'cerrada'
            ? 'Comanda #'.$comanda->numero_correlativo_diario.' cobrada y cerrada.'
            : 'Pago registrado. La comanda queda pendiente de entrega.';

        // El cobro manda: el ticket se pregunta en la pantalla y si no se pide no
        // se encola nada. Un ticket que no sale no anula una venta cobrada.
        $impresion = null;

        if ($request->boolean('imprimir')) {
            $pago = $comanda->pagos->sortByDesc('id')->first();
            $impresion = $this->impresiones->imprimirVenta($comanda, $pago);
            $message .= ' '.$this->impresiones->mensaje($impresion, 'ticket de venta');
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'estado' => $comanda->estado_comanda,
                'total_usd' => (float) $comanda->total_usd,
                'pagado_usd' => app(PagoService::class)->totalPagado($comanda),
                'impresion' => $impresion === null ? null : $this->impresiones->resumen($impresion),
            ],
        ]);
    }

    public function cocina()
    {
        return view('comandas.cocina');
    }

    public function cocinaData()
    {
        $comandas = Comanda::with(['cliente', 'comandaDetalles.producto'])
            ->whereIn('estado_comanda', ['montar', 'entrega', 'cobrar'])
            ->orderBy('fecha_creacion')
            ->get()
            ->map(fn (Comanda $comanda) => [
                'id' => $comanda->id,
                'numero' => $comanda->numero_correlativo_diario,
                'cliente' => $comanda->cliente?->nombre ?? $comanda->nombre_cliente_temporal ?? 'Sin cliente',
                'estado' => $comanda->estado_comanda,
                'minutos' => (int) $comanda->fecha_creacion?->diffInMinutes(now()),
                'es_delivery' => (bool) $comanda->es_delivery,
                'telefono' => $comanda->es_delivery ? $comanda->telefono_delivery : null,
                'notas' => $comanda->notas_generales,
                'detalles' => $comanda->comandaDetalles->map(fn ($detalle) => [
                    'id' => $detalle->id,
                    'producto' => $detalle->producto?->nombre,
                    'cantidad' => $detalle->cantidad,
                    'nota' => $detalle->nota_producto,
                    'entregado' => (bool) $detalle->entregado,
                ])->values(),
            ]);

        return response()->json(['success' => true, 'data' => $comandas]);
    }
}
