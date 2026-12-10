@extends('layouts.app')
@section('title', request()->query('estado') === 'cerrada' ? 'Historial de comandas' : 'Pedidos')
@section('content')
<div class="page-head">
    <div>
        <p class="page-eyebrow">Operación</p>
        <h1 class="page-title">{{ request()->query('estado') === 'cerrada' ? 'Historial' : 'Pedidos' }}</h1>
        <p class="page-sub">Comandas registradas en el sistema</p>
    </div>
    <div class="head-actions">
        <a href="{{ route('cocina.index') }}" class="btn-ghost-brand"><i class="bi bi-chef-hat"></i> Cocina</a>
        <a href="{{ route('comandas.index') }}" class="btn-primary-brand"><i class="bi bi-plus-lg"></i> Nueva comanda</a>
    </div>
</div>

@include('comandas._tabs', ['tab' => request()->query('estado') === 'cerrada' ? 'historial' : 'pedidos'])

<div class="filter-card" style="margin-top:16px;">
    <div class="search-box">
        <input type="text" id="buscar" placeholder="Buscar por cliente…" class="input-brand" aria-label="Buscar comanda" />
    </div>
    <div class="filter-selects">
        <select class="select-brand" id="filtroEstado" aria-label="Filtrar por estado">
            <option value="">Todos los estados</option>
            <option value="montar" @selected(request()->query('estado') === 'montar')>Montar</option>
            <option value="entrega" @selected(request()->query('estado') === 'entrega')>Entrega</option>
            <option value="cobrar" @selected(request()->query('estado') === 'cobrar')>Cobrar</option>
            <option value="cerrada" @selected(request()->query('estado') === 'cerrada')>Cerrada</option>
        </select>
        <input type="date" class="input-brand" id="fDesde" aria-label="Desde" value="{{ request()->query('desde') }}">
        <input type="date" class="input-brand" id="fHasta" aria-label="Hasta" value="{{ request()->query('hasta') }}">
    </div>
</div>

<div class="table-panel">
    <table class="table display" id="tablaComandas" style="width:100%">
        <thead>
            <tr>
                <th>Número</th>
                <th>Cliente</th>
                <th>Estado</th>
                <th class="col-num">Total USD</th>
                <th class="col-num">Total Bs</th>
                <th>Fecha</th>
                <th style="text-align:right">Acciones</th>
            </tr>
        </thead>
    </table>
</div>

<div class="modal fade" id="modalEntrega" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content modal-surface">
            <div class="modal-header modal-header-brand">
                <h5 class="modal-title" id="entregaTitle">Entrega</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="entregaBody"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalCobro" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content modal-surface">
            <div class="modal-header modal-header-brand">
                <h5 class="modal-title" id="cobroTitle">Cobrar comanda</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="calc-box" style="margin-bottom:16px;">
                    <div class="calc-row"><span class="k">Total:</span><span id="cobroTotal" class="v-usd">$ 0,00</span></div>
                    <div class="calc-row"><span class="k">Pagado:</span><span id="cobroPagado" class="v-usd">$ 0,00</span></div>
                    <div class="calc-row precio"><span class="k">Saldo:</span><span id="cobroSaldo" class="v-usd">$ 0,00</span></div>
                    <div class="calc-bs accent" id="cobroSaldoBs">Bs 0,00</div>
                </div>
                <div class="field">
                    <label class="label">Método de pago</label>
                    <select class="select-brand" id="cobroMetodo">
                        <option value="efectivo">Efectivo</option>
                        <option value="punto">Punto de venta</option>
                        <option value="transferencia">Transferencia</option>
                        <option value="tarjeta">Tarjeta</option>
                        <option value="credito">Crédito (fiado)</option>
                    </select>
                </div>
                <div class="field" id="cobroTarjetaWrap" style="display:none;">
                    <label class="label">Código de tarjeta de regalo</label>
                    <input type="text" class="input-brand" id="cobroTarjetaCodigo" placeholder="TRG-…" autocomplete="off">
                    <p class="help-text" id="cobroTarjetaInfo"></p>
                </div>
                <div class="field">
                    <label class="label">Monto recibido (USD)</label>
                    <div class="input-money">
                        <span class="pre">$</span>
                        <input type="number" class="input-brand padx" id="cobroMonto" step="0.01" min="0.01">
                    </div>
                </div>
                <p class="help-text" id="cobroCambio" style="display:none;"></p>
                <p class="help-text" id="cobroCreditoAviso" style="display:none;">
                    Se registrará la deuda del cliente por el monto indicado.
                </p>
            </div>
            <div class="modal-footer modal-footer-brand">
                <button type="button" class="btn-cancel" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn-primary-brand" id="cobroConfirmar">Cobrar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalVerComanda" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content modal-surface">
            <div class="modal-header modal-header-brand">
                <h5 class="modal-title" id="verComandaTitle">Comanda #000</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="verComandaBody"></div>
            <div class="modal-footer modal-footer-brand">
                <button type="button" class="btn-cancel" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script>
