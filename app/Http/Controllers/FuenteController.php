<?php

namespace App\Http\Controllers;

use App\Importacion\CompletarPortadas;
use App\Importacion\EscanearFuente;
use App\Importacion\RutaDeRclone;
use App\Models\Fuente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Las carpetas de OneDrive de donde sale la biblioteca.
 *
 * Sólo el administrador: quien invitás escucha, no configura de dónde viene el
 * contenido.
 */
class FuenteController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('settings/Fuentes', [
            'fuentes' => Fuente::query()
                ->withCount('series')
                ->orderBy('nombre')
                ->get()
                ->map(fn (Fuente $f) => [
                    'id' => $f->id,
                    'nombre' => $f->nombre,
                    'tipo' => $f->tipo,
                    'ruta' => $f->ruta,
                    'visibilidad' => $f->visibilidad,
                    'activa' => $f->activa,
                    'series_count' => $f->series_count,
                    'pistas' => $f->series()->withCount('pistas')->get()->sum('pistas_count'),
                    'revisada_en' => $f->revisada_en?->diffForHumans(),
                ]),
            // Series que todavía no tienen carátula: la pantalla ofrece completarlas.
            'portadasPendientes' => CompletarPortadas::pendientes()->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $this->validar($request);

        Fuente::create($datos);

        return back()->with('estado', 'Fuente agregada. Tocá «Refrescar biblioteca» para traer sus audios.');
    }

    public function update(Request $request, Fuente $fuente): RedirectResponse
    {
        $fuente->update($this->validar($request));

        return back()->with('estado', 'Fuente actualizada.');
    }

    /**
     * Borrar la fuente se lleva sus series y pistas (cascada). No borra nada de
     * OneDrive: el original siempre queda.
     */
    public function destroy(Fuente $fuente): RedirectResponse
    {
        $fuente->delete();

        return back()->with('estado', 'Fuente eliminada del catálogo. Los archivos en OneDrive quedaron intactos.');
    }

    /**
     * Prueba la conexión sin importar nada.
     *
     * Existe para que "no anda" tenga una respuesta concreta —falta autorizar
     * rclone, la carpeta no existe, no hay red— en vez de un refresco que no
     * trae nada y no explica por qué.
     */
    public function probar(Fuente $fuente, EscanearFuente $escanear): RedirectResponse
    {
        $problema = $escanear->lectorPara($fuente)->verificar($fuente->ruta);

        return back()->with(
            $problema ? 'error' : 'estado',
            $problema ?? 'La fuente responde bien.',
        );
    }

    /**
     * Una carpeta de OneDrive, para elegir la de una fuente nueva navegando en
     * vez de escribir la ruta. Como el explorador de Puya, pero acá se elige la
     * carpeta raíz en sí.
     *
     * Sin `ruta` arranca por los remotos de rclone (o las carpetas de OneDrive
     * del disco); si hay uno solo, entra directo, que es el caso de siempre.
     *
     * Contesta JSON y no una página: vive adentro del diálogo de agregar
     * fuente, que no se tiene que cerrar mientras se navega.
     */
    public function explorar(Request $request, EscanearFuente $escanear): JsonResponse
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in([Fuente::TIPO_RCLONE, Fuente::TIPO_LOCAL])],
            'ruta' => ['nullable', 'string', 'max:1024'],
        ]);

        $tipo = $datos['tipo'];
        $ruta = (string) ($datos['ruta'] ?? '');

        /*
         * Recorrer el disco del servidor en producción le mostraría a la
         * pantalla de administración carpetas que no tienen nada que ver con
         * la biblioteca. Una fuente local es para desarrollo.
         */
        abort_if($tipo === Fuente::TIPO_LOCAL && app()->isProduction(), 404);

        // Lo que llega acá va a parar a la línea de comandos de rclone.
        if ($ruta !== '' && ! ($tipo === Fuente::TIPO_RCLONE ? RutaDeRclone::esValida($ruta) : RutaDeRclone::sinSubir($ruta))) {
            throw ValidationException::withMessages(['ruta' => 'Esa no es una carpeta que se pueda explorar.']);
        }

        $lector = $escanear->lectorPara(new Fuente(['tipo' => $tipo]));

        $vacia = ['ruta' => $ruta, 'variasRaices' => false, 'migas' => [], 'carpetas' => [], 'audios' => 0, 'error' => null];

        try {
            // `listremotes` lee el rclone.conf, no va a la nube: es instantáneo.
            $raices = $lector->raices();

            if ($ruta === '' && count($raices) !== 1) {
                return response()->json([
                    ...$vacia,
                    'variasRaices' => count($raices) > 1,
                    'carpetas' => $raices,
                    'error' => $raices === [] ? $this->sinRaices($tipo) : null,
                ]);
            }

            $ruta = $ruta !== '' ? $ruta : $raices[0]['ruta'];
            $carpeta = $lector->explorar($ruta);
        } catch (Throwable $e) {
            return response()->json([...$vacia, 'ruta' => $ruta, 'error' => $e->getMessage()]);
        }

        return response()->json([
            // La de la última miga, normalizada: la que se guarda en la fuente.
            'ruta' => end($carpeta['migas'])['ruta'] ?? $ruta,
            // Para ofrecer volver a la lista de inicios, sólo si hay de dónde elegir.
            'variasRaices' => count($raices) > 1,
            ...$carpeta,
            'error' => null,
        ]);
    }

    private function sinRaices(string $tipo): string
    {
        return $tipo === Fuente::TIPO_RCLONE
            ? 'rclone no tiene ningún remoto configurado. Hay que correr «rclone config» en el servidor.'
            : 'No encontré la carpeta de OneDrive de esta máquina.';
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'tipo' => ['required', Rule::in([Fuente::TIPO_RCLONE, Fuente::TIPO_LOCAL])],
            'ruta' => ['required', 'string', 'max:1024'],
            'visibilidad' => ['required', Rule::in([Fuente::VISIBILIDAD_PRIVADA, Fuente::VISIBILIDAD_PUBLICA])],
            'activa' => ['boolean'],
        ]);
    }
}
