@extends('layouts.app')
@section('title', request()->query('estado') === 'cerrada' ? 'Historial de comandas' : 'Pedidos')
@section('page_title', request()->query('estado') === 'cerrada' ? 'Historial' : 'Pedidos')
@section('page_tabs')
    @include('comandas._tabs', ['tab' => request()->query('estado') === 'cerrada' ? 'historial' : 'pedidos'])
@endsection

@section('page_actions')
<a href="{{ route('cocina.index') }}" class="btn-ghost-brand"><i class="bi bi-chef-hat"></i> Cocina</a>
<a href="{{ route('comandas.index') }}" class="btn-primary-brand"><i class="bi bi-plus-lg"></i> Nueva comanda</a>
@endsection
@section('content')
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
            <option value="anulada" @selected(request()->query('estado') === 'anulada')>Anulada</option>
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
                    <label class="label" for="cobroMetodo">Método de pago</label>
                    <select class="select-brand" id="cobroMetodo">
                        <option value="efectivo">Efectivo</option>
                        <option value="punto">Punto de venta</option>
                        <option value="transferencia">Transferencia</option>
                        <option value="tarjeta">Tarjeta</option>
                        <option value="credito">Crédito (fiado)</option>
                    </select>
                </div>
                <div class="field" id="cobroTarjetaWrap" style="display:none;">
                    <label class="label" for="cobroTarjetaCodigo">Código de tarjeta de regalo</label>
                    <input type="text" class="input-brand" id="cobroTarjetaCodigo" placeholder="TRG-…" autocomplete="off">
                    <p class="help-text" id="cobroTarjetaInfo"></p>
                </div>
                <div class="field">
                    <label class="label" for="cobroMonto">Monto recibido (USD)</label>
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

<div class="modal fade" id="modalEditarComanda" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content modal-surface">
            <div class="modal-header modal-header-brand">
                <h5 class="modal-title" id="editarComandaTitle">Editar comanda</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="field mb-3">
                    <label class="label" for="editarNotas">Notas generales</label>
                    <textarea id="editarNotas" class="textarea-brand" rows="2" maxlength="500"></textarea>
                </div>
                <div class="field mb-3">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="editarEsDelivery">
                        <label class="form-check-label" for="editarEsDelivery">Delivery</label>
                    </div>
                </div>
                <div class="field mb-3" id="editarTelefonoWrap" style="display:none;">
                    <label class="label" for="editarTelefonoDelivery">Teléfono delivery <span class="req">*</span></label>
                    <input type="tel" id="editarTelefonoDelivery" class="input-brand" maxlength="20">
                </div>
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th class="col-num" style="width:90px;">Cantidad</th>
                            <th>Nota</th>
                            <th style="width:70px;"></th>
                        </tr>
                    </thead>
                    <tbody id="editarLineasBody"></tbody>
                </table>
                <div class="filter-selects">
                    <select id="editarProductoNuevo" class="select-brand" aria-label="Agregar producto">
                        <option value="">Agregar producto…</option>
                        @foreach ($productos as $producto)
                            <option value="{{ $producto->id }}" data-precio="{{ $producto->precio_usd }}">
                                {{ $producto->nombre }} ($ {{ number_format((float) $producto->precio_usd, 2, ',', '.') }})
                            </option>
                        @endforeach
                    </select>
                    <button type="button" class="btn-ghost-brand" id="editarAgregar">Agregar</button>
                </div>
                <p class="help-text mt-2">Puedes agregar productos siempre. Solo puedes quitar o modificar líneas que no estén entregadas.</p>
            </div>
            <div class="modal-footer modal-footer-brand">
                <button type="button" class="btn-cancel" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn-primary-brand" id="editarGuardar">Guardar cambios</button>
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
const REIMPRIMIR_URL = (id) => '{{ url('/comandas') }}/' + id + '/reimprimir';

const ENTREGA_SIGUIENTE = { montar: 'entrega', entrega: 'cobrar' };
const ENTREGA_BOTON = { montar: 'Pasar a entrega', entrega: 'Listo para cobrar' };