const ENTREGA_ESTADO_URL = (id) => '{{ url('/comandas') }}/' + id + '/estado';
const ENTREGA_LINEA_URL = (comandaId, lineaId) => '{{ url('/comandas') }}/' + comandaId + '/lineas/' + lineaId + '/entregar';
const ENTREGA_SHOW_URL = (id) => '{{ url('/comandas') }}/' + id + '/show';

const ENTREGA_ETIQUETAS = { comer_aqui: 'Comer aquí', llevar: 'Llevar', delivery: 'Delivery' };
const ENTREGA_SIGUIENTE = { montar: 'entrega', entrega: 'cobrar' };
const ENTREGA_BOTON = { montar: 'Pasar a entrega', entrega: 'Listo para cobrar' };

function pintarEntrega(comanda) {
    const numero = String(comanda.numero_correlativo_diario).padStart(3, '0');
    const cliente = (comanda.cliente && comanda.cliente.nombre) ? comanda.cliente.nombre : (comanda.nombre_cliente_temporal || 'Sin cliente');

    document.getElementById('entregaTitle').textContent = 'Comanda #' + numero + ' · ' + cliente;

    const lineas = (comanda.comanda_detalles || []).map((linea) => {
        const entregado = linea.entregado;
        const boton = entregado
            ? '<span class="badge text-bg-success">Entregado</span>'
            : '<button type="button" class="btn-ghost-brand" data-entregar-linea="' + linea.id + '" data-comanda="' + comanda.id + '">Entregar</button>';

        return '<tr>' +
            '<td>' + linea.cantidad + '× ' + (linea.producto ? linea.producto.nombre : '—') + '</td>' +
            '<td>' + (ENTREGA_ETIQUETAS[linea.tipo_entrega] || linea.tipo_entrega) + '</td>' +
            '<td>' + (linea.nota_producto || '—') + '</td>' +
            '<td class="text-end">' + boton + '</td>' +
            '</tr>';
    }).join('');

    const siguiente = ENTREGA_SIGUIENTE[comanda.estado_comanda];

    document.getElementById('entregaBody').innerHTML =
        '<table class="table"><thead><tr><th>Producto</th><th>Entrega</th><th>Nota</th><th></th></tr></thead>' +
        '<tbody>' + lineas + '</tbody></table>' +
        (siguiente
            ? '<div class="d-flex justify-content-end gap-2"><button type="button" class="btn-primary-brand" data-mover-estado="' + siguiente + '" data-comanda="' + comanda.id + '">' + ENTREGA_BOTON[comanda.estado_comanda] + '</button></div>'
            : '');
}

function cargarEntrega(id) {
    fetch(ENTREGA_SHOW_URL(id), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (res) { return res.json(); })
        .then(function (comanda) {
            pintarEntrega(comanda);
            openModal('modalEntrega');
        })
        .catch(function () { showToast('No se pudo cargar la comanda', 'error'); });
}

function postEntrega(url) {
    var token = document.querySelector('meta[name="csrf-token"]');
    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    }).then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); });
}

