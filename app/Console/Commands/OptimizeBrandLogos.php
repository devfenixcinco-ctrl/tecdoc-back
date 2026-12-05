<?php

namespace App\Console\Commands;

use App\Models\Manufacturers;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Copia los logos de las marcas del catálogo a nuestro servidor, optimizados (PERF-01).
 *
 * Los logos de la tabla "manufacturers" vienen de una docena de sitios externos
 * (Wikimedia, worldvectorlogo, seeklogo...), algunos de más de 300 KB y sin caché. En un
 * celular cada sitio exige su propia conexión. Este comando los descarga y los guarda en
 * public/logos/marcas:
 *
 * - imágenes (PNG, JPG, WebP, GIF): en WebP, con el lado mayor en 460 px como máximo (el
 *   doble de los 230 px en que se muestran, para pantallas de alta densidad). Nunca se
 *   agrandan;
 * - SVG: tal cual, sin scripts.
 *
 * La API de marcas devuelve la copia local cuando existe; si un logo no se pudo descargar
 * se sigue usando la dirección original. Los logos de cdn.iconscout.com se dejan como
 * están: son el logo genérico que el sitio reconoce para mostrar el nombre de la marca.
 */
class OptimizeBrandLogos extends Command
{
    protected $signature = 'marcas:optimizar-logos {--forzar : Vuelve a descargar también los logos que ya tienen copia}';

    protected $description = 'Descarga y optimiza los logos de las marcas del catálogo';

    /** Lado mayor de los logos en píxeles (2 x 230 px que ocupan en el catálogo) */
    private const LADO_MAXIMO = 460;

    private const CALIDAD_WEBP = 85;

    /** Pausa entre descargas: Wikimedia responde 429 si se le piden muchas seguidas */
    private const PAUSA_MS = 500;

    /** Reintentos ante 429 o 503, esperando lo que indique Retry-After (máximo 30 s) */
    private const REINTENTOS = 4;

    /**
     * Imágenes más grandes no se procesan (se sigue usando la dirección original): GD
     * necesita unos 4 bytes por píxel para abrirlas
     */
    private const PIXELES_MAXIMOS = 50_000_000;

    /** Logo genérico de las marcas sin logo propio: el front lo compara por su dirección */
    private const HOST_GENERICO = 'cdn.iconscout.com';

    public const MANIFIESTO = 'app/logos-marcas.json';

    public const CARPETA = 'logos/marcas';

    public function handle(): int
    {
        // Algunos logos de Wikimedia miden miles de píxeles por lado y no caben en los
        // 128 MB que PHP tiene por defecto en el servidor
        if ($this->bytes(ini_get('memory_limit')) < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }

        $carpeta = public_path(self::CARPETA);
        File::ensureDirectoryExists($carpeta);

        $rutaManifiesto = storage_path(self::MANIFIESTO);
        $manifiesto = is_file($rutaManifiesto) ? json_decode(file_get_contents($rutaManifiesto), true) ?: [] : [];

        $resumen = ['copiados' => 0, 'sin_cambios' => 0, 'omitidos' => 0, 'fallidos' => 0];

        foreach (Manufacturers::orderBy('id')->get() as $marca) {
            $origen = (string) $marca->image;
            $host = parse_url($origen, PHP_URL_HOST);

            if (! $host || ! str_starts_with($origen, 'http') || $host === self::HOST_GENERICO) {
                unset($manifiesto[$marca->id]);
                $resumen['omitidos']++;

                continue;
            }

            $actual = $manifiesto[$marca->id] ?? null;
            if (! $this->option('forzar') && $actual && $actual['origen'] === $origen && is_file("{$carpeta}/{$actual['archivo']}")) {
                $resumen['sin_cambios']++;

                continue;
            }

            try {
                $archivo = $this->copiar($marca->id, $origen, $carpeta);
            } catch (Throwable $e) {
                $archivo = null;
                $this->warn("{$marca->name}: {$e->getMessage()}");
            }

            if ($archivo) {
                // Si antes había otra copia con distinta extensión, se borra
                if ($actual && $actual['archivo'] !== $archivo) {
                    File::delete("{$carpeta}/{$actual['archivo']}");
                }
                $manifiesto[$marca->id] = ['archivo' => $archivo, 'origen' => $origen];
                $resumen['copiados']++;
            } else {
                unset($manifiesto[$marca->id]);
                $resumen['fallidos']++;
            }

            // Se guarda después de cada logo: si el proceso se corta, lo copiado no se pierde
            $this->guardar($rutaManifiesto, $manifiesto);
        }

        $this->guardar($rutaManifiesto, $manifiesto);

        $this->info(sprintf(
            'Logos copiados: %d, sin cambios: %d, omitidos (genérico o sin logo): %d, fallidos (se usa la dirección original): %d',
            $resumen['copiados'], $resumen['sin_cambios'], $resumen['omitidos'], $resumen['fallidos']
        ));

        return self::SUCCESS;
    }

