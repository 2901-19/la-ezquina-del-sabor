<?php

namespace App\Services;

use App\Models\Comanda;
use App\Models\Impresion;
use App\Models\Jornada;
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

    public function encolarVenta(Comanda $comanda, ?int $usuarioId = null): ?Impresion
    {
        return $this->encolarDocumento(
            $this->tickets->documentoVenta($comanda),
            'venta',
            $comanda,
            'caja',
            $usuarioId,
        );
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
     * Reimpresión: mismo snapshot, con sello DUPLICADO.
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
        $consulta = Impresion::query()->pendientes()->with('comanda');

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