document.addEventListener('click', async function (evento) {
    const verEntrega = evento.target.closest('[data-act="entregar-comanda"]');
    if (verEntrega) {
        cargarEntrega(verEntrega.dataset.id);
        return;
    }

    const entregarLinea = evento.target.closest('[data-entregar-linea]');
    if (entregarLinea) {
        entregarLinea.disabled = true;
        const r = await postEntrega(ENTREGA_LINEA_URL(entregarLinea.dataset.comanda, entregarLinea.dataset.entregarLinea));
        if (!r.ok || !r.body.success) {
            showToast((r.body && r.body.message) || 'No se pudo entregar', 'error');
        }
        cargarEntrega(entregarLinea.dataset.comanda);
        return;
    }

    const moverEstado = evento.target.closest('[data-mover-estado]');
    if (moverEstado) {
        moverEstado.disabled = true;
        const token = document.querySelector('meta[name="csrf-token"]');
        const res = await fetch(ENTREGA_ESTADO_URL(moverEstado.dataset.comanda), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ estado: moverEstado.dataset.moverEstado }),
        });
        const body = await res.json();
        if (!res.ok || !body.success) {
            showToast((body && body.message) || 'No se pudo mover la comanda', 'error');
        } else {
            showToast(body.message, 'success');
            closeModal('modalEntrega');
            $('#tablaComandas').DataTable().ajax.reload(null, false);
        }
        return;
    }
});

const COBRO_URL = (id) => '{{ url('/comandas') }}/' + id + '/cobrar';
let cobroComanda = null;

function urlComandas() {
    const params = new URLSearchParams();
    const estado = document.getElementById('filtroEstado').value;
    const desde = document.getElementById('fDesde').value;
    const hasta = document.getElementById('fHasta').value;

    if (estado) params.set('estado', estado);
    if (desde) params.set('desde', desde);
    if (hasta) params.set('hasta', hasta);

    const qs = params.toString();

    return '{{ route("comandas.data") }}' + (qs ? '?' + qs : '');
}

function recargarTabla() {
    $('#tablaComandas').DataTable().ajax.url(urlComandas()).load();
}

function actualizarCambio() {
    if (!cobroComanda) return;

    const monto = parseFloat(document.getElementById('cobroMonto').value) || 0;
    const metodo = document.getElementById('cobroMetodo').value;
    const cambio = monto - cobroComanda.saldo;
    const aviso = document.getElementById('cobroCambio');
    const avisoCredito = document.getElementById('cobroCreditoAviso');

    if (metodo === 'efectivo' && cambio > 0.009) {
        aviso.style.display = 'block';
        aviso.textContent = 'Cambio: $ ' + cambio.toFixed(2) + ' / Bs ' + (cambio * cobroComanda.tasa).toLocaleString('es-VE', { minimumFractionDigits: 2 });
    } else {
        aviso.style.display = 'none';
    }

    avisoCredito.style.display = metodo === 'credito' ? 'block' : 'none';
}

function abrirCobro(id) {
    fetch(ENTREGA_SHOW_URL(id), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (res) { return res.json(); })
        .then(function (comanda) {
            const pagado = (comanda.pagos || []).reduce(function (total, pago) { return total + Number(pago.monto_usd); }, 0);
            const total = Number(comanda.total_usd);
            const saldo = Math.max(0, total - pagado);

            cobroComanda = { id: comanda.id, saldo: saldo, tasa: Number(comanda.tasa_bcv_aplicada) };

            document.getElementById('cobroTitle').textContent = 'Cobrar comanda #' + String(comanda.numero_correlativo_diario).padStart(3, '0');
            document.getElementById('cobroTotal').textContent = '$ ' + total.toFixed(2);
            document.getElementById('cobroPagado').textContent = '$ ' + pagado.toFixed(2);
            document.getElementById('cobroSaldo').textContent = '$ ' + saldo.toFixed(2);
            document.getElementById('cobroSaldoBs').textContent = 'Bs ' + (saldo * cobroComanda.tasa).toLocaleString('es-VE', { minimumFractionDigits: 2 });
            document.getElementById('cobroMonto').value = saldo > 0 ? saldo.toFixed(2) : '';
            document.getElementById('cobroMetodo').value = 'efectivo';

            actualizarCambio();
            openModal('modalCobro');
        })
        .catch(function () { showToast('No se pudo cargar la comanda', 'error'); });
}

document.getElementById('cobroMonto')?.addEventListener('input', actualizarCambio);
document.getElementById('cobroMetodo')?.addEventListener('change', function () {
    actualizarCambio();
    document.getElementById('cobroTarjetaWrap').style.display = this.value === 'tarjeta' ? '' : 'none';
    if (this.value !== 'tarjeta') {
        cobroTarjetaId = null;
        document.getElementById('cobroTarjetaCodigo').value = '';
        document.getElementById('cobroTarjetaInfo').textContent = '';
    }
});

