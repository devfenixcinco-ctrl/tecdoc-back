<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Comando qa:revisar (QA-01) con respuestas simuladas del sitio desplegado.
 */
class QaCheckTest extends TestCase
{
    private const SITE = 'https://sitio.test';

    private const KEY = 'clave-secreta-de-prueba';

    protected function setUp(): void
    {
        parent::setUp();

        config(['clients.clients.fenix.tecdoc.api_key' => self::KEY]);
    }

    private function fakeSite(string $javascript): void
    {
        $html = '<html><head><meta name="description" content="x"><meta property="og:title" content="x">'
            .'<script type="module" src="/assets/index-abc.js"></script></head>'
            .'<body><div id="app"><div class="seo-content"><h1>Catálogo</h1></div></div></body></html>';

        Http::fake([
            self::SITE.'/' => Http::response($html, 200, ['X-Robots-Tag' => 'noindex, nofollow']),
            self::SITE.'/robots.txt' => Http::response("User-agent: *\nDisallow: /\n"),
            self::SITE.'/qa-ruta-inexistente-*' => Http::response('<div id="app"></div>', 404),
            self::SITE.'/assets/index-abc.js' => Http::response($javascript, 200, [
                'Content-Encoding' => 'gzip', 'Cache-Control' => 'public, max-age=31536000, immutable',
            ]),
            self::SITE.'/api/config/fenix' => Http::response(['id' => 'fenix', 'name' => 'Fenix']),
            self::SITE.'/api/tecdoc/fenix' => function ($request) {
                return isset($request['metodoNoPermitido'])
                    ? Http::response(['error' => 'Solicitud no permitida'], 422, ['X-RateLimit-Limit' => '120'])
                    : Http::response(['articles' => []]);
            },
            self::SITE.'/api/legal/fenix/privacidad' => Http::response(['title' => 'Política']),
            self::SITE.'/.env' => Http::response('', 404),
        ]);
    }

    public function test_un_despliegue_correcto_pasa_la_revision(): void
    {
        $this->fakeSite('fetch("/api/tecdoc/fenix")');

        $this->artisan('qa:revisar', ['sitio' => self::SITE])
            ->expectsOutputToContain('0 no cumplen')
            ->assertSuccessful();
    }

    public function test_detecta_la_clave_de_tecdoc_en_el_frontend(): void
    {
        $this->fakeSite('headers:{"X-Api-Key":"'.self::KEY.'"}');

        $this->artisan('qa:revisar', ['sitio' => self::SITE])
            ->expectsOutputToContain('1 no cumplen')
            ->assertFailed();
    }
}
