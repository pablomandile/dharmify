<?php

namespace Tests\Feature;

use App\Importacion\EscanearFuente;
use App\Models\Fuente;
use App\Models\Pista;
use App\Models\Serie;
use App\Models\Transcripcion;
use App\Models\User;
use App\Support\BuscarEnTexto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Buscar una palabra en las transcripciones de un álbum.
 *
 * Lo que se cuida: que encuentre sin tildes lo escrito con tildes (la misma
 * regla que el panel), que no mezcle álbumes, y que no le muestre nada a quien
 * no puede ver la fuente.
 */
class BusquedaEnTextosTest extends TestCase
{
    use RefreshDatabase;

    private string $raiz;

    protected function setUp(): void
    {
        parent::setUp();

        $this->raiz = sys_get_temp_dir().'/dharmify-busqueda-'.uniqid();

        foreach (['Retiro de Vacuidad 2013', 'Curso de Lojong 2015'] as $carpeta) {
            @mkdir("{$this->raiz}/{$carpeta}", 0777, true);

            foreach (['01 Primera', '02 Segunda'] as $nombre) {
                file_put_contents("{$this->raiz}/{$carpeta}/{$nombre} charla.mp3", 'x');
            }
        }

        app(EscanearFuente::class)(Fuente::create([
            'nombre' => 'De prueba',
            'tipo' => Fuente::TIPO_LOCAL,
            'ruta' => $this->raiz,
            'visibilidad' => Fuente::VISIBILIDAD_PRIVADA,
            'activa' => true,
        ]));
    }

    protected function tearDown(): void
    {
        $archivos = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->raiz, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($archivos as $a) {
            $a->isDir() ? rmdir($a->getPathname()) : unlink($a->getPathname());
        }

        rmdir($this->raiz);

        parent::tearDown();
    }

    private function transcribir(Pista $pista, string $texto): void
    {
        Transcripcion::create([
            'pista_id' => $pista->id,
            'archivo' => 'clase.docx',
            'formato' => 'docx',
            'origen' => Transcripcion::ORIGEN_NUBE,
            'texto' => $texto,
            'palabras' => str_word_count($texto),
            'bytes' => strlen($texto),
        ]);
    }

    private function serie(string $carpeta): Serie
    {
        return Serie::where('carpeta', 'like', "%{$carpeta}%")->firstOrFail();
    }

    private function admin(): User
    {
        return User::factory()->create(['rol' => User::ROL_ADMIN]);
    }

    public function test_encuentra_sin_tildes_y_devuelve_el_fragmento_original(): void
    {
        $vacuidad = $this->serie('Vacuidad');
        [$primera, $segunda] = $vacuidad->pistas()->orderBy('orden')->get()->all();

        $this->transcribir($primera, 'Hoy vamos a hablar de la Compasión. La compasión es la base.');
        $this->transcribir($segunda, 'Esta charla trata de otra cosa.');

        $this->actingAs($this->admin())
            ->getJson("/api/series/{$vacuidad->id}/buscar-en-textos?q=compasion")
            ->assertOk()
            ->assertJsonCount(1, 'resultados')
            ->assertJsonPath('resultados.0.pista', $primera->id)
            ->assertJsonPath('resultados.0.coincidencias', 2)
            ->assertJsonPath('resultados.0.fragmentos.0', 'Hoy vamos a hablar de la Compasión. La compasión es la base.');
    }

    public function test_no_busca_en_las_transcripciones_de_otro_album(): void
    {
        $vacuidad = $this->serie('Vacuidad');
        $lojong = $this->serie('Lojong');

        $this->transcribir($lojong->pistas()->firstOrFail(), 'Entrenamiento de la mente y compasión.');

        $this->actingAs($this->admin())
            ->getJson("/api/series/{$vacuidad->id}/buscar-en-textos?q=compasion")
            ->assertOk()
            ->assertJsonCount(0, 'resultados');
    }

    public function test_a_quien_no_ve_la_fuente_le_da_404(): void
    {
        $invitado = User::factory()->create(['rol' => User::ROL_INVITADO]);

        $this->actingAs($invitado)
            ->getJson('/api/series/'.$this->serie('Vacuidad')->id.'/buscar-en-textos?q=compasion')
            ->assertNotFound();
    }

    public function test_pide_al_menos_dos_letras(): void
    {
        $this->actingAs($this->admin())
            ->getJson('/api/series/'.$this->serie('Vacuidad')->id.'/buscar-en-textos?q=a')
            ->assertUnprocessable();
    }

    public function test_corta_fragmentos_largos_y_no_repite_el_mismo_lugar(): void
    {
        $relleno = str_repeat('palabra ', 40);
        $texto = "{$relleno}vacuidad y vacuidad {$relleno}vacuidad {$relleno}";

        $resultado = BuscarEnTexto::en($texto, 'VACUIDAD');

        $this->assertSame(3, $resultado['coincidencias']);
        // Las dos primeras están a dos palabras: son un solo fragmento.
        $this->assertCount(2, $resultado['fragmentos']);
        $this->assertStringStartsWith('…', $resultado['fragmentos'][0]);
        $this->assertStringEndsWith('…', $resultado['fragmentos'][0]);
    }

    public function test_normalizar_no_cambia_el_largo(): void
    {
        $original = 'Compasión, Ñandú y PARAMITÁ';

        $this->assertSame('compasion, nandu y paramita', BuscarEnTexto::normalizar($original));
        $this->assertSame(mb_strlen($original), mb_strlen(BuscarEnTexto::normalizar($original)));
    }
}
