<?php

namespace Tests\Feature;

use App\Models\Manufacturers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Sincronización de marcas con TecDoc: solo por comando, nunca desde una ruta pública.
 */
class SyncManufacturersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tecdoc.cache_ttl' => 0,
            'clients.clients.fenix.tecdoc.api_key' => 'clave-de-prueba',
            'clients.clients.fenix.tecdoc.provider' => 25100,
            'clients.clients.fenix.country' => 'CO',
        ]);
    }

    public function test_la_sincronizacion_ya_no_es_una_ruta_publica(): void
    {
        Http::fake();

        $this->get('/api/sync-manufacturers')->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_el_comando_guarda_las_marcas_de_tecdoc(): void
    {
        Http::fake(['*' => Http::response(['status' => 200, 'data' => ['array' => [
            ['manuId' => 5, 'manuName' => 'AUDI', 'linkingTargetTypes' => 'VOLB'],
            ['manuId' => 121, 'manuName' => 'VW', 'linkingTargetTypes' => 'VOLB'],
        ]]])]);

        $this->artisan('fabricantes:sincronizar')
            ->expectsOutput('Fabricantes sincronizados: 2')
            ->assertSuccessful();

        $this->assertSame(['AUDI', 'VW'], Manufacturers::orderBy('id')->pluck('name')->all());

        Http::assertSent(fn (Request $request) => $request['getManufacturers2']['country'] === 'CO'
            && $request['getManufacturers2']['provider'] === 25100);
    }

    public function test_el_comando_falla_si_tecdoc_no_responde(): void
    {
        Http::fake(['*' => Http::response(['status' => 401, 'statusText' => 'Access not allowed'])]);

        $this->artisan('fabricantes:sincronizar')->assertFailed();

        $this->assertSame(0, Manufacturers::count());
    }

    public function test_cliente_inexistente(): void
    {
        $this->artisan('fabricantes:sincronizar', ['--client' => 'otro'])->assertFailed();
    }
}
