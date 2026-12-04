# Analítica y marketing (Fase 6)

## Cómo funciona

1. El backend publica los IDs de medición del cliente (`config/clients.php`, sección `analytics`) en su
   configuración pública.
2. El sitio deja esos IDs en el `dataLayer` (`analytics.ga4_id`, `analytics.meta_pixel_id`, ...) antes de
   cargar GTM. Así **un mismo contenedor de GTM sirve a todos los clientes**: cada etiqueta lee su ID de una
   variable y no se ejecuta si está vacía.
3. GTM solo se carga cuando el usuario acepta analítica o publicidad en el banner de cookies (Fase 3), y
   dentro de GTM cada etiqueta exige su propio consentimiento:

| Etiqueta | Consentimiento |
|---|---|
| GA4 y Google Ads | El integrado de Google (`analytics_storage` / `ad_storage`) |
| Meta Pixel y LinkedIn | `ad_storage` |
| Clarity | `analytics_storage` |

4. El sitio es una SPA: no recarga la página al navegar. En cada cambio de ruta actualiza el título y envía
   su propio `page_view`. Si el usuario acepta las cookies estando en una página, se envía el `page_view` de
   esa página.

## Eventos (ANA-05)

| Evento | Cuándo | Parámetros |
|---|---|---|
| `page_view` | Cada página vista | `page_location`, `page_title`, `page_referrer`, `page_type` (nombre de la ruta) |
| `generate_lead` | Envío correcto del formulario (página `/gracias`, una vez por envío) | `segment`, `lead_id`, `event_id`; `user_data` si el usuario aceptó la publicidad (ver Google Ads) |
| `view_item` | Página de producto | `ecommerce.items[]`: `item_id` (referencia), `item_name`, `item_brand` |
| `add_to_cart` | Botón "Agregar al carrito" de la página de producto | `ecommerce.items[]` con `quantity` |
| `remove_from_cart` | Quitar un repuesto en `/carrito` | `ecommerce.items[]` |
| `view_cart` | Página `/carrito` con repuestos | `ecommerce.items[]` |
| `begin_checkout` | Página `/carrito/solicitud` (formulario con los repuestos marcados del carrito) | `ecommerce.items[]` |
| `purchase` | Envío correcto de la solicitud del carrito (página `/gracias`, una vez por envío, junto a `generate_lead`) | `ecommerce.transaction_id` (`lead-{id}`), `ecommerce.items[]` |
| `view_audience` | Páginas por público | `segment` |
| `click_whatsapp` | Botón flotante de WhatsApp y botón "Cotizar por WhatsApp" de la página de producto | `page` |
| `click_phone` | Teléfono del pie de página | `page` |
| `click_email` | Correo del pie de página | `page` |
| `app_access` | Botones "Ver solicitudes de repuestos" del home | `location` (`home_principal` o `home_final`), `link_url` |
| `scroll` | El usuario llega al 75 % de la página | `percent_scrolled` (75), `page_type` |

`segment` vale `fabricante`, `distribuidor` o `taller`.

**Carrito de cotización.** TecDoc no trae precios ni inventario y el sitio no vende directamente (así lo dicen
los términos y condiciones), así que el carrito es de cotización: el usuario agrega repuestos con su cantidad,
los revisa en `/carrito`, marca cuáles quiere cotizar (todos o algunos) y envía la solicitud en
`/carrito/solicitud` con el formulario de contacto. La solicitud queda guardada con la lista de repuestos
marcados (`docs/crm.md`); esos salen del carrito y los no marcados se quedan guardados. Los eventos siguen el comercio
electrónico de GA4 **sin `value` ni `currency`**: `purchase` es el envío de la solicitud, con el mismo
identificador del lead como `transaction_id`. Si un cliente agrega precios y pago, basta con sumar `value`,
`currency` y `price` a los mismos eventos.

El carrito se guarda en el navegador (`localStorage`), así se conserva al volver al sitio. En la página de
producto también se puede cotizar por WhatsApp, con el nombre, la referencia y la marca ya escritos
(`click_whatsapp`).

Los botones "Ver solicitudes de repuestos" abren la aplicación de solicitudes del cliente
(`FENIX_APP_URL`) en otra pestaña. Si no está configurada, llevan al formulario de contacto y no envían
`app_access`.

## Configurar los IDs (ANA-02 a ANA-04)

En el `.env` del backend (y luego `php artisan config:clear`):

```
FENIX_GTM_ID=GTM-XXXXXXX
FENIX_GA4_ID=G-XXXXXXXXXX
FENIX_GOOGLE_ADS_ID=123456789        # solo el número, sin "AW-"
FENIX_GOOGLE_ADS_LEAD_LABEL=AbCdEfGhIjKlMnOp
FENIX_META_PIXEL_ID=1234567890123456
FENIX_META_CAPI_TOKEN=EAAB...          # API de Conversiones (secreto)
FENIX_LINKEDIN_PARTNER_ID=1234567
FENIX_CLARITY_ID=abcdefghij
FENIX_APP_URL=https://...            # aplicación de solicitudes de repuestos
```

