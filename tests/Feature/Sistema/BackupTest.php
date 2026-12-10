<?php

namespace Tests\Feature\Sistema;

use App\Jobs\GenerarRespaldo;
use App\Models\Permiso;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private function usuarioConPermiso(): Usuario
    {
        $role = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);
        $permiso = Permiso::create(['codigo' => 'configurar', 'descripcion' => 'Configurar', 'modulo' => 'Sistema']);
        $role->permisos()->sync([$permiso->id]);

        return Usuario::create([
            'rol_id' => $role->id,
            'username' => 'admin',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Admin',
            'activo' => true,
        ]);
    }

    private function limpiarRespaldos(): void
    {
        foreach (glob(storage_path('app/backups/*.sql')) ?: [] as $archivo) {
            @unlink($archivo);
        }
    }

    public function test_el_comando_genera_un_respaldo_sql(): void
    {
        $this->limpiarRespaldos();

        $codigo = Artisan::call('backup:crear');
        $this->assertSame(0, $codigo, 'El comando de respaldo falló: '.Artisan::output());

        $archivos = glob(storage_path('app/backups/*.sql')) ?: [];
        $this->assertNotEmpty($archivos);

        $contenido = (string) file_get_contents($archivos[0]);
        $this->assertStringContainsString('PostgreSQL database dump', $contenido);

        $this->limpiarRespaldos();
    }

    public function test_la_poda_elimina_respaldos_de_mas_de_30_dias(): void
    {
        $this->limpiarRespaldos();

        $directorio = storage_path('app/backups');
        if (! is_dir($directorio)) {
            mkdir($directorio, 0755, true);
        }

        $viejo = $directorio.'/viejo.sql';
        file_put_contents($viejo, '-- dump viejo');
        touch($viejo, now()->subDays(40)->getTimestamp());

        Artisan::call('backup:crear');

        $this->assertFileDoesNotExist($viejo);

        $this->limpiarRespaldos();
    }

    public function test_el_respaldo_esta_programado_en_el_scheduler(): void
    {
        Artisan::call('schedule:list');

        $this->assertStringContainsString('backup:crear', Artisan::output());
    }

    public function test_la_descarga_requiere_permiso(): void
    {
        $role = Role::create(['nombre' => 'Sin permisos', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);

        $this->actingAs($usuario)->get('/sistema/backup')->assertStatus(403);
    }

    public function test_el_admin_descarga_el_respaldo(): void
    {
        $this->limpiarRespaldos();

        $response = $this->actingAs($this->usuarioConPermiso())->get('/sistema/backup');

        $response->assertStatus(200);
        $this->assertStringContainsString('.sql', (string) $response->headers->get('content-disposition'));

        $this->limpiarRespaldos();
    }

    public function test_no_se_generan_dos_respaldos_si_ya_hay_uno_en_curso(): void
    {
        $this->limpiarRespaldos();

        $lock = Cache::lock('respaldo:generar', 600);
        $this->assertTrue($lock->get());

        try {
            GenerarRespaldo::dispatchSync();
        } finally {
            $lock->release();
        }

        $this->assertEmpty(glob(storage_path('app/backups/*.sql')) ?: []);
    }
}
