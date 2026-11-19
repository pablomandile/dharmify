<?php

namespace App\Http\Controllers;

use App\Models\Fuente;
use App\Models\Pista;
use App\Models\Serie;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Las enseñanzas que alguien marcó.
 *
 * Son de cada persona: la biblioteca es compartida, lo marcado no.
 */
class FavoritoController extends Controller
{
    public function index(Request $request): Response
    {
        $visibles = Fuente::visiblesPara($request->user());

        $pistas = $request->user()
            ->favoritos()
            ->with('serie:id,titulo,fuente_id,portada,portada_revisada_en')
            ->withExists('transcripcion')
            ->get()
            /*
             * El filtro por visibilidad va también acá y no sólo al marcar: si
             * una fuente pasa de pública a privada, lo que alguien marcó cuando
             * podía verlo tiene que dejar de aparecerle.
             */
            ->filter(fn (Pista $p) => $visibles->contains($p->serie->fuente_id));

        /*
         * Agrupadas por álbum. "Sesión 3" suelta, entre enseñanzas de cinco
         * retiros distintos, no le dice nada a nadie.
         *
         * Los grupos van en el orden en que se marcaron —el álbum tocado más
         * recientemente arriba, como antes iban las pistas— y adentro de cada
         * uno las pistas van en el orden del álbum, que es como se escuchan.
         * `groupBy` conserva el orden de la primera aparición, y la consulta ya
         * viene de la más nueva a la más vieja.
         */
        $grupos = $pistas
            ->groupBy('serie_id')
            ->map(function ($delAlbum) {
                $serie = $delAlbum->first()->serie;

                return [
                    'serieId' => $serie->id,
                    'serie' => $serie->titulo,
                    'portada' => $serie->urlPortada(),
                    'pistas' => $delAlbum
                        ->sortBy('orden')
                        ->map(fn (Pista $p) => $p->ficha(favorita: true))
                        ->values(),
                ];
            })
            ->values();

        return Inertia::render('Favoritos', ['grupos' => $grupos]);
    }

    /**
     * Marca o desmarca, según cómo esté.
     *
     * Un solo camino y no un alta y una baja separadas: el botón es uno solo y
     * la pantalla no tiene por qué saber en cuál de los dos estados está antes
     * de tocarlo.
     */
    public function alternar(Request $request, Pista $pista): RedirectResponse
    {
        abort_unless(
            Fuente::visiblesPara($request->user())->contains($pista->serie->fuente_id),
            404,
        );

        $cambio = $request->user()->favoritos()->toggle($pista->id);

        return back(fallback: '/biblioteca')->with(
            'estado',
            $cambio['attached'] !== [] ? 'Agregada a favoritos.' : 'Quitada de favoritos.',
        );
    }

    /**
     * El álbum entero: marca todas sus enseñanzas, o las desmarca todas.
     *
     * No es una tabla aparte de "series favoritas": son las mismas marcas de
     * siempre, puestas de una. Si ya estaban todas, el botón las saca; si
     * faltaba alguna, completa. Así el corazón del álbum dice siempre la
     * verdad sobre sus pistas, y desmarcar una a mano sigue funcionando igual.
     */
    public function alternarSerie(Request $request, Serie $serie): RedirectResponse
    {
        abort_unless(
            Fuente::visiblesPara($request->user())->contains($serie->fuente_id),
            404,
        );

        $ids = $serie->pistas()->pluck('id');

        $marcadas = $request->user()
            ->favoritos()
            ->whereIn('pistas.id', $ids)
            ->pluck('pistas.id');

        if ($ids->isNotEmpty() && $marcadas->count() === $ids->count()) {
            $request->user()->favoritos()->detach($ids);

            return back(fallback: '/biblioteca')->with('estado', 'Álbum quitado de favoritos.');
        }

        /*
         * Sólo las que faltan. No `syncWithoutDetaching`: el pivote guarda
         * cuándo se marcó cada una, y las que ya estaban tienen que conservar
         * su fecha.
         */
        $request->user()->favoritos()->attach($ids->diff($marcadas)->values());

        return back(fallback: '/biblioteca')->with('estado', 'Álbum agregado a favoritos.');
    }
}
