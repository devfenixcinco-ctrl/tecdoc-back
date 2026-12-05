<?php

namespace Tests\Feature;

use App\Models\Consent;
use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LeadTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ana Pérez',
            'company' => 'Taller Central',
            'segment' => 'taller',
            'email' => 'ana@example.com',
            'phone' => '3001234567',
            'message' => 'Necesito el filtro de aceite para un Chevrolet Spark 2015.',
            'accepted' => true,
            'utm_source' => 'google',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'talleres-2026',
            'landing_page' => 'https://tecdoc.pruebasfenix.com/talleres?utm_source=google',
            'page_uri' => 'https://tecdoc.pruebasfenix.com/contacto',
            'page_name' => 'Contacto',
        ], $overrides);
    }

    public function test_guarda_el_lead_con_su_consentimiento(): void
    {
        Http::fake();

        $response = $this->postJson('/api/leads/fenix', $this->payload());

        $response->assertCreated()->assertJson(['segment' => 'taller'])->assertJsonMissingPath('crm_status');

        $lead = Lead::first();
        $this->assertSame('ana@example.com', $lead->email);
        $this->assertSame('google', $lead->utm_source);
        $this->assertSame('talleres-2026', $lead->utm_campaign);
        $this->assertSame('https://tecdoc.pruebasfenix.com/talleres?utm_source=google', $lead->landing_page);
        $this->assertSame('contacto_comercial', $lead->consent->purpose);
        $this->assertSame("lead-{$lead->id}", $lead->consent->reference);

        // Sin consentimiento de publicidad el lead no sale a ningún servicio externo
        Http::assertNothingSent();
    }

    public function test_no_se_envia_sin_consentimiento(): void
    {
        Http::fake();

        $this->postJson('/api/leads/fenix', $this->payload(['accepted' => false]))
            ->assertUnprocessable()->assertJsonValidationErrors('accepted');

        $this->assertSame(0, Lead::count());
        $this->assertSame(0, Consent::count());
        Http::assertNothingSent();
    }

    public function test_valida_el_segmento_y_el_correo(): void
    {
        $this->postJson('/api/leads/fenix', $this->payload(['segment' => 'otro', 'email' => 'no-es-correo']))
            ->assertUnprocessable()->assertJsonValidationErrors(['segment', 'email']);
    }

    public function test_rechaza_envios_de_bots(): void
    {
        $this->postJson('/api/leads/fenix', $this->payload(['website' => 'http://spam.example']))
            ->assertUnprocessable()->assertJsonValidationErrors('website');

        $this->assertSame(0, Lead::count());
    }

    public function test_devuelve_los_datos_cifrados_para_las_conversiones_mejoradas(): void
    {
        $this->postJson('/api/leads/fenix', $this->payload(['email' => ' Ana@Example.com', 'phone' => '300 123 4567']))
            ->assertCreated()
            ->assertJsonPath('user_data.sha256_email_address', hash('sha256', 'ana@example.com'))
            ->assertJsonPath('user_data.sha256_phone_number', hash('sha256', '+573001234567'))
            // El dato en claro no vuelve al navegador
            ->assertDontSee('300 123 4567');
    }

    private const META_URL = 'https://graph.facebook.com/v24.0/1234567890/events';

    private function configureMeta(): void
    {
        // Los envíos diferidos se ejecutan en el momento para poder comprobarlos
        $this->withoutDefer();
        config([
            'clients.clients.fenix.analytics.meta_pixel_id' => '1234567890',
            'clients.clients.fenix.meta_capi.access_token' => 'token-secreto',
            'clients.clients.fenix.meta_capi.test_event_code' => 'TEST123',
        ]);
    }

    public function test_envia_el_lead_a_la_api_de_conversiones_de_meta(): void
    {
        $this->configureMeta();
        Http::fake([self::META_URL => Http::response(['events_received' => 1])]);

        $response = $this->withHeader('User-Agent', 'Navegador de prueba')->postJson('/api/leads/fenix', $this->payload([
            'ad_consent' => true,
            'fbp' => 'fb.1.1700000000000.111',
            'fbc' => 'fb.1.1700000000000.abc',
        ]));

        $lead = Lead::first();
        $response->assertCreated()->assertJsonPath('event_id', "lead-{$lead->id}");

        Http::assertSent(function (Request $request) use ($lead) {
            $event = $request['data'][0];

            return $request->url() === self::META_URL
                && $request['access_token'] === 'token-secreto'
                && $request['test_event_code'] === 'TEST123'
                && $event['event_name'] === 'Lead'
                && $event['event_id'] === "lead-{$lead->id}"
                && $event['action_source'] === 'website'
                && $event['event_source_url'] === 'https://tecdoc.pruebasfenix.com/contacto'
                && $event['user_data']['em'] === [hash('sha256', 'ana@example.com')]
                && $event['user_data']['ph'] === [hash('sha256', '573001234567')]
                && $event['user_data']['fbp'] === 'fb.1.1700000000000.111'
                && $event['user_data']['fbc'] === 'fb.1.1700000000000.abc'
                && $event['user_data']['client_user_agent'] === 'Navegador de prueba'
                && $event['custom_data']['content_category'] === 'taller';
        });
    }

    public function test_no_envia_a_meta_sin_consentimiento_de_publicidad(): void
    {
        $this->configureMeta();
        Http::fake();

        $this->postJson('/api/leads/fenix', $this->payload(['ad_consent' => false]))->assertCreated();
        $this->postJson('/api/leads/fenix', $this->payload())->assertCreated();

        Http::assertNothingSent();
    }

    public function test_no_envia_a_meta_sin_token(): void
    {
        $this->configureMeta();
        config(['clients.clients.fenix.meta_capi.access_token' => null]);
        Http::fake();

        $this->postJson('/api/leads/fenix', $this->payload(['ad_consent' => true]))->assertCreated();

        Http::assertNothingSent();
    }

    public function test_un_error_de_meta_no_afecta_el_lead(): void
    {
        $this->configureMeta();
        Http::fake([self::META_URL => Http::response(['error' => ['message' => 'Invalid token']], 400)]);

        $this->postJson('/api/leads/fenix', $this->payload(['ad_consent' => true]))->assertCreated();

        $this->assertSame(1, Lead::count());
    }

    public function test_guarda_los_repuestos_del_carrito(): void
    {
        $this->postJson('/api/leads/fenix', $this->payload(['items' => [
            ['ref' => 'FT10363', 'name' => 'Alternador', 'brand' => 'FAST', 'quantity' => 2],
            ['ref' => 'FT00004', 'quantity' => 1],
        ]]))->assertCreated();

        $this->assertSame([
            ['ref' => 'FT10363', 'name' => 'Alternador', 'brand' => 'FAST', 'quantity' => 2],
            ['ref' => 'FT00004', 'name' => null, 'brand' => null, 'quantity' => 1],
        ], Lead::first()->items);
    }

    public function test_sin_carrito_no_guarda_repuestos(): void
    {
        $this->postJson('/api/leads/fenix', $this->payload())->assertCreated();

        $this->assertNull(Lead::first()->items);
    }

    public function test_valida_los_repuestos_del_carrito(): void
    {
        $this->postJson('/api/leads/fenix', $this->payload(['items' => [['ref' => 'FT10363', 'quantity' => 0]]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.quantity']);

        $this->postJson('/api/leads/fenix', $this->payload(['items' => [['quantity' => 1]]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.ref']);
    }

    public function test_envia_los_repuestos_del_carrito_a_meta(): void
    {
        $this->configureMeta();
        Http::fake([self::META_URL => Http::response(['events_received' => 1])]);

        $this->postJson('/api/leads/fenix', $this->payload([
            'ad_consent' => true,
            'items' => [['ref' => 'FT10363', 'quantity' => 2]],
        ]))->assertCreated();

        Http::assertSent(fn (Request $request) => $request['data'][0]['custom_data']['content_type'] === 'product'
            && $request['data'][0]['custom_data']['contents'] === [['id' => 'FT10363', 'quantity' => 2]]);
    }

    public function test_cliente_inexistente(): void
    {
        $this->postJson('/api/leads/otro', $this->payload())->assertNotFound();
    }

    private const HELPDESK_URL = 'https://helpdesk.example.com/api/external/ticket';

    private function configureHelpdesk(): void
    {
        // Los envíos diferidos se ejecutan en el momento para poder comprobarlos
        $this->withoutDefer();
        config([
            'clients.clients.fenix.helpdesk.url' => self::HELPDESK_URL,
            'clients.clients.fenix.helpdesk.api_key' => 'clave-helpdesk',
        ]);
    }

    public function test_crea_un_ticket_en_el_helpdesk(): void
    {
        $this->configureHelpdesk();
        Http::fake([self::HELPDESK_URL => Http::response(['status' => 201, 'message' => 'Ticket creado exitosamente.'], 201)]);

        // Sin consentimiento de publicidad: el ticket se crea igual, Meta no recibe nada
        $this->postJson('/api/leads/fenix', $this->payload())->assertCreated();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === self::HELPDESK_URL
            && $request->method() === 'POST'
            && $request->header('X-Api-Key') === ['clave-helpdesk']
            && $request['name'] === 'Ana Pérez'
            && $request['email'] === 'ana@example.com'
            && $request['company'] === 'Taller Central'
            && $request['role'] === 'Taller'
            && $request['phone'] === '3001234567'
            && str_starts_with($request['message'], "Necesito el filtro de aceite para un Chevrolet Spark 2015.\n\n---\n")
            && str_contains($request['message'], '«Contacto»')
            && str_contains($request['message'], 'https://tecdoc.pruebasfenix.com/contacto'));
    }

    public function test_el_ticket_lleva_los_repuestos_del_carrito(): void
    {
        $this->configureHelpdesk();
        Http::fake([self::HELPDESK_URL => Http::response(['status' => 201], 201)]);

        $this->postJson('/api/leads/fenix', $this->payload([
            'segment' => 'distribuidor',
            'items' => [
                ['ref' => 'FT10363', 'name' => 'Filtro de aceite', 'brand' => 'FAST', 'quantity' => 2],
                ['ref' => 'FT00004', 'quantity' => 1],
            ],
        ]))->assertCreated();

        Http::assertSent(fn (Request $request) => $request['role'] === 'Distribuidor'
            && str_contains($request['message'], "Repuestos a cotizar:\n- 2 x FT10363 (Filtro de aceite · FAST)\n- 1 x FT00004"));
    }

    public function test_guarda_el_mensaje_y_lo_exige_sin_carrito(): void
    {
        $this->postJson('/api/leads/fenix', $this->payload())->assertCreated();
        $this->assertSame('Necesito el filtro de aceite para un Chevrolet Spark 2015.', Lead::first()->message);

        // Desde el contacto o las páginas por público el mensaje es obligatorio
        $this->postJson('/api/leads/fenix', $this->payload(['message' => '']))
            ->assertUnprocessable()->assertJsonValidationErrors('message');

        $this->postJson('/api/leads/fenix', $this->payload(['message' => str_repeat('a', 2001)]))
            ->assertUnprocessable()->assertJsonValidationErrors('message');

        // En la solicitud del carrito es opcional: los repuestos dicen qué necesita
        $this->postJson('/api/leads/fenix', $this->payload([
            'message' => null,
            'items' => [['ref' => 'FT10363', 'quantity' => 1]],
        ]))->assertCreated();
    }

    public function test_el_ticket_del_carrito_sin_mensaje_lleva_solo_los_repuestos(): void
    {
        $this->configureHelpdesk();
        Http::fake([self::HELPDESK_URL => Http::response(['status' => 201], 201)]);

        $this->postJson('/api/leads/fenix', $this->payload([
            'message' => null,
            'items' => [['ref' => 'FT10363', 'quantity' => 1]],
        ]))->assertCreated();

        Http::assertSent(fn (Request $request) => str_starts_with($request['message'], 'Solicitud enviada desde el formulario')
            && str_contains($request['message'], '- 1 x FT10363'));
    }

    public function test_sin_url_o_clave_no_crea_el_ticket(): void
    {
        $this->configureHelpdesk();
        config(['clients.clients.fenix.helpdesk.api_key' => null]);
        Http::fake();

        $this->postJson('/api/leads/fenix', $this->payload())->assertCreated();

        Http::assertNothingSent();
    }

    public function test_un_error_del_helpdesk_no_afecta_el_lead(): void
    {
        $this->configureHelpdesk();
        Http::fake([self::HELPDESK_URL => Http::response(['status' => 401, 'message' => 'API key incorrecta.'], 401)]);

        $this->postJson('/api/leads/fenix', $this->payload())->assertCreated();

        $this->assertSame(1, Lead::count());
    }
}
