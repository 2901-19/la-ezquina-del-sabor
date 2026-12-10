@extends('layouts.app')
@section('title', 'Tarjetas de regalo')
@section('content')
<div class="page-head">
    <div>
        <p class="page-eyebrow">Fidelización</p>
        <h1 class="page-title">Tarjetas de regalo</h1>
        <p class="page-sub">Emite tarjetas canjeando puntos y consulta saldos</p>
    </div>
    <div class="head-actions">
        <a href="{{ route('clientes.index') }}" class="btn-cancel"><i class="bi bi-arrow-left"></i> Clientes</a>
        @if (auth()->user()->tienePermiso('emitir_tarjetas'))
            <button class="btn-primary-brand" data-bs-toggle="modal" data-bs-target="#modalTarjeta">
                <i class="bi bi-credit-card-2-front"></i> Emitir tarjeta
            </button>
        @endif
    </div>
</div>

<div class="filter-card">
    <div class="search-box">
        <input type="text" id="codigoConsulta" class="input-brand" placeholder="Consultar código (TRG-…)" aria-label="Código de tarjeta">
    </div>
    <span class="filter-count" id="consultaResultado"></span>
</div>

<div class="table-panel">
    <table class="table display" id="tablaTarjetas" style="width:100%">
        <thead>
            <tr>
                <th>Código</th>
                <th>Cliente</th>
                <th class="col-num">Valor</th>
                <th class="col-num">Saldo</th>
                <th>Estado</th>
                <th>Emisión</th>
            </tr>
        </thead>
    </table>
</div>

<div class="modal fade" id="modalTarjeta" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content modal-surface">
            <form id="formTarjeta">
                @csrf
                <div class="modal-header modal-header-brand">
                    <h5 class="modal-title">Emitir tarjeta de regalo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="field">
                        <label class="label">Cliente <span class="req">*</span></label>
                        <select name="cliente_id" id="tarjetaCliente" class="select-brand" required>
                            <option value="">Selecciona un cliente</option>
                            @foreach (\App\Models\Cliente::orderBy('nombre')->get() as $c)
                                <option value="{{ $c->id }}" data-puntos="{{ (int) $c->puntos_acumulados }}">
                                    {{ $c->nombre }} ({{ (int) $c->puntos_acumulados }} pts)
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="label">Puntos a canjear <span class="req">*</span></label>
                        <input type="number" name="puntos" id="tarjetaPuntos" class="input-brand" min="1" step="1" required>
                        <div class="kpi-meta" id="tarjetaValor">Valor: $ 0,00</div>
                    </div>
                    <div class="field">
                        <label class="label">Fecha de expiración</label>
                        <input type="date" name="fecha_expiracion" class="input-brand">
                    </div>
                </div>
                <div class="modal-footer modal-footer-brand">
                    <button type="button" class="btn-cancel" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-primary-brand">Emitir</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const valorPunto = {{ (float) \App\Models\Configuracion::obtener('puntos_valor_usd', 0.10) }};
    const tabla = initDataTable('tablaTarjetas', '{{ route("tarjetas.data") }}', [
        {data: 'codigo', name: 'codigo'},
        {data: 'cliente_nombre', name: 'cliente_nombre', orderable: false},
        {data: 'valor_usd', name: 'valor_usd', className: 'col-num'},
        {data: 'saldo_usd', name: 'saldo_usd', className: 'col-num'},
        {data: 'estado', name: 'estado'},
        {data: 'fecha_emision', name: 'fecha_emision'}
    ]);

    const puntosInput = document.getElementById('tarjetaPuntos');
    puntosInput?.addEventListener('input', function () {
        document.getElementById('tarjetaValor').textContent =
            'Valor: $ ' + (Number(puntosInput.value || 0) * valorPunto).toFixed(2);
    });

    document.getElementById('formTarjeta')?.addEventListener('submit', function (e) {
        e.preventDefault();
        const form = e.target;
        fetch('{{ route("tarjetas.store") }}', {
            method: 'POST',
            headers: {'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json'},
            body: new FormData(form),
        })
            .then(r => r.json())
            .then(res => {
                if (!res.success) {
                    Swal.fire({icon: 'error', title: 'No se pudo emitir', text: res.message || 'Revisa los datos.'});
                    return;
                }
                Swal.fire({icon: 'success', title: 'Tarjeta emitida', text: res.message});
                bootstrap.Modal.getInstance(document.getElementById('modalTarjeta')).hide();
                form.reset();
                tabla?.ajax.reload();
            })
            .catch(() => Swal.fire({icon: 'error', title: 'Error', text: 'No se pudo emitir la tarjeta.'}));
    });

    document.getElementById('codigoConsulta')?.addEventListener('change', function () {
        const codigo = this.value.trim();
        const out = document.getElementById('consultaResultado');
        if (!codigo) { out.textContent = ''; return; }

        fetch('{{ route("tarjetas.consultar") }}?codigo=' + encodeURIComponent(codigo), {headers: {'Accept': 'application/json'}})
            .then(r => r.json())
            .then(res => {
                out.textContent = res.success
                    ? `Saldo: $ ${Number(res.data.saldo_usd).toFixed(2)} · ${res.data.estado} · ${res.data.cliente || ''}`
                    : res.message;
            })
            .catch(() => { out.textContent = 'Error al consultar.'; });
    });
});
</script>
@endpush
