<?php

namespace App\Services;

use App\Models\Comanda;
use App\Models\ComandaDetalle;
use App\Models\Configuracion;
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
                );
            }
        }

        return $documento
            ->separador(true)
            ->nota('Nota', $comanda->notas_generales)
            ->corte();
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
    public function documentoVenta(Comanda $comanda): DocumentoTicket
    {
        $comanda->loadMissing(['cliente', 'comandaDetalles.producto', 'pagos']);
        $negocio = $this->datosNegocio();

        $documento = (new DocumentoTicket)
            ->ancho($this->ancho())
            ->titulo($negocio['nombre'])
            ->meta('Dirección', $negocio['direccion'])
            ->meta('Teléfono', $negocio['telefono'])
            ->separador(true)
            ->numero('Ticket', '#'.$this->numero($comanda))
            ->meta('Fecha', $this->fecha($comanda))
            ->meta('Cliente', $this->cliente($comanda))
            ->separador();

        foreach ($comanda->comandaDetalles as $detalle) {
            $subtotal = round((float) $detalle->precio_unitario_usd * (int) $detalle->cantidad, 2);

            // El recibo no muestra el tipo de consumo: es una lista de cobro,
            // no un instructivo de cocina.
            $documento->item(
                $this->nombreProducto($detalle),
                cantidad: (int) $detalle->cantidad,
                monto: '$ '.number_format($subtotal, 2),
            );
        }

        $documento
            ->separador()
            ->total('TOTAL USD', '$ '.number_format((float) $comanda->total_usd, 2), true)
            ->total('TOTAL Bs', number_format((float) $comanda->total_ve, 2, ',', '.'), true)
            ->total('Tasa BCV', number_format((float) $comanda->tasa_bcv_aplicada, 2, ',', '.'));

        if ($comanda->pagos->isNotEmpty()) {
            $documento->separador();

            foreach ($comanda->pagos as $pago) {
                $documento->total(
                    strtoupper((string) $pago->metodo_pago),
                    '$ '.number_format((float) $pago->monto_usd, 2),
                );
            }
        }

        return $documento->separador(true)->subtitulo('¡Gracias por su compra!');
    }

    /**
     * Render de texto plano (alimenta el ESC/POS y el `?formato=texto`).
     */
    public function textoDocumento(DocumentoTicket $documento): string
    {
        $ancho = $documento->papel() ?? $this->ancho();
        $lineas = [];

        foreach ($documento->lineas() as $linea) {
            switch ($linea['tipo']) {
                case 'sello':
                case 'titulo':
                case 'subtitulo':
                case 'destacado':
                    $lineas[] = $this->centrar((string) $linea['texto'], $ancho);
                    break;

                case 'numero':
                    $lineas = array_merge($lineas, $this->envolver(
                        $linea['etiqueta'].' '.$linea['valor'],
                        $ancho,
                    ));
                    break;

                case 'meta':
                case 'nota':
                    $lineas = array_merge($lineas, $this->envolver(
                        $linea['etiqueta'].': '.$linea['valor'],
                        $ancho,
                    ));
                    break;

                case 'separador':
                    $lineas[] = str_repeat($linea['estilo'] === 'fuerte' ? '=' : '-', $ancho);
                    break;

                case 'corte':
                    $lineas = array_merge($lineas, array_fill(0, max(1, (int) $linea['lineas']), ''));
                    break;

                case 'bloque':
                    $lineas[] = '>>> '.mb_strtoupper((string) $linea['texto']);
                    break;

                case 'item':
                    $texto = ($linea['cantidad'] !== null ? $linea['cantidad'].'x ' : '').(string) $linea['texto'];

                    if ($linea['etiqueta'] !== null) {
                        $texto .= ' ['.$linea['etiqueta'].']';
                    }

                    if ($linea['monto'] !== null) {
                        $lineas[] = $this->fila($texto, (string) $linea['monto'], $ancho);
                    } else {
                        $lineas = array_merge($lineas, $this->envolver($texto, $ancho));
                    }

                    if ($linea['nota'] !== null) {
                        $lineas = array_merge($lineas, $this->envolver('> '.$linea['nota'], $ancho, '   '));
                    }

                    break;

                case 'total':
                    $lineas[] = $this->fila((string) $linea['etiqueta'], (string) $linea['valor'], $ancho);
                    break;

                default:
                    $lineas = array_merge($lineas, $this->envolver((string) $linea['texto'], $ancho));
            }
        }

        return implode("\n", $lineas)."\n";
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

    private function centrar(string $texto, ?int $ancho = null): string
    {
        $ancho ??= $this->ancho();
        $texto = mb_substr($texto, 0, $ancho);
        $espacios = max(0, (int) floor(($ancho - mb_strlen($texto)) / 2));

        return str_repeat(' ', $espacios).$texto;
    }

    private function fila(string $izquierda, string $derecha, ?int $ancho = null): string
    {
        $ancho ??= $this->ancho();
        $espacios = max(1, $ancho - mb_strlen($izquierda) - mb_strlen($derecha));

        return mb_substr($izquierda, 0, $ancho - mb_strlen($derecha) - 1).str_repeat(' ', $espacios).$derecha;
    }

    /**
     * Parte un campo largo en varias líneas del ancho del papel, cortando en
     * espacio y con sangría en todas las líneas.
     *
     * @return list<string>
     */
    private function envolver(string $texto, int $ancho, string $sangria = ''): array
    {
        $disponible = max(8, $ancho - mb_strlen($sangria));
        $lineas = [];

        while (mb_strlen($texto) > $disponible) {
            $corte = mb_strrpos(mb_substr($texto, 0, $disponible), ' ');
            $corte = $corte === false ? $disponible : $corte + 1;
            $lineas[] = $sangria.rtrim(mb_substr($texto, 0, $corte));
            $texto = ltrim(mb_substr($texto, $corte));
        }

        $lineas[] = $sangria.$texto;

        return $lineas;
    }
}
