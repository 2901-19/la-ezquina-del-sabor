<?php

namespace App\Services;

use App\Models\Comanda;
use App\Models\Configuracion;

class TicketService
{
    /** Ancho típico de una impresora térmica de 80 mm en caracteres. */
    public const ANCHO = 42;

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
    public function textoPrueba(): string
    {
        $negocio = $this->datosNegocio();
        $lineas = [
            str_pad($negocio['nombre'], self::ANCHO, ' ', STR_PAD_BOTH),
        ];

        if ($negocio['telefono'] !== '') {
            $lineas[] = str_pad('Telf: '.$negocio['telefono'], self::ANCHO, ' ', STR_PAD_BOTH);
        }

        $lineas[] = str_repeat('-', self::ANCHO);
        $lineas[] = 'PRUEBA DE IMPRESION';
        $lineas[] = str_repeat('-', self::ANCHO);
        $lineas[] = 'Fecha: '.now()->format('d/m/Y H:i');
        $lineas[] = 'Impresora: '.((string) Configuracion::obtener('impresora_nombre', 'No configurada') ?: 'No configurada');
        $lineas[] = 'Ancho: '.self::ANCHO.' caracteres (80 mm)';
        $lineas[] = str_repeat('-', self::ANCHO);
        $lineas[] = str_pad('Si lee esto, la impresora funciona', self::ANCHO, ' ', STR_PAD_BOTH);
        $lineas[] = str_repeat('=', self::ANCHO);

        return implode("\n", $lineas)."\n";
    }

    /**
     * Datos de la comanda de cocina (FR-009).
     */
    public function comandaCocina(Comanda $comanda): array
    {
        $comanda->loadMissing(['cliente', 'comandaDetalles.producto']);

        return [
            'negocio' => $this->datosNegocio(),
            'numero' => (int) $comanda->numero_correlativo_diario,
            'fecha' => $comanda->fecha_creacion ?? $comanda->created_at,
            'cliente' => $comanda->cliente?->nombre ?? $comanda->nombre_cliente_temporal,
            'descripcion' => $comanda->descripcion_cliente,
            'telefono' => $comanda->telefono_delivery,
            'notas' => $comanda->notas_generales,
            'lineas' => $comanda->comandaDetalles->map(fn ($detalle) => [
                'cantidad' => (int) $detalle->cantidad,
                'producto' => $detalle->producto?->nombre,
                'tipo_entrega' => $detalle->tipo_entrega,
                'nota' => $detalle->nota_producto,
            ])->values()->all(),
        ];
    }

    /**
     * Datos del ticket de venta (totales y pagos).
     */
    public function ticketVenta(Comanda $comanda): array
    {
        $comanda->loadMissing(['cliente', 'comandaDetalles.producto', 'pagos']);

        return [
            'negocio' => $this->datosNegocio(),
            'numero' => (int) $comanda->numero_correlativo_diario,
            'fecha' => $comanda->fecha_creacion ?? $comanda->created_at,
            'cliente' => $comanda->cliente?->nombre ?? $comanda->nombre_cliente_temporal,
            'telefono' => $comanda->telefono_delivery,
            'tasa' => (float) $comanda->tasa_bcv_aplicada,
            'total_usd' => (float) $comanda->total_usd,
            'total_ve' => (float) $comanda->total_ve,
            'lineas' => $comanda->comandaDetalles->map(fn ($detalle) => [
                'cantidad' => (int) $detalle->cantidad,
                'producto' => $detalle->producto?->nombre,
                'tipo_entrega' => $detalle->tipo_entrega,
                'precio_usd' => (float) $detalle->precio_unitario_usd,
                'subtotal_usd' => round((float) $detalle->precio_unitario_usd * (int) $detalle->cantidad, 2),
            ])->values()->all(),
            'pagos' => $comanda->pagos->map(fn ($pago) => [
                'metodo' => $pago->metodo_pago,
                'monto_usd' => (float) $pago->monto_usd,
            ])->values()->all(),
        ];
    }

