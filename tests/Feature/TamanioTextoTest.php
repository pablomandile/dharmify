<?php

namespace Tests\Feature;

use App\Enums\TamanioTexto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * El tamaño de letra elegido en Configuración.
 *
 * Lo que se cuida: que el default sea el del medio, que se exprese en
 * porcentaje, que viaje en el HTML sin JavaScript, y que la cuenta mande sobre
 * la cookie para que siga a la persona a otro dispositivo.
 */
class TamanioTextoTest extends TestCase
{
    use RefreshDatabase;

    public function test_viene_en_normal_por_defecto_que_es_el_del_medio(): void
    {
        $this->assertSame(TamanioTexto::Normal, TamanioTexto::porDefecto());
        $this->assertSame(TamanioTexto::Normal, User::factory()->create()->tamanio_texto);
        $this->assertSame(TamanioTexto::Normal, TamanioTexto::cases()[1]);
    }

    /*
     * En porcentaje y no en px: un tamaño en px pisa el que la persona ya
     * configuró en su navegador. Si esto cambia a px, se rompe esa composición
     * sin que se note.
     */
    public function test_expresa_los_tamanios_en_porcentaje(): void
    {
        foreach (TamanioTexto::cases() as $caso) {
            $this->assertStringEndsWith('%', $caso->porcentaje());
        }

        $this->assertSame('100%', TamanioTexto::Normal->porcentaje());
    }

    public function test_escribe_el_atributo_en_el_html_sin_depender_de_javascript(): void
    {
        $this->get('/login')->assertSee('data-texto="normal"', escape: false);
    }

    public function test_sin_sesion_se_puede_cambiar_y_se_recuerda_por_la_cookie(): void
    {
        $this->put(route('tamanio-texto.update'), ['tamanio_texto' => 'grande'])
            ->assertRedirect()
            ->assertCookie('tamanio_texto', 'grande', encrypted: false);

        $this->withUnencryptedCookie('tamanio_texto', 'grande')
            ->get('/login')
            ->assertSee('data-texto="grande"', escape: false);
    }

    public function test_con_sesion_se_guarda_en_la_cuenta(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)
            ->put(route('tamanio-texto.update'), ['tamanio_texto' => 'pequeno'])
            ->assertRedirect();

        $this->assertSame(TamanioTexto::Pequeno, $usuario->refresh()->tamanio_texto);
    }

    /*
     * El caso que motiva la columna: la persona entra desde un teléfono nuevo,
     * sin la cookie, y la letra ya viene como la eligió.
     */
    public function test_la_cuenta_manda_sobre_la_cookie(): void
    {
        $usuario = User::factory()->create();
        $usuario->forceFill(['tamanio_texto' => TamanioTexto::Grande])->save();

        $this->actingAs($usuario)
            ->withUnencryptedCookie('tamanio_texto', 'pequeno')
            ->get('/biblioteca')
            ->assertSee('data-texto="grande"', escape: false);
    }

    public function test_rechaza_un_tamanio_que_no_existe(): void
    {
        $this->put(route('tamanio-texto.update'), ['tamanio_texto' => 'gigante'])
            ->assertSessionHasErrors('tamanio_texto');
    }

    /*
     * La cookie la escribe cualquiera; un valor raro tiene que caer en el
     * default y no dejar la página sin tamaño.
     */
    public function test_una_cookie_con_basura_cae_en_el_tamanio_por_defecto(): void
    {
        $this->withUnencryptedCookie('tamanio_texto', 'jajaja')
            ->get('/login')
            ->assertSee('data-texto="normal"', escape: false);
    }

    public function test_la_pantalla_de_apariencia_ofrece_los_tres_tamanios_con_su_escala(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('appearance.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('settings/Appearance')
                ->where('tamanioTexto', 'normal')
                ->has('tamaniosTexto', 3)
                // La escala es lo que permite dibujar cada opción a su tamaño real.
                ->where('tamaniosTexto.0.valor', 'pequeno')
                ->where('tamaniosTexto.0.escala', 87.5)
                ->where('tamaniosTexto.2.escala', 112.5));
    }
}