Lo que no esté configurado simplemente no se mide.

## Importar el contenedor de GTM

El archivo es [`docs/gtm/contenedor-tecdoc.json`](gtm/contenedor-tecdoc.json).

1. En GTM, abrir el contenedor del cliente → **Administrar → Importar contenedor**.
2. Elegir el archivo, un **espacio de trabajo nuevo** y la opción **Combinar → Cambiar el nombre de las
   etiquetas, activadores y variables en conflicto**.
3. Revisar los cambios y confirmar.

Contenido:

- **Variables** `ID - GA4`, `ID - Google Ads`, `ID - Google Ads etiqueta lead`, `ID - Meta Pixel`,
  `ID - LinkedIn`, `ID - Clarity` (leen `analytics.*` del dataLayer), las variables `DLV - ...` de cada
  parámetro y `Datos de usuario - lead` (datos proporcionados por el usuario para las conversiones
  mejoradas).
- **GA4** (activas, solo se ejecutan si hay un ID que empieza por `G-`): etiqueta de Google con
  `send_page_view` en `false` y eventos `page_view`, `generate_lead`, `view_item` (con datos de comercio
  electrónico), una etiqueta para las interacciones (`click_whatsapp`, `click_phone`, `click_email`,
  `app_access`, `view_audience`, `scroll`) y `GA4 - carrito de cotización` (`add_to_cart`,
  `remove_from_cart`, `view_cart`, `begin_checkout` y `purchase`, con datos de comercio electrónico).
- **En pausa hasta tener los IDs**: Google Ads (vinculador de conversiones y conversión de lead),
  Meta Pixel (`PageView`, `Lead` y `AddToCart` / `InitiateCheckout` del carrito, con referencias y
  cantidades), LinkedIn Insight Tag y Clarity. Para activarlas: configurar el ID en el
  `.env`, abrir la etiqueta en GTM → menú ⋮ → **Reanudar**, y publicar.

Si GTM rechaza el activador `Init - GA4 configurado`, se puede borrar y poner en la etiqueta
`GA4 - Etiqueta de Google` el activador integrado **Initialization - All Pages**.

## Configuración en cada herramienta

### GA4

1. Crear la propiedad y el flujo web; copiar el ID de medición (`G-...`) a `FENIX_GA4_ID`.
2. En el flujo web → **Medición mejorada**:
   - En **Vistas de página → Configuración avanzada**, desactivar **Cambios de página basados en eventos
     del historial del navegador** (el sitio ya envía su `page_view`; si no se desactiva, se cuenta doble).
   - Desactivar **Desplazamientos** (el sitio envía su propio `scroll` al 75 %).
3. En el flujo web → **Configurar ajustes de etiquetas** (la etiqueta de Google del flujo, que GA convierte
   en un contenedor propio `GTM-...`) → etiqueta **Google Analytics G-...**:
   - En **Opciones de configuración**, añadir el parámetro `send_page_view` = `false`.
   - Desmarcar **Ignorar instancias duplicadas de configuración en la página**.
   - Crear la variable de capa de datos `DLV - site_client` (nombre `site_client`) y añadir el parámetro
     `site_client` = `{{DLV - site_client}}`: esta configuración se aplica después de la del contenedor del
     sitio y la reemplaza, así que sin él los eventos no llevan el cliente.
   - Guardar y publicar. Sin este ajuste esa etiqueta envía su propio `page_view` (sin `page_type`) al
     cargar cada página, además del que envía el sitio, y las vistas se cuentan doble.
4. **Administrar → Eventos**: marcar `generate_lead` como **evento clave** (conversión). Opcionales:
   `click_whatsapp`, `click_phone`, `app_access`.
5. **Administrar → Definiciones personalizadas**: crear dimensiones de evento `segment`, `page_type`,
   `location` y `page` para verlas en los informes.

### Google Ads

Crear una conversión de tipo "Envío de formulario de clientes potenciales" de sitio web, con configuración
manual en GTM; copiar el **ID de conversión** (el número tras `AW-`) y la **etiqueta**. Alternativa: importar
el evento clave `generate_lead` desde GA4 y dejar en pausa la etiqueta de conversión.

**Conversiones mejoradas (ANA-03).** La etiqueta `Google Ads - Conversión lead` ya las tiene activadas con la
variable `Datos de usuario - lead`:

- Al enviar el formulario, el backend devuelve el correo y el teléfono **normalizados y cifrados con SHA-256**
  (`sha256_email_address` y `sha256_phone_number`). El correo va en minúsculas y sin espacios (en Gmail, sin
  puntos en la parte local) y el teléfono en formato E.164, con el indicativo del país del cliente si se
  escribió sin él (`3001234567` → `+573001234567`). El dato en claro nunca llega a GTM ni a Google.
