<?php

namespace App\Http\Controllers;

use App\Http\Requests\Creditos\StoreAbonoRequest;
use App\Models\Credito;
use App\Services\CreditoService;
use Illuminate\Http\Request;

class CreditoController extends Controller
{
    public function index()
    {
        return view('creditos.index');
    }

    public function data(Request $request)
    {
        $query = Credito::with(['cliente', 'comanda']);

        if ($request->filled('estado')) {
            $query->where('estado', $request->string('estado')->toString());
        }

        if ($request->filled('cliente_id')) {
            $query->where('cliente_id', $request->integer('cliente_id'));
        }

        $resumen = [
            'pendientes' => (clone $query)->where('estado', '!=', 'pagado')->count(),
            'saldo_total' => round((float) (clone $query)->where('estado', '!=', 'pagado')->sum('saldo_pendiente_usd'), 2),
        ];

        return datatables()->eloquent($query->orderByDesc('id'))
            ->addColumn('cliente_nombre', fn (Credito $c) => $c->cliente?->nombre ?? '—')
            ->addColumn('comanda_numero', fn (Credito $c) => $c->comanda?->numero_correlativo_diario ?? '—')
            ->addColumn('dias', fn (Credito $c) => $c->estado === 'pagado'
                ? 0
                : (int) $c->fecha_emision->diffInDays(now()))
            ->editColumn('estado', fn (Credito $c) => $c->estado === 'pendiente'
                ? '<span class="badge-estado pendiente">Pendiente</span>'
                : ($c->estado === 'parcial'
                    ? '<span class="badge-estado bajo">Parcial</span>'
                    : '<span class="badge-estado optimo">Pagado</span>'))
            ->addColumn('acciones', function (Credito $credito) {
                $abonar = $credito->estado === 'pagado' ? '' : '
                    <button class="icon-btn" data-act="abonar" data-id="'.$credito->id.'" title="Registrar abono">
                        <i class="bi bi-cash-coin"></i>
                    </button>';

                return '<div class="row-actions">
                    <button class="icon-btn" data-act="ver" data-id="'.$credito->id.'" title="Ver"><i class="bi bi-eye"></i></button>'
                    .$abonar.
                '</div>';
            })
            ->rawColumns(['estado', 'acciones'])
            ->with('resumen', $resumen)
            ->make(true);
    }

    public function show(Credito $credito)
    {
        $credito->load(['cliente', 'comanda', 'abonos' => fn ($q) => $q->orderByDesc('id')]);

        return response()->json(['success' => true, 'data' => $credito]);
    }

    public function abonar(StoreAbonoRequest $request, Credito $credito, CreditoService $service)
    {
        $abono = $service->registrarAbono(
            $credito,
            (float) $request->validated('monto_usd'),
            $request->validated('metodo_pago'),
        );

        $credito->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Abono registrado. Saldo pendiente: $ '.number_format((float) $credito->saldo_pendiente_usd, 2, ',', '.').'.',
            'data' => [
                'abono' => $abono,
                'saldo_pendiente_usd' => (float) $credito->saldo_pendiente_usd,
                'estado' => $credito->estado,
            ],
        ]);
    }
}
