<?php

namespace App\Services;

use App\Models\Comanda;
use App\Models\ComandaDetalle;
use App\Models\Jornada;
use App\Models\Producto;
use App\Models\TarjetaRegalo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ComandaService
{
    /**
     * Crea la comanda con sus líneas de forma atómica y asigna el correlativo
     * de la jornada bloqueando la fila para evitar números repetidos.
     */
    public function crearComandaConLineas(array $data, array $lineas): Comanda
    {
        return DB::transaction(function () use ($data, $lineas) {
            $jornada = Jornada::where('estado', 'abierta')
                ->lockForUpdate()
                ->first();

            if (! $jornada) {
                throw ValidationException::withMessages([
                    'jornada' => 'No hay jornada abierta. Debe abrir una jornada antes de crear comandas.',
                ]);
            }

            $tasa = app(TasaBcvService::class)->getTasaActual();

            $comanda = Comanda::create([
                'jornada_id' => $jornada->id,
                'cliente_id' => $data['cliente_id'] ?? null,
                'usuario_id' => auth()->id(),
                'tasa_bcv_aplicada' => $tasa,
                'numero_correlativo_diario' => $this->siguienteCorrelativo($jornada),
                'nombre_cliente_temporal' => $data['nombre_cliente_temporal'] ?? null,
                'telefono_delivery' => $data['telefono_delivery'] ?? null,
                'es_delivery' => (bool) ($data['es_delivery'] ?? false),
                'notas_generales' => $data['notas_generales'] ?? null,
                'estado_comanda' => 'montar',
                'total_usd' => 0,
                'total_ve' => 0,
            ]);

            foreach ($lineas as $linea) {
                $this->agregarProducto(
                    $comanda,
                    (int) $linea['producto_id'],
                    (int) $linea['cantidad'],
                    $linea['nota'] ?? null
                );
            }

            $this->calcularTotales($comanda, $tasa);

            return $comanda->fresh(['comandaDetalles.producto']);
        });
    }

    /**
     * Contador real de la jornada: se incrementa siempre, así que borrar una
     * comanda no reutiliza su número. La fila de la jornada ya viene bloqueada.
     */
    public function siguienteCorrelativo(Jornada $jornada): int
    {
        $jornada->increment('ultimo_numero_comanda');

        return (int) $jornada->fresh()->ultimo_numero_comanda;
    }

    public function agregarProducto(Comanda $comanda, int $productoId, int $cantidad, ?string $nota): ComandaDetalle
    {
        $producto = Producto::findOrFail($productoId);

        return ComandaDetalle::create([
            'comanda_id' => $comanda->id,
            'producto_id' => $productoId,
            'cantidad' => $cantidad,
            'precio_unitario_usd' => $producto->precio_usd,
            'entregado' => false,
            'nota_producto' => $nota,
        ]);
    }

    /**
     * Transiciones permitidas. `cerrada` exige pago registrado (FR-013).
     *
     * @var array<string, array<int, string>>
     */
    private const TRANSICIONES = [
        'montar' => ['entrega'],
        'entrega' => ['cobrar'],
        'cobrar' => ['cerrada'],
        'cerrada' => [],
    ];

    public function cambiarEstado(Comanda $comanda, string $nuevoEstado): Comanda
    {
        $estadoActual = $comanda->estado_comanda;

        if (! in_array($nuevoEstado, self::TRANSICIONES[$estadoActual] ?? [], true)) {
            throw ValidationException::withMessages([
                'estado' => "No se puede pasar de '{$estadoActual}' a '{$nuevoEstado}'.",
            ]);
        }

        if (! Jornada::where('estado', 'abierta')->exists()) {
            throw ValidationException::withMessages([
                'jornada' => 'No hay jornada abierta para mover la comanda.',
            ]);
        }

        if ($nuevoEstado === 'cerrada' && ! $comanda->pagos()->exists()) {
            throw ValidationException::withMessages([
                'estado' => 'La comanda debe estar cobrada antes de cerrarse.',
            ]);
        }

        return DB::transaction(function () use ($comanda, $estadoActual, $nuevoEstado) {
            $faltantes = [];

            if ($estadoActual === 'montar' && $nuevoEstado === 'entrega') {
                $faltantes = app(StockService::class)->descontarPorComanda($comanda);
            }

            $comanda->update(['estado_comanda' => $nuevoEstado]);

            $comanda->setAttribute('faltantes_stock', $faltantes);

            return $comanda;
        });
    }

    private function exigirJornadaAbierta(): void
    {
        if (! Jornada::where('estado', 'abierta')->exists()) {
            throw ValidationException::withMessages([
                'jornada' => 'No hay una jornada abierta para esta operación.',
            ]);
        }
    }

    /**
     * Registra el cobro y cierra la comanda cuando ya está toda entregada
     * (FR-013). Si aún faltan entregas, queda en 'cobrar'.
     *
     * @param  array<int, array{metodo_pago: string, monto_usd: float, tarjeta_regalo_id?: int|null}>  $pagos
     */
    public function cobrar(Comanda $comanda, array $pagos): Comanda
    {
        return DB::transaction(function () use ($comanda, $pagos) {
            $comanda = Comanda::whereKey($comanda->id)->lockForUpdate()->firstOrFail();

            if ($comanda->estado_comanda === 'anulada') {
                throw ValidationException::withMessages([
                    'comanda' => 'La comanda está anulada y no se puede cobrar.',
                ]);
            }

            $this->exigirJornadaAbierta();

            $pagoService = app(PagoService::class);
            $saldo = $pagoService->saldoPendiente($comanda);

            if ($saldo <= 0) {
                throw ValidationException::withMessages([
                    'pagos' => 'La comanda ya está completamente pagada.',
                ]);
            }

            // Se permiten pagos parciales (varios métodos); la comanda cierra
            // solo cuando el saldo llega a cero y todo está entregado.
            app(StockService::class)->descontarPorComanda($comanda);

            // Tarjetas de regalo: se redime el saldo y el pago se registra por
            // el monto realmente cubierto. Ningún pago puede superar el saldo
            // pendiente: se guarda lo aplicado y el cambio queda en la UI.
            $saldoRestante = $saldo;

            $pagos = collect($pagos)->map(function (array $pago) use (&$saldoRestante) {
                $monto = round((float) $pago['monto_usd'], 2);

                if (! empty($pago['tarjeta_regalo_id'])) {
                    $tarjeta = TarjetaRegalo::whereKey($pago['tarjeta_regalo_id'])
                        ->lockForUpdate()
                        ->firstOrFail();

                    $monto = app(TarjetaRegaloService::class)
                        ->redimir($tarjeta, min($monto, $saldoRestante));
                }

                $aplicado = round(min($monto, $saldoRestante), 2);

                if ($aplicado <= 0) {
                    throw ValidationException::withMessages([
                        'pagos' => 'Los pagos superan el saldo pendiente de la comanda.',
                    ]);
                }

                $pago['monto_usd'] = $aplicado;
                $saldoRestante = round($saldoRestante - $aplicado, 2);

                return $pago;
            })->all();

            $pagoService->registrar($comanda, $pagos);

            // Fidelización: los puntos se acumulan una sola vez por comanda,
            // cuando el saldo queda en cero y hay cliente registrado.
            $cliente = $comanda->cliente;
            $saldoTrasPagos = $pagoService->saldoPendiente($comanda->fresh());

            if ($cliente && $saldoTrasPagos <= 0) {
                $yaAcumulado = $cliente->historialPuntos()
                    ->where('comanda_id', $comanda->id)
                    ->where('tipo_operacion', 'acumulacion')
                    ->exists();

                if (! $yaAcumulado) {
                    // La porción pagada con tarjeta de regalo no genera puntos:
                    // la tarjeta se compró con puntos y sería cashback reciclado.
                    $pagadoConTarjeta = (float) $comanda->pagos()
                        ->whereNotNull('tarjeta_regalo_id')
                        ->sum('monto_usd');

                    $basePuntos = round(max(0, (float) $comanda->total_usd - $pagadoConTarjeta), 2);

                    app(PuntosService::class)->acumularPuntos(
                        $cliente,
                        $basePuntos,
                        $comanda,
                        'Compra #'.$comanda->numero_correlativo_diario
                    );
                }
            }

            $montoCredito = round((float) collect($pagos)
                ->where('metodo_pago', 'credito')
                ->sum('monto_usd'), 2);

            if ($montoCredito > 0) {
                app(CreditoService::class)->crearCredito([
                    'comanda_id' => $comanda->id,
                    'cliente_id' => $comanda->cliente_id,
                    'monto_total_usd' => $montoCredito,
                ]);
            }

            $todasEntregadas = ! $comanda->comandaDetalles()->where('entregado', false)->exists();
            $saldoRestante = $pagoService->saldoPendiente($comanda->fresh());

            $comanda->update([
                'estado_comanda' => $todasEntregadas ? 'cerrada' : 'cobrar',
            ]);

            $comanda = $comanda->fresh(['comandaDetalles.producto', 'pagos']);

            AuditoriaService::registrarAccion('cobrar_comanda', $comanda, [
                'pagos' => collect($pagos)->map(fn ($p) => [
                    'metodo_pago' => $p['metodo_pago'] ?? null,
                    'monto_usd' => $p['monto_usd'] ?? null,
                ])->all(),
            ]);

            return $comanda;
        });
    }

    /**
     * Edita una comanda: agrega productos siempre; quita o modifica líneas
     * solo si no están entregadas. El cliente no se puede cambiar.
     *
     * @param  array<int, array{id?: int|null, producto_id: int, cantidad: int, nota?: string|null}>  $lineas
     */
    public function editar(Comanda $comanda, array $data, array $lineas): Comanda
    {
        return DB::transaction(function () use ($comanda, $data, $lineas) {
            $comanda = Comanda::whereKey($comanda->id)->lockForUpdate()->firstOrFail();

            if ($comanda->estado_comanda === 'anulada') {
                throw ValidationException::withMessages([
                    'comanda' => 'No se puede editar una comanda anulada.',
                ]);
            }

            if ($comanda->estado_comanda === 'cerrada') {
                throw ValidationException::withMessages([
                    'comanda' => 'La comanda está cerrada: solo se puede ver o imprimir.',
                ]);
            }

            $this->exigirJornadaAbierta();

            $existentes = $comanda->comandaDetalles()->get()->keyBy('id');
            $idsEnviados = collect($lineas)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

            $stock = app(StockService::class);
            // Solo se reconcilia si hay salidas asociadas a cada línea. Las
            // comandas con salidas legadas (sin comanda_detalle_id) ya se
            // descontaron a nivel comanda y no se pueden ajustar por línea.
            $stockDescontado = $stock->puedeReconciliarPorDetalle($comanda);

            // Quitar líneas: solo las no entregadas.
            foreach ($existentes as $detalle) {
                if (in_array((int) $detalle->id, $idsEnviados, true)) {
                    continue;
                }

                if ($detalle->entregado) {
                    throw ValidationException::withMessages([
                        'lineas' => 'No puedes quitar un producto ya entregado.',
                    ]);
                }

                if ($stockDescontado) {
                    $stock->revertirDetalle($detalle);
                }

                $detalle->delete();
            }

            foreach ($lineas as $linea) {
                $id = isset($linea['id']) ? (int) $linea['id'] : null;

                if ($id) {
                    $detalle = $existentes->get($id);

                    if (! $detalle) {
                        throw ValidationException::withMessages([
                            'lineas' => 'Una de las líneas no pertenece a la comanda.',
                        ]);
                    }

                    $cambios = [
                        'cantidad' => (int) $linea['cantidad'],
                        'nota_producto' => $linea['nota'] ?? null,
                    ];

                    $cambiaAlgo = (int) $detalle->cantidad !== $cambios['cantidad']
                        || (string) $detalle->nota_producto !== (string) $cambios['nota_producto'];

                    if ($detalle->entregado) {
                        if ($cambiaAlgo) {
                            throw ValidationException::withMessages([
                                'lineas' => 'No puedes modificar un producto ya entregado.',
                            ]);
                        }

                        continue;
                    }

                    $detalle->update($cambios);

                    continue;
                }

                $this->agregarProducto(
                    $comanda,
                    (int) $linea['producto_id'],
                    (int) $linea['cantidad'],
                    $linea['nota'] ?? null
                );
            }

            if (! $comanda->comandaDetalles()->exists()) {
                throw ValidationException::withMessages([
                    'lineas' => 'La comanda debe tener al menos un producto.',
                ]);
            }

            if (array_key_exists('notas_generales', $data)) {
                $comanda->update(['notas_generales' => $data['notas_generales']]);
            }

            $cambiosComanda = [];
            if (array_key_exists('es_delivery', $data)) {
                $cambiosComanda['es_delivery'] = (bool) $data['es_delivery'];
            }
            if (array_key_exists('telefono_delivery', $data)) {
                $cambiosComanda['telefono_delivery'] = $data['telefono_delivery'];
            }
            if ($cambiosComanda !== []) {
                $comanda->update($cambiosComanda);
            }

            // Si el stock ya se descontó, se reconcilia el consumo de las
            // líneas nuevas o con cantidad modificada.
            if ($stockDescontado) {
                foreach ($comanda->comandaDetalles()->get() as $detalle) {
                    $stock->sincronizarDetalle($detalle);
                }
            }

            $this->calcularTotales($comanda, (float) $comanda->tasa_bcv_aplicada);

            $pagado = app(PagoService::class)->totalPagado($comanda);
            $total = round((float) $comanda->fresh()->total_usd, 2);

            if ($total < $pagado) {
                throw ValidationException::withMessages([
                    'lineas' => 'El nuevo total ($ '.number_format($total, 2, ',', '.').') no puede ser menor a lo ya pagado ($ '.number_format($pagado, 2, ',', '.').').',
                ]);
            }

            $comanda = $comanda->fresh(['comandaDetalles.producto', 'pagos']);

            AuditoriaService::registrarAccion('editar_comanda', $comanda, [
                'total_usd' => (float) $comanda->total_usd,
                'lineas' => $comanda->comandaDetalles->count(),
            ]);

            return $comanda;
        });
    }

    /**
     * Anula una comanda sin cobros y sin productos entregados. Devuelve al
     * stock lo consumido y conserva el número (no se reutiliza).
     */
    public function anular(Comanda $comanda): Comanda
    {
        return DB::transaction(function () use ($comanda) {
            $comanda = Comanda::whereKey($comanda->id)->lockForUpdate()->firstOrFail();

            if ($comanda->estado_comanda === 'anulada') {
                throw ValidationException::withMessages([
                    'comanda' => 'La comanda ya está anulada.',
                ]);
            }

            $this->exigirJornadaAbierta();

            if ($comanda->estado_comanda === 'cerrada') {
                throw ValidationException::withMessages([
                    'comanda' => 'No se puede anular una comanda cerrada.',
                ]);
            }

            if ($comanda->pagos()->exists()) {
                throw ValidationException::withMessages([
                    'comanda' => 'No se puede anular una comanda con pagos registrados.',
                ]);
            }

            if ($comanda->comandaDetalles()->where('entregado', true)->exists()) {
                throw ValidationException::withMessages([
                    'comanda' => 'No se puede anular una comanda con productos entregados.',
                ]);
            }

            app(StockService::class)->revertirPorComanda($comanda);

            $comanda->update(['estado_comanda' => 'anulada']);

            // Lo que todavía no salió por la impresora no debe salir: una comanda
            // anulada que llega a cocina es comida tirada a la basura.
            app(ImpresionService::class)->cancelarPendientes($comanda);

            AuditoriaService::registrarAccion('anular_comanda', $comanda, [
                'numero' => (int) $comanda->numero_correlativo_diario,
                'total_usd' => (float) $comanda->total_usd,
            ]);

            return $comanda->fresh(['comandaDetalles.producto', 'pagos']);
        });
    }

    public function marcarLineaEntregada(Comanda $comanda, ComandaDetalle $linea): ComandaDetalle
    {
        if ((int) $linea->comanda_id !== (int) $comanda->id) {
            throw ValidationException::withMessages([
                'linea' => 'La línea no pertenece a la comanda.',
            ]);
        }

        $this->exigirJornadaAbierta();

        if (! $linea->entregado) {
            $linea->update([
                'entregado' => true,
                'fecha_entrega' => now(),
            ]);
        }

        // La comanda se cierra cuando todos sus productos fueron entregados.
        // El cobro es independiente: si queda saldo, todavía se puede cobrar.
        $comanda->refresh();
        $todasEntregadas = ! $comanda->comandaDetalles()->where('entregado', false)->exists();

        if ($todasEntregadas) {
            $comanda->update(['estado_comanda' => 'cerrada']);
        } elseif ($comanda->estado_comanda === 'montar') {
            $comanda->update(['estado_comanda' => 'entrega']);
        }

        return $linea;
    }

    public function calcularTotales(Comanda $comanda, float $tasaBcv): void
    {
        $totalUsd = $comanda->comandaDetalles()->sum(DB::raw('cantidad * precio_unitario_usd'));

        $comanda->update([
            'total_usd' => round((float) $totalUsd, 2),
            'total_ve' => round((float) $totalUsd * $tasaBcv, 2),
        ]);
    }
}
