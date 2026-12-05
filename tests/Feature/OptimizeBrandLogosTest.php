<?php

namespace Tests\Feature;

use App\Models\Manufacturers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Copia local y optimizada de los logos de las marcas (PERF-01).
 */
class OptimizeBrandLogosTest extends TestCase
{
    use RefreshDatabase;

    private string $temporal;

    protected function setUp(): void
    {
        parent::setUp();

        // public/ y storage/ de prueba, para no tocar los del proyecto
        $this->temporal = sys_get_temp_dir().'/logos-marcas-'.uniqid();
        File::ensureDirectoryExists("{$this->temporal}/public");
        File::ensureDirectoryExists("{$this->temporal}/storage/app");
        $this->app->usePublicPath("{$this->temporal}/public");
        $this->app->useStoragePath("{$this->temporal}/storage");

        Sleep::fake();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temporal);

        parent::tearDown();
    }

    private function png(int $ancho, int $alto): string
    {
        $imagen = imagecreatetruecolor($ancho, $alto);
        imagesavealpha($imagen, true);
        imagefill($imagen, 0, 0, imagecolorallocatealpha($imagen, 0, 0, 0, 127));
        imagefilledrectangle($imagen, 10, 10, 50, 50, imagecolorallocate($imagen, 200, 0, 0));
        ob_start();
        imagepng($imagen);
        imagedestroy($imagen);

        return ob_get_clean();
    }

    private function marcas(): void
    {
        Manufacturers::create(['id' => 1, 'name' => 'AUDI', 'image' => 'https://upload.wikimedia.org/audi.png', 'linkingType' => 'VOLB']);
        Manufacturers::create(['id' => 2, 'name' => 'VW', 'image' => 'https://cdn.worldvectorlogo.com/vw.svg', 'linkingType' => 'VOLB']);
        Manufacturers::create(['id' => 3, 'name' => 'GENERICA', 'image' => 'https://cdn.iconscout.com/generico.png', 'linkingType' => 'VOLB']);
        Manufacturers::create(['id' => 4, 'name' => 'ROTA', 'image' => 'https://images.seeklogo.com/rota.png', 'linkingType' => 'VOLB']);
    }

    private function respuestas(): void
    {
        Http::fake([
            'upload.wikimedia.org/*' => Http::response($this->png(1200, 600), 200, ['Content-Type' => 'image/png']),
            'cdn.worldvectorlogo.com/*' => Http::response(
                '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><rect width="10" height="10"/></svg>',
                200, ['Content-Type' => 'image/svg+xml']
            ),
            'images.seeklogo.com/*' => Http::response('', 404),
        ]);
    }

    public function test_reduce_las_imagenes_a_webp_y_guarda_los_svg_sin_scripts(): void
    {
        $this->marcas();
        $this->respuestas();

        $this->artisan('marcas:optimizar-logos')
            ->expectsOutputToContain('Logos copiados: 2, sin cambios: 0, omitidos (genérico o sin logo): 1, fallidos (se usa la dirección original): 1')
            ->assertSuccessful();

        $webp = public_path('logos/marcas/1.webp');
        $this->assertFileExists($webp);
        [$ancho, $alto, $tipo] = getimagesize($webp);
        $this->assertSame([460, 230, IMAGETYPE_WEBP], [$ancho, $alto, $tipo]);

        $svg = file_get_contents(public_path('logos/marcas/2.svg'));
        $this->assertStringContainsString('<rect', $svg);
        $this->assertStringNotContainsString('<script', $svg);
        $this->assertStringNotContainsString('onload', $svg);

        // El genérico no se descarga: el front lo reconoce por su dirección
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'iconscout'));
    }

    public function test_no_agranda_los_logos_pequenos(): void
    {
        Manufacturers::create(['id' => 1, 'name' => 'AUDI', 'image' => 'https://upload.wikimedia.org/audi.png', 'linkingType' => 'VOLB']);
        Http::fake(['*' => Http::response($this->png(120, 80), 200, ['Content-Type' => 'image/png'])]);

        $this->artisan('marcas:optimizar-logos')->assertSuccessful();

        $this->assertSame([120, 80], array_slice(getimagesize(public_path('logos/marcas/1.webp')), 0, 2));
    }

    public function test_la_api_devuelve_la_copia_local_y_la_original_si_no_hay_copia(): void
    {
        $this->marcas();
        $this->respuestas();
        $this->artisan('marcas:optimizar-logos')->assertSuccessful();

        $logos = collect($this->getJson('/api/manufacturers')->assertOk()->json())->pluck('image', 'name');

        $this->assertSame(asset('logos/marcas/1.webp').'?v='.substr(md5('https://upload.wikimedia.org/audi.png'), 0, 8), $logos['AUDI']);
        $this->assertSame(asset('logos/marcas/2.svg').'?v='.substr(md5('https://cdn.worldvectorlogo.com/vw.svg'), 0, 8), $logos['VW']);
        $this->assertSame('https://cdn.iconscout.com/generico.png', $logos['GENERICA']);
        $this->assertSame('https://images.seeklogo.com/rota.png', $logos['ROTA']);
    }

    public function test_si_la_marca_cambia_de_logo_se_usa_el_nuevo_hasta_volver_a_copiarlo(): void
    {
        $this->marcas();
        $this->respuestas();
        $this->artisan('marcas:optimizar-logos')->assertSuccessful();

        Manufacturers::find(1)->update(['image' => 'https://upload.wikimedia.org/audi-nuevo.png']);

        $logos = collect($this->getJson('/api/manufacturers')->json())->pluck('image', 'name');
        $this->assertSame('https://upload.wikimedia.org/audi-nuevo.png', $logos['AUDI']);
    }

    public function test_la_segunda_vez_no_vuelve_a_descargar_lo_que_ya_esta_copiado(): void
    {
        $this->marcas();
        $this->respuestas();
        $this->artisan('marcas:optimizar-logos')->assertSuccessful();

        $this->artisan('marcas:optimizar-logos')
            ->expectsOutputToContain('Logos copiados: 0, sin cambios: 2')
            ->assertSuccessful();
    }

    public function test_reintenta_cuando_el_sitio_pide_esperar(): void
    {
        Manufacturers::create(['id' => 1, 'name' => 'AUDI', 'image' => 'https://upload.wikimedia.org/audi.png', 'linkingType' => 'VOLB']);
        Http::fake(['*' => Http::sequence()
            ->push('', 429, ['Retry-After' => '5'])
            ->push($this->png(100, 100), 200, ['Content-Type' => 'image/png'])]);

        $this->artisan('marcas:optimizar-logos')
            ->expectsOutputToContain('Logos copiados: 1')
            ->assertSuccessful();

        Http::assertSentCount(2);
        Sleep::assertSlept(fn ($duracion) => $duracion->totalSeconds == 5);
    }

    public function test_sin_copias_la_api_responde_como_antes(): void
    {
        $this->marcas();

        $logos = collect($this->getJson('/api/manufacturers')->assertOk()->json())->pluck('image', 'name');

        $this->assertSame('https://upload.wikimedia.org/audi.png', $logos['AUDI']);
    }
}