function pintarEntrega(comanda) {
    const numero = String(comanda.numero_correlativo_diario).padStart(3, '0');
    const cliente = (comanda.cliente && comanda.cliente.nombre) ? comanda.cliente.nombre : (comanda.nombre_cliente_temporal || 'Sin cliente');
    const delivery = comanda.es_delivery ? ' · DELIVERY' : '';

    document.getElementById('entregaTitle').textContent = 'Comanda #' + numero + ' · ' + cliente + delivery;

    const lineas = (comanda.comanda_detalles || []).map((linea) => {
        const entregado = linea.entregado;
        const boton = entregado
            ? '<span class="badge text-bg-success">Entregado</span>'
            : '<button type="button" class="btn-ghost-brand" data-entregar-linea="' + linea.id + '" data-comanda="' + comanda.id + '">Entregar</button>';

        return '<tr>' +
            '<td>' + linea.cantidad + '× ' + (linea.producto ? linea.producto.nombre : '—') + '</td>' +
            '<td>' + (linea.nota_producto || '—') + '</td>' +
            '<td class="text-end">' + boton + '</td>' +
            '</tr>';
    }).join('');

    const siguiente = ENTREGA_SIGUIENTE[comanda.estado_comanda];

    document.getElementById('entregaBody').innerHTML =
        '<table class="table"><thead><tr><th>Producto</th><th>Nota</th><th></th></tr></thead>' +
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
    const reimprimir = evento.target.closest('[data-act="reimprimir-comanda"]');
    if (reimprimir) {
        reimprimir.disabled = true;
        const r = await postEntrega(REIMPRIMIR_URL(reimprimir.dataset.id));
        const impresion = r.body.data && r.body.data.impresion;

        if (!r.ok || !r.body.success) {
            showToast(r.body.message || 'No se pudo reimprimir', 'error');
        } else if (impresion && impresion.estado !== 'impresa') {
            showToast('Reimpresión ' + impresion.estado + (impresion.motivo ? ': ' + impresion.motivo : ''), 'warning');
        } else {
            showToast(r.body.message || 'Reimpresión enviada', 'success');
        }

        reimprimir.disabled = false;
        return;
    }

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
        } else {
            $('#tablaComandas').DataTable().ajax.reload(null, false);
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

            if (saldo <= 0) {
                showToast('La comanda no tiene saldo pendiente.', 'info');
                return;
            }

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

    // El negocio pide que siempre se pregunte: hay clientes que quieren su
    // ticket y hay mostradores llenos donde imprimirlo es un estorbo.
    const eleccion = await window.Swal.fire({
        icon: 'question',
        title: '¿Imprimir el ticket de venta?',
        text: 'Se cobra ' + monto.toFixed(2) + ' USD.',
        showDenyButton: true,
        showCancelButton: false,
        confirmButtonText: 'Imprimir',
        denyButtonText: 'No imprimir',
        reverseButtons: true,
        allowOutsideClick: false,
    });

    if (eleccion.isDismissed) return;

    const imprimir = eleccion.isConfirmed;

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
            imprimir: imprimir,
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

    const impresion = body.data && body.data.impresion;

    if (imprimir && impresion && impresion.estado !== 'impresa') {
        window.Swal.fire({
            icon: 'warning',
            title: 'Venta cobrada, ticket sin imprimir',
            text: impresion.motivo || 'Quedó en la cola de Sistema → Impresora.',
        });
    } else {
        showToast(body.message, 'success');
    }

    recargarTabla();
});

document.addEventListener('click', function (evento) {
    const boton = evento.target.closest('[data-act="cobrar-comanda"]');
    if (boton) {
        abrirCobro(boton.dataset.id);
    }
});

let comandaEnEdicion = null;

document.addEventListener('click', function (evento) {
    const editar = evento.target.closest('[data-act="editar-comanda"]');
    if (editar) {
        abrirEdicion(editar.dataset.id);
        return;
    }

    const anular = evento.target.closest('[data-act="anular-comanda"]');
    if (anular) {
        anularComanda(anular.dataset.id);
    }
});

async function abrirEdicion(id) {
    const res = await fetch(ENTREGA_SHOW_URL(id), { headers: { 'Accept': 'application/json' } });
    const comanda = await res.json();
    comandaEnEdicion = comanda;

    document.getElementById('editarComandaTitle').textContent = 'Editar comanda #' + String(comanda.numero_correlativo_diario).padStart(3, '0');
    document.getElementById('editarNotas').value = comanda.notas_generales || '';
    document.getElementById('editarEsDelivery').checked = !!comanda.es_delivery;
    document.getElementById('editarTelefonoDelivery').value = comanda.telefono_delivery || '';
    document.getElementById('editarTelefonoWrap').style.display = comanda.es_delivery ? '' : 'none';

    const body = document.getElementById('editarLineasBody');
    body.innerHTML = '';
    (comanda.comanda_detalles || []).forEach(pintarLineaEdicion);

    window.openModal('modalEditarComanda');
}

document.getElementById('editarEsDelivery')?.addEventListener('change', function () {
    document.getElementById('editarTelefonoWrap').style.display = this.checked ? '' : 'none';
});

