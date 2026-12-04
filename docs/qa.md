# Validación técnica y de aceptación (QA-01)

Cómo se comprueba cada criterio de TecAlliance, el estado actual y qué falta para la nueva evaluación.

## 1. Cómo se valida

### Pruebas automáticas del backend

```bash
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit
```

| Archivo | Qué comprueba |
|---|---|
| `tests/Feature/SecurityTest.php` | La clave de TecDoc, el token de la API de Conversiones de Meta y la clave del Helpdesk no aparecen en la configuración pública; la clave tampoco en el HTML; el proxy rechaza métodos no permitidos, tiene límite de solicitudes, usa la clave y el provider del servidor y no reenvía los errores de TecDoc (SEC-01 a SEC-03). |
| `tests/Feature/NotFoundTest.php` | Una ruta inexistente o un producto que no existe responde 404 con enlaces útiles; un producto existente responde con sus metadatos; las páginas del carrito responden y no se indexan (FUNC-05, SEO-03). |
| `tests/Feature/LeadTest.php` | Formulario: lead guardado con su consentimiento, validaciones y robots (CRM-01, LGPD-03); repuestos del carrito de cotización guardados y enviados a Meta; datos cifrados para las conversiones mejoradas (ANA-03); envío a la API de Conversiones de Meta solo con consentimiento de publicidad y token (ANA-02); ticket en el Helpdesk con los datos y los repuestos, solo con URL y clave, sin afectar el lead si falla. |
| `tests/Unit/UserDataHasherTest.php` | Normalización del correo y del teléfono (E.164 con el indicativo del país) antes de cifrarlos para Google y Meta (ANA-02, ANA-03). |
| `tests/Feature/SyncManufacturersTest.php` | La sincronización de marcas con TecDoc no es una ruta pública y el comando `fabricantes:sincronizar` guarda las marcas (SEC-03). |
| `tests/Feature/OptimizeBrandLogosTest.php` | `marcas:optimizar-logos` copia los logos de las marcas en WebP de 460 px como máximo (sin agrandarlos) y los SVG sin scripts; la API de marcas devuelve la copia local y, si no la hay o el logo cambió, la dirección original (PERF-01). |
| `tests/Feature/QaCheckTest.php` | El comando `qa:revisar` aprueba un despliegue correcto y detecta una clave expuesta. |

### Revisión de un despliegue

`qa:revisar` revisa un sitio publicado desde fuera, como lo haría TecAlliance:

```bash
php artisan qa:revisar https://tecdoc.pruebasfenix.com \
    --api=https://manufacturers.pruebasfenix.com/api \
    --guardar=storage/app/qa/revision.md
```

Comprueba: que la clave de TecDoc no está en ningún archivo JavaScript del sitio, que el proxy rechaza métodos
no permitidos y limita las solicitudes, que TecDoc responde con la clave del servidor, el bloqueo de indexación
(`robots.txt` y `X-Robots-Tag`; con `--produccion`, lo contrario), que una ruta inexistente responde 404, la
compresión y la caché de los archivos, los metadatos y el contenido en el HTML, que la configuración pública no
tiene credenciales, la política de privacidad, que el `.env` no es accesible y qué datos del cliente faltan por
configurar. Termina con error si algo no cumple. `--guardar` deja el resultado en Markdown como evidencia.

> Los datos del cliente (GA4, WhatsApp, empresa) se leen del `.env` del servidor donde se ejecuta el
> comando; para que reflejen el servidor de pruebas hay que ejecutarlo allí.

### Pruebas en el navegador

