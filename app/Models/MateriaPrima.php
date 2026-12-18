<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MateriaPrima extends Model
{
    use SoftDeletes;

    protected $table = 'materias_primas';

    protected $fillable = ['nombre', 'unidad_medida', 'stock_actual', 'stock_minimo', 'costo_unitario_usd', 'unidades_por_paquete', 'ultima_actualizacion'];

    protected $casts = ['ultima_actualizacion' => 'date', 'unidades_por_paquete' => 'decimal:2'];

    public function recetaDetalles(): HasMany
    {
        return $this->hasMany(RecetaDetalle::class);
    }

    public function compraDetalles(): HasMany
    {
        return $this->hasMany(CompraDetalle::class);
    }

    public function movimientosInventario(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class);
    }
}
