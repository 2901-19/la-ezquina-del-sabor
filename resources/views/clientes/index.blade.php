@extends('layouts.app')
@section('title', 'Clientes')
@section('content')
<div class="page-head">
    <div>
        <p class="page-eyebrow">Gestión</p>
        <h1 class="page-title">Clientes</h1>
        <p class="page-sub">Gestiona los clientes del sistema</p>
    </div>
    <div class="head-actions">
        <button class="btn-primary-brand" data-bs-toggle="modal" data-bs-target="#modalCliente"><i class="bi bi-person-plus"></i> Nuevo cliente</button>
    </div>
</div>

<div class="filter-card">
    <div class="search-box">
        <input type="text" id="buscar" placeholder="Buscar por nombre o teléfono…" class="input-brand" aria-label="Buscar cliente" />
    </div>
</div>

<div class="table-panel">
    <table class="table display" id="tablaClientes" style="width:100%">
        <thead>
            <tr>
                <th>Cliente</th>
                <th>Teléfono</th>
                <th class="col-num">Puntos</th>
                <th class="col-num">Compras</th>
                <th class="col-num">Saldo crédito</th>
                <th style="text-align:right">Acciones</th>
            </tr>
        </thead>
    </table>
</div>

<!-- Modal Cliente -->
<div class="modal fade" id="modalCliente" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content modal-surface">
            <form id="formCliente" class="ajax-form" method="POST" action="{{ route('clientes.store') }}">
                @csrf
                <input type="hidden" name="_method" value="POST">
                <div class="modal-header modal-header-brand">
                    <h5 class="modal-title" id="modalClienteTitle">Nuevo cliente</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="field">
                        <label class="label">Nombre <span class="req">*</span></label>
                        <input type="text" name="nombre" class="input-brand" required pattern="[A-Za-záéíóúñÁÉÍÓÚÑ\s\-\.]+" minlength="2" maxlength="255">
                    </div>
                    <div class="field">
                        <label class="label">Teléfono <span class="req">*</span></label>
                        <input type="text" name="telefono" class="input-brand" required pattern="[0-9+\-\s]+" maxlength="20">
                    </div>
                    <div class="field">
                        <label class="label">Dirección de delivery</label>
                        <textarea name="direccion_delivery" class="textarea-brand" rows="2" maxlength="500" placeholder="Dirección completa…"></textarea>
                    </div>
                </div>
                <div class="modal-footer modal-footer-brand">
                    <button type="button" class="btn-cancel" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-primary-brand">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- Modal Ficha de cliente -->