| Área | Cómo se prueba | Evidencia |
|---|---|---|
| Consentimiento | Abrir el sitio en una ventana privada: el banner muestra Aceptar, Rechazar y Personalizar con el mismo destaque. Con Google Tag Assistant, pestaña **Consent**: todo `denied` al entrar; tras aceptar, `granted` solo lo aceptado. Al rechazar, no se carga GTM. | Capturas del banner y de Tag Assistant antes y después. |
| Analítica SPA | Vista previa de GTM: navegar por varias páginas y ver un `page_view` por página; clics de WhatsApp, teléfono, correo y "Ver solicitudes de repuestos"; producto (`view_item`); 75 % de scroll; envío del formulario (`generate_lead`, una vez); carrito de cotización (`add_to_cart`, `view_cart`, `remove_from_cart`, `begin_checkout` y, al enviar la solicitud, `purchase` junto a `generate_lead`). Revisar los mismos eventos en GA4 → DebugView. | Capturas de Tag Assistant y DebugView. |
| Formularios | Enviar el formulario con un correo de prueba: llega a `/gracias` y el lead queda en la tabla `leads` con segmento, UTM, página de entrada y su consentimiento. Sin marcar la casilla no se envía. | Captura de `/gracias` y del lead guardado. |
| SEO | Ver el código fuente (Ctrl+U) de inicio, marcas, un producto y una página por público: título, descripción, Open Graph y contenido. Pegar la URL de un producto en el depurador de Facebook o el Post Inspector de LinkedIn. | Capturas de la vista previa. |
| 404 | Abrir una dirección inexistente y un producto inexistente: página 404 con buscador y accesos directos; en la pestaña Red, estado 404. | Captura. |
| Responsive | Herramientas del navegador a 375 px (móvil), 768 px (tableta) y 1280 px o más (escritorio): sin desplazamiento horizontal, menú y formulario utilizables. | Capturas. |
| Rendimiento | PageSpeed Insights o Lighthouse en móvil y escritorio sobre el dominio de pruebas (ver `docs/rendimiento.md`). | Informe de Lighthouse. |

## 2. Checklist de criterios de TecAlliance

Estado al 1 de diciembre de 2026. **Local**: código de las ramas de las fases 1 a 7 en el entorno de
desarrollo. **Pruebas**: lo desplegado en `tecdoc.pruebasfenix.com` (hoy, la Fase 3).

| ID | Criterio de aceptación (resumen) | Cómo se verifica | Local | Pruebas |
|---|---|---|---|---|
| SEC-01 | La clave no aparece en el código del navegador; las consultas pasan por el servidor. | `SecurityTest`, `qa:revisar` | Cumple | Cumple |
| SEC-02 | Clave nueva activa y la anterior revocada; solo en variables de entorno. | `qa:revisar` (TecDoc responde) | Cumple (clave nueva; confirmar que la anterior quedó revocada) | Cumple (TecDoc responde) |
| SEC-03 | Caché y límite de solicitudes acordados. | `SecurityTest`, `qa:revisar` | Cumple (valores por acordar) | Cumple |
| CFG-01 | Un cliente nuevo se configura sin tocar el código. | `config/clients.php`, `/api/config/{cliente}` | Cumple | Cumple |
| SEO-01 | Las páginas se pueden leer sin JavaScript. | `qa:revisar`, código fuente | Cumple | Pendiente: el frontend se sirve como sitio estático |
| SEO-02 | El entorno de pruebas no se indexa. | `qa:revisar` | Cumple | Cumple |
| SEO-03 | Título, descripción e imagen correctos por página; vista previa en redes. | `NotFoundTest`, depurador de Open Graph | Cumple | Pendiente (depende de SEO-01) |
| LGPD-01 | Banner con Aceptar, Rechazar y Personalizar con igual destaque; nada se carga antes de aceptar. | Navegador, Tag Assistant | Cumple | Cumple (falta desplegar el ajuste del botón Personalizar) |
| LGPD-02 | Políticas de privacidad y cookies publicadas y enlazadas. | `qa:revisar`, navegador | Cumple (texto modelo) | Cumple (texto modelo) |
| LGPD-03 | Casilla de consentimiento obligatoria y registrada con fecha. | `LeadTest` | Cumple | Pendiente: desplegar Fase 5 |
| LGPD-04 | Consent Mode v2 refleja los estados antes y después de decidir. | Tag Assistant | Cumple | Cumple |
| PERF-01 | Mejora medible en móvil y escritorio. | Lighthouse, `qa:revisar` (compresión y caché) | Cumple (medido en la Fase 4) | Pendiente: desplegar Fase 4 |
| CRM-01 | Un envío guarda el lead con UTM, página de entrada y consentimiento, y crea un ticket en el Helpdesk (se quitó HubSpot). | `LeadTest`, base de datos, Helpdesk | Cumple | Pendiente: URL de producción y API key del Helpdesk en el servidor |
| FUNC-01 | WhatsApp con mensaje por página y evento de clic. | Navegador | Cumple (falta el número) | Pendiente |
| FUNC-02 | Página de gracias y conversión medida una vez. | Navegador, DebugView | Cumple | Pendiente |
| FUNC-03 | Ruta funcional y medible por público. | Navegador | Cumple (texto modelo) | Pendiente |
| FUNC-04 | Pie de página con datos de la empresa y políticas. | Navegador | Cumple (faltan los datos) | Pendiente |
| FUNC-05 | Ruta inexistente muestra la 404 con navegación útil. | `NotFoundTest`, `qa:revisar`, navegador | Cumple | Pendiente: desplegar Fase 7 |
| ANA-01 | GA4 registra cada ruta, no solo la primera carga. | Vista previa de GTM, DebugView | Cumple (falta importar el contenedor y el ID de GA4) | Pendiente |
| ANA-02 | Meta Pixel y API de Conversiones se activan por configuración, respetan el consentimiento y no duplican el Lead. | Vista previa de GTM, Probar eventos de Meta, `LeadTest` | Preparado (en pausa hasta tener el ID del Pixel y el token) | Pendiente |
| ANA-03 | Conversión de Google Ads con conversiones mejoradas. | Vista previa de GTM, `LeadTest` | Preparado (en pausa hasta tener el ID y la etiqueta) | Pendiente |
| ANA-04 | LinkedIn y Clarity desde GTM con consentimiento. | Vista previa de GTM | Preparado (en pausa hasta tener los IDs) | Pendiente |
| ANA-05 | Cada evento documentado y verificado en DebugView. | `docs/analitica.md`, DebugView | Cumple (eventos probados en el `dataLayer`) | Pendiente |
| QA-01 | Checklist completo y evidencias disponibles. | Este documento | En curso | Pendiente |

