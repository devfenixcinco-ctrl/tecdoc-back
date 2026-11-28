<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Configuración por cliente
    |--------------------------------------------------------------------------
    |
    | Cada cliente es una entrada de "clients" con sus propios valores, que se
    | leen de variables de entorno. Para registrar un cliente nuevo se agrega
    | una entrada con sus variables; no hay que modificar la integración con
    | TecDoc.
    |
    | Todo lo que está dentro de "tecdoc" es secreto y nunca se envía al
    | navegador. El resto se expone en GET /api/config/{client}.
    |
    */

    // Cliente usado cuando no se puede determinar por dominio y en procesos internos
    'default' => env('DEFAULT_CLIENT', env('TECDOC_DEFAULT_CLIENT', 'fenix')),

    'clients' => [
        'fenix' => [
            'name' => env('FENIX_NAME', 'Fenix'),

            // Dominios (separados por coma) que sirven el sitio de este cliente
            'domains' => env('FENIX_DOMAINS', ''),

            'country' => env('FENIX_COUNTRY', 'CO'),
            'lang' => env('FENIX_LANG', 'es'),

            'tecdoc' => [
                'api_key' => env('TECDOC_FENIX_API_KEY'),
                'provider' => (int) env('TECDOC_FENIX_PROVIDER', 25100),
            ],

            'gtm_id' => env('FENIX_GTM_ID'),
            'whatsapp' => env('FENIX_WHATSAPP'),

            // Aplicación de solicitudes de repuestos del cliente: la abren los botones
            // "Ver solicitudes de repuestos" del home (evento app_access, ANA-05)
            'app_url' => env('FENIX_APP_URL'),

            'footer' => [
                'company' => env('FENIX_FOOTER_COMPANY'),
                'tax_id' => env('FENIX_FOOTER_TAX_ID'),
                'address' => env('FENIX_FOOTER_ADDRESS'),
                'phone' => env('FENIX_FOOTER_PHONE'),
                'email' => env('FENIX_FOOTER_EMAIL'),
                'facebook' => env('FENIX_FOOTER_FACEBOOK'),
                'instagram' => env('FENIX_FOOTER_INSTAGRAM'),
            ],

            // Destino del formulario de contacto (CRM-01). El envío lo hace el backend con
            // la API de formularios de HubSpot; no requiere token secreto.
            'hubspot' => [
                'portal_id' => env('FENIX_HUBSPOT_PORTAL_ID'),
                'form_id' => env('FENIX_HUBSPOT_FORM_ID'),
                // Cuentas alojadas en la UE: https://api-eu1.hsforms.com
                'host' => env('FENIX_HUBSPOT_HOST') ?: 'https://api.hsforms.com',
                // true si el formulario de HubSpot tiene activas las opciones de privacidad
                'legal_consent' => (bool) env('FENIX_HUBSPOT_LEGAL_CONSENT', false),
                // Nombre interno de cada propiedad del contacto en HubSpot
                'fields' => [
                    'name' => 'firstname',
                    'company' => 'company',
                    'email' => 'email',
                    'phone' => 'phone',
                    'segment' => env('FENIX_HUBSPOT_FIELD_SEGMENT') ?: 'segmento',
                    'utm_source' => 'utm_source',
                    'utm_medium' => 'utm_medium',
                    'utm_campaign' => 'utm_campaign',
                    'landing_page' => env('FENIX_HUBSPOT_FIELD_LANDING') ?: 'pagina_de_entrada',
                    'consent_date' => env('FENIX_HUBSPOT_FIELD_CONSENT_DATE') ?: 'fecha_consentimiento',
                ],
            ],

            // Favicon e imagen social por defecto (URL absoluta o ruta del sitio)
            'seo' => [
                'favicon' => env('FENIX_FAVICON') ?: '/app/images/fenix.png',
                'og_image' => env('FENIX_OG_IMAGE') ?: '/app/images/fenix.png',
            ],

            // Contacto del delegado de protección de datos para las políticas
            'legal' => [
                'dpo_name' => env('FENIX_DPO_NAME'),
                'dpo_email' => env('FENIX_DPO_EMAIL'),
            ],

            // Banner de cookies (CMP): cookieyes, cookiebot o usercentrics, con el
            // ID de la cuenta del cliente. Los textos se editan en el panel del CMP.
            'consent' => [
                'provider' => env('FENIX_CMP_PROVIDER'),
                'id' => env('FENIX_CMP_ID'),
            ],
        ],
    ],

];
