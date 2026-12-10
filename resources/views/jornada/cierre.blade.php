@extends('layouts.app')
@section('title', 'Cierre de Jornada')
@section('content')
<div class="page-head">
    <div>
        <div class="page-eyebrow">Sistema</div>
        <h1 class="page-title">Cierre de Jornada</h1>
        <p class="page-sub">Resumen y cuadre de caja del día</p>
    </div>
</div>

@if($jornadaAbierta)
    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <div class="card-kpi accent">
                <div class="kpi-label"><i class="bi bi-cash-stack"></i> Ventas del día</div>
                <div class="kpi-value">${{ number_format($resumen['ventas_usd'], 2, ',', '.') }}</div>
                <div class="kpi-meta">{{ $resumen['comandas_total'] }} comandas · {{ $resumen['comandas_cerradas'] }} cerradas</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card-kpi">
                <div class="kpi-label"><i class="bi bi-wallet2"></i> Efectivo esperado</div>
                <div class="kpi-value">${{ number_format($resumen['efectivo_esperado'], 2, ',', '.') }}</div>
                <div class="kpi-meta">Inicial ${{ number_format($resumen['monto_inicial'], 2, ',', '.') }} + ${{ number_format($resumen['efectivo_ventas'] + $resumen['efectivo_abonos'], 2, ',', '.') }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card-kpi">
                <div class="kpi-label"><i class="bi bi-journal-text"></i> Fiado otorgado</div>
                <div class="kpi-value">${{ number_format($resumen['credito_otorgado_usd'], 2, ',', '.') }}</div>
                <div class="kpi-meta">Abonos recibidos: ${{ number_format($resumen['abonos_usd'], 2, ',', '.') }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card-kpi">
                <div class="kpi-label"><i class="bi bi-trash3"></i> Mermas</div>
                <div class="kpi-value">${{ number_format($resumen['mermas_costo_usd'], 2, ',', '.') }}</div>
                <div class="kpi-meta">Costo del día</div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="panel">
                <div class="panel-head"><div class="panel-title">Cobros por método de pago</div></div>
                <div class="panel-body">
                    <table class="table table-sm">
                        <thead><tr><th>Método</th><th class="col-num">Pagos</th><th class="col-num">Total USD</th><th class="col-num">Abonos</th></tr></thead>
                        <tbody>
                            @php
                                $etiquetas = ['efectivo' => 'Efectivo', 'punto' => 'Punto de venta', 'transferencia' => 'Transferencia', 'tarjeta' => 'Tarjeta', 'credito' => 'Crédito (fiado)'];
                            @endphp
                            @foreach ($etiquetas as $clave => $etiqueta)
                                <tr>
                                    <td>{{ $etiqueta }}</td>
                                    <td class="col-num">{{ $resumen['por_metodo'][$clave]['cantidad'] ?? 0 }}</td>
                                    <td class="col-num">${{ number_format($resumen['por_metodo'][$clave]['total'] ?? 0, 2, ',', '.') }}</td>
                                    <td class="col-num">${{ number_format($resumen['abonos_por_metodo'][$clave] ?? 0, 2, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="panel">
                <div class="panel-head"><div class="panel-title">Cuadre de caja</div></div>
                <div class="panel-body">
                    <form id="formCierre" method="POST" action="{{ route('jornada.cerrar') }}">
                        @csrf
                        <div class="field">
                            <label class="label">Monto contado en caja (USD) <span class="req">*</span></label>
                            <div class="input-money">
                                <span class="pre">$</span>
                                <input type="number" name="monto_final" id="montoFinal" class="input-brand padx" step="0.01" min="0"
                                       value="{{ number_format($resumen['efectivo_esperado'], 2, '.', '') }}" required>
                            </div>
                        </div>
                        <div class="calc-box mb-3">
                            <div class="calc-row"><span class="k">Esperado:</span><span class="v-usd">$ {{ number_format($resumen['efectivo_esperado'], 2, ',', '.') }}</span></div>
                            <div class="calc-row precio"><span class="k">Diferencia:</span><span class="v-usd" id="diferencia">$ 0,00</span></div>
                        </div>
                        <button type="submit" class="btn-primary-brand" style="width:100%;">
                            <i class="bi bi-lock"></i> Cerrar jornada
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@else
    <div class="panel">
        <div class="panel-body" style="text-align:center; padding:48px;">
            <i class="bi bi-calendar-x" style="font-size:48px; color:var(--meta);"></i>
            <h3 style="margin-top:16px;">No hay jornada abierta</h3>
            <p style="color:var(--muted);">No se encontró una jornada activa para cerrar.</p>
            <a href="{{ route('jornada.apertura') }}" class="btn-primary-brand" style="margin-top:16px; display:inline-flex;">
                <i class="bi bi-calendar-plus"></i> Abrir Jornada
            </a>
        </div>
    </div>
@endif
@endsection

@push('scripts')
@if($jornadaAbierta)
<script>
document.addEventListener('DOMContentLoaded', function () {
    const esperado = {{ (float) $resumen['efectivo_esperado'] }};
    const input = document.getElementById('montoFinal');
    const dif = document.getElementById('diferencia');

    function actualizar() {
        const valor = parseFloat(input.value) || 0;
        const d = valor - esperado;
        dif.textContent = (d < 0 ? '-$ ' : '$ ') + Math.abs(d).toFixed(2).replace('.', ',');
        dif.style.color = Math.abs(d) < 0.01 ? 'var(--success)' : 'var(--danger)';
    }

    input?.addEventListener('input', actualizar);
    actualizar();

    document.getElementById('formCierre')?.addEventListener('submit', function (e) {
        e.preventDefault();
        const form = this;
        const diferencia = (parseFloat(input.value) || 0) - esperado;

        Swal.fire({
            title: '¿Cerrar la jornada?',
            text: Math.abs(diferencia) < 0.01
                ? 'La caja cuadra con lo esperado.'
                : 'Hay una diferencia de $ ' + diferencia.toFixed(2) + '. Se guardará en el resumen.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, cerrar',
            cancelButtonText: 'Cancelar',
        }).then(function (r) {
            if (r.isConfirmed) form.submit();
        });
    });
});
</script>
@endif
@endpush