let cobroTarjetaId = null;

document.getElementById('cobroTarjetaCodigo')?.addEventListener('change', async function () {
    const codigo = this.value.trim();
    const info = document.getElementById('cobroTarjetaInfo');
    cobroTarjetaId = null;
    info.textContent = '';

    if (!codigo) return;

    const res = await fetch('{{ route("tarjetas.consultar") }}?codigo=' + encodeURIComponent(codigo), {
        headers: { 'Accept': 'application/json' },
    });
    const body = await res.json();

    if (!res.ok || !body.success) {
        info.textContent = body.message || 'Tarjeta no encontrada.';
        return;
    }

    if (body.data.estado !== 'activa') {
        info.textContent = 'La tarjeta está ' + body.data.estado + '.';
        return;
    }

    cobroTarjetaId = body.data.id;
    const saldoTarjeta = Number(body.data.saldo_usd);
    info.textContent = 'Saldo disponible: $ ' + saldoTarjeta.toFixed(2);

    const saldoComanda = cobroComanda ? Number(cobroComanda.saldo) : 0;
    document.getElementById('cobroMonto').value = Math.min(saldoTarjeta, saldoComanda).toFixed(2);
    actualizarCambio();
});

document.getElementById('cobroConfirmar')?.addEventListener('click', async function () {
    if (!cobroComanda) return;

    const monto = parseFloat(document.getElementById('cobroMonto').value) || 0;
    const metodo = document.getElementById('cobroMetodo').value;

    if (monto <= 0) {
        showToast('Indica un monto mayor que cero', 'error');
        return;
    }

    this.disabled = true;

    const token = document.querySelector('meta[name="csrf-token"]');
    const res = await fetch(COBRO_URL(cobroComanda.id), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
            pagos: [{
                metodo_pago: metodo,
                monto_usd: monto,
                tarjeta_regalo_id: metodo === 'tarjeta' ? cobroTarjetaId : null,
            }],
        }),
    });

    const body = await res.json();
    this.disabled = false;

    if (!res.ok || !body.success) {
        const texto = body.errors ? Object.values(body.errors).flat().join(' ') : (body.message || 'No se pudo cobrar.');
        showToast(texto, 'error');
        return;
    }

    closeModal('modalCobro');
    showToast(body.message, 'success');
    recargarTabla();
});

document.addEventListener('click', function (evento) {
    const boton = evento.target.closest('[data-act="cobrar-comanda"]');
    if (boton) {
        abrirCobro(boton.dataset.id);
    }
});

document.addEventListener('DOMContentLoaded', function() {
    initDataTable('tablaComandas', '{{ route("comandas.data") }}' + (function () {
        const params = new URLSearchParams();
        const estado = document.getElementById('filtroEstado').value;
        const desde = document.getElementById('fDesde').value;
        const hasta = document.getElementById('fHasta').value;

        if (estado) params.set('estado', estado);
        if (desde) params.set('desde', desde);
        if (hasta) params.set('hasta', hasta);

        const qs = params.toString();

        return qs ? '?' + qs : '';
    })(), [
        {data:'numero_correlativo_diario',name:'numero_correlativo_diario'},
        {data:'cliente',name:'cliente_id'},{data:'estado_comanda',name:'estado_comanda'},
        {data:'total_usd',name:'total_usd'},{data:'total_ve',name:'total_ve'},
        {data:'fecha_creacion',name:'fecha_creacion',render:function(d){return formatDate(d);}},{data:'acciones',name:'acciones',orderable:false,searchable:false}
    ]);

    ['#filtroEstado', '#fDesde', '#fHasta'].forEach(function (selector) {
        document.querySelector(selector).addEventListener('change', recargarTabla);
    });

    const urlParams = new URLSearchParams(window.location.search);
    const comandaId = urlParams.get('comanda');
    if (comandaId) {
        fetch('/comandas/' + comandaId + '/show', { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (c) { window.renderComanda(c); window.openModal('modalVerComanda'); })
            .catch(function () {});
    }
});
</script>
@endpush
