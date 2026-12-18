<?php

namespace App\Services;

use App\Models\Comanda;
use App\Models\ComandaDetalle;
use App\Models\Configuracion;
use App\Models\Pago;
use App\Services\Impresion\LayoutDocumento;
use App\Services\Impresion\RendererEscpos;
use Illuminate\Database\Eloquent\Collection;

class TicketService
{
    /** Ancho por defecto de una impresora térmica de 80 mm en caracteres. */
    public const ANCHO = 42;

    /**
     * Columnas según el papel configurado: 58 mm → 32, 80 mm → 42.
     */
    public function ancho(): int
    {
        return (string) Configuracion::obtener('ancho_papel', '58') === '58' ? 32 : self::ANCHO;
    }

    public function anchoMm(): int
    {
        return $this->ancho() === 32 ? 58 : 80;
    }

    /**
     * @return array{nombre: string, telefono: string, direccion: string}
     */
    public function datosNegocio(): array
    {
        return [
            'nombre' => (string) Configuracion::obtener('nombre_negocio', 'La Esquina del Sabor'),
            'telefono' => (string) Configuracion::obtener('telefono_negocio', ''),
            'direccion' => (string) Configuracion::obtener('direccion_negocio', ''),
        ];
    }

    /**
     * Ticket de prueba para validar la impresora configurada.
     */
    public function documentoPrueba(): DocumentoTicket
    {
        $negocio = $this->datosNegocio();
        $documento = (new DocumentoTicket)
            ->ancho($this->ancho())
            ->titulo($negocio['nombre']);

        if ($negocio['telefono'] !== '') {
            $documento->subtitulo('Telf: '.$negocio['telefono']);
        }

        return $documento
            ->separador()
            ->texto('PRUEBA DE IMPRESION')
            ->separador()
            ->meta('Fecha', now()->format('d/m/Y H:i'))
            ->meta('Impresora', (string) Configuracion::obtener('impresora_nombre', '') ?: 'No configurada')
            ->meta('Ancho', $this->ancho().' caracteres ('.$this->anchoMm().' mm)')
            ->separador()
            ->subtitulo('Si lee esto, la impresora funciona')
            ->separador(true);
    }

    public function textoPrueba(): string
    {
        return $this->textoDocumento($this->documentoPrueba());
    }

    /**
     * Comanda de cocina (FR-009): instructivo de preparación.
     *
     * Diseñada para leerse a un metro y colgada en un gancho: número grande,
     * líneas agrupadas por tipo de consumo, cantidad en negrita y ni un peso de
     * más. No lleva teléfono (plan de impresión, decisión 4).
     */
    public function documentoCocina(Comanda $comanda): DocumentoTicket
    {
        $comanda->loadMissing(['cliente', 'comandaDetalles.producto']);

        $documento = (new DocumentoTicket)
            ->ancho($this->ancho())
            ->destacado('COMANDA #'.$this->numero($comanda))
            ->subtitulo($this->horaCorta($comanda))
            ->meta('Cliente', $this->cliente($comanda))
            ->meta('Referencia', $comanda->descripcion_cliente)
            ->separador(true);

        $detalles = $comanda->comandaDetalles;

        foreach ($this->tiposEnOrden($detalles) as $tipo => $lineas) {
            $documento
                ->bloque($this->etiquetaCocina($tipo))
                ->separador();

            foreach ($lineas as $detalle) {
                $documento->item(
                    $this->nombreProducto($detalle),
                    cantidad: (int) $detalle->cantidad,
                    nota: $detalle->nota_producto,
                    referencia: ['detalle_id' => (int) $detalle->id, 'tipo_entrega' => (string) $detalle->tipo_entrega],
                );
            }
        }

        return $documento
            ->separador(true)
            ->nota('Nota', $comanda->notas_generales)
            ->corte();
    }

