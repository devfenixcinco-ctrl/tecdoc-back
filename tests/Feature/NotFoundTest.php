<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Página 404 servida por Laravel (FUNC-05): estado HTTP, contenido y enlaces útiles.
 */
class NotFoundTest extends TestCase
{
    private string $index;

    protected function setUp(): void
    {
        parent::setUp();

        // index.html mínimo del build del frontend
        $this->index = tempnam(sys_get_temp_dir(), 'spa');
        file_put_contents($this->index, '<!doctype html><html><head><title>TecDoc</title></head><body><div id="app"></div></body></html>');

        config([
            'seo.spa_index' => $this->index,
            'tecdoc.cache_ttl' => 0,
            'clients.clients.fenix.name' => 'Fenix',
            'clients.clients.fenix.lang' => 'es',
            'clients.clients.fenix.tecdoc.api_key' => 'clave-de-prueba',
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->index);

        parent::tearDown();
    }

    public function test_ruta_inexistente_responde_404_con_enlaces(): void
    {
        $response = $this->get('/esta-pagina-no-existe');

        $response->assertStatus(404)
            ->assertSee('<title>Página no encontrada | Fenix</title>', false)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('<a href="/catalogo">', false)
            ->assertSee('<a href="/contacto">', false)
            ->assertSee('<a href="/talleres">', false);
    }

    public function test_producto_que_no_existe_en_tecdoc_responde_404(): void
    {
        Http::fake(['*' => Http::response(['status' => 200, 'totalMatchingArticles' => 0, 'articles' => []])]);

        $this->get('/product/NO-EXISTE')
            ->assertStatus(404)
            ->assertSee('Página no encontrada');
    }

    public function test_producto_sin_respuesta_de_tecdoc_no_responde_404(): void
    {
        // Si TecDoc falla no se puede saber si la referencia existe
        Http::fake(['*' => Http::response(['status' => 500, 'statusText' => 'Error'], 500)]);

        $this->get('/product/W712')->assertStatus(200);
    }

    public function test_producto_existente_responde_200_con_sus_datos(): void
    {
        Http::fake(['*' => Http::response(['status' => 200, 'articles' => [[
            'articleNumber' => 'FT00002',
            'mfrName' => 'FAST',
            'genericArticles' => [['genericArticleDescription' => 'Brazo oscilante']],
            'articleCriteria' => [],
            'images' => [],
        ]]])]);

        $this->get('/product/FT00002')
            ->assertStatus(200)
            ->assertSee('<title>Brazo oscilante FT00002 - FAST | Fenix</title>', false)
            ->assertSee('<meta property="og:type" content="product">', false);
    }

    public function test_las_paginas_del_carrito_existen_y_no_se_indexan(): void
    {
        $this->get('/carrito')
            ->assertOk()
            ->assertSee('<title>Carrito de cotización | Fenix</title>', false)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $this->get('/carrito/solicitud')
            ->assertOk()
            ->assertSee('<title>Solicitar cotización | Fenix</title>', false);
    }
}
