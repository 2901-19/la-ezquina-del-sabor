<?php

namespace App\Services;

use App\Models\Configuracion;
use Illuminate\Support\Facades\Http;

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

    /**
     * Consulta la API y persiste la tasa. Pensado para una acción manual o
     * programada, nunca para el ciclo de una petición: el sistema debe operar
     * sin internet salvo para actualizar la tasa.
     */
    public function actualizarDesdeApi(): ?float
    {
        try {
            $response = Http::timeout(10)->get(config('negocio.tasa_bcv_api'));
            $precio = $response->json()['data']['price'] ?? null;

            if (is_numeric($precio) && (float) $precio > 0) {
                Configuracion::guardar('tasa_bcv', (string) $precio);

                return (float) $precio;
            }
        } catch (\Exception) {
            // Sin conexión: se conserva la tasa configurada.
        }

        return null;
    }

    public function calcularBs(float $usd, ?float $tasa = null): float
    {
        return $usd * ($tasa ?? $this->getTasaActual());
    }
}
