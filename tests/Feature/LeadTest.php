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

    private const HUBSPOT_URL = 'https://api.hsforms.com/submissions/v3/integration/submit/123/form-abc';

    private function configureHubSpot(): void
    {
        config([
            'clients.clients.fenix.hubspot.portal_id' => '123',
            'clients.clients.fenix.hubspot.form_id' => 'form-abc',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ana Pérez',
            'company' => 'Taller Central',
            'segment' => 'taller',
            'email' => 'ana@example.com',
            'phone' => '3001234567',
            'accepted' => true,
            'consent_text' => 'Autorizo el tratamiento de mis datos',
            'utm_source' => 'google',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'talleres-2026',
            'landing_page' => 'https://tecdoc.pruebasfenix.com/talleres?utm_source=google',
            'page_uri' => 'https://tecdoc.pruebasfenix.com/contacto',
            'page_name' => 'Contacto',
        ], $overrides);
    }

    public function test_guarda_el_lead_con_su_consentimiento_y_lo_envia_a_hubspot(): void
    {
        $this->configureHubSpot();
        Http::fake([self::HUBSPOT_URL => Http::response(['inlineMessage' => 'Gracias'])]);

        $response = $this->postJson('/api/leads/fenix', $this->payload());

        $response->assertCreated()->assertJson(['segment' => 'taller', 'crm_status' => 'enviado']);

        $lead = Lead::first();
        $this->assertSame('ana@example.com', $lead->email);
        $this->assertSame('google', $lead->utm_source);
        $this->assertSame('contacto_comercial', $lead->consent->purpose);
        $this->assertSame("lead-{$lead->id}", $lead->consent->reference);
        $this->assertNotNull($lead->crm_sent_at);

        Http::assertSent(function (Request $request) use ($lead) {
            $fields = collect($request['fields'])->pluck('value', 'name');

            return $request->url() === self::HUBSPOT_URL
                && $fields['email'] === 'ana@example.com'
                && $fields['firstname'] === 'Ana Pérez'
                && $fields['segmento'] === 'taller'
                && $fields['utm_campaign'] === 'talleres-2026'
                && $fields['pagina_de_entrada'] === 'https://tecdoc.pruebasfenix.com/talleres?utm_source=google'
                && $fields['fecha_consentimiento'] === (string) $lead->consent->accepted_at->getTimestampMs()
                && $request['context']['pageUri'] === 'https://tecdoc.pruebasfenix.com/contacto'
                && ! isset($request['legalConsentOptions']);
        });
    }

    public function test_envia_las_opciones_de_privacidad_si_el_formulario_las_usa(): void
    {
        $this->configureHubSpot();
        config(['clients.clients.fenix.hubspot.legal_consent' => true]);
        Http::fake([self::HUBSPOT_URL => Http::response([])]);

        $this->postJson('/api/leads/fenix', $this->payload())->assertCreated();

        Http::assertSent(fn (Request $request) => $request['legalConsentOptions']['consent'] === [
            'consentToProcess' => true,
            'text' => 'Autorizo el tratamiento de mis datos',
        ]);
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

    public function test_guarda_el_lead_aunque_hubspot_no_este_configurado(): void
    {
        Http::fake();

        $this->postJson('/api/leads/fenix', $this->payload())
            ->assertCreated()->assertJson(['crm_status' => 'pendiente']);

        $this->assertSame(1, Lead::count());
        Http::assertNothingSent();
    }

    public function test_registra_el_error_si_hubspot_rechaza_el_envio(): void
    {
        $this->configureHubSpot();
        Http::fake([self::HUBSPOT_URL => Http::response([
            'errors' => [['message' => 'Field not in form', 'errorType' => 'FIELD_NOT_IN_FORM_DEFINITION']],
        ], 400)]);

        $this->postJson('/api/leads/fenix', $this->payload())
            ->assertCreated()->assertJson(['crm_status' => 'error']);

        $this->assertStringContainsString('FIELD_NOT_IN_FORM_DEFINITION', Lead::first()->crm_error);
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

    public function test_guarda_los_repuestos_del_carrito_y_los_envia_a_hubspot(): void
    {
        $this->configureHubSpot();
        Http::fake([self::HUBSPOT_URL => Http::response([])]);

        $this->postJson('/api/leads/fenix', $this->payload(['items' => [
            ['ref' => 'FT10363', 'name' => 'Alternador', 'brand' => 'FAST', 'quantity' => 2],
            ['ref' => 'FT00004', 'quantity' => 1],
        ]]))->assertCreated();

        $this->assertSame([
            ['ref' => 'FT10363', 'name' => 'Alternador', 'brand' => 'FAST', 'quantity' => 2],
            ['ref' => 'FT00004', 'name' => null, 'brand' => null, 'quantity' => 1],
        ], Lead::first()->items);

        Http::assertSent(function (Request $request) {
            $fields = collect($request['fields'])->pluck('value', 'name');

            return $fields['productos_solicitados'] === '2 x Alternador FT10363 (FAST)
1 x FT00004';
        });
    }

    public function test_sin_carrito_no_envia_productos(): void
    {
        $this->configureHubSpot();
        Http::fake([self::HUBSPOT_URL => Http::response([])]);

        $this->postJson('/api/leads/fenix', $this->payload())->assertCreated();

        $this->assertNull(Lead::first()->items);
        Http::assertSent(fn (Request $request) => ! collect($request['fields'])->pluck('name')->contains('productos_solicitados'));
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

    public function test_reenvia_los_leads_pendientes(): void
    {
        Http::fake([self::HUBSPOT_URL => Http::response([])]);
        $this->postJson('/api/leads/fenix', $this->payload())->assertJson(['crm_status' => 'pendiente']);

        $this->configureHubSpot();
        $this->artisan('leads:reenviar')->assertSuccessful();

        $this->assertSame('enviado', Lead::first()->crm_status);
        Http::assertSentCount(1);
    }
}
