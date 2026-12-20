<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El explorador para elegir la carpeta de una fuente nueva. Se prueba con el
 * lector local, sobre una carpeta temporal: el de rclone necesita una nube
 * configurada, pero comparte con éste el controlador y la validación.
 */
class ExplorarCarpetasTest extends TestCase
{
    use RefreshDatabase;

    private string $raiz;

    /** @var array<string, string|false> */
    private array $entornoOriginal = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->raiz = str_replace('\\', '/', sys_get_temp_dir()).'/dharmify-explorar-'.uniqid();

        $this->crear('Enseñanzas/Retiro 2013/01 Charla.mp3');
        $this->crear('Enseñanzas/Curso 2014/01 Clase.mp3');
        $this->crear('Enseñanzas/curso 2010/01 Clase.mp3');
        $this->crear('Enseñanzas/Suelto.mp3');
        $this->crear('Enseñanzas/leeme.txt');
        $this->crear('Enseñanzas/.oculta/x.mp3');
    }

    protected function tearDown(): void
    {
        foreach ($this->entornoOriginal as $nombre => $valor) {
            putenv($valor === false ? $nombre : "{$nombre}={$valor}");
        }

        if (is_dir($this->raiz)) {
            $archivos = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->raiz, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );

            foreach ($archivos as $a) {
                $a->isDir() ? rmdir($a->getPathname()) : unlink($a->getPathname());
            }

            rmdir($this->raiz);
        }

        parent::tearDown();
    }

    private function crear(string $relativa): void
    {
        $ruta = $this->raiz.'/'.$relativa;
        @mkdir(dirname($ruta), 0777, true);
        file_put_contents($ruta, 'x');
    }

    /** Que el OneDrive de «esta máquina» sea la carpeta de prueba, y sólo ésa. */
    private function oneDriveEn(string $ruta): void
    {
        foreach (['OneDrive', 'OneDriveConsumer', 'OneDriveCommercial'] as $nombre) {
            $this->entornoOriginal[$nombre] ??= getenv($nombre);
            putenv($nombre);
        }

        putenv("OneDrive={$ruta}");
    }

    private function admin(): User
    {
        return User::factory()->create(['rol' => User::ROL_ADMIN]);
    }

    private function explorar(string $tipo, string $ruta = '')
    {
        return $this->actingAs($this->admin())
            ->getJson('/settings/fuentes/explorar?'.http_build_query(['tipo' => $tipo, 'ruta' => $ruta]));
    }

    public function test_lista_las_subcarpetas_con_su_ruta_completa(): void
    {
        $carpeta = $this->raiz.'/Enseñanzas';

        $respuesta = $this->explorar('local', $carpeta);

        $respuesta->assertOk()
            ->assertJsonPath('ruta', $carpeta)
            ->assertJsonPath('error', null)
            // Orden natural y sin distinguir mayúsculas; la oculta no aparece.
            ->assertJsonPath('carpetas', [
                ['nombre' => 'curso 2010', 'ruta' => "{$carpeta}/curso 2010"],
                ['nombre' => 'Curso 2014', 'ruta' => "{$carpeta}/Curso 2014"],
                ['nombre' => 'Retiro 2013', 'ruta' => "{$carpeta}/Retiro 2013"],
            ])
            // El .txt no es audio.
            ->assertJsonPath('audios', 1);

        $this->assertSame(['nombre' => 'Enseñanzas', 'ruta' => $carpeta], collect($respuesta->json('migas'))->last());
    }

    public function test_cada_miga_lleva_a_su_carpeta(): void
    {
        $respuesta = $this->explorar('local', $this->raiz.'/Enseñanzas/Curso 2014')->assertOk();

        $anterior = collect($respuesta->json('migas'))->slice(-2, 1)->first();

        $this->assertSame(['nombre' => 'Enseñanzas', 'ruta' => $this->raiz.'/Enseñanzas'], $anterior);
    }

    public function test_sin_ruta_y_con_un_solo_onedrive_entra_directo(): void
    {
        $this->oneDriveEn($this->raiz);

        $this->explorar('local')
            ->assertOk()
            ->assertJsonPath('ruta', $this->raiz)
            ->assertJsonPath('variasRaices', false)
            ->assertJsonPath('carpetas.0.nombre', 'Enseñanzas');
    }

    public function test_una_carpeta_que_no_existe_explica_el_problema(): void
    {
        $this->explorar('local', $this->raiz.'/No existe')
            ->assertOk()
            ->assertJsonPath('carpetas', [])
            ->assertJsonPath('error', 'La carpeta no existe o no se puede leer.');
    }

    public function test_no_se_puede_pasar_cualquier_cosa_a_rclone(): void
    {
        foreach ([
            '/home/usuario',               // el disco del servidor
            ':http,url=https://x.test:',  // una conexión armada al vuelo
            '--config=/tmp/otro.conf',    // una opción
            'C:/Windows',                 // una unidad de Windows no es un remoto
            'onedrive:Budismo/../..',     // salirse del remoto
        ] as $ruta) {
            $this->explorar('rclone', $ruta)->assertUnprocessable();
        }
    }

    public function test_tampoco_salirse_de_una_carpeta_local(): void
    {
        $this->explorar('local', $this->raiz.'/Enseñanzas/../..')->assertUnprocessable();
    }

    public function test_es_solo_del_administrador(): void
    {
        $invitado = User::factory()->create();

        $this->actingAs($invitado)
            ->getJson('/settings/fuentes/explorar?tipo=local&ruta='.urlencode($this->raiz))
            ->assertNotFound();
    }

    public function test_en_produccion_no_se_recorre_el_disco_del_servidor(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->explorar('local', $this->raiz)->assertNotFound();
    }
}