    /**
     * Texto plano listo para ESC/POS (ancho 42).
     */
    public function textoCocina(Comanda $comanda): string
    {
        $datos = $this->comandaCocina($comanda);
        $lineas = [];
        $lineas[] = $this->centrar($datos['negocio']['nombre']);
        $lineas[] = $this->centrar('COMANDA DE COCINA');
        $lineas[] = str_repeat('-', self::ANCHO);
        $lineas[] = 'Comanda #'.str_pad((string) $datos['numero'], 3, '0', STR_PAD_LEFT);
        $lineas[] = 'Fecha: '.$datos['fecha']?->format('d/m/Y H:i');
        $lineas[] = 'Cliente: '.($datos['cliente'] ?: 'Sin cliente');

        if ($datos['telefono']) {
            $lineas[] = 'Tel: '.$datos['telefono'];
        }

        if ($datos['descripcion']) {
            $lineas[] = 'Desc: '.$datos['descripcion'];
        }

        $lineas[] = str_repeat('-', self::ANCHO);

        foreach ($datos['lineas'] as $linea) {
            $lineas[] = $linea['cantidad'].'x '.$linea['producto'].' ['.$this->etiquetaEntrega($linea['tipo_entrega']).']';

            if ($linea['nota']) {
                $lineas[] = '   > '.$linea['nota'];
            }
        }

        if ($datos['notas']) {
            $lineas[] = str_repeat('-', self::ANCHO);
            $lineas[] = 'Notas: '.$datos['notas'];
        }

        $lineas[] = str_repeat('-', self::ANCHO);

        return implode("\n", $lineas)."\n\n\n";
    }

    /**
     * Texto plano del ticket de venta.
     */
    public function textoVenta(Comanda $comanda): string
    {
        $datos = $this->ticketVenta($comanda);
        $lineas = [];
        $lineas[] = $this->centrar($datos['negocio']['nombre']);

        if ($datos['negocio']['direccion']) {
            $lineas[] = $this->centrar($datos['negocio']['direccion']);
        }

        if ($datos['negocio']['telefono']) {
            $lineas[] = $this->centrar('Tel: '.$datos['negocio']['telefono']);
        }

        $lineas[] = str_repeat('=', self::ANCHO);
        $lineas[] = 'Ticket #'.str_pad((string) $datos['numero'], 3, '0', STR_PAD_LEFT);
        $lineas[] = 'Fecha: '.$datos['fecha']?->format('d/m/Y H:i');
        $lineas[] = 'Cliente: '.($datos['cliente'] ?: 'Sin cliente');
        $lineas[] = str_repeat('-', self::ANCHO);

        foreach ($datos['lineas'] as $linea) {
            $izquierda = $linea['cantidad'].'x '.$linea['producto'];
            $derecha = '$ '.number_format($linea['subtotal_usd'], 2);
            $lineas[] = $this->fila($izquierda, $derecha);
        }

        $lineas[] = str_repeat('-', self::ANCHO);
        $lineas[] = $this->fila('TOTAL USD', '$ '.number_format($datos['total_usd'], 2));
        $lineas[] = $this->fila('TOTAL Bs', number_format($datos['total_ve'], 2, ',', '.'));
        $lineas[] = $this->fila('Tasa', number_format($datos['tasa'], 2, ',', '.'));

        foreach ($datos['pagos'] as $pago) {
            $lineas[] = $this->fila(strtoupper($pago['metodo']), '$ '.number_format($pago['monto_usd'], 2));
        }

        $lineas[] = str_repeat('=', self::ANCHO);
        $lineas[] = $this->centrar('¡Gracias por su compra!');

        return implode("\n", $lineas)."\n\n\n";
    }

    public function etiquetaEntrega(string $tipo): string
    {
        return match ($tipo) {
            'comer_aqui' => 'Comer aquí',
            'llevar' => 'Llevar',
            'delivery' => 'Delivery',
            default => $tipo,
        };
    }

    private function centrar(string $texto): string
    {
        $texto = mb_substr($texto, 0, self::ANCHO);
        $espacios = max(0, (int) floor((self::ANCHO - mb_strlen($texto)) / 2));

        return str_repeat(' ', $espacios).$texto;
    }

    private function fila(string $izquierda, string $derecha): string
    {
        $espacios = max(1, self::ANCHO - mb_strlen($izquierda) - mb_strlen($derecha));

        return mb_substr($izquierda, 0, self::ANCHO - mb_strlen($derecha) - 1).str_repeat(' ', $espacios).$derecha;
    }
}
