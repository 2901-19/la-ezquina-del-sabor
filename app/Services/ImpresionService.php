<?php

namespace App\Services;

use App\Models\Comanda;
use App\Models\ComandaDetalle;
use App\Models\Configuracion;
use App\Models\Impresion;
use App\Models\Jornada;
use App\Models\Pago;
use App\Services\Impresion\ImpresionFallo;
use App\Services\Impresion\ImpresoraCompartida;
use App\Services\Impresion\PuertoSerie;
use App\Services\Impresion\RedImpresora;
use App\Services\Impresion\TransporteImpresion;
use App\Services\Impresion\TransporteNulo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cola de impresión: deja constancia de lo que debe salir por la impresora y de
 * lo que ya salió. Encolar nunca interrumpe la operación del recepcionista: si
 * la cola falla, se registra en el log y la comanda sigue su curso.
 */
class ImpresionService
{
    public function __construct(private TicketService $tickets) {}

    /**
     * @return Impresion|null null si la cola falló (queda en el log)
     */
    public function encolarCocina(Comanda $comanda, bool $adicional = false, ?int $usuarioId = null): ?Impresion
    {
        return $this->encolarDocumento(
            $this->tickets->documentoCocina($comanda),
            $adicional ? 'adicional' : 'comanda',
            $comanda,
            'cocina',
            $usuarioId,
        );
    }

    public function encolarVenta(Comanda $comanda, ?Pago $pago = null, ?int $usuarioId = null): ?Impresion
    {
        $documento = $pago !== null && ! $this->tickets->ventaSaldada($comanda)
            ? $this->tickets->documentoAbono($comanda, $pago)
            : $this->tickets->documentoVenta($comanda);

        return $this->encolarDocumento(
            $documento,
            'venta',
            $comanda,
            'caja',
            $usuarioId,
        );
    }

    /**
     * Encola e imprime en el mismo request: el camino normal del módulo.
     */
    public function imprimirCocina(Comanda $comanda, bool $adicional = false, ?int $usuarioId = null): ?Impresion
    {
        $impresion = $this->encolarCocina($comanda, $adicional, $usuarioId);

        return $impresion === null ? null : $this->enviarAhora($impresion);
    }

    public function imprimirVenta(Comanda $comanda, ?Pago $pago = null, ?int $usuarioId = null): ?Impresion
    {
        $impresion = $this->encolarVenta($comanda, $pago, $usuarioId);

        return $impresion === null ? null : $this->enviarAhora($impresion);
    }

    /**
     * @return array{estado: string, numero: int|null, motivo: string|null}
     */
    public function resumen(?Impresion $impresion): array
    {
        if ($impresion === null) {
            return ['estado' => 'no_encolada', 'numero' => null, 'motivo' => 'La cola de impresión no está disponible.'];
        }

        $motivo = match ($impresion->estado) {
            'impresa' => null,
            'pendiente' => 'Sin canal de impresión configurado.',
            default => $impresion->ultimo_error,
        };

        return ['estado' => $impresion->estado, 'numero' => (int) $impresion->id, 'motivo' => $motivo];
    }

    /**
     * Frase de aviso para la pantalla: la caja tiene que saber si el papel salió,
     * porque si no salió alguien tiene que ir a decírselo a cocina.
     */
    public function mensaje(?Impresion $impresion, string $etiqueta = 'ticket'): string
    {
        if ($impresion === null) {
            return "AVISO: no se pudo encolar el {$etiqueta}.";
        }

        return match ($impresion->estado) {
            'impresa' => "El {$etiqueta} salió por la impresora.",
            'pendiente' => "AVISO: el {$etiqueta} quedó pendiente (no hay canal de impresión).",
            default => "AVISO: no se pudo imprimir el {$etiqueta} ({$impresion->ultimo_error}).",
        };
    }

    /**
     * Líneas que cocina aún no tiene en el papel (§5.2): las nuevas, las que
     * crecieron y las que cambiaron de tipo de consumo. Una comanda a la que
     * todavía no salió ni el ticket base también devuelve todo, porque el
     * snapshot encolarado no incluye lo que se agregó después.
     *
     * @return list<array{detalle: ComandaDetalle, cantidad: int}>
     */
    public function lineasPendientes(Comanda $comanda): array
    {
        $comanda->loadMissing('comandaDetalles.producto');
        $anotadas = $this->lineasAnotadas($comanda);
        $pendientes = [];

        foreach ($comanda->comandaDetalles as $detalle) {
            $anotada = $anotadas[(int) $detalle->id] ?? null;

            if ($anotada === null) {
                $pendientes[] = ['detalle' => $detalle, 'cantidad' => (int) $detalle->cantidad];

                continue;
            }

            if ($anotada['tipo_entrega'] !== (string) $detalle->tipo_entrega) {
                // Cambió de bloque: cocina necesita la línea completa otra vez.
                $pendientes[] = ['detalle' => $detalle, 'cantidad' => (int) $detalle->cantidad];

                continue;
            }

            $falta = (int) $detalle->cantidad - $anotada['cantidad'];

            if ($falta > 0) {
                $pendientes[] = ['detalle' => $detalle, 'cantidad' => $falta];
            }
        }

        return $pendientes;
    }

