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

document.addEventListener('DOMContentLoaded', function() {
    initDataTable('tablaComandas', '{{ route("comandas.data") }}', [
        {data:'numero_correlativo_diario',name:'numero_correlativo_diario'},
        {data:'cliente',name:'cliente_id'},{data:'estado_comanda',name:'estado_comanda'},
        {data:'total_usd',name:'total_usd'},{data:'total_ve',name:'total_ve'},
        {data:'fecha_creacion',name:'fecha_creacion',render:function(d){return formatDate(d);}},{data:'acciones',name:'acciones',orderable:false,searchable:false}
    ], {
        '#filtroEstado': 2
    });
});
</script>
@endpush
