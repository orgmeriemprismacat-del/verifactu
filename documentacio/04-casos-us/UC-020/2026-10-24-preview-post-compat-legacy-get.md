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

## Addenda: reconciliació real amb main de UC020c/d i UC107 (24/10)

El primer canvi a la branca havia fet POST només per l'única ruta `calcularPreu.php` que existia a l'antic JS d'#963. Però **main@62755589d449ea8ba2ce49a43f37bf2987e4bd74** ja té **dues** rutes de preview amb `doc`: (a) càlcul de tarifa ordinària/AP, i (b) `calcularCodiAcumulableUC020` per a ACUM1. A més, la versió antiga del JS de #963 encara contenia l'antiga pujada de fitxers i la comprovació separada d'inscripció duplicada, retirades del camí canònic.

**Integració executada dins de #963, sense fusionar:** `web/js1619773569/mostrarInscripcions.min.js` s'ha reconstruït exactament des de main, modificant només els dos `method: GET` de `ajax/calcularPreu.php` a `POST`. Blob resultant `6b6a60aefa9e1c0db1365992210ebfc18b36653c`; conserva `calcularCodiAcumulableUC020`, `enviarInscripcio` actual, UC107 i les regressions #1097. No es recupera el `inscripcioDuplicada.php` obsolet ni el flux directe d'enviament de carnet del JS antic. Aquest canvi **substitueix** el blob de primera passada `b97002a9f29517ee120c0de14da9273975af2beb`, que no tenia el segon preview.

`web/inc/CourseRegistrationPriceGuard.php` de la branca també es reposa **byte-idènticament** des del blob canònic `a93838b21c45f6adc4bb965477bf85d80811e935` de main, perquè els únics fragments en la versió antiga d'#963 eren variants més febles de consulta/preu i coerció de claims; main ja conserva la política AP i les validacions de promocions i imports desenvolupades posteriorment. **No modifica cap càlcul fiscal ni tarifa.**

Proves del nou tall:
- `web/tests/uc020_preview_post_privacy_contract_test.cjs@39fd022174990b5d835f27429d176240547c83fd`: **17/17 PASS** sobre fonts exactes de #963 amb V8 i `fs/path/assert` simulats, **NO Node natiu**. Verifica **ambdues** crides POST, documents a body, headers, ACUM1 intacte, absence del legacy obsolet i cobertura prevista del PHP.
- `web/tests/uc020_ap_fallback_wiring_test.cjs`: **20/20 PASS de contracte amb el JS/main candidat**, en V8 amb imports simulats i fonts exactes de main (comparació prèvia a l'escriptura). No és un E2E.
- **No executat**: PHP natiu del preview complet de 60 escenaris, prova HTTP/navegador real, MySQL, SOAP, Pay, Redsys, checkout/SMPT o entorns.

**Límit:** el fitxer PHP de preview continua acceptant GET llegat. La revalidació del JS no prova absència de cap altre consumidor GET; no retirar el GET sense inventari. La branca encara té ancestry antiga i altres fitxers/dossiers candidats; promocionar per contingut selectiu, mai fusionar cegament tota #963.


## Addenda 24/10 — errors no classificats sense SMTP, amb regressió de 66 casos

La versió posterior de la mateixa PR propietària supera els blobs històrics referenciats més amunt:

- \`web/ajax/calcularPreu.php@9c080f0fe5b6978325c619675084b36f8676c890\`: el catch ara tracta \`Throwable\` (inclou \`Error\`) i retorna 503 genèric davant errors imprevistos, sense incloure ni cridar el \`missatgeError\` llegat que podia generar HTML/SMTP/log. Els errors 404 donen HTTP 404 explícit; els coneguts de SQL, AP, Jornada i SOAP mantenen la seva classificació 503 pròpia.
- \`web/tests/uc020_preview_error_http_503_offline.php@be87e94863d638724665be3fa4db46fc361a1396\`: els **33 escenaris × 2 transports = 66 casos PHP preparats** inclouen excepció imprevista, \`Error\` de PHP i 404; el helper llegat del fixture llança excepció si s'arriba a invocar. **No executat nativament en aquest tall.**
- \`web/tests/uc020_preview_post_privacy_contract_test.cjs@3aa5bb310890d64c4b2280151d585416a65184a0\`: **22/22 PASS V8 estructural**, amb els quatre fitxers del front recuperats de GitHub i imports Node simulats. Verifica les dues peticions POST, els headers i les noves vies d'error sense handler SMTP.
- Els anteriors totals **60 casos preparats / 17 PASS estructurals** reflecteixen SHA anteriors, no la versió final d'aquest lot. No sumar-los com a tests independents del nou HEAD.

Aquest canvi ha estat portat selectivament a la candidata **PR DRAFT #1306** amb blobs byte-idèntics; no està a main. No s'ha modificat la política GET llegada, i cal inventariar tots els consumidors abans de retirar-la. Sense merge, SMTP real, FTP, flags ni desplegament.
