<?php

namespace App\Importacion\Lectores;

use App\Importacion\ArchivoEnLaFuente;

/**
 * Lista los audios de una fuente.
 *
 * Existe con dos implementaciones porque el server y la máquina de desarrollo
 * ven la misma biblioteca de formas distintas: allá por la API de OneDrive,
 * acá por la carpeta que sincroniza Windows. El escaneo no sabe cuál le tocó.
 */
interface LectorDeFuente
{
    /**
     * Lo que hay en la fuente.
     *
     * Por omisión, los audios. Las carpetas de las series traen además el flyer
     * del evento —110 jpg en la biblioteca real—, y para muchas series ésa es la
     * única carátula que existe: el mp3 no trae ninguna imagen adentro.
     *
     * @param  list<string>|null  $extensiones  null = las de audio
     * @return iterable<ArchivoEnLaFuente>
     */
    public function listar(string $raiz, ?array $extensiones = null): iterable;

    /**
     * Los primeros bytes de un archivo, sin traerlo entero.
     *
     * Es lo que permite sacar la carátula y los tags: viven en el encabezado.
     * Bajar los archivos completos para leerlos serían decenas de gigas.
     */
    public function cabecera(string $raiz, string $ruta, int $bytes = 400000): ?string;

    /**
     * Los encabezados de muchos archivos, avisando por cada uno apenas llega.
     *
     * Es un método aparte y no un `foreach` sobre `cabecera()` por una razón
     * medida contra la biblioteca real: cada lectura de OneDrive tarda unos 9
     * segundos y casi todo es espera de red, no transferencia (32 KB tardan
     * 7,5 s; 400 KB, 9 s). De a cuatro en paralelo, ocho archivos pasaron de
     * 81 a 10 segundos. Sobre 928 pistas es la diferencia entre dos horas y
     * media y media hora.
     *
     * El tope de tres tampoco es arbitrario: con cuatro, el hosting se queda
     * sin hilos para la cuenta y rclone devuelve encabezados vacíos. Con dos y
     * con tres, las seis lecturas de prueba salieron enteras.
     *
     * Se entrega por callback y no como arreglo para no juntar cientos de
     * encabezados de 400 KB en memoria: cada uno se procesa y se descarta. De
     * paso, el trabajo queda guardado aunque el proceso muera a la mitad.
     *
     * @param  list<string>  $rutas
     * @param  callable(string, ?string): void  $alLlegar  recibe (ruta, encabezado o null)
     */
    public function cabeceras(string $raiz, array $rutas, callable $alLlegar, int $bytes = 400000, int $paralelo = 3): void;

    /**
     * Trae un archivo completo al server.
     *
     * Es lo que pasa cuando alguien le da play a algo que está sólo en la nube.
     */
    public function traer(string $raiz, string $ruta, string $destino): bool;

    /**
     * Manda un archivo del server a la fuente.
     *
     * Es el camino inverso de `traer()` y la única escritura que hace la app:
     * hasta que existió, sólo listaba y leía. Lo justifica la regla número uno
     * del proyecto —la nube es la única copia que importa, el server es
     * descartable—: una transcripción que alguien sube y que viviera sólo acá
     * abajo se perdería en la próxima purga sin que nadie se entere.
     *
     * Nunca borra nada. Si en la fuente ya hay un archivo con ese nombre, lo
     * reemplaza, que es lo que se espera al subir una versión corregida.
     */
    public function subir(string $raiz, string $ruta, string $origen): bool;

    /**
     * Si un archivo está en la fuente.
     *
     * Existe para confirmar una subida, y por eso pregunta de verdad en vez de
     * confiar en que el comando anterior devolvió cero: subir y dar por hecho
     * que llegó es cómo se pierden archivos en silencio.
     */
    public function existe(string $raiz, string $ruta): bool;

    /** Para avisar con claridad cuando la fuente no existe o no se puede leer. */
    public function verificar(string $raiz): ?string;

    /**
     * Por dónde se empieza a buscar la carpeta de una fuente nueva: los remotos
     * de rclone, o las carpetas de OneDrive del disco.
     *
     * @return list<array{nombre: string, ruta: string}>
     */
    public function raices(): array;

    /**
     * Una carpeta, para elegir la de una fuente sin escribir la ruta a mano:
     * el camino hasta ella, sus subcarpetas —cada una sería una serie— y
     * cuántos audios tiene sueltos.
     *
     * Las rutas que devuelve son completas, de las que se guardan en la
     * fuente: elegir una es copiarla tal cual.
     *
     * @return array{
     *     migas: list<array{nombre: string, ruta: string}>,
     *     carpetas: list<array{nombre: string, ruta: string}>,
     *     audios: int,
     * }
     *
     * @throws \RuntimeException si la carpeta no se puede leer
     */
    public function explorar(string $ruta): array;
}
