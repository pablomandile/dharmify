<?php

namespace App\Importacion;

use App\Models\Fuente;
use App\Models\Serie;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Les pone carátula a las series que todavía no se revisaron, de a tandas.
 *
 * Existe porque «Refrescar biblioteca» sólo registra series y audios: las
 * carátulas salían de dos comandos que había que correr a mano, y una fuente
 * nueva quedaba con la grilla entera en blanco hasta que alguien se acordara.
 *
 * Va por tandas con un presupuesto de tiempo y no todo de una, por el hosting
 * compartido: cada lectura de la nube son unos diez segundos, y una biblioteca
 * de 146 series son minutos, más de lo que aguanta un pedido web. La pantalla
 * pide tandas hasta que no quede ninguna, como la importación de Puya.
 *
 * Cada serie sale de la tanda con carátula: la de la carpeta, la del mp3 o,
 * si no hay ninguna, una dibujada. Así el trabajo siempre avanza —una serie sin
 * imagen no vuelve a la cola— y la grilla nunca queda con huecos.
 */
class CompletarPortadas
{
    /** Las que conviven con los mp3 en las carpetas de los eventos. */
    public const IMAGENES = ['jpg', 'jpeg', 'png', 'webp'];

    /**
     * Cuánto trabaja una tanda antes de devolver el control.
     *
     * Una serie sin carátula en ningún lado puede costar seis lecturas de la
     * nube —casi un minuto— y no se corta a la mitad, así que esto es un piso,
     * no un techo: lo que garantiza es que una tanda no empiece otra serie
     * pasados los 20 segundos.
     */
    private const PRESUPUESTO_SEGUNDOS = 20;

    /**
     * El listado de imágenes de una fuente se guarda un rato.
     *
     * Es un listado recursivo de la fuente entera (unos segundos contra la
     * nube); repetirlo en cada una de las decenas de tandas sería pagar lo
     * mismo cada vez por una respuesta que no cambia.
     */
    private const LISTADO_SEGUNDOS = 900;

    public function __construct(
        private readonly EscanearFuente $escanear,
        private readonly ExtraerPortada $extraer,
        private readonly GenerarPortada $generar,
    ) {}

    /**
     * Las series que faltan: nunca revisadas y con algo para escuchar. Lo que
     * subió una persona a mano no entra nunca.
     *
     * @return Builder<Serie>
     */
    public static function pendientes(): Builder
    {
        return Serie::query()
            ->whereNull('portada_revisada_en')
            ->where(fn ($q) => $q->whereNull('portada_origen')->orWhere('portada_origen', '!=', Serie::PORTADA_MANUAL))
            ->has('pistas');
    }

    /**
     * Una tanda.
     *
     * @return array{con_imagen: int, dibujadas: int, faltan: int}
     */
    public function tanda(): array
    {
        $inicio = microtime(true);
        $conImagen = 0;
        $dibujadas = 0;

        while (microtime(true) - $inicio < self::PRESUPUESTO_SEGUNDOS) {
            $serie = self::pendientes()->with('fuente')->orderBy('id')->first();

            if ($serie === null) {
                break;
            }

            $this->completar($serie) ? $conImagen++ : $dibujadas++;
        }

        return [
            'con_imagen' => $conImagen,
            'dibujadas' => $dibujadas,
            'faltan' => self::pendientes()->count(),
        ];
    }

    /**
     * Si no se puede listar la fuente, la tanda falla entera y no se marca
     * nada: con la nube caída, seguir de largo le dibujaría una genérica a
     * series que sí tienen flyer, y quedarían revisadas para siempre.
     *
     * @return bool si se encontró una imagen de verdad (false: se dibujó)
     */
    private function completar(Serie $serie): bool
    {
        $imagenes = $this->imagenesDe($serie->fuente)[$serie->carpeta] ?? [];

        try {
            if (($this->extraer)($serie, $imagenes)) {
                return true;
            }
        } catch (Throwable $e) {
            // Una serie que la nube no deja leer no puede frenar a las demás:
            // se le dibuja la suya y se sigue.
            Log::warning('No se pudo buscar la carátula de una serie.', [
                'serie' => $serie->titulo,
                'excepcion' => $e->getMessage(),
            ]);
        }

        ($this->generar)($serie);

        return false;
    }

    /**
     * Las imágenes sueltas de cada carpeta de una fuente.
     *
     * @return array<string, list<ArchivoEnLaFuente>> carpeta → imágenes
     */
    private function imagenesDe(Fuente $fuente): array
    {
        // Si el listado falla, la excepción sale de acá sin guardarse.
        $filas = Cache::remember(
            "portadas:imagenes:{$fuente->id}:{$fuente->revisada_en?->timestamp}",
            self::LISTADO_SEGUNDOS,
            fn () => array_map(
                fn (ArchivoEnLaFuente $a) => [$a->ruta, $a->nombre, $a->bytes],
                iterator_to_array($this->escanear->lectorPara($fuente)->listar($fuente->ruta, self::IMAGENES), false),
            ),
        );

        $porCarpeta = [];

        foreach ($filas as [$ruta, $nombre, $bytes]) {
            $imagen = new ArchivoEnLaFuente($ruta, $nombre, $bytes);
            $porCarpeta[$imagen->serie()][] = $imagen;
        }

        return $porCarpeta;
    }
}
