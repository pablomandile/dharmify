<?php

namespace App\Importacion\Lectores;

use App\Importacion\ArchivoEnLaFuente;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Lee una carpeta de la nube con rclone.
 *
 * Es el modo de producción: el server no tiene la biblioteca sincronizada.
 *
 * Se usa `lsjson`, que trae nombre, ruta y tamaño de todo en UNA llamada, en vez
 * de recorrer carpeta por carpeta. Nunca se descarga un archivo para listar: la
 * biblioteca real son ~63 GB y bajarla para armar el catálogo no es una opción.
 */
class LectorRclone implements LectorDeFuente
{
    private const AUDIO = ['mp3', 'm4a', 'wav', 'ogg', 'opus', 'flac', 'aac', 'wma'];

    /** Listar una biblioteca grande puede tardar minutos. */
    private const TIMEOUT = 900;

    public function verificar(string $raiz): ?string
    {
        if (! $this->binario()) {
            return 'No encontré el binario de rclone. Tiene que estar en bin/rclone del proyecto o en el PATH.';
        }

        $proceso = new Process([$this->binario(), 'lsjson', $raiz, '--max-depth', '1'], timeout: 60);
        $proceso->run();

        if (! $proceso->isSuccessful()) {
            // El error de rclone es más útil que cualquier cosa que inventemos:
            // dice si falta autorizar, si la carpeta no existe o si no hay red.
            return trim($proceso->getErrorOutput()) ?: 'rclone no pudo leer la carpeta.';
        }

        return null;
    }

    public function listar(string $raiz, ?array $extensiones = null): iterable
    {
        $proceso = new Process(
            [$this->binario(), 'lsjson', $raiz, '--recursive', '--files-only', '--no-modtime'],
            timeout: self::TIMEOUT,
        );
        $proceso->run();

        if (! $proceso->isSuccessful()) {
            throw new \RuntimeException(trim($proceso->getErrorOutput()) ?: 'rclone falló al listar.');
        }

        $items = json_decode($proceso->getOutput(), true) ?: [];
        $buscadas = $extensiones ?? self::AUDIO;

        foreach ($items as $item) {
            $ruta = (string) ($item['Path'] ?? '');
            $extension = mb_strtolower(pathinfo($ruta, PATHINFO_EXTENSION));

            if (! in_array($extension, $buscadas, strict: true)) {
                continue;
            }

            yield new ArchivoEnLaFuente(
                ruta: $ruta,
                nombre: (string) ($item['Name'] ?? basename($ruta)),
                bytes: (int) ($item['Size'] ?? 0),
            );
        }
    }

    public function cabecera(string $raiz, string $ruta, int $bytes = 400000): ?string
    {
        $cabecera = null;

        $this->cabeceras(
            $raiz,
            [$ruta],
            function (string $_, ?string $datos) use (&$cabecera) {
                $cabecera = $datos;
            },
            $bytes,
            paralelo: 1,
        );

        return $cabecera;
    }

    public function cabeceras(string $raiz, array $rutas, callable $alLlegar, int $bytes = 400000, int $paralelo = 3): void
    {
        $binario = $this->binario();
        $raiz = rtrim($raiz, '/');
        $pendientes = $rutas;

        /** @var array<string, Process> $corriendo */
        $corriendo = [];

        while ($pendientes !== [] || $corriendo !== []) {
            while ($pendientes !== [] && count($corriendo) < max(1, $paralelo)) {
                $ruta = array_shift($pendientes);

                // `cat --head` trae sólo los primeros bytes: 400 KB alcanzan
                // para los tags y la carátula. Bajar el archivo entero serían
                // ~25 MB por pista.
                $proceso = new Process(
                    [$binario, 'cat', '--head', (string) $bytes, $raiz.'/'.$ruta],
                    /*
                     * rclone está escrito en Go y arranca un puñado de hilos del
                     * sistema por proceso. El hosting limita cuántos puede tener
                     * la cuenta entera —contando los del servidor web— y con
                     * cuatro lecturas a la vez el límite se cruza: rclone muere
                     * con "failed to create new OS thread (have 14 already;
                     * errno=11)" y devuelve un encabezado vacío.
                     *
                     * Achicar el planificador de Go baja los hilos por proceso.
                     * Para esto no cuesta nada: el trabajo es esperar la red, no
                     * calcular.
                     */
                    env: ['GOMAXPROCS' => '2'],
                    timeout: 120,
                );
                $proceso->start();
                $corriendo[$ruta] = $proceso;
            }

            foreach ($corriendo as $ruta => $proceso) {
                try {
                    /*
                     * Con `start()` el vencimiento no se controla solo: sin esta
                     * llamada, un archivo que la nube nunca contesta deja el
                     * barrido colgado para siempre.
                     */
                    $proceso->checkTimeout();
                } catch (ProcessTimedOutException) {
                    unset($corriendo[$ruta]);
                    $alLlegar($ruta, null);

                    continue;
                }

                if ($proceso->isRunning()) {
                    continue;
                }

                unset($corriendo[$ruta]);
                $alLlegar($ruta, $proceso->isSuccessful() ? $proceso->getOutput() : null);
            }

            if ($corriendo !== []) {
                // Sin la pausa, el bucle quema un núcleo entero preguntando si
                // ya terminaron, que es justo lo que no sobra en un hosting
                // compartido.
                usleep(50000);
            }
        }
    }

