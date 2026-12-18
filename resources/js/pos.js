import Alpine from 'alpinejs';

window.Alpine = Alpine;

/**
 * POS de toma de pedido.
 *
 * Cada línea del carrito mantiene su propio tipo de entrega y nota (FR-005,
 * FR-006, FR-008). El precio se congela al agregar el producto y el backend
 * vuelve a congelarlo al guardar (ComandaService).
 */
Alpine.data('posApp', (config) => ({
    productos: config.productos ?? [],
    clientes: config.clientes ?? [],
    busqueda: '',
    pagina: 1,
    porPagina: 12,
    carrito: [],
    clienteId: '',
    nombreTemporal: '',
    telefono: '',
    notas: '',
    enviando: false,

    init() {
        this.resetFormulario();

        // Al elegir un cliente registrado se sugiere su teléfono (editable).
        this.$watch('busqueda', () => { this.pagina = 1; });

        this.$watch('clienteId', (valor) => {
            const cliente = this.clientes.find((item) => String(item.id) === String(valor));
            this.telefono = cliente ? (cliente.telefono ?? '') : '';
        });
    },

    get filtrados() {
        const texto = this.busqueda.trim().toLowerCase();

        return this.productos.filter((producto) => !texto || producto.nombre.toLowerCase().includes(texto));
    },

    get totalPaginas() {
        return Math.max(1, Math.ceil(this.filtrados.length / this.porPagina));
    },

    get visibles() {
        const inicio = (this.pagina - 1) * this.porPagina;

        return this.filtrados.slice(inicio, inicio + this.porPagina);
    },

    paginaSiguiente() {
        if (this.pagina < this.totalPaginas) this.pagina++;
    },

    paginaAnterior() {
        if (this.pagina > 1) this.pagina--;
    },

    get totalUsd() {
        return this.carrito.reduce((total, linea) => total + linea.precio_usd * linea.cantidad, 0);
    },

    get totalBs() {
        return this.totalUsd * config.tasa;
    },

    get hayDelivery() {
        return this.carrito.some((linea) => linea.tipo_entrega === 'delivery');
    },

    get puedeGuardar() {
        if (this.enviando || this.carrito.length === 0) {
            return false;
        }

        if (!this.clienteId && this.nombreTemporal.trim() === '') {
            return false;
        }

        if (this.hayDelivery && this.telefono.trim() === '') {
            return false;
        }

        return true;
    },

    agregar(producto) {
        const existente = this.carrito.find((linea) => linea.producto_id === producto.id && linea.nota === '');

        if (existente) {
            existente.cantidad++;

            return;
        }

        this.carrito.push({
            producto_id: producto.id,
            nombre: producto.nombre,
            precio_usd: Number(producto.precio_usd),
            cantidad: 1,
            tipo_entrega: 'comer_aqui',
            nota: '',
        });
    },

    quitar(indice) {
        this.carrito.splice(indice, 1);
    },

    cambiarCantidad(indice, delta) {
        const linea = this.carrito[indice];

        if (!linea) {
            return;
        }

        linea.cantidad = Math.min(99, Math.max(1, linea.cantidad + delta));
    },

    vaciar() {
        this.carrito = [];
    },

    resetFormulario() {
        this.carrito = [];
        this.clienteId = '';
        this.nombreTemporal = '';
        this.telefono = '';
        this.notas = '';
    },

    formatoUsd(valor) {
        return '$ ' + Number(valor).toFixed(2);
    },

    formatoBs(valor) {
        return 'Bs ' + Number(valor).toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    },

    async guardar() {
        if (!this.puedeGuardar) {
            return;
        }

        this.enviando = true;

        const token = document.querySelector('meta[name="csrf-token"]');
        const payload = {
            cliente_id: this.clienteId || null,
            nombre_cliente_temporal: this.clienteId ? null : this.nombreTemporal.trim(),
            telefono_delivery: this.telefono.trim() || null,
            notas_generales: this.notas.trim() || null,
            lineas: this.carrito.map((linea) => ({
                producto_id: linea.producto_id,
                cantidad: linea.cantidad,
                tipo_entrega: linea.tipo_entrega,
                nota: linea.nota.trim() || null,
            })),
        };

        const resumen = this.carrito.map((linea) =>
            `${linea.cantidad}× ${linea.nombre} (${linea.tipo_entrega === 'comer_aqui' ? 'Aquí' : linea.tipo_entrega})`
        ).join('<br>');
        const cliente = this.clienteId
            ? (this.clientes.find((c) => String(c.id) === String(this.clienteId))?.nombre ?? '')
            : this.nombreTemporal.trim();

        const confirmacion = await window.Swal.fire({
            title: '¿Crear la comanda?',
            html: '<div class="text-start"><strong>Cliente:</strong> ' + (cliente || 'Sin cliente') +
                '<br><strong>Productos:</strong><br>' + resumen +
                '<hr class="my-2"><strong>Total:</strong> ' + this.formatoUsd(this.totalUsd) +
                ' / ' + this.formatoBs(this.totalBs) + '</div>',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Crear comanda',
            cancelButtonText: 'Cancelar',
        });

        if (!confirmacion.isConfirmed) {
            this.enviando = false;
            return;
        }

        try {
            const response = await fetch(config.storeUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(payload),
            });

            const body = await response.json();

            if (response.status === 422) {
                const mensajes = body.errors ? Object.values(body.errors).flat().join('\n') : 'Revisa los datos.';
                window.Swal.fire({ icon: 'error', title: 'No se pudo crear la comanda', text: mensajes });

                return;
            }

            if (!response.ok) {
                window.Swal.fire({ icon: 'error', title: 'Error', text: body.message || 'Ocurrió un error inesperado.' });

                return;
            }

            const numero = String(body.data.numero).padStart(3, '0');

            const ticketUrl = config.ticketUrl.replace('__ID__', body.data.id);
            const cobrarUrl = config.cobrarUrl.replace('__ID__', body.data.id);
            const self = this;

            // La comanda se imprime sola en el servidor: si el papel no salió,
            // hay que gritarlo aquí, porque cocina se queda sin instructivo.
            const impresion = (body.data && body.data.impresion) || {};
            const avisos = {
                impresa: '<span class="text-success">Impresa en cocina</span>',
                pendiente: '<span class="text-warning">Sin canal de impresión: quedó pendiente en Sistema → Impresora</span>',
                error: '<span class="text-danger">NO IMPRIMIÓ: ' + (impresion.motivo || 'la impresora no respondió') + '</span>',
            };
            const aviso = avisos[impresion.estado] || avisos.error;

            window.Swal.fire({
                icon: impresion.estado === 'impresa' ? 'success' : 'warning',
                title: 'Comanda #' + numero,
                html: 'Total: <strong>' + this.formatoUsd(body.data.total_usd) + '</strong><br>' + this.formatoBs(body.data.total_ve) +
                    '<br>' + aviso +
                    '<br><a class="btn btn-sm btn-outline-secondary mt-2" target="_blank" rel="noopener" href="' + ticketUrl + '">Ver comanda</a>',
                showDenyButton: true,
                showCancelButton: true,
                confirmButtonText: 'Cobrar ahora',
                denyButtonText: 'Solo enviar a cocina',
                cancelButtonText: 'Nueva comanda',
                denyButtonColor: '#6c757d',
            }).then(function (resultado) {
                if (resultado.isConfirmed) {
                    window.location.href = cobrarUrl;
                    return;
                }

                self.resetFormulario();
            });
        } catch (error) {
            window.Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.' });
        } finally {
            this.enviando = false;
        }
    },
}));

Alpine.start();
