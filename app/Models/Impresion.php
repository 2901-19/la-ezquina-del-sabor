<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Impresion extends Model
{
    public const TIPOS = ['comanda', 'adicional', 'venta', 'prueba'];

    public const DESTINOS = ['cocina', 'caja'];

    public const TRANSPORTES = ['compartida', 'red', 'serie', 'webserial', 'webbluetooth', 'manual', 'nulo'];

    public const ESTADOS = ['pendiente', 'impresa', 'error', 'cancelada', 'rezagado'];

    protected $table = 'impresiones';

    protected $fillable = [
        'tipo', 'comanda_id', 'usuario_id', 'documento', 'destino', 'transporte',
        'estado', 'intentos', 'ultimo_error', 'duplicado', 'impresa_at',
    ];

    protected $casts = [
        'documento' => 'array',
        'duplicado' => 'boolean',
        'intentos' => 'integer',
        'impresa_at' => 'datetime',
    ];

    public function comanda(): BelongsTo
    {
        return $this->belongsTo(Comanda::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    /**
     * @param  Builder<Impresion>  $consulta
     * @return Builder<Impresion>
     */
    public function scopePendientes(Builder $consulta): Builder
    {
        return $consulta->whereIn('estado', ['pendiente', 'error'])->orderBy('created_at');
    }

    public function esPendiente(): bool
    {
        return in_array($this->estado, ['pendiente', 'error'], true);
    }
}