<div class="modal fade" id="modalFicha" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content modal-surface">
            <div class="modal-header modal-header-brand">
                <h5 class="modal-title" id="fichaNombre">Ficha del cliente</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-4">
                        <div class="calc-box">
                            <div class="kpi-label">Puntos</div>
                            <div class="kpi-value" id="fichaPuntos">0</div>
                            <div class="kpi-meta" id="fichaPuntosValor">$ 0,00</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="calc-box">
                            <div class="kpi-label">Saldo crédito</div>
                            <div class="kpi-value" id="fichaCredito">$ 0,00</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="calc-box">
                            <div class="kpi-label">Teléfono</div>
                            <div class="kpi-meta" id="fichaTelefono">—</div>
                        </div>
                    </div>
                </div>

                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#fichaCompras" type="button">Compras</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#fichaPuntosTab" type="button">Puntos</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#fichaCreditos" type="button">Créditos</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#fichaTarjetas" type="button">Tarjetas</button></li>
                </ul>

                <div class="tab-content">
                    <div class="tab-pane fade show active" id="fichaCompras">
                        <table class="table table-sm"><thead><tr><th>#</th><th>Fecha</th><th>Total</th><th>Estado</th></tr></thead><tbody id="fichaComprasBody"></tbody></table>
                    </div>
                    <div class="tab-pane fade" id="fichaPuntosTab">
                        <table class="table table-sm"><thead><tr><th>Fecha</th><th>Motivo</th><th class="col-num">Puntos</th></tr></thead><tbody id="fichaPuntosBody"></tbody></table>
                    </div>
                    <div class="tab-pane fade" id="fichaCreditos">
                        <table class="table table-sm"><thead><tr><th>Fecha</th><th class="col-num">Monto</th><th class="col-num">Saldo</th><th>Estado</th></tr></thead><tbody id="fichaCreditosBody"></tbody></table>
                    </div>
                    <div class="tab-pane fade" id="fichaTarjetas">
                        <table class="table table-sm"><thead><tr><th>Código</th><th class="col-num">Saldo</th><th>Estado</th></tr></thead><tbody id="fichaTarjetasBody"></tbody></table>
                    </div>
                </div>
            </div>
            <div class="modal-footer modal-footer-brand">
                <button type="button" class="btn-cancel" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    initDataTable('tablaClientes', '{{ route("clientes.data") }}', [
        {data:'nombre',name:'nombre'},{data:'telefono',name:'telefono'},
        {data:'puntos_acumulados',name:'puntos_acumulados'},{data:'compras',name:'compras'},
        {data:'saldo',name:'saldo'},{data:'acciones',name:'acciones',orderable:false,searchable:false}
    ]);

    const fmt = (v) => '$ ' + Number(v || 0).toFixed(2).replace('.', ',');

    document.getElementById('tablaClientes').addEventListener('click', function (e) {
        const btn = e.target.closest('[data-act="ficha"]');
        if (!btn) return;

        fetch('/clientes/' + btn.dataset.id + '/ficha', {headers: {'Accept': 'application/json'}})
            .then(r => r.json())
            .then(({data}) => {
                document.getElementById('fichaNombre').textContent = data.cliente.nombre;
                document.getElementById('fichaTelefono').textContent = data.cliente.telefono || '—';
                document.getElementById('fichaPuntos').textContent = data.puntos;
                document.getElementById('fichaPuntosValor').textContent = fmt(data.valor_puntos_usd);
                document.getElementById('fichaCredito').textContent = fmt(data.saldo_credito);

                document.getElementById('fichaComprasBody').innerHTML = (data.comandas || []).map(c =>
                    `<tr><td>${c.numero_correlativo_diario}</td><td>${(c.fecha_creacion || '').substring(0, 10)}</td><td>${fmt(c.total_usd)}</td><td>${c.estado_comanda}</td></tr>`
                ).join('') || '<tr><td colspan="4" class="text-muted">Sin compras.</td></tr>';

                document.getElementById('fichaPuntosBody').innerHTML = (data.historial || []).map(h =>
                    `<tr><td>${(h.fecha || '').substring(0, 10)}</td><td>${h.motivo || h.tipo_operacion}</td><td class="col-num">${h.puntos_variacion > 0 ? '+' : ''}${h.puntos_variacion}</td></tr>`
                ).join('') || '<tr><td colspan="3" class="text-muted">Sin movimientos.</td></tr>';

                document.getElementById('fichaCreditosBody').innerHTML = (data.creditos || []).map(c =>
                    `<tr><td>${(c.fecha_credito || '').substring(0, 10)}</td><td>${fmt(c.monto_total_usd)}</td><td>${fmt(c.saldo_pendiente_usd)}</td><td>${c.estado}</td></tr>`
                ).join('') || '<tr><td colspan="4" class="text-muted">Sin créditos.</td></tr>';

                document.getElementById('fichaTarjetasBody').innerHTML = (data.tarjetas || []).map(t =>
                    `<tr><td>${t.codigo}</td><td>${fmt(t.saldo_usd)}</td><td>${t.estado}</td></tr>`
                ).join('') || '<tr><td colspan="3" class="text-muted">Sin tarjetas.</td></tr>';

                new bootstrap.Modal(document.getElementById('modalFicha')).show();
            });
    });
});
</script>
@endpush
