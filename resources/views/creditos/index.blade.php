@extends('layouts.app')
@section('title', 'Créditos')
@section('content')
<div class="page-head">
    <div>
        <div class="page-eyebrow">Financiero</div>
        <h1 class="page-title">Créditos</h1>
        <p class="page-sub">Seguimiento de fiados y abonos de clientes</p>
    </div>
</div>

<div class="filter-card">
    <div class="filter-selects">
        <div class="search-box">
            <input type="text" id="buscar" placeholder="Buscar por cliente…" class="input-brand" aria-label="Buscar crédito" />
        </div>
        <select id="filtroEstado" class="select-brand" aria-label="Filtrar por estado">
            <option value="">Todos los estados</option>
            <option value="pendiente">Pendientes</option>
            <option value="parcial">Parciales</option>
            <option value="pagado">Pagados</option>
        </select>
    </div>
    <span class="filter-count" id="creditosResumen"></span>
</div>

<div class="table-panel">
    <table class="table display" id="tablaCreditos" style="width:100%">
        <thead>
            <tr>
                <th>Cliente</th>
                <th>Comanda</th>
                <th class="col-num">Monto total</th>
                <th class="col-num">Saldo pendiente</th>
                <th>Estado</th>
                <th class="col-num">Días</th>
                <th>Fecha emisión</th>
                <th style="text-align:right">Acciones</th>
            </tr>
        </thead>
    </table>
</div>

<!-- Modal: ver crédito -->
<div class="modal fade" id="modalVerCredito" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content modal-surface">
            <div class="modal-header modal-header-brand">
                <h5 class="modal-title" id="verCreditoTitle">Crédito</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="calc-box mb-3">
                    <div class="calc-row"><span class="k">Monto total:</span><span id="verMonto" class="v-usd">$ 0,00</span></div>
                    <div class="calc-row"><span class="k">Saldo pendiente:</span><span id="verSaldo" class="v-usd">$ 0,00</span></div>
                    <div class="calc-row"><span class="k">Estado:</span><span id="verEstado">—</span></div>
                </div>
                <h6 class="panel-title mb-2">Abonos</h6>
                <table class="table table-sm">
                    <thead><tr><th>Fecha</th><th>Método</th><th class="col-num">Monto</th><th class="col-num">Bs</th></tr></thead>
                    <tbody id="verAbonosBody"></tbody>
                </table>
            </div>
            <div class="modal-footer modal-footer-brand">
                <button type="button" class="btn-cancel" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: abonar -->
<div class="modal fade" id="modalAbono" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content modal-surface">
            <form id="formAbono">
                @csrf
                <input type="hidden" id="abonoCreditoId">
                <div class="modal-header modal-header-brand">
                    <h5 class="modal-title">Registrar abono</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="calc-box mb-3">
                        <div class="calc-row"><span class="k">Saldo pendiente:</span><span id="abonoSaldo" class="v-usd">$ 0,00</span></div>
                    </div>
                    <div class="field">
                        <label class="label">Monto (USD) <span class="req">*</span></label>
                        <div class="input-money">
                            <span class="pre">$</span>
                            <input type="number" name="monto_usd" id="abonoMonto" class="input-brand padx" step="0.01" min="0.01" required>
                        </div>
                    </div>
                    <div class="field">
                        <label class="label">Método de pago <span class="req">*</span></label>
                        <select name="metodo_pago" class="select-brand" required>
                            <option value="efectivo">Efectivo</option>
                            <option value="punto">Punto de venta</option>
                            <option value="transferencia">Transferencia</option>
                            <option value="tarjeta">Tarjeta</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer modal-footer-brand">
                    <button type="button" class="btn-cancel" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-primary-brand">Abonar</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const fmt = (v) => '$ ' + Number(v || 0).toFixed(2).replace('.', ',');
    const tabla = initDataTable('tablaCreditos', '{{ route("creditos.data") }}', [
        {data: 'cliente_nombre', name: 'cliente_id'},
        {data: 'comanda_numero', name: 'comanda_id', orderable: false},
        {data: 'monto_total_usd', name: 'monto_total_usd', className: 'col-num'},
        {data: 'saldo_pendiente_usd', name: 'saldo_pendiente_usd', className: 'col-num'},
        {data: 'estado', name: 'estado'},
        {data: 'dias', name: 'dias', orderable: false, className: 'col-num'},
        {data: 'fecha_emision', name: 'fecha_emision', render: d => d ? d.substring(0, 10) : ''},
        {data: 'acciones', name: 'acciones', orderable: false, searchable: false}
    ]);

    tabla?.on('xhr', function (e, settings, json) {
        if (!json || !json.resumen) return;
        document.getElementById('creditosResumen').textContent =
            json.resumen.pendientes + ' por cobrar · ' + fmt(json.resumen.saldo_total);
    });

    document.getElementById('filtroEstado')?.addEventListener('change', function () {
        tabla?.column(4).search(this.value).draw();
    });

    document.getElementById('tablaCreditos')?.addEventListener('click', async function (e) {
        const btn = e.target.closest('[data-act]');
        if (!btn) return;

        const id = btn.dataset.id;
        const res = await fetch('/creditos/' + id, {headers: {'Accept': 'application/json'}});
        const body = await res.json();
        if (!body.success) return;

        const c = body.data;

        if (btn.dataset.act === 'ver') {
            document.getElementById('verCreditoTitle').textContent = 'Crédito · ' + c.cliente.nombre;
            document.getElementById('verMonto').textContent = fmt(c.monto_total_usd);
            document.getElementById('verSaldo').textContent = fmt(c.saldo_pendiente_usd);
            document.getElementById('verEstado').textContent = c.estado;
            document.getElementById('verAbonosBody').innerHTML = (c.abonos || []).map(a =>
                `<tr><td>${(a.fecha_abono || '').substring(0, 10)}</td><td>${a.metodo_pago}</td><td>${fmt(a.monto_usd)}</td><td>${fmt(a.monto_ve)}</td></tr>`
            ).join('') || '<tr><td colspan="4" class="text-muted">Sin abonos.</td></tr>';
            new bootstrap.Modal(document.getElementById('modalVerCredito')).show();
        }

        if (btn.dataset.act === 'abonar') {
            document.getElementById('abonoCreditoId').value = c.id;
            document.getElementById('abonoSaldo').textContent = fmt(c.saldo_pendiente_usd);
            document.getElementById('abonoMonto').value = Number(c.saldo_pendiente_usd).toFixed(2);
            document.getElementById('abonoMonto').max = c.saldo_pendiente_usd;
            new bootstrap.Modal(document.getElementById('modalAbono')).show();
        }
    });

    document.getElementById('formAbono')?.addEventListener('submit', async function (e) {
        e.preventDefault();

        const id = document.getElementById('abonoCreditoId').value;
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        const res = await fetch('/creditos/' + id + '/abonos', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token || '',
                'Accept': 'application/json',
            },
            body: JSON.stringify({
                monto_usd: parseFloat(document.getElementById('abonoMonto').value),
                metodo_pago: this.querySelector('[name="metodo_pago"]').value,
            }),
        });

        const body = await res.json();

        if (!res.ok || !body.success) {
            const texto = body.errors ? Object.values(body.errors).flat().join(' ') : (body.message || 'No se pudo abonar.');
            Swal.fire({icon: 'error', title: 'Error', text: texto});
            return;
        }

        bootstrap.Modal.getInstance(document.getElementById('modalAbono')).hide();
        Swal.fire({icon: 'success', title: 'Abono registrado', text: body.message});
        tabla?.ajax.reload();
    });
});
</script>
@endpush
