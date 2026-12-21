<?php

namespace App\Importacion\Lectores;

use App\Importacion\ArchivoEnLaFuente;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Lee una carpeta del disco.
 *
 * Es lo que permite trabajar contra el OneDrive que sincroniza Windows. Detalle
 * que importa: los archivos ahí suelen ser marcadores de "Archivos a pedido",
 * no copias reales. Listar nombres, tamaños y rutas NO los descarga; abrirlos
 * sí, y descarga el archivo ENTERO. Por eso este lector nunca lee contenido.
 */
class LectorLocal implements LectorDeFuente
{
    private const AUDIO = ['mp3', 'm4a', 'wav', 'ogg', 'opus', 'flac', 'aac', 'wma'];

    public function verificar(string $raiz): ?string
    {
        if (! is_dir($raiz)) {
            return 'La carpeta no existe o no se puede leer desde el servidor.';
        }

        return null;
    }

    /**
     * OJO: sobre una carpeta de OneDrive sincronizada, leer aunque sea el primer
     * byte HIDRATA el archivo entero. Para sacar carátulas conviene correr esto
     * contra una fuente rclone, que sí trae sólo el encabezado.
     */
    public function cabecera(string $raiz, string $ruta, int $bytes = 400000): ?string
    {
        $completa = rtrim(str_replace('\\', '/', $raiz), '/').'/'.$ruta;

        if (! is_file($completa)) {
            return null;
        }

        $fh = @fopen($completa, 'rb');

        if (! $fh) {
            return null;
        }

        $datos = fread($fh, max(1, $bytes));
        fclose($fh);

        return $datos !== false ? $datos : null;
    }

    /**
     * En disco no hay nada que paralelizar: el costo no es la espera de red
     * sino la hidratación del archivo, y lanzar cuatro a la vez sólo bajaría
     * cuatro archivos enteros en vez de uno.
     */
    public function cabeceras(string $raiz, array $rutas, callable $alLlegar, int $bytes = 400000, int $paralelo = 3): void
    {
        foreach ($rutas as $ruta) {
            $alLlegar($ruta, $this->cabecera($raiz, $ruta, $bytes));
        }
    }

    public function traer(string $raiz, string $ruta, string $destino): bool
    {
        $origen = rtrim(str_replace('\\', '/', $raiz), '/').'/'.$ruta;

        if (! is_file($origen)) {
            return false;
        }

        @mkdir(dirname($destino), 0775, true);

        // copy() sobre un marcador de OneDrive lo hidrata primero: es lento la
        // primera vez, pero es exactamente lo que se está pidiendo.
        return copy($origen, $destino);
    }

    public function subir(string $raiz, string $ruta, string $origen): bool
    {
        if (! is_file($origen)) {
            return false;
        }

        $destino = rtrim(str_replace('\\', '/', $raiz), '/').'/'.$ruta;

        @mkdir(dirname($destino), 0775, true);

        return copy($origen, $destino);
    }

    public function existe(string $raiz, string $ruta): bool
    {
        return is_file(rtrim(str_replace('\\', '/', $raiz), '/').'/'.$ruta);
    }

    /**
     * Las carpetas de OneDrive que sincroniza Windows (personal y de trabajo),
     * y si no hay ninguna, la carpeta del usuario.
     */
    public function raices(): array
    {
        $candidatas = array_filter([
            getenv('OneDriveConsumer') ?: null,
            getenv('OneDriveCommercial') ?: null,
            getenv('OneDrive') ?: null,
        ]);

        if ($candidatas === []) {
            $candidatas = array_filter([getenv('USERPROFILE') ?: getenv('HOME') ?: null]);
        }

        $raices = [];

        foreach ($candidatas as $candidata) {
            $ruta = rtrim(str_replace('\\', '/', $candidata), '/');

            if (is_dir($ruta)) {
                // OneDrive y OneDriveConsumer suelen ser la misma carpeta.
                $raices[$ruta] = ['nombre' => basename($ruta), 'ruta' => $ruta];
            }
        }

        return array_values($raices);
    }

    /**
     * Sólo nombres: `scandir` sobre una carpeta de OneDrive con «Archivos a
     * pedido» no descarga nada.
     */
    public function explorar(string $ruta): array
    {
        $ruta = str_replace('\\', '/', $ruta);
        $ruta = preg_match('#^[A-Za-z]:/?$#', $ruta) ? rtrim($ruta, '/').'/' : rtrim($ruta, '/');

        $nombres = is_dir($ruta) ? @scandir($ruta) : false;

        if ($nombres === false) {
            throw new \RuntimeException('La carpeta no existe o no se puede leer.');
        }

        $carpetas = [];
        $audios = 0;

        foreach ($nombres as $nombre) {
            // Ocultas (.git, .tmp.drivedownload) y las de sistema de Windows.
            if (str_starts_with($nombre, '.') || str_starts_with($nombre, '$')) {
                continue;
            }

            $completa = str_ends_with($ruta, '/') ? $ruta.$nombre : $ruta.'/'.$nombre;

            if (is_dir($completa)) {
                $carpetas[] = ['nombre' => $nombre, 'ruta' => $completa];
            } elseif (in_array(mb_strtolower(pathinfo($nombre, PATHINFO_EXTENSION)), self::AUDIO, strict: true)) {
                $audios++;
            }
        }

        usort($carpetas, fn (array $a, array $b) => strnatcasecmp($a['nombre'], $b['nombre']));

        return ['migas' => $this->migas($ruta), 'carpetas' => $carpetas, 'audios' => $audios];
    }

    /**
     * `C:/Users/vos/OneDrive` → C: › Users › vos › OneDrive, cada una con su
     * ruta para volver ahí.
     *
     * @return list<array{nombre: string, ruta: string}>
     */
    private function migas(string $ruta): array
    {
        if (preg_match('#^([A-Za-z]:)/?(.*)$#', $ruta, $m)) {
            $acumulada = $m[1];
            $migas = [['nombre' => $m[1], 'ruta' => $m[1].'/']];
            $resto = $m[2];
        } else {
            $acumulada = '';
            $migas = [['nombre' => '/', 'ruta' => '/']];
            $resto = ltrim($ruta, '/');
        }

        foreach (array_filter(explode('/', $resto), fn (string $parte) => $parte !== '') as $parte) {
            $acumulada .= '/'.$parte;
            $migas[] = ['nombre' => $parte, 'ruta' => $acumulada];
        }

        return $migas;
    }

    public function listar(string $raiz, ?array $extensiones = null): iterable
    {
        $buscadas = $extensiones ?? self::AUDIO;
        $raiz = rtrim(str_replace('\\', '/', $raiz), '/');

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
        );

        foreach ($it as $archivo) {
            if (! $archivo->isFile()) {
                continue;
            }

            if (! in_array(mb_strtolower($archivo->getExtension()), $buscadas, strict: true)) {
                continue;
            }

            $completa = str_replace('\\', '/', $archivo->getPathname());

            yield new ArchivoEnLaFuente(
                ruta: ltrim(mb_substr($completa, mb_strlen($raiz)), '/'),
                nombre: $archivo->getFilename(),
                // getSize() sobre un marcador devuelve el tamaño real del
                // original en la nube, sin traerlo.
                bytes: (int) $archivo->getSize(),
            );
        }
    }
}