    /**
     * @return array<int, array{cantidad: int, tipo_entrega: string}>
     */
    private function lineasAnotadas(Comanda $comanda): array
    {
        $canceladas = ['cancelada'];

        $acumuladas = [];

        $trabajos = Impresion::query()
            ->where('comanda_id', $comanda->id)
            ->whereIn('tipo', ['comanda', 'adicional'])
            ->where('duplicado', false)
            ->whereNotIn('estado', $canceladas)
            ->orderBy('id')
            ->get();

        foreach ($trabajos as $trabajo) {
            foreach ($trabajo->documento['lineas'] ?? [] as $linea) {
                if (($linea['tipo'] ?? null) !== 'item' || empty($linea['detalle_id'])) {
                    continue;
                }

                $id = (int) $linea['detalle_id'];
                $acumuladas[$id]['cantidad'] = ($acumuladas[$id]['cantidad'] ?? 0) + max(1, (int) ($linea['cantidad'] ?? 1));
                $acumuladas[$id]['tipo_entrega'] = (string) ($linea['tipo_entrega'] ?? '');
            }
        }

        return $acumuladas;
    }

    /**
     * Encola e imprime el ADICIONAL. Devuelve null si no hay nada nuevo: una
     * edición de notas o de una línea no entregada no debe escupir papel.
     */
    public function imprimirAdicional(Comanda $comanda, ?int $usuarioId = null): ?Impresion
    {
        $pendientes = $this->lineasPendientes($comanda);

        if ($pendientes === []) {
            return null;
        }

        $impresion = $this->encolarDocumento(
            $this->tickets->documentoAdicional($comanda, $pendientes),
            'adicional',
            $comanda,
            'cocina',
            $usuarioId,
        );

        return $impresion === null ? null : $this->enviarAhora($impresion);
    }

    public function encolarPrueba(?int $usuarioId = null): ?Impresion
    {
        return $this->encolarDocumento(
            $this->tickets->documentoPrueba(),
            'prueba',
            null,
            'caja',
            $usuarioId,
        );
    }

    /** Encolar el ticket de prueba y mandarlo al canal en el mismo request. */
    public function imprimirPrueba(?int $usuarioId = null): ?Impresion
    {
        $impresion = $this->encolarPrueba($usuarioId);

        return $impresion === null ? null : $this->enviarAhora($impresion);
    }

