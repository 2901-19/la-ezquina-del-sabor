<?php

namespace Tests\Feature\Sistema;

use App\Models\Configuracion;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use App\Reports\PdfReporte;
use App\Services\PrecioService;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);
        $permisos = collect(['configurar', 'ver_inventario'])->map(fn (string $codigo) => Permiso::create([
            'codigo' => $codigo,
            'descripcion' => $codigo,
            'modulo' => 'Sistema',
        ]));
        $role->permisos()->sync($permisos->pluck('id'));

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'admin',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Admin',
            'activo' => true,
        ]);

        Configuracion::guardar('nombre_negocio', 'La Esquina del Sabor');
        Configuracion::guardar('telefono_negocio', '0424-1234567');
        Configuracion::guardar('direccion_negocio', 'Av. Principal');
        Configuracion::guardar('impresora_nombre', 'EPSON TM-T20');
        Configuracion::guardar('params_precios', '{"margen_default":40}');
    }

    public function test_el_precio_usa_el_margen_por_defecto_configurado(): void
    {
        $producto = Producto::create([
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'margen',
            'costo_usd' => 10,
            'margen_ganancia' => 0,
            'precio_usd' => 0,
            'es_combo' => false,
            'activo' => true,
        ]);

        $precio = app(PrecioService::class)->getPrecio($producto, 100);

        $this->assertSame(14.0, $precio['precio_usd']);
        $this->assertSame(1400.0, $precio['precio_bs']);
        $this->assertSame(40.0, $precio['margen_aplicado']);
    }

    public function test_el_precio_usa_el_margen_del_producto_si_esta_definido(): void
    {
        $producto = Producto::create([
            'nombre' => 'Perro',
            'tipo_precio' => 'margen',
            'costo_usd' => 10,
            'margen_ganancia' => 50,
            'precio_usd' => 0,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->assertSame(15.0, app(PrecioService::class)->getPrecio($producto, 100)['precio_usd']);
    }

    public function test_el_ticket_de_prueba_incluye_los_datos_del_negocio(): void
    {
        $texto = app(TicketService::class)->textoPrueba();

        $this->assertStringContainsString('La Esquina del Sabor', $texto);
        $this->assertStringContainsString('0424-1234567', $texto);
        $this->assertStringContainsString('Av. Principal', $texto);
        $this->assertStringContainsString('EPSON TM-T20', $texto);
        $this->assertStringContainsString('PRUEBA DE IMPRESION', $texto);

        foreach (explode("\n", trim($texto)) as $linea) {
            $this->assertLessThanOrEqual(app(TicketService::class)->ancho(), mb_strlen($linea));
        }
    }

    public function test_endpoint_de_ticket_de_prueba(): void
    {
        $this->actingAs($this->user)
            ->get('/sistema/configuracion/ticket-prueba')
            ->assertStatus(200)
            ->assertSee('PRUEBA DE IMPRESION');
    }

    public function test_actualizar_tasa_guarda_la_tasa_y_su_fecha(): void
    {
        $this->actingAs($this->user)
            ->putJson('/sistema/configuracion/tasa', ['tasa_bcv' => 950])
            ->assertStatus(200)
            ->assertJsonPath('data.tasa_bcv', 950);

        $this->assertSame('950', Configuracion::obtener('tasa_bcv'));
        $this->assertNotNull(Configuracion::obtener('tasa_bcv_actualizada_en'));
    }

    public function test_actualizar_precios_guarda_el_margen_default(): void
    {
        $this->actingAs($this->user)
            ->putJson('/sistema/configuracion/precios', ['margen_default' => 35])
            ->assertStatus(200);

        $this->assertEqualsWithDelta(35.0, json_decode(Configuracion::obtener('params_precios'), true)['margen_default'], 0.001);
    }

    public function test_el_formulario_de_ajustes_envia_todos_los_campos_que_el_controlador_exige(): void
    {
        $html = $this->actingAs($this->user)->get('/sistema/configuracion')->assertStatus(200)->getContent();

        $campos = [
            'tasa_bcv', 'nombre_negocio', 'telefono_negocio', 'direccion_negocio',
            'impresora_tipo', 'impresora_nombre', 'impresora_equipo', 'impresora_puerto',
            'impresora_host', 'impresora_puerto_red', 'ancho_papel',
            'regla_puntos', 'puntos_valor_usd', 'margen_default',
        ];

        foreach ($campos as $campo) {
            $this->assertMatchesRegularExpression(
                '/name="'.preg_quote($campo, '/').'"/',
                $html,
                "el formulario no envía {$campo}: Guardar configuración daría 422"
            );
        }

        $this->assertSame(5, substr_count($html, 'class="ajax-form"'));
    }

    public function test_cada_modulo_se_actualiza_sin_tocar_los_demas(): void
    {
        Configuracion::guardar('tasa_bcv', 818);
        Configuracion::guardar('impresora_tipo', 'ninguna');
        Configuracion::guardar('regla_puntos', 1);
        Configuracion::guardar('puntos_valor_usd', 0.1);

        $this->actingAs($this->user)->putJson('/sistema/configuracion/datos-negocio', [
            'nombre_negocio' => 'Sabor del Centro',
            'telefono_negocio' => '0414-9999999',
            'direccion_negocio' => 'Calle Nueva',
        ])->assertStatus(200);

        $this->assertSame('Sabor del Centro', Configuracion::obtener('nombre_negocio'));
        $this->assertSame('818', Configuracion::obtener('tasa_bcv'));
        $this->assertSame('ninguna', Configuracion::obtener('impresora_tipo'));
        $this->assertSame('1', Configuracion::obtener('regla_puntos'));

        $this->actingAs($this->user)->putJson('/sistema/configuracion/puntos', [
            'regla_puntos' => 2,
            'puntos_valor_usd' => 0.25,
        ])->assertStatus(200);

        $this->assertSame('2', Configuracion::obtener('regla_puntos'));
        $this->assertSame('0.25', Configuracion::obtener('puntos_valor_usd'));
        $this->assertSame('Sabor del Centro', Configuracion::obtener('nombre_negocio'));
        $this->assertSame('818', Configuracion::obtener('tasa_bcv'));

        $this->actingAs($this->user)->putJson('/sistema/configuracion/precios', [
            'margen_default' => 35,
        ])->assertStatus(200);

        $this->assertEqualsWithDelta(35.0, json_decode(Configuracion::obtener('params_precios'), true)['margen_default'], 0.001);
        $this->assertSame('2', Configuracion::obtener('regla_puntos'));
    }

    public function test_cada_modulo_valida_solo_sus_campos(): void
    {
        $this->actingAs($this->user)
            ->putJson('/sistema/configuracion/datos-negocio', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('nombre_negocio');

        $this->actingAs($this->user)
            ->putJson('/sistema/configuracion/tasa', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tasa_bcv');

        $this->actingAs($this->user)
            ->putJson('/sistema/configuracion/impresora', ['impresora_tipo' => 'invalida'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('impresora_tipo');

        $this->actingAs($this->user)
            ->putJson('/sistema/configuracion/puntos', ['regla_puntos' => -1, 'puntos_valor_usd' => -0.5])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['regla_puntos', 'puntos_valor_usd']);
    }

    public function test_los_endpoints_de_configuracion_requieren_permiso(): void
    {
        $role = Role::create(['nombre' => 'Sin configurar', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);

        $this->actingAs($usuario)->putJson('/sistema/configuracion/datos-negocio', ['nombre_negocio' => 'X'])->assertStatus(403);
        $this->actingAs($usuario)->putJson('/sistema/configuracion/tasa', ['tasa_bcv' => 100])->assertStatus(403);
        $this->actingAs($usuario)->putJson('/sistema/configuracion/impresora', ['impresora_tipo' => 'ninguna'])->assertStatus(403);
        $this->actingAs($usuario)->putJson('/sistema/configuracion/precios', ['margen_default' => 30])->assertStatus(403);
        $this->actingAs($usuario)->putJson('/sistema/configuracion/puntos', ['regla_puntos' => 1, 'puntos_valor_usd' => 0.1])->assertStatus(403);
    }

    public function test_los_datos_del_negocio_se_reflejan_en_la_interfaz_y_los_tickets(): void
    {
        Configuracion::guardar('nombre_negocio', 'Sabor del Centro');
        Configuracion::guardar('telefono_negocio', '0414-1112233');
        Configuracion::guardar('direccion_negocio', 'Calle 5, Yaracuy');

        $this->get('/login')
            ->assertOk()
            ->assertSee('Sabor del Centro');

        $this->actingAs($this->user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Sabor del Centro');

        $texto = app(TicketService::class)->textoPrueba();
        $this->assertStringContainsString('Sabor del Centro', $texto);
        $this->assertStringContainsString('Telf: 0414-1112233', $texto);
        $this->assertStringContainsString('Calle 5, Yaracuy', $texto);

        $pdf = new PdfReporte('Ventas', ['Producto'], [['Hamburguesa']]);
        $pdf->SetCompression(false);
        $this->assertStringContainsString('Sabor del Centro', $pdf->generar());
    }

    public function test_el_formulario_de_ajustes_no_expone_el_campo_logo(): void
    {
        $html = $this->actingAs($this->user)->get('/sistema/configuracion')->assertStatus(200)->getContent();

        $this->assertStringNotContainsString('name="logo_path"', $html);
    }

    public function test_guardar_el_canal_de_impresion_desde_la_pantalla(): void
    {
        $this->actingAs($this->user)->putJson('/sistema/configuracion/impresora', [
            'impresora_tipo' => 'compartida',
            'impresora_nombre' => 'MPT-II',
            'impresora_equipo' => 'localhost',
            'ancho_papel' => '58',
        ])->assertStatus(200);

        $this->assertSame('compartida', Configuracion::obtener('impresora_tipo'));
        $this->assertSame('MPT-II', Configuracion::obtener('impresora_nombre'));

        $this->actingAs($this->user)->putJson('/sistema/configuracion/impresora', [
            'impresora_tipo' => 'ninguna',
        ])->assertStatus(200);

        $this->assertSame('ninguna', Configuracion::obtener('impresora_tipo'));
        $this->assertSame('La Esquina del Sabor', Configuracion::obtener('nombre_negocio'));
    }

    public function test_actualizar_configuracion_rechaza_margen_fuera_de_rango(): void
    {
        $this->actingAs($this->user)->putJson('/sistema/configuracion/precios', [
            'margen_default' => 150,
        ])->assertStatus(422)->assertJsonValidationErrors('margen_default');
    }

    public function test_ticket_de_prueba_requiere_permiso(): void
    {
        $role = Role::create(['nombre' => 'Sin permisos', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);

        $this->actingAs($usuario)
            ->get('/sistema/configuracion/ticket-prueba')
            ->assertStatus(403);
    }

    public function test_el_ticket_de_prueba_respeta_el_ancho_de_58_mm(): void
    {
        Configuracion::guardar('ancho_papel', '58');

        $ticket = app(TicketService::class);

        $this->assertSame(32, $ticket->ancho());
        $this->assertSame(58, $ticket->anchoMm());

        $texto = $ticket->textoPrueba();
        $this->assertStringContainsString('58 mm', $texto);

        foreach (explode("\n", trim($texto)) as $linea) {
            $this->assertLessThanOrEqual(32, mb_strlen($linea));
        }
    }
}
