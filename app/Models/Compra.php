<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Compra extends Model
{
    use SoftDeletes;

    protected $table = 'compras';

    protected $fillable = ['fecha_compra', 'total', 'nota'];

    protected $casts = ['fecha_compra' => 'date'];

    public function compraDetalles(): HasMany
    {
        return $this->hasMany(CompraDetalle::class);
    }
}
