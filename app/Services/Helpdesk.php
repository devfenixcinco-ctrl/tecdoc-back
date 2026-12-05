<?php

namespace App\Services;

use App\Models\Lead;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Helpdesk (CRM-01): cada envío de los formularios de contacto crea un ticket en el
 * Helpdesk por su endpoint externo (POST /api/external/ticket, con la API key en el
 * header X-Api-Key).
 *
 * Solo se envía si el cliente tiene configuradas la URL del endpoint y la API key. La
 * clave es secreta: vive en el .env del servidor y nunca llega al navegador.
 */
class Helpdesk
{
    /** Valor del campo "Usted es" del Helpdesk para cada segmento del formulario */
    private const ROLES = [
        'fabricante' => 'Fabricante',
        'distribuidor' => 'Distribuidor',
        'taller' => 'Taller',
    ];

    public function __construct(private ClientRegistry $clients) {}

    public function isConfigured(string $client): bool
    {
        $helpdesk = $this->clients->get($client)['helpdesk'] ?? [];

        return ! empty($helpdesk['url']) && ! empty($helpdesk['api_key']);
    }

    public function createTicket(Lead $lead): bool
    {
        if (! $this->isConfigured($lead->client)) {
            return false;
        }

        $helpdesk = $this->clients->get($lead->client)['helpdesk'];

        try {
            $response = Http::acceptJson()
                ->withHeaders(['X-Api-Key' => $helpdesk['api_key']])
                ->timeout(10)
                ->post($helpdesk['url'], $this->ticket($lead));
        } catch (ConnectionException $e) {
            Log::warning('Sin conexión con el Helpdesk', ['lead' => $lead->id, 'error' => $e->getMessage()]);

            return false;
        }

        if (! $response->successful()) {
            Log::warning('El Helpdesk no creó el ticket', [
                'lead' => $lead->id,
                'status' => $response->status(),
                'error' => $response->json('message') ?? $response->body(),
            ]);

            return false;
        }

        Log::info('Ticket creado en el Helpdesk', ['lead' => $lead->id, 'ticket' => $response->json('ticket.code')]);

        return true;
    }

    private function ticket(Lead $lead): array
    {
        return array_filter([
            'name' => $lead->name,
            'email' => $lead->email,
            'company' => $lead->company,
            'role' => self::ROLES[$lead->segment] ?? null,
            'phone' => $lead->phone,
            'message' => $this->message($lead),
        ]);
    }

    /**
     * Mensaje del ticket: primero la petición que escribió el cliente y después desde
     * dónde llegó la solicitud y, si viene del carrito, qué repuestos hay que cotizar.
     */
    private function message(Lead $lead): string
    {
        $lineas = [];

        if (filled($lead->message)) {
            $lineas[] = trim($lead->message);
            $lineas[] = '';
            $lineas[] = '---';
        }

        $origen = $lead->page_name ?: 'Contacto';
        $lineas[] = "Solicitud enviada desde el formulario «{$origen}» del sitio web.";

        if ($lead->page_uri) {
            $lineas[] = "Página: {$lead->page_uri}";
        }

        if (! empty($lead->items)) {
            $lineas[] = '';
            $lineas[] = 'Repuestos a cotizar:';

            foreach ($lead->items as $item) {
                $detalle = implode(' · ', array_filter([$item['name'] ?? null, $item['brand'] ?? null]));
                $lineas[] = "- {$item['quantity']} x {$item['ref']}".($detalle ? " ({$detalle})" : '');
            }
        }

        return implode("\n", $lineas);
    }
}