- La página `/gracias` los pone en `user_data` del evento `generate_lead` solo si el usuario concedió
  `ad_user_data` en el banner, y los borra de la sesión y del dataLayer después de enviarlo.
- En Google Ads → **Objetivos → Configuración → Conversiones mejoradas**, activar las conversiones mejoradas
  para clientes potenciales / web, elegir **Google Tag Manager** como método y aceptar los términos de datos
  del cliente. Sin ese paso Google ignora los datos.

Si GTM no reconoce la opción al importar, se configura a mano: en la etiqueta → **Incluir datos
proporcionados por el usuario de su sitio web** → `Datos de usuario - lead` (configuración manual, con las
variables `DLV - user_data.sha256_email_address` y `DLV - user_data.sha256_phone_number`).

### Meta Pixel y API de Conversiones (ANA-02)

Crear el píxel en el Administrador de eventos y copiar su ID. La etiqueta `Lead` se envía con el segmento
como `content_category`.

El backend envía además el mismo `Lead` desde el servidor con la **API de Conversiones**, así el evento llega
aunque el navegador bloquee el Pixel:

- Solo se envía si el usuario aceptó la publicidad en el banner (`ad_storage`) y el cliente tiene configurados
  `FENIX_META_PIXEL_ID` y `FENIX_META_CAPI_TOKEN`. Sin token no se envía nada.
- El Pixel y el servidor usan el mismo identificador (`event_id` = `lead-{id}`), por eso Meta lo cuenta una
  sola vez. La etiqueta `Meta Pixel - Lead` lo pasa como `eventID`.
- Datos del usuario: correo, teléfono (E.164 sin `+`), nombre y país **cifrados con SHA-256**; IP y navegador
  del envío; y las cookies del Pixel `_fbp` y `_fbc` (si la visita llegó desde un anuncio con `fbclid` y el
  Pixel aún no creó `_fbc`, se arma a partir de la página de entrada).
- Se envía después de responder al formulario; si Meta falla, el lead no se ve afectado y el error queda en
  el log de Laravel.

Configuración:

1. Administrador de eventos → el píxel → **Configuración → API de Conversiones → Generar token de acceso**.
2. En el `.env` del backend: `FENIX_META_CAPI_TOKEN=<token>` (es secreto: nunca se expone en
   `/api/config`). Para probar, copiar el código de **Probar eventos** en `FENIX_META_TEST_EVENT_CODE` y
   borrarlo al terminar.
3. `php artisan config:clear`.

### LinkedIn

En Campaign Manager → **Insight Tag**, copiar el Partner ID. Para la conversión de lead, crear una
conversión basada en la URL que contiene `/gracias`.

### Clarity

Crear el proyecto y copiar su ID (`clarity.ms/tag/<ID>`).

## Verificación

1. En GTM, **Vista previa** con la URL del sitio y aceptar las cookies.
2. Revisar en Tag Assistant que:
   - antes de aceptar no se carga GTM;
   - al navegar, cada página genera un `page_view` y se ejecuta `GA4 - page_view` (una vez, no dos);
   - los clics de WhatsApp, teléfono, correo y "Ver solicitudes de repuestos" ejecutan
     `GA4 - interacciones`;
   - en un producto se ejecuta `GA4 - view_item` con los datos del producto;
   - al agregar al carrito, abrir `/carrito`, quitar un repuesto, abrir `/carrito/solicitud` y enviar la
     solicitud se ejecuta `GA4 - carrito de cotización` con `add_to_cart`, `view_cart`, `remove_from_cart`,
     `begin_checkout` y `purchase`; en `/gracias` se ejecutan `generate_lead` y `purchase`, una sola vez;
   - al enviar el formulario, en `/gracias` se ejecuta `GA4 - generate_lead`, y al recargar no se repite;
   - con la publicidad aceptada, `Meta Pixel - Lead` lleva el `eventID` `lead-{id}`;
   - con la publicidad aceptada, `Google Ads - Conversión lead` muestra en **Variables** los datos de usuario
     cifrados (64 caracteres hexadecimales) y, con la publicidad rechazada, `user_data` no aparece.
3. En GA4 → **Administrar → DebugView**, ver los eventos con sus parámetros.
4. API de Conversiones: con `FENIX_META_TEST_EVENT_CODE` configurado, enviar el formulario con la publicidad
   aceptada y ver en **Probar eventos** el `Lead` del navegador y el del servidor marcados como
   **deduplicados**. Con la publicidad rechazada no debe aparecer el del servidor.
5. Al activar las demás etiquetas: Meta Pixel Helper, LinkedIn Insight Tag (estado "activo" en Campaign
   Manager) y el panel de Clarity con las primeras grabaciones.
6. Rechazar las cookies y comprobar que no se envía nada.

Los eventos se pueden ver también sin GTM, en la consola del navegador: `dataLayer.filter(e => e.event)`.
