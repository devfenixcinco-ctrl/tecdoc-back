<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Exposición de credenciales y protección del proxy de TecDoc (QA-01, SEC-01 a SEC-03).
 */
class SecurityTest extends TestCase
{
    private const KEY = 'clave-secreta-de-prueba';

    private string $index;

    protected function setUp(): void
    {
        parent::setUp();

        $this->index = tempnam(sys_get_temp_dir(), 'spa');
        file_put_contents($this->index, '<!doctype html><html><head><title>TecDoc</title></head><body><div id="app"></div></body></html>');

        config([
            'seo.spa_index' => $this->index,
            'tecdoc.cache_ttl' => 0,
            'clients.clients.fenix.tecdoc.api_key' => self::KEY,
            'clients.clients.fenix.tecdoc.provider' => 25100,
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->index);

        parent::tearDown();
    }

    public function test_la_configuracion_publica_no_expone_la_clave(): void
    {
        $this->getJson('/api/config/fenix')
            ->assertOk()
            ->assertJsonMissingPath('tecdoc')
            ->assertDontSee(self::KEY);
    }

    public function test_la_configuracion_publica_no_expone_el_token_de_meta(): void
    {
        config(['clients.clients.fenix.meta_capi.access_token' => 'token-meta-secreto']);

        $this->getJson('/api/config/fenix')
            ->assertOk()
            ->assertJsonMissingPath('meta_capi')
            ->assertDontSee('token-meta-secreto');
    }

    public function test_la_configuracion_publica_no_expone_la_clave_del_helpdesk(): void
    {
        config(['clients.clients.fenix.helpdesk.api_key' => 'clave-helpdesk-secreta']);

        $this->getJson('/api/config/fenix')
            ->assertOk()
            ->assertJsonMissingPath('helpdesk')
            ->assertDontSee('clave-helpdesk-secreta');
    }

    public function test_el_html_del_sitio_no_expone_la_clave(): void
    {
        $this->get('/')->assertOk()->assertDontSee(self::KEY);
    }

    public function test_el_proxy_rechaza_metodos_no_permitidos(): void
    {
        Http::fake();

        $this->postJson('/api/tecdoc/fenix', ['deleteEverything' => []])
            ->assertStatus(422)
            ->assertHeader('X-RateLimit-Limit');

        Http::assertNothingSent();
    }

    public function test_el_proxy_agrega_la_clave_y_el_provider_del_servidor(): void
    {
        Http::fake(['*' => Http::response(['status' => 200, 'articles' => []])]);

        // Aunque el navegador envíe otro provider, se usa el del servidor
        $this->postJson('/api/tecdoc/fenix', ['getArticles' => ['provider' => 999, 'searchQuery' => 'W712']])
            ->assertOk()
            ->assertDontSee(self::KEY);

        Http::assertSent(fn (Request $request) => $request->header('X-Api-Key')[0] === self::KEY
            && $request['getArticles']['provider'] === 25100);
    }

    public function test_el_proxy_no_reenvia_el_error_de_tecdoc(): void
    {
        Http::fake(['*' => Http::response(['status' => 401, 'statusText' => 'Access not allowed'])]);

        $this->postJson('/api/tecdoc/fenix', ['getArticles' => ['searchQuery' => 'W712']])
            ->assertStatus(502)
            ->assertExactJson(['error' => 'Error al consultar TecDoc']);
    }
}
