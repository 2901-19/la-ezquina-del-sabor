<?php

namespace App\Services;

use App\Models\Configuracion;

class TasaBcvService
{
    /**
     * Tasa vigente: la configurada por el negocio o, si no existe, el único
     * fallback declarado en config/negocio.php.
     */
    public function getTasaActual(): float
    {
        $tasaDb = Configuracion::obtener('tasa_bcv');

        if (is_numeric($tasaDb) && (float) $tasaDb > 0) {
            return (float) $tasaDb;
        }

        return (float) config('negocio.tasa_bcv_fallback');
    }

    public function calcularBs(float $usd, ?float $tasa = null): float
    {
        return $usd * ($tasa ?? $this->getTasaActual());
    }
}