    public function traer(string $raiz, string $ruta, string $destino): bool
    {
        @mkdir(dirname($destino), 0775, true);

        /*
         * `copyto` y no `copy`: copy deja el archivo con su nombre original
         * dentro de la carpeta destino, y acá el nombre lo decidimos nosotros
         * (la clave estable), porque en la biblioteca hay 157 nombres repetidos.
         *
         * `--no-traverse` evita que rclone liste la carpeta entera para copiar
         * un solo archivo: con bibliotecas grandes es la diferencia entre
         * segundos y minutos.
         */
        $proceso = new Process(
            [$this->binario(), 'copyto', rtrim($raiz, '/').'/'.$ruta, $destino, '--no-traverse'],
            timeout: 1800,
        );
        $proceso->run();

        return $proceso->isSuccessful() && is_file($destino);
    }

    public function subir(string $raiz, string $ruta, string $origen): bool
    {
        if (! is_file($origen) || ! $this->binario()) {
            return false;
        }

        // `copyto` otra vez: el nombre en el destino lo decidimos nosotros y no
        // tiene por qué ser el del archivo temporal que subió el navegador.
        $proceso = new Process(
            [$this->binario(), 'copyto', $origen, rtrim($raiz, '/').'/'.$ruta, '--no-traverse'],
            timeout: 600,
        );
        $proceso->run();

        return $proceso->isSuccessful();
    }

    public function existe(string $raiz, string $ruta): bool
    {
        if (! $this->binario()) {
            return false;
        }

        /*
         * `lsjson` sobre el archivo en concreto. Cuando no está, rclone falla
         * con "directory not found" y sale distinto de cero — que es justo lo
         * que hace de esto una verificación de verdad y no un sello de goma.
         */
        $proceso = new Process(
            [$this->binario(), 'lsjson', rtrim($raiz, '/').'/'.$ruta],
            timeout: 120,
        );
        $proceso->run();

        return $proceso->isSuccessful() && trim($proceso->getOutput()) !== '[]';
    }

    /** Los remotos que están en el rclone.conf del servidor. */
    public function raices(): array
    {
        $salida = $this->correr(['listremotes']);

        return array_values(array_map(
            fn (string $remoto) => ['nombre' => rtrim($remoto, ':'), 'ruta' => $remoto],
            array_filter(array_map('trim', explode("\n", $salida))),
        ));
    }

    /**
     * Un `lsjson` de un solo nivel: nombres, sin tamaños de carpetas ni fechas.
     * Un listado recursivo para contar los audios de cada subcarpeta serían
     * minutos contra la biblioteca real; esto es una llamada de segundos.
     */
    public function explorar(string $ruta): array
    {
        $items = json_decode($this->correr(['lsjson', $ruta, '--max-depth', '1', '--no-modtime', '--no-mimetype']), true) ?: [];

        // `onedrive:` + `Budismo` → `onedrive:Budismo`; de ahí para abajo, con `/`.
        $base = str_ends_with($ruta, ':') ? $ruta : rtrim($ruta, '/').'/';

        $carpetas = [];
        $audios = 0;

        foreach ($items as $item) {
            $nombre = (string) ($item['Name'] ?? '');

            if ($item['IsDir'] ?? false) {
                $carpetas[] = ['nombre' => $nombre, 'ruta' => $base.$nombre];
            } elseif (in_array(mb_strtolower(pathinfo($nombre, PATHINFO_EXTENSION)), self::AUDIO, strict: true)) {
                $audios++;
            }
        }

        usort($carpetas, fn (array $a, array $b) => strnatcasecmp($a['nombre'], $b['nombre']));

        return ['migas' => $this->migas($ruta), 'carpetas' => $carpetas, 'audios' => $audios];
    }

    /**
     * `onedrive:Budismo/Dharma` → onedrive › Budismo › Dharma.
     *
     * @return list<array{nombre: string, ruta: string}>
     */
    private function migas(string $ruta): array
    {
        [$remoto, $resto] = explode(':', $ruta, 2) + [1 => ''];

        $acumulada = $remoto.':';
        $migas = [['nombre' => $remoto, 'ruta' => $acumulada]];

        foreach (array_filter(explode('/', $resto), fn (string $parte) => $parte !== '') as $parte) {
            $acumulada .= str_ends_with($acumulada, ':') ? $parte : '/'.$parte;
            $migas[] = ['nombre' => $parte, 'ruta' => $acumulada];
        }

        return $migas;
    }

    /**
     * Corre rclone y devuelve lo que escribió, o falla con su propio mensaje,
     * que dice mejor que nada si falta autorizar, si la carpeta no existe o si
     * no hay red.
     *
     * @param  list<string>  $argumentos
     */
    private function correr(array $argumentos): string
    {
        if (! $this->binario()) {
            throw new \RuntimeException('No encontré el binario de rclone. Tiene que estar en bin/rclone del proyecto o en el PATH.');
        }

        // GOMAXPROCS: menos hilos por proceso, por el límite del hosting (ver cabeceras()).
        $proceso = new Process([$this->binario(), ...$argumentos], env: ['GOMAXPROCS' => '2'], timeout: 60);
        $proceso->run();

        if (! $proceso->isSuccessful()) {
            throw new \RuntimeException(trim($proceso->getErrorOutput()) ?: 'rclone no pudo leer la carpeta.');
        }

        return $proceso->getOutput();
    }

    /**
     * Primero el binario del proyecto y después el del PATH: así el mismo código
     * anda en Windows y en el hosting, donde rclone es un archivo suelto que se
     * sube a mano porque no hay gestor de paquetes.
     */
    private function binario(): ?string
    {
        foreach (['bin/rclone.exe', 'bin/rclone'] as $relativo) {
            $ruta = base_path($relativo);

            if (is_file($ruta)) {
                return $ruta;
            }
        }

        $enPath = trim((string) shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where rclone 2>NUL' : 'command -v rclone 2>/dev/null'));

        return $enPath !== '' ? explode("\n", $enPath)[0] : null;
    }
}