function pintarLineaEdicion(linea, indice) {
    const entregado = !!linea.entregado;

    const tr = document.createElement('tr');
    tr.dataset.lineaId = linea.id || '';
    tr.dataset.productoId = linea.producto_id || (linea.producto && linea.producto.id) || '';
    tr.dataset.precio = linea.precio_unitario_usd || (linea.producto && linea.producto.precio_usd) || 0;
    tr.dataset.entregado = entregado ? '1' : '0';
    tr.innerHTML = `
        <td>${linea.producto ? linea.producto.nombre : (linea.producto_nombre || 'Producto')}
            ${entregado ? '<span class="badge-estado pagado ms-2">Entregado</span>' : ''}</td>
        <td><input type="number" class="input-brand editar-cantidad" min="1" max="99" value="${linea.cantidad}" ${entregado ? 'disabled' : ''}></td>
        <td><input type="text" class="input-brand editar-nota" maxlength="255" value="${(linea.nota_producto || '').replace(/"/g, '&quot;')}" ${entregado ? 'disabled' : ''}></td>
        <td>${entregado ? '' : '<button type="button" class="icon-btn editar-quitar" title="Quitar"><i class="bi bi-trash3"></i></button>'}</td>
    `;
    document.getElementById('editarLineasBody').appendChild(tr);
}

document.getElementById('editarAgregar')?.addEventListener('click', function () {
    const select = document.getElementById('editarProductoNuevo');
    const opcion = select.options[select.selectedIndex];
    if (!select.value) return;

    pintarLineaEdicion({
        id: null,
        producto_id: Number(select.value),
        producto: { id: Number(select.value), nombre: opcion.textContent.trim() },
        cantidad: 1,
        nota_producto: null,
        precio_unitario_usd: Number(opcion.dataset.precio || 0),
        entregado: false,
    });

    select.value = '';
});

document.getElementById('editarLineasBody')?.addEventListener('click', function (e) {
    if (e.target.closest('.editar-quitar')) {
        e.target.closest('tr').remove();
    }
});

document.getElementById('editarGuardar')?.addEventListener('click', async function () {
    const lineas = Array.from(document.querySelectorAll('#editarLineasBody tr')).map(function (tr) {
        const cantidad = Number(tr.querySelector('.editar-cantidad')?.value || 1);

        return {
            id: tr.dataset.lineaId ? Number(tr.dataset.lineaId) : null,
            producto_id: Number(tr.dataset.productoId),
            cantidad: cantidad,
            nota: tr.querySelector('.editar-nota')?.value || null,
        };
    });

    if (!lineas.length) {
        showToast('La comanda debe tener al menos un producto', 'error');
        return;
    }

    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    const res = await fetch('{{ url('/comandas') }}/' + comandaEnEdicion.id, {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': token || '',
            'Accept': 'application/json',
        },
        body: JSON.stringify({
            notas_generales: document.getElementById('editarNotas').value || null,
            es_delivery: document.getElementById('editarEsDelivery').checked,
            telefono_delivery: document.getElementById('editarEsDelivery').checked
                ? (document.getElementById('editarTelefonoDelivery').value.trim() || null)
                : null,
            lineas: lineas,
        }),
    });

    const body = await res.json();

    if (!res.ok || !body.success) {
        const texto = body.errors ? Object.values(body.errors).flat().join(' ') : (body.message || 'No se pudo editar.');
        showToast(texto, 'error');
        return;
    }

    window.closeModal('modalEditarComanda');
    showToast(body.message, 'success');
    recargarTabla();
});

async function anularComanda(id) {
    const confirmacion = await window.Swal.fire({
        title: '¿Anular la comanda?',
        text: 'Solo se puede anular sin cobros ni productos entregados.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, anular',
        cancelButtonText: 'Cancelar',
    });

    if (!confirmacion.isConfirmed) return;

    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    const res = await fetch('{{ url('/comandas') }}/' + id + '/anular', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': token || '',
            'Accept': 'application/json',
        },
    });

    const body = await res.json();

    if (!res.ok || !body.success) {
        const texto = body.errors ? Object.values(body.errors).flat().join(' ') : (body.message || 'No se pudo anular.');
        showToast(texto, 'error');
        return;
    }

    showToast(body.message, 'success');
    recargarTabla();
}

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
            .then(function (c) {
                if (urlParams.get('cobrar') === '1' && c.estado_comanda !== 'cerrada' && c.estado_comanda !== 'anulada') {
                    abrirCobro(c.id);
                    return;
                }

                window.renderComanda(c);
                window.openModal('modalVerComanda');
            })
            .catch(function () {});
    }
});
</script>
@endpush
