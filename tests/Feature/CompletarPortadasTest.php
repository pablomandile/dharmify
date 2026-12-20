<?php

namespace Tests\Feature;

use App\Importacion\EscanearFuente;
use App\Models\Fuente;
use App\Models\Serie;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Las carátulas después de refrescar: antes había que correr dos comandos a
 * mano y una fuente nueva quedaba con la grilla en blanco.
 */
class CompletarPortadasTest extends TestCase
{
    use RefreshDatabase;

    private string $raiz;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->raiz = sys_get_temp_dir().'/dharmify-completar-'.uniqid();

        // Un mp3 sin imagen adentro, que es el caso habitual de la biblioteca.
        foreach (['Retiro 2013', 'Curso 2014', 'Charlas 2015'] as $carpeta) {
            @mkdir("{$this->raiz}/{$carpeta}", 0777, true);
            file_put_contents(
                "{$this->raiz}/{$carpeta}/01 Clase.mp3",
                str_repeat("\xFF\xFB\x90\xC0".str_repeat("\x00", 413), 200),
            );
        }

        $this->flyer("{$this->raiz}/Retiro 2013/flyer.jpg");
    }

    protected function tearDown(): void
    {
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

    /** Una imagen de verdad, con peso suficiente para no pasar por basura. */
    private function flyer(string $ruta): void
    {
        $imagen = imagecreatetruecolor(600, 600);

        for ($i = 0; $i < 40; $i++) {
            $color = imagecolorallocate($imagen, ($i * 37) % 256, ($i * 91) % 256, ($i * 13) % 256);
            imagefilledrectangle($imagen, 0, $i * 15, 600, ($i + 1) * 15, $color);
        }

        imagejpeg($imagen, $ruta, 90);
        imagedestroy($imagen);
    }

    /** Una fuente ya escaneada: series y pistas registradas, sin carátulas. */
    private function fuenteEscaneada(): Fuente
    {
        $fuente = Fuente::create([
            'nombre' => 'De prueba',
            'tipo' => Fuente::TIPO_LOCAL,
            'ruta' => $this->raiz,
            'visibilidad' => Fuente::VISIBILIDAD_PRIVADA,
            'activa' => true,
        ]);

        app(EscanearFuente::class)($fuente);

        return $fuente->refresh();
    }

    private function admin(): User
    {
        return User::factory()->create(['rol' => User::ROL_ADMIN]);
    }

    public function test_una_tanda_le_pone_caratula_a_cada_serie_nueva(): void
    {
        $this->fuenteEscaneada();
        $this->assertSame(3, Serie::whereNull('portada')->count());

        $this->actingAs($this->admin())
            ->postJson('/biblioteca/portadas')
            ->assertOk()
            ->assertJson(['con_imagen' => 1, 'dibujadas' => 2, 'faltan' => 0, 'ocupado' => false]);

        // La del flyer sale de OneDrive; las otras dos, dibujadas. Ninguna en blanco.
        $this->assertSame(Serie::PORTADA_ARCHIVO, Serie::where('carpeta', 'Retiro 2013')->value('portada_origen'));
        $this->assertSame(2, Serie::where('portada_origen', Serie::PORTADA_GENERADA)->count());
        $this->assertSame(0, Serie::whereNull('portada')->orWhereNull('portada_revisada_en')->count());

        foreach (Serie::pluck('portada') as $ruta) {
            Storage::disk('local')->assertExists($ruta);
        }
    }

    public function test_una_serie_ya_revisada_no_se_vuelve_a_leer(): void
    {
        $this->fuenteEscaneada();

        $this->actingAs($this->admin())->postJson('/biblioteca/portadas')->assertOk();

        $this->actingAs($this->admin())
            ->postJson('/biblioteca/portadas')
            ->assertOk()
            ->assertJson(['con_imagen' => 0, 'dibujadas' => 0, 'faltan' => 0]);
    }

    public function test_la_caratula_subida_a_mano_no_se_toca(): void
    {
        $this->fuenteEscaneada();

        $manual = Serie::where('carpeta', 'Curso 2014')->firstOrFail();
        $manual->forceFill(['portada' => 'portadas/a-mano.jpg', 'portada_origen' => Serie::PORTADA_MANUAL])->save();

        $this->actingAs($this->admin())
            ->postJson('/biblioteca/portadas')
            ->assertOk()
            ->assertJson(['faltan' => 0]);

        $this->assertSame('portadas/a-mano.jpg', $manual->refresh()->portada);
        $this->assertSame(Serie::PORTADA_MANUAL, $manual->portada_origen);
    }

    public function test_con_otra_tanda_en_curso_espera_su_turno(): void
    {
        $this->fuenteEscaneada();

        $candado = Cache::lock('portadas:tanda', 300);
        $candado->get();

        $this->actingAs($this->admin())
            ->postJson('/biblioteca/portadas')
            ->assertOk()
            ->assertJson(['ocupado' => true, 'faltan' => 3]);

        $candado->release();

        $this->assertSame(3, Serie::whereNull('portada_revisada_en')->count());
    }

    public function test_si_no_se_puede_listar_la_fuente_no_marca_nada(): void
    {
        $fuente = $this->fuenteEscaneada();

        // La carpeta desaparece: como una nube caída a mitad de camino.
        $fuente->forceFill(['ruta' => $this->raiz.'/no-existe'])->save();

        $this->actingAs($this->admin())
            ->postJson('/biblioteca/portadas')
            ->assertStatus(503)
            ->assertJson(['faltan' => 3]);

        // Ninguna quedó con una genérica que tapara un flyer que sí existe.
        $this->assertSame(3, Serie::whereNull('portada_revisada_en')->count());
    }

    public function test_la_pantalla_de_fuentes_dice_cuantas_faltan(): void
    {
        $this->fuenteEscaneada();

        $this->actingAs($this->admin())
            ->get('/settings/fuentes')
            ->assertInertia(fn ($pagina) => $pagina->where('portadasPendientes', 3));
    }

    public function test_es_solo_del_administrador(): void
    {
        $this->fuenteEscaneada();

        $this->actingAs(User::factory()->create())
            ->postJson('/biblioteca/portadas')
            ->assertNotFound();

        $this->assertSame(3, Serie::whereNull('portada_revisada_en')->count());
    }
}
