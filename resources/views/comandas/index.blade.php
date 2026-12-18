@extends('layouts.app')
@section('title', 'Nueva comanda')
@section('page_title', 'Nueva comanda')
@section('page_actions')
<a href="{{ route('comandas.pedidos') }}" class="btn-ghost-brand"><i class="bi bi-journal-text"></i> Pedidos</a>
@endsection
@section('page_tabs')
    @include('comandas._tabs', ['tab' => 'nuevo'])
@endsection

@section('content')
@if (! $jornadaAbierta)
    <div class="alerta-receta" style="margin-top:16px;">
        <i class="bi bi-exclamation-triangle"></i>
        No hay jornada abierta. Abre la jornada antes de tomar pedidos.
    </div>
@endif

<div class="pos-layout" x-cloak
     x-data="posApp({
        productos: @js($productos),
        clientes: @js($clientes),
        tasa: {{ (float) $tasaBcv }},
        storeUrl: '{{ route('comandas.store') }}',
        ticketUrl: '{{ url('/comandas/__ID__/ticket') }}',
        cobrarUrl: '{{ url('/comandas/pedidos') }}?comanda=__ID__&cobrar=1'
     })">

    {{-- Catálogo --}}
    <section class="pos-catalog panel">
        <div class="pos-toolbar">
            <div class="search-box">
                <input type="search" class="input-brand" placeholder="Buscar producto…"
                       aria-label="Buscar producto" x-model="busqueda">
            </div>
            <span class="filter-count" x-text="filtrados.length + ' producto(s)'"></span>
        </div>

        <div class="pos-grid-wrap">
            <div class="pos-grid">
                <template x-for="producto in visibles" :key="producto.id">
                    <button type="button" class="product-card" @click="agregar(producto)"
                            :aria-label="'Agregar ' + producto.nombre">
                        <span class="product-card-name" x-text="producto.nombre"></span>
                        <span class="product-card-price" x-text="formatoBs(producto.precio_usd * {{ (float) $tasaBcv }})"></span>
                        <span class="product-card-usd" x-text="formatoUsd(producto.precio_usd)"></span>
                    </button>
                </template>

                <div class="pos-empty" x-show="filtrados.length === 0">
                    <i class="bi bi-search"></i>
                    <p>No hay productos que mostrar</p>
                </div>
            </div>

            <div class="filter-selects" style="justify-content:center; margin-top:12px;" x-show="totalPaginas > 1">
                <button type="button" class="btn-cancel" @click="paginaAnterior()" :disabled="pagina === 1">
                    <i class="bi bi-chevron-left"></i> Anterior
                </button>
                <span class="filter-count" x-text="'Página ' + pagina + ' de ' + totalPaginas"></span>
                <button type="button" class="btn-cancel" @click="paginaSiguiente()" :disabled="pagina === totalPaginas">
                    Siguiente <i class="bi bi-chevron-right"></i>
                </button>
            </div>
        </div>
    </section>

    {{-- Carrito --}}
    <aside class="pos-cart panel">
        <div class="panel-head">
            <div class="panel-title"><i class="bi bi-cart3"></i> Carrito</div>
            <div class="pos-cart-actions">
                <span class="badge text-bg-light" x-text="carrito.length + ' línea(s)'"></span>
                <button type="button" class="icon-btn" title="Vaciar carrito" @click="vaciar()" x-show="carrito.length">
                    <i class="bi bi-x-circle"></i>
                </button>
            </div>
        </div>

        <div class="panel-body pos-cart-body">
            <div class="field">
                <label class="label">Cliente</label>
                <select class="select-brand" x-model="clienteId" aria-label="Cliente registrado">
                    <option value="">Cliente ocasional</option>
                    <template x-for="cliente in clientes" :key="cliente.id">
                        <option :value="String(cliente.id)" x-text="cliente.nombre"></option>
                    </template>
                </select>
            </div>

            <div class="field" x-show="!clienteId">
                <label class="label">Nombre del cliente <span class="req">*</span></label>
                <input type="text" class="input-brand" maxlength="255" x-model="nombreTemporal"
                       placeholder="Ej. Mesa 3 / Pedro">
            </div>

            <div class="field" x-show="clienteId">
                <label class="label">Teléfono delivery</label>
                <input type="tel" class="input-brand" maxlength="20" x-model="telefono">
            </div>

            <div class="field" x-show="!clienteId && hayDelivery">
                <label class="label">Teléfono delivery <span class="req">*</span></label>
                <input type="tel" class="input-brand" maxlength="20" x-model="telefono">
            </div>

            <div class="pos-cart-items">
                <template x-for="(linea, indice) in carrito" :key="indice">
                    <div class="cart-item">
                        <div class="cart-item-top">
                            <span class="cart-item-name" x-text="linea.nombre"></span>
                            <span class="cart-item-subtotal" x-text="formatoUsd(linea.precio_usd * linea.cantidad)"></span>
                        </div>

                        <div class="cart-item-controls">
                            <div class="qty-group">
                                <button type="button" class="qty-btn" @click="cambiarCantidad(indice, -1)"
                                        :disabled="linea.cantidad <= 1" aria-label="Reducir cantidad">
                                    <i class="bi bi-dash"></i>
                                </button>
                                <span class="qty-value" x-text="linea.cantidad"></span>
                                <button type="button" class="qty-btn" @click="cambiarCantidad(indice, 1)"
                                        aria-label="Aumentar cantidad">
                                    <i class="bi bi-plus"></i>
                                </button>
                            </div>

                            <select class="select-brand select-sm" x-model="linea.tipo_entrega"
                                    aria-label="Tipo de entrega">
                                <option value="comer_aqui">Comer aquí</option>
                                <option value="llevar">Llevar</option>
                                <option value="delivery">Delivery</option>
                            </select>

                            <button type="button" class="icon-btn del" @click="quitar(indice)" title="Quitar">
                                <i class="bi bi-trash3"></i>
                            </button>
                        </div>

                        <input type="text" class="input-brand input-sm" maxlength="255" x-model="linea.nota"
                               placeholder="Nota: sin cebolla…" aria-label="Nota del producto">
                    </div>
                </template>

                <div class="pos-empty" x-show="carrito.length === 0">
                    <i class="bi bi-cart-x"></i>
                    <p>Carrito vacío</p>
                    <small>Haz clic en un producto para agregarlo</small>
                </div>
            </div>

            <div class="field">
                <label class="label">Notas generales</label>
                <textarea class="textarea-brand" rows="2" maxlength="500" x-model="notas"
                          placeholder="Instrucciones del pedido…"></textarea>
            </div>
        </div>

        <div class="pos-cart-footer">
            <div class="pos-totals">
                <div class="total-row">
                    <span>Total</span>
                    <span x-text="formatoUsd(totalUsd)"></span>
                </div>
                <div class="total-row total-bs">
                    <span>Bolívares</span>
                    <span x-text="formatoBs(totalBs)"></span>
                </div>
            </div>

            <button type="button" class="btn-primary-brand pos-submit"
                    :disabled="!puedeGuardar" @click="guardar()">
                <span x-show="enviando" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                <span x-text="enviando ? 'Guardando…' : 'Crear comanda'"></span>
            </button>

            <p class="help-text" x-show="carrito.length > 0 && !puedeGuardar">
                Indica el cliente<span x-show="hayDelivery"> y el teléfono de delivery</span> para continuar.
            </p>
        </div>
    </aside>
</div>
@endsection

@push('scripts')
    @vite(['resources/js/pos.js'])
@endpush