    /**
     * Ticket ADICIONAL (plan §5.2 y §6.2): solo lo que cocina aún no tiene en
     * el papel. El marco de asteriscos y la palabra ADICIONAL son lo que evita
     * que se lea como un pedido nuevo y se dupliquen platos.
     *
     * @param  list<array{detalle: ComandaDetalle, cantidad: int}>  $pendientes
     */
    public function documentoAdicional(Comanda $comanda, array $pendientes): DocumentoTicket
    {
        $agrupadas = [];

        foreach ($pendientes as $pendiente) {
            $detalle = $pendiente['detalle'];
            $agrupadas[(string) $detalle->tipo_entrega][] = $pendiente;
        }

        $documento = (new DocumentoTicket)
            ->ancho($this->ancho())
            ->separador('astros')
            ->titulo('ADICIONAL · COMANDA #'.$this->numero($comanda))
            ->separador('astros')
            ->meta('Hora', $this->horaCorta($comanda));

        foreach (['comer_aqui', 'llevar', 'delivery'] as $tipo) {
            if (! isset($agrupadas[$tipo])) {
                continue;
            }

            $documento->separador()->bloque($this->etiquetaCocina($tipo))->separador();

            foreach ($agrupadas[$tipo] as $pendiente) {
                $detalle = $pendiente['detalle'];

                $documento->item(
                    $this->nombreProducto($detalle),
                    cantidad: (int) $pendiente['cantidad'],
                    nota: $detalle->nota_producto,
                    referencia: ['detalle_id' => (int) $detalle->id, 'tipo_entrega' => $tipo],
                );
            }
        }

        return $documento->separador('astros')->corte();
    }

    /**
     * Agrupa las líneas por tipo de consumo en el orden en que cocina las
     * prepara: lo de la casa primero, luego para llevar y al final el delivery.
     *
     * @param  Collection<int, ComandaDetalle>  $detalles
     * @return array<string, list<ComandaDetalle>>
     */
    private function tiposEnOrden($detalles): array
    {
        $orden = ['comer_aqui', 'llevar', 'delivery'];
        $agrupados = [];

        foreach ($detalles as $detalle) {
            $agrupados[(string) $detalle->tipo_entrega][] = $detalle;
        }

        $ordenados = [];

        foreach ($orden as $tipo) {
            if (isset($agrupados[$tipo])) {
                $ordenados[$tipo] = $agrupados[$tipo];
                unset($agrupados[$tipo]);
            }
        }

        return $ordenados + $agrupados;
    }

    private function horaCorta(Comanda $comanda): string
    {
        $fecha = $comanda->fecha_creacion ?? $comanda->created_at;

        return $fecha ? $fecha->format('d/m H:i') : now()->format('d/m H:i');
    }

    /**
     * Ticket de venta: total y pagos registrados de la comanda.
     */
    /**
     * Ticket de venta (plan §6.4) en bolívares. La tasa y el dolar son información
     * interna del negocio: el cliente paga en Bs y eso es lo único que debe leer.
     */
    public function documentoVenta(Comanda $comanda): DocumentoTicket
    {
        $comanda->loadMissing(['cliente', 'comandaDetalles.producto', 'pagos']);
        $negocio = $this->datosNegocio();
        $totales = $this->totalesEnBolivares($comanda);

        $documento = (new DocumentoTicket)
            ->ancho($this->ancho())
            ->titulo($negocio['nombre'])
            ->meta('Dirección', $negocio['direccion'])
            ->separador(true)
            ->numero('Ticket', '#'.$this->numero($comanda))
            ->meta('Fecha', $this->fecha($comanda))
            ->meta('Cliente', $this->cliente($comanda))
            ->separador();

        foreach ($comanda->comandaDetalles as $detalle) {
            // El recibo no muestra el tipo de consumo: es una lista de cobro,
            // no un instructivo de cocina.
            $documento->item(
                $this->nombreProducto($detalle),
                cantidad: (int) $detalle->cantidad,
                monto: $this->bs($totales['lineas'][$detalle->id] ?? 0),
            );
        }

        $documento
            ->separador()
            ->total('TOTAL Bs', $this->bs($totales['total']), true);

        if ($totales['pagos'] > 1) {
            $documento
                ->total('ABONOS Bs', $this->bs($totales['abonos']))
                ->total('PAGADO AHORA Bs', $this->bs($totales['pagado_ahora']));
        }

        if ($totales['saldo'] > 0) {
            $documento->total('SALDO PENDIENTE Bs', $this->bs($totales['saldo']));
        }

        return $documento
            ->separador(true)
            ->subtitulo('¡Gracias por su compra!')
            ->corte();
    }

