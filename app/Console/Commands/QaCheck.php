<?php

namespace App\Console\Commands;

use App\Services\ClientRegistry;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Validación técnica de un despliegue (QA-01): revisa desde fuera, como lo haría
 * TecAlliance, los criterios que se pueden comprobar con peticiones HTTP.
 */
class QaCheck extends Command
{
    protected $signature = 'qa:revisar
        {sitio : URL pública del frontend, p. ej. https://tecdoc.pruebasfenix.com}
        {--api= : URL de la API con /api (por defecto {sitio}/api)}
        {--cliente= : Cliente configurado (por defecto el cliente por defecto)}
        {--produccion : El sitio es producción: debe permitir la indexación}
        {--guardar= : Guarda el resultado en Markdown en esta ruta}';

    protected $description = 'Revisa un despliegue: credenciales, indexación, 404, rendimiento, proxy y configuración (QA-01)';

    private const OK = 'Cumple';

    private const FAIL = 'No cumple';

    private const WARN = 'Revisar';

    /** @var array<int, array{0: string, 1: string, 2: string, 3: string}> */
    private array $results = [];

    private string $site;

    private string $api;

    private string $client;

    public function handle(ClientRegistry $clients): int
    {
        $this->site = rtrim($this->argument('sitio'), '/');
        $this->api = rtrim($this->option('api') ?: $this->site.'/api', '/');
        $this->client = $this->option('cliente') ?: $clients->default();
        $settings = $clients->get($this->client);

        $home = $this->get($this->site.'/');
        $this->add('General', 'El sitio responde', $home?->successful() ? self::OK : self::FAIL, $this->status($home));

        $scripts = $home ? $this->scripts($home->body()) : [];

        $this->checkCredentials($scripts, $settings);
        $this->checkIndexing($home);
        $this->checkNotFound();
        $this->checkPerformance($scripts);
        $this->checkSeo($home);
        $this->checkApi($settings);
        $this->checkSettings($settings);

        return $this->report();
    }

    // ---------- SEC-01 y SEC-02 ----------

    /**
     * @param  array<string, string>  $scripts  URL => contenido de cada archivo JS del frontend
     */
    private function checkCredentials(array $scripts, array $settings): void
    {
        if (! $scripts) {
            $this->add('Seguridad', 'Clave de TecDoc fuera del frontend', self::WARN, 'No se pudieron descargar los archivos JavaScript del sitio');

            return;
        }

        $key = $settings['tecdoc']['api_key'] ?? null;
        $found = collect($scripts)->filter(fn ($code) => ($key && str_contains($code, $key))
            || stripos($code, 'x-api-key') !== false
            || str_contains($code, 'webservice.tecalliance'));

        $this->add(
            'Seguridad',
            'Clave de TecDoc fuera del frontend (SEC-01)',
            $found->isEmpty() ? self::OK : self::FAIL,
            $found->isEmpty()
                ? count($scripts).' archivos JavaScript revisados'.($key ? ', sin la clave configurada' : ' (sin clave local para comparar)').' ni llamadas directas a TecAlliance'
                : 'Aparece en: '.$found->keys()->map(fn ($url) => basename($url))->join(', ')
        );
    }

    // ---------- SEO-02 ----------

    private function checkIndexing(?Response $home): void
    {
        $production = $this->option('produccion');
        $robots = $this->get($this->site.'/robots.txt');
        $blocksAll = $robots?->successful() && preg_match('#^Disallow:\s*/\s*$#mi', $robots->body());
        $header = strtolower((string) $home?->header('X-Robots-Tag'));

        if ($production) {
            $ok = $robots?->successful() && ! $blocksAll && ! str_contains($header, 'noindex');
            $this->add('SEO', 'Producción indexable (SEO-02)', $ok ? self::OK : self::FAIL, "robots.txt: {$this->status($robots)}; X-Robots-Tag: ".($header ?: 'sin cabecera'));

            return;
        }

        $this->add('SEO', 'robots.txt bloquea el entorno de pruebas (SEO-02)', $blocksAll ? self::OK : self::FAIL, $robots?->successful() ? preg_replace('/\s*\R\s*/', ' / ', trim($robots->body())) : $this->status($robots));
        $this->add('SEO', 'Cabecera X-Robots-Tag noindex (SEO-02)', str_contains($header, 'noindex') ? self::OK : self::FAIL, $header ?: 'sin cabecera');
    }

    // ---------- FUNC-05 ----------

    private function checkNotFound(): void
    {
        $response = $this->get($this->site.'/qa-ruta-inexistente-'.Str::lower(Str::random(6)));
        $isApp = $response && str_contains($response->body(), 'id="app"');

        $this->add(
            'Funcionalidad',
            'Ruta inexistente responde 404 con la página de la app (FUNC-05)',
            $response?->status() === 404 && $isApp ? self::OK : self::FAIL,
            $this->status($response).($isApp ? ', muestra la app' : ', no muestra la app')
        );
    }

    // ---------- PERF-01 ----------

    /**
     * @param  array<string, string>  $scripts
     */
    private function checkPerformance(array $scripts): void
    {
        $url = array_key_first($scripts);

        if (! $url) {
            return;
        }

        $raw = $this->get($url, ['Accept-Encoding' => 'gzip, br'], decode: false);
        $encoding = (string) $raw?->header('Content-Encoding');
        $cache = (string) $raw?->header('Cache-Control');

        $this->add('Rendimiento', 'Compresión de JavaScript (PERF-01)', $encoding ? self::OK : self::FAIL, $encoding ?: 'sin Content-Encoding');
        $this->add('Rendimiento', 'Caché larga de archivos con hash (PERF-01)', str_contains($cache, 'immutable') ? self::OK : self::WARN, $cache ?: 'sin Cache-Control');
    }

    // ---------- SEO-01 y SEO-03 ----------

    private function checkSeo(?Response $home): void
    {
        $html = $home?->body() ?? '';
        $hasMeta = str_contains($html, 'name="description"') && str_contains($html, 'property="og:title"');
        $hasContent = (bool) preg_match('#<div id="app">\s*(?:<[^>]+>\s*)*<h1>#', $html);

        $this->add(
            'SEO',
            'HTML con metadatos y contenido sin JavaScript (SEO-01, SEO-03)',
            $hasMeta && $hasContent ? self::OK : self::WARN,
            $hasMeta && $hasContent
                ? 'Título, descripción, Open Graph y contenido en el HTML'
                : 'El HTML no trae metadatos ni contenido: el frontend se sirve como sitio estático y no a través de Laravel'
        );
    }

    // ---------- SEC-01, SEC-03, CFG-01, LGPD-02 ----------

    private function checkApi(array $settings): void
    {
        $config = $this->get("{$this->api}/config/{$this->client}");
        $secrets = array_filter([$settings['tecdoc']['api_key'] ?? null, $settings['meta_capi']['access_token'] ?? null]);
        $leaks = $config && (
            array_intersect(['tecdoc', 'meta_capi'], array_keys((array) $config->json())) !== []
            || collect($secrets)->contains(fn ($secret) => str_contains($config->body(), $secret))
        );

        $this->add('Configuración', 'Configuración pública sin credenciales (CFG-01)', $config?->successful() && ! $leaks ? self::OK : self::FAIL, $this->status($config).($leaks ? ', expone credenciales' : ''));

        $denied = $this->post("{$this->api}/tecdoc/{$this->client}", ['metodoNoPermitido' => []]);
        $limit = $denied?->header('X-RateLimit-Limit');
        $this->add('Seguridad', 'El proxy rechaza métodos no permitidos (SEC-01)', $denied?->status() === 422 ? self::OK : self::FAIL, $this->status($denied));
        $this->add('Seguridad', 'Límite de solicitudes en el proxy (SEC-03)', $limit ? self::OK : self::FAIL, $limit ? "{$limit} por minuto" : 'sin cabecera X-RateLimit-Limit');

        $articles = $this->post("{$this->api}/tecdoc/{$this->client}", ['getArticles' => [
            'articleCountry' => $settings['country'] ?? 'CO', 'perPage' => 1, 'page' => 1,
        ]]);
        $this->add(
            'Seguridad',
            'El proxy consulta TecDoc con la clave del servidor (SEC-01, SEC-02)',
            $articles?->successful() ? self::OK : self::FAIL,
            $articles?->successful()
                ? 'TecDoc responde'
                : $this->status($articles).' — revisar la clave de TecDoc del servidor (storage/logs/laravel.log)'
        );

        $legal = $this->get("{$this->api}/legal/{$this->client}/privacidad");
        $this->add('LGPD', 'Política de privacidad publicada (LGPD-02)', $legal?->successful() ? self::OK : self::FAIL, $this->status($legal));

        $root = Str::beforeLast($this->api, '/api');
        $env = $this->get($root.'/.env');
        $exposed = $env?->successful() && str_contains($env->body(), 'APP_KEY=');
        $this->add('Seguridad', 'El archivo .env del backend no es accesible', $exposed ? self::FAIL : self::OK, $this->status($env));
    }

    // ---------- Configuración del cliente (insumos) ----------

    private function checkSettings(array $settings): void
    {
        $checks = [
            ['LGPD', 'Banner de cookies configurado (LGPD-01)', ($settings['consent']['provider'] ?? null) && ($settings['consent']['id'] ?? null)],
            ['Analítica', 'Contenedor de GTM configurado (ANA-01)', $settings['gtm_id'] ?? null],
            ['Analítica', 'ID de GA4 configurado (ANA-01)', $settings['analytics']['ga4_id'] ?? null],
            ['CRM', 'Formulario de HubSpot configurado (CRM-01)', ($settings['hubspot']['portal_id'] ?? null) && ($settings['hubspot']['form_id'] ?? null)],
            ['Funcionalidad', 'Número de WhatsApp configurado (FUNC-01)', $settings['whatsapp'] ?? null],
            ['Funcionalidad', 'Datos de la empresa en el pie de página (FUNC-04)', $settings['footer']['company'] ?? null],
        ];

        foreach ($checks as [$area, $name, $ok]) {
            $this->add($area, $name, $ok ? self::OK : self::WARN, $ok ? 'configurado en el servidor donde se ejecuta' : 'falta configurar en el .env');
        }
    }

    // ---------- Ayudas ----------

    /**
     * Archivos JavaScript del frontend: los del index.html y los que estos importan.
     *
     * @return array<string, string>
     */
    private function scripts(string $html): array
    {
        $pending = $this->assetUrls($html);
        $found = [];

        while ($pending && count($found) < 60) {
            $url = array_shift($pending);

            if (isset($found[$url])) {
                continue;
            }

            $found[$url] = $this->get($url)?->body() ?? '';
            $pending = array_merge($pending, array_diff($this->assetUrls($found[$url]), array_keys($found)));
        }

        return $found;
    }

    /**
     * @return string[]
     */
    private function assetUrls(string $code): array
    {
        preg_match_all('#(?:src="|["\'(/])((?:/?app/)?/?assets/[\w.-]+\.js)#', $code, $matches);

        return collect($matches[1])
            ->map(fn ($path) => $this->site.'/'.ltrim($path, '/'))
            ->unique()->values()->all();
    }

    private function get(string $url, array $headers = [], bool $decode = true): ?Response
    {
        try {
            return Http::timeout(30)->withHeaders($headers)->withOptions(['decode_content' => $decode])->get($url);
        } catch (Throwable $e) {
            return null;
        }
    }

    private function post(string $url, array $body): ?Response
    {
        try {
            return Http::timeout(30)->acceptJson()->post($url, $body);
        } catch (Throwable $e) {
            return null;
        }
    }

    private function status(?Response $response): string
    {
        return $response ? 'HTTP '.$response->status() : 'sin respuesta';
    }

    private function add(string $area, string $check, string $result, string $detail): void
    {
        $this->results[] = [$area, $check, $result, $detail];
    }

    private function report(): int
    {
        $this->table(['Área', 'Comprobación', 'Resultado', 'Detalle'], $this->results);

        $failed = collect($this->results)->where(2, self::FAIL)->count();
        $review = collect($this->results)->where(2, self::WARN)->count();
        $summary = count($this->results)." comprobaciones: {$failed} no cumplen, {$review} por revisar.";

        $failed ? $this->error($summary) : $this->info($summary);

        if ($path = $this->option('guardar')) {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, $this->markdown($summary));
            $this->line("Resultado guardado en {$path}");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function markdown(string $summary): string
    {
        $rows = collect($this->results)
            ->map(fn ($r) => '| '.implode(' | ', array_map(fn ($v) => str_replace('|', '\|', $v), $r)).' |')
            ->join("\n");

        return "# Revisión técnica (QA-01)\n\n"
            ."- Sitio: {$this->site}\n- API: {$this->api}\n- Cliente: {$this->client}\n"
            .'- Fecha: '.now()->format('Y-m-d H:i')."\n\n"
            ."| Área | Comprobación | Resultado | Detalle |\n|---|---|---|---|\n{$rows}\n\n{$summary}\n";
    }
}
