<?php

namespace App\Services;

use App\Models\Lead;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * API de Conversiones de Meta (ANA-02): envía el evento Lead desde el servidor, además
 * del que envía el Pixel en el navegador. Los dos llevan el mismo event_id ("lead-{id}")
 * para que Meta los cuente una sola vez.
 *
 * Solo se envía si el usuario aceptó las cookies de publicidad y el cliente tiene
 * configurados el ID del Pixel y el token de acceso de la API.
 */
class MetaConversions
{
    public function __construct(private ClientRegistry $clients, private UserDataHasher $hasher) {}

    public function isConfigured(string $client): bool
    {
        $settings = $this->clients->get($client);

        return ! empty($settings['analytics']['meta_pixel_id']) && ! empty($settings['meta_capi']['access_token']);
    }

    public static function eventId(Lead $lead): string
    {
        return "lead-{$lead->id}";
    }

    /**
     * @param  array{ip?: ?string, user_agent?: ?string, fbp?: ?string, fbc?: ?string}  $browser
     */
    public function sendLead(Lead $lead, array $browser = []): bool
    {
        if (! $this->isConfigured($lead->client)) {
            return false;
        }

        $settings = $this->clients->get($lead->client);
        $capi = $settings['meta_capi'];
        $url = "https://graph.facebook.com/{$capi['graph_version']}/{$settings['analytics']['meta_pixel_id']}/events";

        $payload = array_filter([
            'data' => [$this->event($lead, $settings['country'], $browser)],
            'access_token' => $capi['access_token'],
            // Código de "Probar eventos" del Administrador de eventos, solo para pruebas
            'test_event_code' => $capi['test_event_code'] ?: null,
        ]);

        try {
            $response = Http::acceptJson()->timeout(10)->post($url, $payload);
        } catch (ConnectionException $e) {
            Log::warning('Sin conexión con la API de Conversiones de Meta', ['lead' => $lead->id, 'error' => $e->getMessage()]);

            return false;
        }

        if (! $response->successful()) {
            Log::warning('La API de Conversiones de Meta rechazó el evento', [
                'lead' => $lead->id,
                'status' => $response->status(),
                'error' => $response->json('error.message') ?? $response->body(),
            ]);

            return false;
        }

        return true;
    }

    private function event(Lead $lead, string $country, array $browser): array
    {
        $userData = $this->hasher->forMeta($lead->email, $lead->phone, $lead->name, $country) + array_filter([
            'client_ip_address' => $browser['ip'] ?? null,
            'client_user_agent' => $browser['user_agent'] ?? null,
            'fbp' => $browser['fbp'] ?? null,
            'fbc' => $browser['fbc'] ?? null,
        ]);

        return array_filter([
            'event_name' => 'Lead',
            'event_time' => $lead->created_at->getTimestamp(),
            'event_id' => self::eventId($lead),
            'action_source' => 'website',
            'event_source_url' => $lead->page_uri,
            'user_data' => $userData,
            'custom_data' => array_filter([
                'content_category' => $lead->segment,
                // Repuestos del carrito de cotización
                'content_type' => empty($lead->items) ? null : 'product',
                'contents' => empty($lead->items) ? null : collect($lead->items)
                    ->map(fn ($item) => ['id' => $item['ref'], 'quantity' => $item['quantity']])
                    ->all(),
            ]),
        ]);
    }
}
