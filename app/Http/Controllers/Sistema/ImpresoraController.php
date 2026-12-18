<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Models\Comanda;
use App\Models\Configuracion;
use App\Models\Impresion;
use App\Services\Impresion\TransporteNulo;
use App\Services\ImpresionService;
use App\Services\TicketService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ImpresoraController extends Controller
{
    public function __construct(
        private ImpresionService $impresiones,
        private TicketService $tickets,
    ) {}

    /**
     * El papel tal como quedó guardado en la fila: sirve para verificar qué salió
     * (y qué diría el DUPLICADO) sin depender del estado actual de la comanda.
     */
    public function ver(Request $request, Impresion $impresion)
    {
        $documento = $this->impresiones->documento($impresion);

        if ($request->query('formato') === 'escpos') {
            return response($this->tickets->escposDocumento($documento), 200)
                ->header('Content-Type', 'application/octet-stream');
        }

        if ($request->query('formato') === 'texto') {
            return response($this->tickets->textoDocumento($documento), 200)
                ->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        return view('tickets.comanda', [
            'documento' => $documento,
            'numero' => $impresion->comanda_id ? '#'.$impresion->comanda?->numero_correlativo_diario : (string) $impresion->tipo,
            'anchoMm' => $this->tickets->anchoMm(),
        ]);
    }

    /**
     * Pantalla operativa de la impresora: qué canal está activo, qué quedó
     * pendiente y el historial de papeles.
     */
    public function index()
    {
        return view('sistema.impresora', [
            'canal' => $this->canal(),
            'pendientes' => Impresion::query()->pendientes()->count(),
            'impresasHoy' => Impresion::where('estado', 'impresa')->whereDate('impresa_at', today())->count(),
            'totalHoy' => Impresion::whereDate('created_at', today())->count(),
        ]);
    }

    /**
     * Contadores para refrescar la pantalla sin recargarla: después de imprimir
     * una fila el operador necesita ver el número nuevo, no el de hace un minuto.
     */
    public function estado()
    {
        return response()->json([
            'success' => true,
            'canal' => $this->canal(),
            'pendientes' => Impresion::query()->pendientes()->count(),
            'impresasHoy' => Impresion::where('estado', 'impresa')->whereDate('impresa_at', today())->count(),
            'totalHoy' => Impresion::whereDate('created_at', today())->count(),
        ]);
    }

    /**
     * @return array{tipo: string, etiqueta: string, descripcion: string, operativo: bool}
     */
    private function canal(): array
    {
        $tipo = (string) Configuracion::obtener('impresora_tipo', 'auto');
        $transporte = $this->impresiones->transporte();

        return [
            'tipo' => $tipo,
            'etiqueta' => match ($tipo) {
                'compartida' => 'Impresora de Windows compartida',
                'red' => 'Impresora de red (TCP)',
                'serie' => 'Puerto serie',
                'ninguna' => 'Sin impresora (solo pantalla)',
                default => 'Puerto heredado de una configuración anterior',
            },
            'descripcion' => $transporte->descripcion(),
            'operativo' => ! $transporte instanceof TransporteNulo,
        ];
    }

    public function data(Request $request)
    {
        $consulta = Impresion::query()->with(['comanda', 'usuario']);

        if ($request->boolean('pendientes')) {
            $consulta->pendientes();
        } else {
            $consulta->orderByDesc('id');
        }

        if ($request->filled('tipo')) {
            $consulta->where('tipo', $request->string('tipo')->toString());
        }

        if ($request->filled('estado')) {
            $consulta->where('estado', $request->string('estado')->toString());
        }

        if ($request->filled('desde')) {
            $consulta->whereDate('created_at', '>=', $request->date('desde'));
        }

        if ($request->filled('hasta')) {
            $consulta->whereDate('created_at', '<=', $request->date('hasta'));
        }

        return datatables()->eloquent($consulta)
            ->addColumn('hora', fn (Impresion $i) => $i->created_at?->format('d/m/Y H:i'))
            ->addColumn('comanda', fn (Impresion $i) => $i->comanda_id
                ? '#'.str_pad((string) (int) $i->comanda?->numero_correlativo_diario, 3, '0', STR_PAD_LEFT)
                : '—')
            ->addColumn('usuario_nombre', fn (Impresion $i) => $i->usuario?->nombre_completo ?? '—')
            ->addColumn('detalle', fn (Impresion $i) => mb_strimwidth(strip_tags($this->primeraLinea($i)), 0, 60, '…'))
            ->editColumn('created_at', fn (Impresion $i) => $i->created_at?->format('d/m/Y H:i'))
            ->addColumn('acciones', fn (Impresion $i) => $this->acciones($i))
            ->rawColumns(['acciones', 'detalle'])
            ->make(true);
    }

    private function primeraLinea(Impresion $impresion): string
    {
        $lineas = $impresion->documento['lineas'] ?? [];

        foreach ($lineas as $linea) {
            $texto = trim((string) ($linea['texto'] ?? $linea['etiqueta'] ?? ''));

            if ($texto !== '') {
                return $texto.(isset($linea['monto']) ? ' · '.$linea['monto'] : '');
            }
        }

        return $impresion->tipo;
    }

    private function acciones(Impresion $impresion): string
    {
        $ver = '<a class="icon-btn" href="'.route('impresiones.ver', $impresion).'" target="_blank" rel="noopener" title="Ver el papel"><i class="bi bi-file-text"></i></a>';

        if ($impresion->esPendiente()) {
            $ver .= '<button class="icon-btn" data-act="reintentar" data-id="'.$impresion->id.'" title="Reintentar"><i class="bi bi-arrow-repeat"></i></button>';
            $ver .= '<button class="icon-btn" data-act="cancelar-impresion" data-id="'.$impresion->id.'" title="Cancelar"><i class="bi bi-x-lg"></i></button>';
        }

        if ($impresion->comanda_id && $impresion->usuario_id !== null && auth()->user()?->can('permiso', 'imprimir_comanda')) {
            $ver .= '<button class="icon-btn" data-act="reimprimir-fila" data-id="'.$impresion->comanda->id.'" title="Reimprimir (DUPLICADO)"><i class="bi bi-printer-fill"></i></button>';
        }

        return $ver;
    }

    /**
     * Ticket de prueba: sale por el canal configurado y deja fila en la cola, así
     * el fallo queda documentado en vez de perderse en un alert().
     */
    public function prueba()
    {
        $impresion = $this->impresiones->imprimirPrueba();

        return response()->json([
            'success' => $impresion?->estado === 'impresa',
            'message' => $this->impresiones->mensaje($impresion, 'ticket de prueba'),
            'data' => ['impresion' => $this->impresiones->resumen($impresion)],
        ]);
    }

    /**
     * Reimprimir la comanda de cocina: vuelve el documento original con el sello
     * DUPLICADO, no se re-deriva de la comanda (plan §6.3).
     */
    public function reimprimirCocina(Comanda $comanda)
    {
        $impresion = $this->reimprimir($comanda, 'comanda');

        return response()->json([
            'success' => true,
            'message' => 'Se envió una copia DUPLICADO de la comanda #'.$comanda->numero_correlativo_diario.' a la impresora.',
            'data' => ['impresion' => $this->impresiones->resumen($impresion)],
        ]);
    }

    /**
     * Reimprimir el ticket de venta de una comanda cerrada.
     */
    public function reimprimirVenta(Comanda $comanda)
    {
        $impresion = $this->reimprimir($comanda, 'venta');

        return response()->json([
            'success' => true,
            'message' => 'Se envió una copia DUPLICADO del ticket de venta #'.$comanda->numero_correlativo_diario.'.',
            'data' => ['impresion' => $this->impresiones->resumen($impresion)],
        ]);
    }

    public function reintentar(Impresion $impresion)
    {
        if ($impresion->estado === 'impresa') {
            throw ValidationException::withMessages([
                'impresion' => 'Ese ticket ya está impreso; usa Reimprimir si necesitas otra copia.',
            ]);
        }

        if ($impresion->estado === 'cancelada') {
            throw ValidationException::withMessages([
                'impresion' => 'El trabajo fue cancelado y no se puede reintentar.',
            ]);
        }

        $esta = $this->impresiones->enviarAhora($this->impresiones->reintentar($impresion));

        return response()->json([
            'success' => $esta->estado === 'impresa',
            'message' => $esta->estado === 'impresa'
                ? 'Ticket impreso.'
                : 'Sigue sin poder imprimir: '.$esta->ultimo_error,
            'data' => ['impresion' => $this->impresiones->resumen($esta)],
        ], $esta->estado === 'impresa' ? 200 : 422);
    }

    public function cancelar(Impresion $impresion)
    {
        $impresion->update(['estado' => 'cancelada']);

        return response()->json(['success' => true, 'message' => 'Trabajo cancelado.']);
    }

    /**
     * Imprime todas las pendientes del día (lo que la caja adeuda a cocina).
     *
     * @return Response
     */
    public function imprimirTodas(Request $request)
    {
        $pendientes = $this->impresiones->pendientes();
        $transporte = $this->impresiones->transporte();
        $impresa = 0;
        $fallidas = 0;

        foreach ($pendientes as $impresion) {
            $esta = $this->impresiones->despachar($impresion, $transporte);

            $esta->estado === 'impresa' ? $impresa++ : $fallidas++;
        }

        $message = $pendientes->isEmpty()
            ? 'No hay tickets pendientes.'
            : "{$impresa} ticket(s) impresos".($fallidas ? ", {$fallidas} sin poder imprimir" : '');

        return response()->json([
            'success' => $fallidas === 0,
            'message' => $message,
            'data' => ['impresa' => $impresa, 'fallidas' => $fallidas],
        ]);
    }

    private function reimprimir(Comanda $comanda, string $tipo): Impresion
    {
        if ($comanda->estado_comanda === 'anulada') {
            throw ValidationException::withMessages([
                'comanda' => 'Una comanda anulada no se reimprime: cocina no debe preparar eso.',
            ]);
        }

        $origen = Impresion::query()
            ->where('comanda_id', $comanda->id)
            ->where('tipo', $tipo)
            ->where('duplicado', false)
            ->whereIn('estado', ['impresa', 'pendiente', 'error', 'rezagado'])
            ->orderByDesc('id')
            ->first();

        if ($origen === null) {
            throw ValidationException::withMessages([
                'comanda' => 'No hay un '.($tipo === 'venta' ? 'ticket de venta' : 'comanda impresa').' que reimprimir.',
            ]);
        }

        $copia = $this->impresiones->reimprimir($origen);

        if ($copia === null) {
            throw ValidationException::withMessages([
                'comanda' => 'No se pudo encolar la reimpresión.',
            ]);
        }

        return $this->impresiones->enviarAhora($copia);
    }
}