## 3. Correcciones hechas durante la validación

- **Política de cookies en móvil:** la tabla de tipos de cookies era más ancha que la pantalla y desplazaba toda
  la página. Ahora se desplaza dentro de su propio espacio.
- **Listados en móvil:** en los repuestos de un vehículo, los filtros Grupo y Marca no se apilaban y la paginación
  mostraba demasiados números (por ejemplo, 184 páginas); en los resultados por grupo, los nombres largos no se
  partían. Las tres cosas desplazaban la página a lo ancho. Ahora la paginación muestra 3 números en móvil
  (también en las búsquedas) y los filtros y nombres se ajustan a la pantalla.
- **Título del producto:** la app juntaba todos los tipos de artículo en el título y el servidor solo el
  principal; ahora los dos usan el principal, también en el evento `view_item`.
- **Botón del home que llevaba a `/products`**, una dirección que no existe (corregido en la Fase 6: abre la
  aplicación de solicitudes).

## 4. Hallazgos que requieren acción

1. **Clave de TecDoc (resuelto):** el 30 de noviembre de 2026 TecDoc empezó a rechazar la clave anterior
   (`status 401, Access not allowed`) y el catálogo dejó de cargar. Con la clave nueva vuelve a responder en
   local y en el servidor de pruebas (revisado el 1 de diciembre). Falta confirmar con TecAlliance que la
   anterior quedó revocada.
2. **CookieYes solo funciona en el dominio registrado** en su panel: en otros dominios (por ejemplo, `localhost`)
   el banner no aparece. Al cambiar de dominio hay que registrarlo en CookieYes.
3. Cuando TecDoc no responde, la ficha de producto se muestra sin datos en lugar de un mensaje de error.

## 5. Pasos para la nueva evaluación

1. Confirmar con TecAlliance que la clave anterior de TecDoc quedó revocada.
2. Desplegar las fases 4 a 7, ejecutar `php artisan migrate --force` y `php artisan config:clear`, y servir el
   frontend a través de Laravel (activa SEO-01 y SEO-03). Si la base de datos es nueva, llenar las marcas con
   `php artisan fabricantes:sincronizar` (sin ellas, el catálogo dice que no hay marcas) y después
   `php artisan marcas:optimizar-logos` para servir los logos desde el propio servidor.
3. Configurar los datos del cliente: WhatsApp, empresa, textos legales, IDs de analítica, URL de la
   aplicación; importar el contenedor de GTM.
4. Ejecutar `php artisan qa:revisar` en el servidor hasta que no quede nada en "No cumple".
5. Tomar las evidencias de las pruebas en el navegador (sección 1).
6. Solicitar la nueva evaluación a TecAlliance.
