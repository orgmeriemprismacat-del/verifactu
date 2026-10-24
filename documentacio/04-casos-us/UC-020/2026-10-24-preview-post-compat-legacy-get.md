# UC-020/020a — preview personal per POST amb compatibilitat GET acotada

**24/10/2026. Propietari:** PR #963. `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74` (encara sense aquest canvi). Branca `fix/uc020-ap-fallback-preview-20261016`, sense merge ni desplegament.

## Defecte i abast del canvi

El navegador de `mostrarInscripcions.min.js` enviava `doc` per GET a `web/ajax/calcularPreu.php`, amb risc de persistència del document a la URL i als access logs. Una resposta HTTP no cachejada tampoc eliminaria els logs d'un GET preexistent.

**Codi implementat en aquesta branca:**
1. La sol·licitud mantinguda pel formulari WEB passa a `method: "POST"` amb el mateix body `codi/hores/idPreu/edicio/doc/check*`.
2. `calcularPreu.php` selecciona `$_POST` quan `REQUEST_METHOD=POST`, conserva temporalment l'antic `$_GET` quan és GET i rebutja altres verbs amb 405. Les capçaleres indiquen `Cache-Control: private, no-store`, `Pragma: no-cache`, `Referrer-Policy: no-referrer` i `X-Content-Type-Options: nosniff`, abans d'obrir BD.
3. Regressió existent `web/tests/uc020_preview_error_http_503_offline.php` ampliada per exercir **ambdues vies** (30 escenaris x 2 transports = 60 comprovacions preparades); preserva la comprovació de 503 davant errors AP/Jornada/preu i denegació real vs error.
4. Nou `web/tests/uc020_preview_post_privacy_contract_test.cjs`: 10 invariants estructurals d'endpoint, JS, headers i fixtures.

## Evidència executada (sense sobredeclarar)

- **10/10 PASS** executats del test estructural en V8 amb `node:fs/path/assert` simulats i fonts **exactes** llegides de GitHub d'aquesta branca. No és Node natiu del checkout, ni PHP/HTTP real.
- **NO EXECUTAT** en aquest tall el PHP complet de 60 escenaris; està versionat per l'execució de `php web/tests/uc020_preview_error_http_503_offline.php` en checkout. PHP lint natiu i Node natiu també pendents.
- Les 30 proves PHP prèvies documentades a #963 són d'un **HEAD anterior**; no atribuir-les al nou HEAD.

## Limitació deliberada i condició de retirada de GET

Aquesta modificació **redueix** l'exposició de `doc` pel checkout mantingut, però **NO assegura privadesa completa**: el GET llegat encara és acceptat per compatibilitat fins que es revisin tots els consumidors reals de la ruta. No atribuir a les capçaleres la neteja retroactiva de logs. Abans de retirar-lo:

1. Inventariar totes les crides des de rutes WEB, intranet/portals, JS/HTML i enllaços antics, així com possibles dependències del formulari embegut.
2. Verificar `POST` en navegador/HTTP i cabeceres, repricing ACUM0/1, fallback AP/Jornada, caducitat de descompte i flux d'errors.
3. Modificar selectivament els consumidors addicionals autoritzats; després denegar `GET` amb `doc` sense regressió de compra.
4. Reconciliar `web/js1619773569/mostrarInscripcions.min.js` amb el `main` més recent i amb #973 (UC-020b): la font actual de #963 no és una substitució segura en bloc del JS de main.

**Dependències externes mantingudes:** #1156 controla SQL d'historial fail-closed; #1162 paritat AP SIF; #973 controls documentals, amb autoritzacions de categoria pendents. No s'han modificat aquests fronts. **Flags, DDL, FTP, merge i desplegament no executats.**