    /**
     * Descarga un logo y guarda su copia optimizada. Devuelve el nombre del archivo o
     * null si no se pudo.
     */
    private function copiar(int $id, string $origen, string $carpeta): ?string
    {
        // Wikimedia pide un User-Agent que identifique al sitio que descarga
        $agente = 'CatalogoFenix/1.0 (+'.config('app.url').') logos de marcas';

        for ($intento = 1; ; $intento++) {
            Sleep::for(self::PAUSA_MS)->milliseconds();

            $respuesta = Http::timeout(25)->withHeaders(['User-Agent' => $agente])->get($origen);

            if (! in_array($respuesta->status(), [429, 503]) || $intento > self::REINTENTOS) {
                break;
            }

            $espera = (int) $respuesta->header('Retry-After') ?: 2 ** $intento;
            Sleep::for(min($espera, 30))->seconds();
        }

        if (! $respuesta->successful() || $respuesta->body() === '') {
            $this->warn("Marca {$id}: la descarga respondió {$respuesta->status()}");

            return null;
        }

        $contenido = $respuesta->body();
        $tipo = strtolower((string) $respuesta->header('Content-Type'));

        if (str_contains($tipo, 'svg') || preg_match('/^\s*(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*(<!DOCTYPE[^>]*>\s*)?<svg/si', $contenido)) {
            file_put_contents("{$carpeta}/{$id}.svg", $this->svgSeguro($contenido));

            return "{$id}.svg";
        }

        $medidas = @getimagesizefromstring($contenido);
        if ($medidas && $medidas[0] * $medidas[1] > self::PIXELES_MAXIMOS) {
            $this->warn("Marca {$id}: la imagen mide {$medidas[0]} x {$medidas[1]} px, demasiado grande para procesarla");

            return null;
        }

        $imagen = @imagecreatefromstring($contenido);
        if (! $imagen) {
            $this->warn("Marca {$id}: el archivo no es una imagen que se pueda leer ({$tipo})");

            return null;
        }

        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $escala = min(1, self::LADO_MAXIMO / max($ancho, $alto));
        $nuevoAncho = max(1, (int) round($ancho * $escala));
        $nuevoAlto = max(1, (int) round($alto * $escala));

        // Lienzo con transparencia, para que los logos sin fondo sigan sin fondo
        $destino = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
        imagealphablending($destino, false);
        imagesavealpha($destino, true);
        imagefill($destino, 0, 0, imagecolorallocatealpha($destino, 0, 0, 0, 127));
        imagecopyresampled($destino, $imagen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

        $ok = imagewebp($destino, "{$carpeta}/{$id}.webp", self::CALIDAD_WEBP);
        imagedestroy($imagen);
        imagedestroy($destino);

        return $ok ? "{$id}.webp" : null;
    }

    private function guardar(string $ruta, array $manifiesto): void
    {
        file_put_contents($ruta, json_encode($manifiesto, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    /** "128M" → bytes; -1 (sin límite) cuenta como infinito */
    private function bytes(string $valor): float
    {
        if ($valor === '-1') {
            return INF;
        }

        $numero = (float) $valor;

        return match (strtolower(substr(trim($valor), -1))) {
            'g' => $numero * 1024 ** 3,
            'm' => $numero * 1024 ** 2,
            'k' => $numero * 1024,
            default => $numero,
        };
    }

    /** Quita scripts y atributos de eventos de un SVG de terceros antes de servirlo */
    private function svgSeguro(string $svg): string
    {
        $svg = preg_replace('#<script\b[^>]*>.*?</script>#si', '', $svg);
        $svg = preg_replace('#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $svg);

        return preg_replace('#(href\s*=\s*["\'])\s*javascript:[^"\']*#i', '$1#', $svg);
    }
}
