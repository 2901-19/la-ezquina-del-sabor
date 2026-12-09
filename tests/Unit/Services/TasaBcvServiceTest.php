<?php

namespace Tests\Unit\Services;

use App\Models\Configuracion;
use App\Services\TasaBcvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TasaBcvServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_usa_la_tasa_configurada_en_base_de_datos(): void
    {
        Configuracion::guardar('tasa_bcv', '912.50');

        $this->assertSame(912.50, (new TasaBcvService)->getTasaActual());
    }

    public function test_usa_el_fallback_unico_cuando_no_hay_tasa_configurada(): void
    {
        Configuracion::query()->delete();
        config(['negocio.tasa_bcv_fallback' => 750.25]);

        $this->assertSame(750.25, (new TasaBcvService)->getTasaActual());
    }

    public function test_ignora_valores_invalidos_y_usa_el_fallback(): void
    {
        Configuracion::guardar('tasa_bcv', 'no-es-numero');
        config(['negocio.tasa_bcv_fallback' => 800.00]);

        $this->assertSame(800.00, (new TasaBcvService)->getTasaActual());
    }

    public function test_calcular_bs_usa_la_tasa_indicada_o_la_actual(): void
    {
        Configuracion::guardar('tasa_bcv', '100');

        $service = new TasaBcvService;

        $this->assertEqualsWithDelta(550.00, $service->calcularBs(5.50), 0.001);
        $this->assertEqualsWithDelta(300.00, $service->calcularBs(5.50, 54.545454), 0.001);
    }

    public function test_actualizar_desde_api_persiste_la_tasa(): void
    {
        Configuracion::guardar('tasa_bcv', '100');
        Http::fake([
            '*' => Http::response(['data' => ['price' => 950.75]], 200),
        ]);

        $resultado = (new TasaBcvService)->actualizarDesdeApi();

        $this->assertSame(950.75, $resultado);
        $this->assertSame(950.75, (new TasaBcvService)->getTasaActual());
    }

    public function test_actualizar_desde_api_sin_conexion_conserva_la_tasa(): void
    {
        Configuracion::guardar('tasa_bcv', '100');
        Http::fake(['*' => Http::response(null, 500)]);

        $this->assertNull((new TasaBcvService)->actualizarDesdeApi());
        $this->assertSame(100.00, (new TasaBcvService)->getTasaActual());
    }
}
