<?php

namespace Tests\Feature\Impresiones;

use App\Models\Comanda;
use App\Models\Configuracion;
use App\Models\Impresion;
use App\Models\Jornada;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\ImpresionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Reimpresión (plan §6.3): una copia del papel que ya salió, con sello DUPLICADO.
 * Reinterpretar la comanda hoy produciría un ticket distinto del que cocina está
 * preparando, y eso es peor que no reimprimir.
 */
class ReimpresionCocinaUiTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private ImpresionService $cola;

    private Producto $hamburguesa;

    private Producto $refresco;

    private string $puerto;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $role->permisos()->sync(collect(['crear_comanda', 'imprimir_comanda', 'editar_comanda', 'anular_comanda'])->map(
            fn (string $codigo) => Permiso::create(['codigo' => $codigo, 'descripcion' => $codigo, 'modulo' => 'Comandas'])->id,
        )->all());

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'caja1',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Caja 1',
            'activo' => true,
        ]);

        Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 818.00,
            'monto_inicial' => 100,
            'estado' => 'abierta',
        ]);

        $this->hamburguesa = Producto::create([
            'nombre' => 'Hamburguesa clásica',
            'tipo_precio' => 'definido',
            'precio_usd' => 3.00,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->refresco = Producto::create([
            'nombre' => 'Refresco 350ml',
            'tipo_precio' => 'definido',
            'precio_usd' => 0.75,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->actingAs($this->user);
        $this->cola = app(ImpresionService::class);

        $this->puerto = tempnam(sys_get_temp_dir(), 'mpt-reimpresion');
        Configuracion::guardar('impresora_tipo', 'serie');
        Configuracion::guardar('impresora_puerto', $this->puerto);
    }

    protected function tearDown(): void
    {
        @unlink($this->puerto);

        parent::tearDown();
    }

    private function crear(): Comanda
    {
        $respuesta = $this->postJson('/comandas', [
            'nombre_cliente_temporal' => 'Mesa 5',
            'lineas' => [
                ['producto_id' => $this->hamburguesa->id, 'cantidad' => 2, 'tipo_entrega' => 'comer_aqui'],
            ],
        ])->assertStatus(200)->json();

        return Comanda::findOrFail($respuesta['data']['id']);
    }

    private function papel(): string
    {
        $bytes = (string) file_get_contents($this->puerto);
        $sinComandos = preg_replace('/\x1b[@Ea-]\x00|\x1b[@Ea-]\x01|\x1b[@Ea-]\x02|\x1b[@t-]\x00|\x1d![\x00\x11]/', '', $bytes);

        return mb_convert_encoding(str_replace("\n\r", "\n", $sinComandos), 'UTF-8', 'CP850');
    }

    public function test_reimprimir_crea_una_fila_nueva_con_sello_y_deja_intacta_la_original(): void
    {
        $comanda = $this->crear();
        $original = Impresion::sole();

        $respuesta = $this->postJson("/comandas/{$comanda->id}/reimprimir")->assertStatus(200);

        $this->assertSame('impresa', $respuesta->json('data.impresion.estado'));
        $this->assertStringContainsString('DUPLICADO', $respuesta->json('message'));

        $duplicado = Impresion::whereKeyNot($original->id)->sole();

        $this->assertTrue($duplicado->duplicado);
        $this->assertSame('comanda', $duplicado->tipo);
        $this->assertSame('cocina', $duplicado->destino);
        $this->assertSame($comanda->id, $duplicado->comanda_id);
        $this->assertSame($this->user->id, $duplicado->usuario_id);
        $this->assertNotNull($duplicado->impresa_at);

        $original->refresh();
        $this->assertFalse($original->duplicado);
        $this->assertSame('impresa', $original->estado);
        $this->assertNotContains('sello', collect($original->documento['lineas'])->pluck('tipo')->all());
    }

    public function test_el_sello_duplicado_va_en_el_encabezado_del_papel(): void
    {
        $comanda = $this->crear();

        $this->postJson("/comandas/{$comanda->id}/reimprimir")->assertStatus(200);

        $duplicado = Impresion::latest('id')->firstOrFail();
        $lineas = $this->cola->documento($duplicado)->lineas();
        $tipos = collect($lineas)->pluck('tipo')->all();

        $this->assertSame('destacado', $tipos[0], 'el número sigue siendo lo primero');
        $this->assertLessThanOrEqual(2, array_search('sello', $tipos, true));
        $this->assertMatchesRegularExpression('/^DUPLICADO \d{2}:\d{2}$/', $lineas[array_search('sello', $tipos, true)]['texto']);

        $papel = $this->papel();
        $this->assertStringContainsString('DUPLICADO', $papel);
        $this->assertStringContainsString('2x Hamburguesa clásica', $papel);
    }

    public function test_la_reimpresion_reproduce_el_papel_original_no_la_comanda_de_hoy(): void
    {
        $comanda = $this->crear();
        $base = Impresion::sole();

        // El plato cambia de nombre en el catálogo y llega un refresco nuevo.
        $this->hamburguesa->update(['nombre' => 'Hamburguesa especial de la casa']);

        $existente = $comanda->comandaDetalles()->firstOrFail();

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => [
            ['id' => $existente->id, 'producto_id' => $this->hamburguesa->id, 'cantidad' => 2, 'tipo_entrega' => 'comer_aqui'],
            ['producto_id' => $this->refresco->id, 'cantidad' => 1, 'tipo_entrega' => 'llevar'],
        ]])->assertStatus(200);

        $this->postJson("/comandas/{$comanda->id}/reimprimir")->assertStatus(200);

        $duplicado = Impresion::where('duplicado', true)->sole();

        $this->assertSame($base->documento['lineas'], array_values(array_filter(
            $duplicado->documento['lineas'],
            fn (array $linea) => ($linea['tipo'] ?? '') !== 'sello',
        )));

        $texto = $this->cola->texto($duplicado);
        $this->assertStringContainsString('2x Hamburguesa clásica', $texto);
        $this->assertStringNotContainsString('especial de la casa', $texto);
        $this->assertStringNotContainsString('Refresco', $texto);
    }

    public function test_sin_papel_previo_no_hay_nada_que_reimprimir(): void
    {
        $comanda = $this->crear();

        Impresion::query()->delete();

        $this->postJson("/comandas/{$comanda->id}/reimprimir")
            ->assertStatus(422)
            ->assertJsonValidationErrors('comanda');

        $this->assertSame(0, Impresion::where('duplicado', true)->count());
    }

    public function test_una_comanda_anulada_no_se_reimprime(): void
    {
        $comanda = $this->crear();

        $this->postJson("/comandas/{$comanda->id}/anular")->assertStatus(200);

        $this->postJson("/comandas/{$comanda->id}/reimprimir")
            ->assertStatus(422)
            ->assertJsonValidationErrors('comanda');

        $this->assertSame(0, Impresion::where('duplicado', true)->count());
    }

    public function test_sin_permiso_de_imprimir_la_reimpresion_es_403(): void
    {
        $comanda = $this->crear();

        $rol = Role::create(['nombre' => 'Cocina', 'descripcion' => 'Cocina']);
        $cocina = Usuario::create([
            'rol_id' => $rol->id,
            'username' => 'cocina1',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Ayudante',
            'activo' => true,
        ]);

        $this->actingAs($cocina)->postJson("/comandas/{$comanda->id}/reimprimir")->assertStatus(403);

        $this->assertSame(0, Impresion::where('duplicado', true)->count());
    }

    public function test_la_vista_de_la_fila_muestra_el_sello_bajo_el_numero(): void
    {
        $comanda = $this->crear();

        $this->postJson("/comandas/{$comanda->id}/reimprimir")->assertStatus(200);

        $duplicado = Impresion::where('duplicado', true)->sole();

        $html = $this->get("/impresiones/{$duplicado->id}")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/class="center sello"[^>]*>\s*DUPLICADO \d{2}:\d{2}/', $html);
        $this->assertLessThan(
            strpos($html, 'class="center sello"'),
            strpos($html, 'COMANDA #'),
            'el número debe preceder al sello',
        );

        $escpos = $this->get("/impresiones/{$duplicado->id}?formato=escpos")->assertOk()->getContent();

        $this->assertStringContainsString('DUPLICADO', mb_convert_encoding($escpos, 'UTF-8', 'CP850'));
    }

    public function test_sin_permiso_la_fila_no_se_puede_ver(): void
    {
        $comanda = $this->crear();
        $base = Impresion::sole();

        $rol = Role::create(['nombre' => 'Cocina', 'descripcion' => 'Cocina']);
        $cocina = Usuario::create([
            'rol_id' => $rol->id,
            'username' => 'cocina2',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Ayudante',
            'activo' => true,
        ]);

        $this->actingAs($cocina)->get("/impresiones/{$base->id}")->assertStatus(403);
    }

    public function test_la_grilla_de_comandas_ofrece_reimprimir(): void
    {
        $comanda = $this->crear();

        $fila = collect($this->getJson('/comandas/data')->assertStatus(200)->json('data'))
            ->firstWhere('id', $comanda->id);

        $this->assertStringContainsString('data-act="reimprimir-comanda"', $fila['acciones']);

        // Anulada: no se ofrece reimprimir porque cocina no debe preparar eso.
        $this->postJson("/comandas/{$comanda->id}/anular")->assertStatus(200);

        $fila = collect($this->getJson('/comandas/data')->assertStatus(200)->json('data'))
            ->firstWhere('id', $comanda->id);

        $this->assertStringNotContainsString('reimprimir-comanda', $fila['acciones']);
    }

    public function test_reimprimir_no_agota_el_diff_del_adicional(): void
    {
        $comanda = $this->crear();

        $this->postJson("/comandas/{$comanda->id}/reimprimir")->assertStatus(200);

        // Una reimpresión es papel repetido: no aporta líneas conocidas, así que
        // el refresco que llega después sigue saliendo como ADICIONAL completo.
        $existente = $comanda->comandaDetalles()->firstOrFail();

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => [
            ['id' => $existente->id, 'producto_id' => $this->hamburguesa->id, 'cantidad' => 2, 'tipo_entrega' => 'comer_aqui'],
            ['producto_id' => $this->refresco->id, 'cantidad' => 1, 'tipo_entrega' => 'llevar'],
        ]])->assertStatus(200);

        $adicional = Impresion::where('tipo', 'adicional')->sole();
        $texto = $this->cola->texto($adicional);

        $this->assertStringContainsString('ADICIONAL', $texto);
        $this->assertStringContainsString('1x Refresco 350ml', $texto);
        $this->assertStringNotContainsString('Hamburguesa', $texto);
    }
}
