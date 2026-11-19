<?php

namespace Tests\Feature;

use App\Importacion\EscanearFuente;
use App\Models\Fuente;
use App\Models\Lista;
use App\Models\Pista;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Favoritos y listas son de cada persona, no del catálogo.
 *
 * Eso es lo que estas pruebas cuidan: que nadie vea ni toque lo de otro, y que
 * el orden de una lista sea el que alguien le dio.
 */
class FavoritosYListasTest extends TestCase
{
    use RefreshDatabase;

    private string $raiz;

    protected function setUp(): void
    {
        parent::setUp();

        $this->raiz = sys_get_temp_dir().'/dharmify-listas-'.uniqid();
        @mkdir($this->raiz.'/Retiro de Vacuidad 2013 Guen Togden', 0777, true);

        foreach (['01 Primera', '02 Segunda', '03 Tercera'] as $nombre) {
            file_put_contents($this->raiz."/Retiro de Vacuidad 2013 Guen Togden/{$nombre} charla.mp3", 'x');
        }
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

    private function sembrar(string $visibilidad = Fuente::VISIBILIDAD_PRIVADA): void
    {
        app(EscanearFuente::class)(Fuente::create([
            'nombre' => 'De prueba',
            'tipo' => Fuente::TIPO_LOCAL,
            'ruta' => $this->raiz,
            'visibilidad' => $visibilidad,
            'activa' => true,
        ]));
    }

    private function admin(): User
    {
        return User::factory()->create(['rol' => User::ROL_ADMIN]);
    }

    public function test_marcar_y_desmarcar_una_favorita(): void
    {
        $this->sembrar();
        $pista = Pista::firstOrFail();
        $admin = $this->admin();

        $this->actingAs($admin)->post("/favoritos/{$pista->id}")->assertRedirect();
        $this->assertTrue($admin->favoritos()->where('pistas.id', $pista->id)->exists());

        // El mismo camino en los dos sentidos: el botón es uno solo.
        $this->actingAs($admin)->post("/favoritos/{$pista->id}")->assertRedirect();
        $this->assertFalse($admin->favoritos()->where('pistas.id', $pista->id)->exists());
    }

    public function test_no_se_puede_marcar_algo_de_una_fuente_que_no_se_ve(): void
    {
        $this->sembrar(Fuente::VISIBILIDAD_PRIVADA);
        $pista = Pista::firstOrFail();
        $invitado = User::factory()->create(['rol' => User::ROL_INVITADO]);

        $this->actingAs($invitado)->post("/favoritos/{$pista->id}")->assertNotFound();
        $this->assertSame(0, $invitado->favoritos()->count());
    }

    public function test_la_pantalla_de_favoritos_muestra_lo_marcado(): void
    {
        $this->sembrar();
        $admin = $this->admin();
        $admin->favoritos()->attach(Pista::firstOrFail()->id, ['created_at' => now()]);

        $this->actingAs($admin)
            ->get('/favoritos')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('Favoritos')
                ->has('grupos', 1)
                ->has('grupos.0.pistas', 1)
                ->where('grupos.0.serie', Pista::firstOrFail()->serie->titulo));
    }

    public function test_favoritos_agrupa_por_album_y_ordena_las_pistas_como_el_album(): void
    {
        $this->sembrar();
        $admin = $this->admin();
        [$primera, $segunda, $tercera] = Pista::orderBy('orden')->get()->all();

        // Marcadas al revés: la tercera primero.
        $admin->favoritos()->attach($tercera->id, ['created_at' => now()->subMinutes(2)]);
        $admin->favoritos()->attach($primera->id, ['created_at' => now()->subMinute()]);

        $this->actingAs($admin)
            ->get('/favoritos')
            ->assertInertia(fn ($p) => $p
                ->has('grupos', 1)
                ->where('grupos.0.pistas.0.id', $primera->id)
                ->where('grupos.0.pistas.1.id', $tercera->id));
    }

    public function test_marcar_el_album_entero(): void
    {
        $this->sembrar();
        $serie = Pista::firstOrFail()->serie;
        $admin = $this->admin();

        $this->actingAs($admin)->post("/series/{$serie->id}/favoritos")->assertRedirect();

        $this->assertSame(3, $admin->favoritos()->count());
    }

    public function test_si_faltaba_alguna_completa_el_album_sin_tocar_la_fecha_de_las_que_estaban(): void
    {
        $this->sembrar();
        $pista = Pista::orderBy('orden')->firstOrFail();
        $admin = $this->admin();
        $antes = now()->subDay()->startOfSecond();
        $admin->favoritos()->attach($pista->id, ['created_at' => $antes]);

        $this->actingAs($admin)->post("/series/{$pista->serie_id}/favoritos");

        $this->assertSame(3, $admin->favoritos()->count());
        $this->assertEquals(
            $antes,
            $admin->favoritos()->where('pistas.id', $pista->id)->first()->pivot->created_at,
        );
    }

    public function test_si_estaban_todas_desmarca_el_album(): void
    {
        $this->sembrar();
        $serie = Pista::firstOrFail()->serie;
        $admin = $this->admin();
        $admin->favoritos()->attach($serie->pistas()->pluck('id'));

        $this->actingAs($admin)->post("/series/{$serie->id}/favoritos");

        $this->assertSame(0, $admin->favoritos()->count());
    }

