# Formulario y funcionalidades (Fase 5)

## Formulario de contacto (CRM-01)

Flujo de un envío:

1. El formulario (`/contacto`, las páginas por público o `/carrito/solicitud`) envía a
   `POST /api/leads/{cliente}`: nombre, empresa, segmento (fabricante, distribuidor o taller), correo,
   teléfono, casilla de consentimiento y, ocultos, `utm_source`, `utm_medium`, `utm_campaign` y la página de
   entrada. Desde el carrito también van los repuestos a cotizar.
2. El backend registra el consentimiento con fecha (tabla `consents`, LGPD-03) y guarda el lead
   (tabla `leads`) asociado a ese consentimiento.
3. Si el usuario aceptó la publicidad en el banner, el Lead se envía también a la API de Conversiones de
   Meta ([analitica.md](analitica.md)).

> **CRM por definir.** Los leads ya no se envían a HubSpot (se quitó esa integración). Quedan guardados en la
> tabla `leads` con todos sus datos; la forma de llevarlos al equipo comercial se agregará cuando se defina.

Protecciones: límite de 5 envíos por minuto por IP y un campo oculto contra robots.

### Comprobación

- Enviar el formulario con un correo de prueba: llega a `/gracias` y el lead aparece en la tabla `leads` con
  segmento, UTM, página de entrada y su consentimiento en `consents`.
- Pruebas automáticas: `php -d extension=pdo_sqlite vendor/phpunit/phpunit/phpunit --filter LeadTest`.

## Página de agradecimiento y conversión (FUNC-02)

Tras un envío correcto el sitio va a `/gracias` (no indexable) y envía a GTM el evento
`generate_lead` con `segment` y `lead_id`, **una sola vez por envío**: al recargar o volver a la página no se
cuenta de nuevo, y una visita directa sin envío no se mide.

## Páginas por público (FUNC-03)

`/fabricantes`, `/distribuidores` y `/talleres`, con su texto, el formulario con el segmento ya elegido y el
evento `view_audience` (`segment`). El texto modelo está en `resources/audiences/default/`; para el
contenido definitivo de un cliente se crea `resources/audiences/{cliente}/{página}.md`. También se sirven
con título, descripción y contenido para buscadores.

## Pie de página (FUNC-04)

Muestra razón social, NIT, dirección, teléfono (`tel:`), correo (`mailto:`), redes sociales, enlace a
Contacto y a las políticas, en todas las páginas. Los datos salen de las variables `FENIX_FOOTER_*`; lo que
no esté configurado no se muestra.

## Carrito de cotización

En la página de producto el usuario elige la cantidad y pulsa **Agregar al carrito**; el ícono del encabezado
muestra cuántas unidades lleva; al tocarlo se abre un resumen con los repuestos. En `/carrito` ajusta
cantidades, quita repuestos y marca cuáles quiere cotizar (todos o algunos), y en `/carrito/solicitud` envía el
mismo formulario de contacto con la lista de repuestos marcados. No hay precios ni pago: un asesor responde con
disponibilidad, precio y tiempo de entrega.

- El backend guarda los repuestos en el lead (`items`: referencia, nombre, marca y cantidad; hasta 50).
- La API de Conversiones de Meta recibe los repuestos como `contents` del `Lead`.
- Tras el envío salen del carrito los repuestos cotizados (los no marcados se quedan) y `/gracias` mide `generate_lead` y `purchase` (`docs/analitica.md`).
- Las páginas del carrito no se indexan (`noindex, nofollow`).

## WhatsApp flotante (FUNC-01)

Botón fijo en todas las páginas con el número de `FENIX_WHATSAPP` (formato internacional, solo dígitos) y un
mensaje según la página (por ejemplo, la referencia del producto). Al hacer clic envía el evento
`click_whatsapp` (`page`).

## Medición y consentimiento

Los eventos (`generate_lead`, `view_audience`, `click_whatsapp`) solo se envían si el usuario aceptó la
analítica o la publicidad en el banner de cookies; sin consentimiento no se registra nada. GTM se carga
únicamente después de ese consentimiento (Fase 3). La lista completa de eventos y la configuración de GTM
están en [analitica.md](analitica.md).