    /**
     * Recibo de abono (plan §6.5): un cobro que no salda la comanda. No lista
     * productos porque el total de la lista no corresponde a lo pagado ahora, y
     * repetir el menú en cada abono confunde más de lo que informa.
     */
    public function documentoAbono(Comanda $comanda, Pago $pago): DocumentoTicket
    {
        $comanda->loadMissing(['cliente', 'pagos']);
        $negocio = $this->datosNegocio();
        $totales = $this->totalesEnBolivares($comanda);

        return (new DocumentoTicket)
            ->ancho($this->ancho())
            ->titulo($negocio['nombre'])
            ->separador(true)
            ->meta('Fecha', ($pago->created_at ?? now())->format('d/m/Y H:i'))
            ->meta('Cliente', $this->cliente($comanda))
            ->meta('Comanda', '#'.$this->numero($comanda))
            ->separador()
            ->total('ABONO Bs', $this->bs((float) $pago->monto_ve), true)
            ->total('SALDO PENDIENTE Bs', $this->bs($totales['saldo']))
            ->separador(true)
            ->subtitulo('¡Gracias por su compra!')
            ->corte();
    }

    /**
     * Conversión a Bs del documento: cada línea redondeada y el total como la
     * suma de las líneas, para que el ticket cuadre con lo que el cliente ve (§6.4).
     *
     * @return array{lineas: array<int, float>, total: float, pagado: float, saldo: float, abonos: float, pagado_ahora: float, pagos: int}
     */
    public function totalesEnBolivares(Comanda $comanda): array
    {
        $comanda->loadMissing(['comandaDetalles', 'pagos']);
        $tasa = (float) $comanda->tasa_bcv_aplicada;

        $lineas = [];
        $total = 0.0;
        $mayor = null;

        foreach ($comanda->comandaDetalles as $detalle) {
            $monto = round((float) $detalle->precio_unitario_usd * max(1, (int) $detalle->cantidad) * $tasa, 2);
            $lineas[(int) $detalle->id] = $monto;
            $total = round($total + $monto, 2);

            if ($mayor === null || $monto > $lineas[$mayor]) {
                $mayor = (int) $detalle->id;
            }
        }

        // Lo que se cobra es `total_ve`; el redondeo línea por línea puede dar un
        // centavo de más o de menos. Se achica contra la línea más grande para que
        // el ticket cuadre consigo mismo (§6.4) y con el monto registrado.
        $cobrado = round((float) $comanda->total_usd * $tasa, 2);

        if ($mayor !== null && abs($cobrado - $total) <= 0.05) {
            $lineas[$mayor] = round($lineas[$mayor] + ($cobrado - $total), 2);
        }

        $total = $cobrado;

        $pagos = $comanda->pagos->sortBy('id')->values();
        $pagado = round((float) $pagos->sum('monto_ve'), 2);
        $ultimo = round((float) ($pagos->last()->monto_ve ?? 0), 2);
        $saldoUsd = round((float) $comanda->total_usd - (float) $pagos->sum('monto_usd'), 2);

        return [
            'lineas' => $lineas,
            'total' => $total,
            'pagado' => $pagado,
            // Sin deuda en dólares no hay deuda: un centavo de redondeo no le
            // obliga a nadie a volver al mostrador.
            'saldo' => $saldoUsd <= 0.005 ? 0.0 : round(max(0, $total - $pagado), 2),
            'abonos' => round(max(0, $pagado - $ultimo), 2),
            'pagado_ahora' => $ultimo,
            'pagos' => $pagos->count(),
        ];
    }

    /** La comanda está cobrada: no queda saldo en bolívares. */
    public function ventaSaldada(Comanda $comanda): bool
    {
        return $this->totalesEnBolivares($comanda)['saldo'] <= 0.005;
    }

    /** Importe en Bs con separadores venezolanos: 1.234,56 */
    public function bs(float|int|string $monto): string
    {
        return number_format((float) $monto, 2, ',', '.');
    }