    public function test_no_se_puede_marcar_un_album_de_una_fuente_que_no_se_ve(): void
    {
        $this->sembrar(Fuente::VISIBILIDAD_PRIVADA);
        $serie = Pista::firstOrFail()->serie;
        $invitado = User::factory()->create(['rol' => User::ROL_INVITADO]);

        $this->actingAs($invitado)->post("/series/{$serie->id}/favoritos")->assertNotFound();
        $this->assertSame(0, $invitado->favoritos()->count());
    }

    public function test_crear_una_lista_y_agregarle_una_ensenanza_de_una(): void
    {
        $this->sembrar();
        $pista = Pista::firstOrFail();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('/listas', ['nombre' => 'Para el colectivo', 'pista_id' => $pista->id])
            ->assertRedirect();

        $lista = Lista::firstOrFail();

        $this->assertSame('Para el colectivo', $lista->nombre);
        $this->assertSame($admin->id, $lista->user_id);
        $this->assertSame(1, $lista->pistas()->count());
    }

    public function test_agregar_dos_veces_la_misma_no_la_duplica(): void
    {
        $this->sembrar();
        $pista = Pista::firstOrFail();
        $admin = $this->admin();
        $lista = $admin->listas()->create(['nombre' => 'Una']);

        $this->actingAs($admin)->post("/listas/{$lista->id}/pistas", ['pista_id' => $pista->id]);
        $this->actingAs($admin)->post("/listas/{$lista->id}/pistas", ['pista_id' => $pista->id]);

        $this->assertSame(1, $lista->pistas()->count());
    }

    /**
     * El orden es lo que una lista viene a resolver: una serie de clases se
     * escucha en secuencia.
     */
    public function test_subir_una_pista_cambia_el_orden(): void
    {
        $this->sembrar();
        $admin = $this->admin();
        $lista = $admin->listas()->create(['nombre' => 'Una']);

        $pistas = Pista::orderBy('orden')->get();

        foreach ($pistas as $i => $pista) {
            $lista->pistas()->attach($pista->id, ['orden' => $i]);
        }

        $tercera = $pistas[2];

        $this->actingAs($admin)
            ->patch("/listas/{$lista->id}/pistas/{$tercera->id}", ['hacia' => 'arriba'])
            ->assertRedirect();

        $this->assertSame(
            [$pistas[0]->id, $tercera->id, $pistas[1]->id],
            $lista->pistas()->pluck('pistas.id')->all(),
        );
    }

    public function test_la_primera_no_puede_subir_mas(): void
    {
        $this->sembrar();
        $admin = $this->admin();
        $lista = $admin->listas()->create(['nombre' => 'Una']);

        $pistas = Pista::orderBy('orden')->get();

        foreach ($pistas as $i => $pista) {
            $lista->pistas()->attach($pista->id, ['orden' => $i]);
        }

        $this->actingAs($admin)
            ->patch("/listas/{$lista->id}/pistas/{$pistas[0]->id}", ['hacia' => 'arriba'])
            ->assertRedirect();

        $this->assertSame(
            $pistas->pluck('id')->all(),
            $lista->pistas()->pluck('pistas.id')->all(),
        );
    }

    /**
     * Una lista ajena da 404 y no 403: decir "existe pero no es tuya" ya es
     * contar algo de la biblioteca de otro.
     */
    public function test_una_lista_ajena_no_existe(): void
    {
        $this->sembrar();
        $ajena = User::factory()->create(['rol' => User::ROL_ADMIN])
            ->listas()->create(['nombre' => 'De otro']);

        $yo = $this->admin();

        $this->actingAs($yo)->get("/listas/{$ajena->id}")->assertNotFound();
        $this->actingAs($yo)->patch("/listas/{$ajena->id}", ['nombre' => 'Mía'])->assertNotFound();
        $this->actingAs($yo)->delete("/listas/{$ajena->id}")->assertNotFound();
        $this->actingAs($yo)
            ->post("/listas/{$ajena->id}/pistas", ['pista_id' => Pista::firstOrFail()->id])
            ->assertNotFound();

        $this->assertSame('De otro', $ajena->fresh()->nombre);
    }

    public function test_borrar_una_lista_no_toca_las_ensenanzas(): void
    {
        $this->sembrar();
        $admin = $this->admin();
        $lista = $admin->listas()->create(['nombre' => 'Una']);
        $lista->pistas()->attach(Pista::firstOrFail()->id, ['orden' => 0]);

        $this->actingAs($admin)->delete("/listas/{$lista->id}")->assertRedirect('/listas');

        $this->assertSame(0, Lista::count());
        $this->assertSame(3, Pista::count());
    }

    public function test_las_listas_y_las_carpetas_viajan_en_las_props_compartidas(): void
    {
        $this->sembrar();
        $admin = $this->admin();
        $admin->listas()->create(['nombre' => 'Para el colectivo']);

        $this->actingAs($admin)
            ->get('/biblioteca')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->has('listas', 1)
                ->where('listas.0.nombre', 'Para el colectivo')
                ->has('carpetas', 1),
            );
    }
}
