<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Services\ClientRegistry;
use App\Services\ConsentRecorder;
use App\Services\Helpdesk;
use App\Services\MetaConversions;
use App\Services\UserDataHasher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

use function Illuminate\Support\defer;

class LeadController extends Controller
{
    /**
     * Formulario de contacto (CRM-01): registra el consentimiento (LGPD-03) y guarda el
     * lead con los repuestos del carrito. Cada envío crea un ticket en el Helpdesk, y si
     * el usuario aceptó la publicidad, el Lead también se envía a la API de Conversiones
     * de Meta (ANA-02).
     */
    public function store(
        Request $request,
        string $client,
        ConsentRecorder $consents,
        ClientRegistry $clients,
        UserDataHasher $hasher,
        MetaConversions $meta,
        Helpdesk $helpdesk,
    ) {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:150'],
            'segment' => ['required', Rule::in(Lead::SEGMENTS)],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            // Petición del cliente: obligatoria, salvo en la solicitud del carrito, donde los
            // repuestos ya dicen qué necesita
            'message' => ['required_without:items', 'nullable', 'string', 'max:2000'],
            'accepted' => ['accepted'],
            'utm_source' => ['nullable', 'string', 'max:150'],
            'utm_medium' => ['nullable', 'string', 'max:150'],
            'utm_campaign' => ['nullable', 'string', 'max:150'],
            'landing_page' => ['nullable', 'string', 'max:500'],
            'page_uri' => ['nullable', 'string', 'max:500'],
            'page_name' => ['nullable', 'string', 'max:200'],
            // Carrito de cotización: repuestos que el usuario quiere cotizar
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.ref' => ['required', 'string', 'max:80'],
            'items.*.name' => ['nullable', 'string', 'max:200'],
            'items.*.brand' => ['nullable', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            // Campo oculto contra bots: una persona nunca lo llena
            'website' => ['prohibited'],
            // Consentimiento de publicidad del banner y cookies del Pixel de Meta (ANA-02)
            'ad_consent' => ['nullable', 'boolean'],
            'fbp' => ['nullable', 'string', 'max:255'],
            'fbc' => ['nullable', 'string', 'max:255'],
        ]);

        $lead = DB::transaction(function () use ($request, $client, $consents, $data) {
            $consent = $consents->record($request, $client, 'contacto_comercial', $data['email']);

            if (! $consent) {
                return null;
            }

            $lead = Lead::create(collect($data)->except(['accepted', 'ad_consent', 'fbp', 'fbc', 'items'])->all() + [
                'items' => empty($data['items']) ? null : collect($data['items'])
                    ->map(fn ($item) => [
                        'ref' => $item['ref'],
                        'name' => $item['name'] ?? null,
                        'brand' => $item['brand'] ?? null,
                        'quantity' => (int) $item['quantity'],
                    ])->values()->all(),
                'client' => $client,
                'consent_id' => $consent->id,
            ]);

            // El consentimiento queda asociado al envío
            $consent->update(['reference' => "lead-{$lead->id}"]);

            return $lead;
        });

        if (! $lead) {
            return response()->json(['error' => 'Cliente no encontrado'], 404);
        }

        // El ticket se crea después de responder, para que el usuario no espere al Helpdesk
        if ($helpdesk->isConfigured($client)) {
            defer(fn () => $helpdesk->createTicket($lead));
        }

        // Se envía después de responder, para que el usuario no espere a Meta
        if (($data['ad_consent'] ?? false) && $meta->isConfigured($client)) {
            $browser = [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'fbp' => $data['fbp'] ?? null,
                'fbc' => $data['fbc'] ?? null,
            ];

            defer(fn () => $meta->sendLead($lead, $browser));
        }

        return response()->json([
            'id' => $lead->id,
            'segment' => $lead->segment,
            'consent_accepted_at' => $lead->consent->accepted_at->toIso8601String(),
            // Mismo identificador en el Pixel y en la API de Conversiones: Meta cuenta el Lead una vez
            'event_id' => MetaConversions::eventId($lead),
            // Correo y teléfono normalizados y cifrados con SHA-256 para las conversiones
            // mejoradas de Google Ads (ANA-03). El navegador los pasa a GTM con el evento
            // generate_lead solo si el usuario aceptó la publicidad.
            'user_data' => $hasher->forGoogle($lead->email, $lead->phone, $clients->get($client)['country']) ?: null,
        ], 201);
    }
}
