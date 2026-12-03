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
    | Todo lo que está dentro de "tecdoc" y "meta_capi" es secreto y nunca se
    | envía al navegador. El resto se expone en GET /api/config/{client}.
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

            // IDs de medición (ANA-02 a ANA-04). Son públicos: el sitio los deja en el
            // dataLayer y las etiquetas del contenedor de GTM los leen de ahí, así un
            // mismo contenedor sirve a todos los clientes. Una etiqueta sin su ID no se ejecuta.
            'analytics' => [
                'ga4_id' => env('FENIX_GA4_ID'),                         // G-XXXXXXXXXX
                'google_ads_id' => env('FENIX_GOOGLE_ADS_ID'),           // solo el número, sin "AW-"
                'google_ads_lead_label' => env('FENIX_GOOGLE_ADS_LEAD_LABEL'), // etiqueta de la conversión de lead
                'meta_pixel_id' => env('FENIX_META_PIXEL_ID'),
                'linkedin_partner_id' => env('FENIX_LINKEDIN_PARTNER_ID'),
                'clarity_id' => env('FENIX_CLARITY_ID'),
            ],

            // API de Conversiones de Meta (ANA-02): el backend envía el Lead además del
            // Pixel, con el mismo event_id. El token es secreto y nunca se envía al navegador.
            'meta_capi' => [
                'access_token' => env('FENIX_META_CAPI_TOKEN'),
                // Código de "Probar eventos" del Administrador de eventos (solo en pruebas)
                'test_event_code' => env('FENIX_META_TEST_EVENT_CODE'),
                'graph_version' => env('META_GRAPH_VERSION') ?: 'v24.0',
            ],
            'whatsapp' => env('FENIX_WHATSAPP'),

            // Productos destacados del home (EFX-22): referencias de artículo separadas por
            // coma. El sitio las busca en TecDoc y muestra foto, marca y nombre; si una
            // lista queda vacía, esa sección del home no se muestra.
            'featured' => [
                'products' => array_values(array_filter(array_map('trim', explode(',', (string) env(
                    'FENIX_FEATURED_PRODUCTS',
                    'FT10363,FT10555,FT10975,FT11954,FT01332,FT10287,FT10170,FT01340,FT04241,FT00788'
                ))))),
                // Marca recomendada: nombre que se muestra y sus referencias
                'brand_name' => env('FENIX_FEATURED_BRAND', 'FAST'),
                'brand_products' => array_values(array_filter(array_map('trim', explode(',', (string) env(
                    'FENIX_FEATURED_BRAND_PRODUCTS',
                    'FT12926,FT00004,FT00001,FT13650,FT00035,FT00036,FT13652,FT00037,FT00043,FT12800,FT00073,FT00106'
                ))))),
            ],

            // Aplicación de solicitudes de repuestos del cliente: la abren los botones
            // "Ver solicitudes de repuestos" del home (evento app_access, ANA-05)
            'app_url' => env('FENIX_APP_URL'),

            // Datos de la empresa (RUT): pie de página y políticas. El .env puede cambiarlos
            'footer' => [
                'company' => env('FENIX_FOOTER_COMPANY') ?: 'FENIXPUNTONET S.A.S.',
                'tax_id' => env('FENIX_FOOTER_TAX_ID') ?: '900.593.475-3',
                'address' => env('FENIX_FOOTER_ADDRESS') ?: 'Calle 32E # 75C-37, piso 2, Medellín, Antioquia',
                'phone' => env('FENIX_FOOTER_PHONE') ?: '+57 322 6696231',
                'email' => env('FENIX_FOOTER_EMAIL') ?: 'liderdesarrollo@fenixpuntonet.com',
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
                    // Repuestos del carrito de cotización, uno por línea
                    'products' => env('FENIX_HUBSPOT_FIELD_PRODUCTS') ?: 'productos_solicitados',
                ],
            ],

            // Favicon e imagen social por defecto (URL absoluta o ruta del sitio)
            'seo' => [
                'favicon' => env('FENIX_FAVICON') ?: '/app/images/fenix.png',
                'og_image' => env('FENIX_OG_IMAGE') ?: '/app/images/og-fenix.jpg',
            ],

            // Contacto del delegado de protección de datos para las políticas
            'legal' => [
                'dpo_name' => env('FENIX_DPO_NAME') ?: 'Marlon Andrés Vargas Mendoza',
                'dpo_email' => env('FENIX_DPO_EMAIL') ?: 'liderdesarrollo@fenixpuntonet.com',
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