    /**
     * Render de texto plano (alimenta el ESC/POS y el `?formato=texto`).
     */
    public function textoDocumento(DocumentoTicket $documento): string
    {
        $layout = $this->layout($documento);
        $lineas = [];

        foreach ($documento->lineas() as $linea) {
            switch ($linea['tipo']) {
                case 'sello':
                case 'titulo':
                case 'subtitulo':
                case 'destacado':
                    $lineas = array_merge($lineas, $layout->centrar((string) $linea['texto']));

                    break;

                case 'numero':
                    $lineas = array_merge($lineas, $layout->envolver($linea['etiqueta'].' '.$linea['valor']));

                    break;

                case 'meta':
                case 'nota':
                    $lineas = array_merge($lineas, $layout->envolver($linea['etiqueta'].': '.$linea['valor']));

                    break;

                case 'separador':
                    $lineas[] = $layout->separador((string) $linea['estilo']);

                    break;

                case 'corte':
                    $lineas = array_merge($lineas, array_fill(0, max(1, (int) $linea['lineas']), ''));

                    break;

                case 'bloque':
                    $lineas[] = '>>> '.mb_strtoupper((string) $linea['texto']);

                    break;

                case 'item':
                    $lineas = array_merge($lineas, $this->textoItem($layout, $linea));

                    break;

                case 'total':
                    $lineas[] = $layout->fila((string) $linea['etiqueta'], (string) $linea['valor']);

                    break;

                default:
                    $lineas = array_merge($lineas, $layout->envolver((string) $linea['texto']));
            }
        }

        return implode("\n", $lineas)."\n";
    }

    /**
     * Bytes ESC/POS del documento: lo que escribe el worker en el puerto y lo que
     * entrega `?formato=escpos` al navegador.
     */
    public function escposDocumento(DocumentoTicket $documento): string
    {
        return (new RendererEscpos($this->ancho()))->render($documento);
    }

    public function escposPrueba(): string
    {
        return $this->escposDocumento($this->documentoPrueba());
    }

    /**
     * @param  array<string, mixed>  $linea
     * @return list<string>
     */
    private function textoItem(LayoutDocumento $layout, array $linea): array
    {
        $texto = ($linea['cantidad'] !== null ? $linea['cantidad'].'x ' : '').(string) $linea['texto'];

        if ($linea['etiqueta'] !== null) {
            $texto .= ' ['.$linea['etiqueta'].']';
        }

        $lineas = $linea['monto'] !== null
            ? [$layout->fila($texto, (string) $linea['monto'])]
            : $layout->envolver($texto);

        if ($linea['nota'] !== null) {
            $lineas = array_merge($lineas, $layout->envolver('> '.$linea['nota'], '   '));
        }

        return $lineas;
    }

    private function layout(DocumentoTicket $documento): LayoutDocumento
    {
        return new LayoutDocumento($documento->papel() ?? $this->ancho());
    }

    /**
     * Etiquetas que lee cocina (decisión 15 del plan de impresión): sin tilde y
     * en el orden del glosario del local.
     */
    public function etiquetaCocina(string $tipo): string
    {
        return match ($tipo) {
            'comer_aqui' => 'AQUI',
            'llevar' => 'LLEVAR',
            'delivery' => 'DELIVERY',
            default => $tipo,
        };
    }

    public function etiquetaEntrega(string $tipo): string
    {
        return match ($tipo) {
            'comer_aqui' => 'Aquí',
            'llevar' => 'Llevar',
            'delivery' => 'Delivery',
            default => $tipo,
        };
    }

    /** Número impreso del documento (renueva cada jornada). */
    public function numero(Comanda $comanda): string
    {
        return str_pad((string) (int) $comanda->numero_correlativo_diario, 3, '0', STR_PAD_LEFT);
    }

    private function fecha(Comanda $comanda): string
    {
        $fecha = $comanda->fecha_creacion ?? $comanda->created_at;

        return $fecha ? $fecha->format('d/m/Y H:i') : now()->format('d/m/Y H:i');
    }

    private function cliente(Comanda $comanda): string
    {
        $nombre = trim((string) ($comanda->cliente?->nombre ?? $comanda->nombre_cliente_temporal));

        return $nombre !== '' ? $nombre : 'Sin cliente';
    }

    private function nombreProducto(object $detalle): string
    {
        return (string) ($detalle->producto?->nombre ?? 'Producto');
    }
}