    /** Encola un documento ya construido (reimpresiones y tickets futuros). */
    public function encolarDocumento(
        DocumentoTicket $documento,
        string $tipo,
        ?Comanda $comanda,
        string $destino,
        ?int $usuarioId,
        bool $duplicado = false,
    ): ?Impresion {
        try {
            return Impresion::create([
                'tipo' => $tipo,
                'comanda_id' => $comanda?->id,
                'usuario_id' => $usuarioId ?? Auth::id(),
                'documento' => $documento->snapshot(),
                'destino' => $destino,
                'estado' => 'pendiente',
                'duplicado' => $duplicado,
            ]);
        } catch (Throwable $e) {
            Log::error('No se pudo encolar la impresión del ticket', [
                'tipo' => $tipo,
                'comanda_id' => $comanda?->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Reimpresión: copia del snapshot original con el sello DUPLICADO arriba. La
     * fila de origen no se toca: es la prueba de lo que salió la primera vez.
     */
    public function reimprimir(Impresion $origen): ?Impresion
    {
        $documento = DocumentoTicket::desdeSnapshot($origen->documento)
            ->sello('DUPLICADO '.now()->format('H:i'));

        return $this->encolarDocumento(
            $documento,
            $origen->tipo,
            $origen->comanda_id ? $origen->comanda : null,
            $origen->destino,
            Auth::id(),
            true,
        );
    }

    /**
     * @return Collection<int, Impresion>
     */
    public function pendientes(?Jornada $jornada = null): Collection
    {
        $consulta = Impresion::query()->pendientes()->with('comanda.jornada');

        if ($jornada) {
            $consulta->whereHas('comanda', fn ($q) => $q->where('jornada_id', $jornada->id));
        }

        return $consulta->get();
    }

    /**
     * @return Collection<int, Impresion>
     */
    public function historial(int $limite = 25): Collection
    {
        return Impresion::with('comanda', 'usuario')->latest('id')->limit($limite)->get();
    }

    public function texto(Impresion $impresion): string
    {
        return $this->tickets->textoDocumento(DocumentoTicket::desdeSnapshot($impresion->documento));
    }

    public function documento(Impresion $impresion): DocumentoTicket
    {
        return DocumentoTicket::desdeSnapshot($impresion->documento);
    }

    /**
     * Bytes listos para el puerto: se generan del snapshot, no de la comanda,
     * para que una reimprimión salga igual que la vez anterior.
     */
    public function bytes(Impresion $impresion): string
    {
        return $this->tickets->escposDocumento($this->documento($impresion));
    }

    /**
     * Canal configurado en Ajustes → Impresora. `impresora_tipo` manda; sin
     * canal definido devuelve el transporte nulo, que avisa en vez de abrir un
     * dispositivo inventado.
     */
    public function transporte(): TransporteImpresion
    {
        // `auto` es el estado de una instalación anterior a este módulo: no eligió
        // canal pero dejó un puerto definido. Elegir `ninguna` sí apaga la
        // impresora aunque el puerto siga en la tabla.
        $tipo = (string) Configuracion::obtener('impresora_tipo', 'auto');

        return match ($tipo) {
            'compartida' => new ImpresoraCompartida(
                (string) Configuracion::obtener('impresora_nombre', ''),
                (string) Configuracion::obtener('impresora_equipo', ''),
            ),
            'red' => new RedImpresora(
                (string) Configuracion::obtener('impresora_host', ''),
                (int) Configuracion::obtener('impresora_puerto_red', (string) RedImpresora::PUERTO_RAW),
            ),
            'serie' => new PuertoSerie((string) Configuracion::obtener('impresora_puerto', '')),
            // Instalaciones que solo definieron el puerto: siguen imprimiendo.
            'auto' => trim((string) Configuracion::obtener('impresora_puerto', '')) !== ''
                ? new PuertoSerie((string) Configuracion::obtener('impresora_puerto', ''))
                : new TransporteNulo,
            'ninguna' => new TransporteNulo,
            default => new TransporteNulo,
        };
    }

    /**
     * Encolado + intento en el mismo request: la comanda no espera al navegador
     * ni a un servicio. Si el canal falla, la fila queda en `error` con el
     * motivo y se puede reintentar desde la pantalla de impresora.
     */
    public function enviarAhora(Impresion $impresion): Impresion
    {
        $transporte = $this->transporte();

        // Sin canal elegido no hay nada que intentar: el trabajo espera, no
        // falla. Así la pantalla de impresora y el aviso del POS dicen la verdad.
        if ($transporte instanceof TransporteNulo) {
            return $impresion;
        }

        return $this->despachar($impresion, $transporte);
    }

    /**
     * Envía un trabajo y deja el resultado en la fila. No lanza excepciones: el
     * llamador (worker, botón de la pantalla) mira `estado`.
     */
    public function despachar(Impresion $impresion, TransporteImpresion $transporte): Impresion
    {
        // El papel de una jornada cerrada pertenece a otro día: sacarlo ahora
        // confunde a cocina más de lo que informa (§5.8).
        $jornada = $impresion->comanda?->jornada;

        if ($jornada !== null && $jornada->estado !== 'abierta') {
            return $this->marcarRezagado($impresion, $jornada);
        }

        try {
            $transporte->enviar($this->bytes($impresion));
        } catch (ImpresionFallo $e) {
            return $this->marcarError($impresion, $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Fallo inesperado al imprimir', ['impresion_id' => $impresion->id, 'error' => $e->getMessage()]);

            return $this->marcarError($impresion, $e->getMessage());
        }

        return $this->marcarImpresa($impresion, $transporte->identificador());
    }

    /**
     * La fila deja de estar pendiente: no se imprime y queda marcada con el
     * motivo, para que la pantalla lo diga en vez de reintentar para siempre.
     */
    public function marcarRezagado(Impresion $impresion, Jornada $jornada): Impresion
    {
        $motivo = 'La jornada del '.($jornada->fecha_apertura?->format('d/m/Y') ?? 'registro').' quedó cerrada; el papel es de otro día.';

        $impresion->update([
            'estado' => 'rezagado',
            'ultimo_error' => $motivo,
        ]);

        Log::info('Impresión rezagada por jornada cerrada', [
            'impresion_id' => $impresion->id,
            'jornada_id' => $jornada->id,
        ]);

        return $impresion;
    }

    public function marcarImpresa(Impresion $impresion, string $transporte): Impresion
    {
        $impresion->update([
            'estado' => 'impresa',
            'transporte' => $transporte,
            'impresa_at' => now(),
            'ultimo_error' => null,
        ]);

        return $impresion;
    }

    public function marcarError(Impresion $impresion, string $motivo): Impresion
    {
        $impresion->update([
            'estado' => 'error',
            'intentos' => $impresion->intentos + 1,
            'ultimo_error' => $motivo,
        ]);

        return $impresion;
    }

    public function reintentar(Impresion $impresion): Impresion
    {
        $impresion->update(['estado' => 'pendiente', 'ultimo_error' => null]);

        return $impresion;
    }

    /**
     * Una comanda anulada no debe salir por la impresora.
     */
    public function cancelarPendientes(Comanda $comanda): int
    {
        return Impresion::query()
            ->where('comanda_id', $comanda->id)
            ->whereIn('estado', ['pendiente', 'error'])
            ->update(['estado' => 'cancelada']);
    }
}
