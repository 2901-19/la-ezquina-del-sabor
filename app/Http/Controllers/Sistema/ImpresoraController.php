<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Models\Comanda;
use App\Models\Impresion;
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
