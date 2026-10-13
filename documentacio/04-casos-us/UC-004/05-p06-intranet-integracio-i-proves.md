# UC-004 · Lot A004-P06 intranet · Promoció selectiva (09-10-2026)

**Estat:** IMPLEMENTAT només a la branca `feat/uc-004-p06-intranet-selectiu-2026-10-09`, NO verificat a producció, NO validat HTTP/MySQL/CI, NO desplegat. La carpeta `intranet/` és un conjunt de deltes, no una aplicació completa.

## Traçabilitat de procedència

| Destí a `intranet/` | Origen precís i estat | Git blob original |
|---|---|---|
| `SifInvoiceBeforePaymentAccess.php` | `codi-drive/intranet-actual/SifInvoiceBeforePaymentAccess.php` (`main`) | `6f98c46908f708d0ba5c50ba26f5e74bf876b023` |
| `SifInternalDocumentClient.php` | `codi-drive/intranet-actual/SifInternalDocumentClient.php` (PR #221), incorpora mètodes P06 | `f0155c5011b0412b9eba9914d3ececee538c7efb` |
| `ajax/alumnes/sifFacturaAbansPagar.php` | `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagar.php` (`main`) | `11bd88665214e41d3aa16d03608e12311fe7c60c` |
| `ajax/alumnes/sifFacturaAbansPagarToken.php` | `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagarToken.php` (`main`) | `00d634df9abae363333ed185f6a47977031737f3` |
| `ajax/alumnes/sifFacturaAbansPagarDocument.php` | `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagarDocument.php` (PR #221), adaptació de capçalera | `032f785398f1ecbec7786fbc81d6a68dbbcf1e63` |
| `js/alumnes-genera-factura-abans-pagar.js` | `codi-drive/intranet-actual/js/alumnes-genera-factura-abans-pagar.js` (PR #221), protecció de concurrència | `4783fe1637076c88d82249f68eba8362226d0580` |

| `ajax/alumnes/sifFacturaAbansPagarEntitats.php` | `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagarEntitats.php` (`main`), lectura autoritzada d'entitats | `8c4283d29ec1f0915e36a72b8ecda0453ec583b8` |
| `alumnes-genera-factura-abans-pagar.php` | `codi-drive/intranet-actual/alumnes-genera-factura-abans-pagar.php` (`main`), ruta de JS i retorn sessió adaptats a origen actual | `e3cc579fab0baaa30196362c03fa769c3b404320` |

**Reutilitzat, sense duplicar:** `intranet/SifInternalApiClient.php` ja és a `main` i té SHA `56ce9a61d20d6f667bad7fd7fc286db792379cc4`. **Preservats intactes:** `original/`, `codi-drive/`, `sif/` (en aquesta PR). La pàgina `codi-drive/intranet-actual/alumnes-genera-factura-abans-pagar.php` inclou el JavaScript amb la mateixa ruta, però la versió desplegada NO és verificable només amb el Git.

## Diferencial desenvolupat respecte de PR #221

- Totes les URL AJAX de la pantalla ara són **relatives** (`/ajax/`), evitant que preproducció cridi un endpoint AJAX de producció. La pàgina candidata incorpora referència al JS local i redirect a `/` sense domini de producció.
- `AbortController` cancela consultes d'estat i descàrregues en canviar de factura o sortir de la pàgina.
- `uc004DocumentPollGeneration` i validació `uuid_factura` impedeixen que una resposta antiga habiliti el PDF d'una factura nova.
- Només habilita botó de document amb `READY`, `download_available === true` i ID numèric segur.
- En 401/403/404/409 deixa d'insistir; en pendents limita les consultes a 24 intents amb interval de 5 segons.
- El proxy AJAX comprova la resposta SIF i reenvia `X-SIF-Invoice-UUID`; el navegador valida aquesta capçalera i `Content-Type: application/pdf` abans de descarregar.
- Sanejament de nom de fitxer i revocació diferida d'URL temporal del Blob.

## Proves fetes i límits

1. S'ha compilat amb motor V8 el **JS exactament recuperat de GitHub**: blob `6cafed39bb47bfde319590709889b6d8a6bb5252`, sense errors de sintaxi.
2. Simulació JavaScript *in-memory* amb mocks: **6/6 PASS** (sisena prova: URL AJAX del mateix origen) — resposta tardana de factura A, READY de factura B, UUID discordant, 403 sense reintent, sortida de pàgina amb petició pendent.
3. Les proves han estat executades en entorn JS aïllat, **no** en navegador ni contra el SIF real. El fitxer reproduïble `intranet/tests/test-uc004-p06-browser.cjs` queda registrat.

Per tornar-les a executar a la còpia de la branca:

```sh
node intranet/tests/test-uc004-p06-browser.cjs
node --check intranet/js/alumnes-genera-factura-abans-pagar.js
php -l intranet/alumnes-genera-factura-abans-pagar.php
php -l intranet/ajax/alumnes/sifFacturaAbansPagarEntitats.php
php -l intranet/SifInvoiceBeforePaymentAccess.php
php -l intranet/SifInternalDocumentClient.php
php -l intranet/ajax/alumnes/sifFacturaAbansPagar.php
php -l intranet/ajax/alumnes/sifFacturaAbansPagarToken.php
php -l intranet/ajax/alumnes/sifFacturaAbansPagarDocument.php
```

**No s'afirma que els `php -l`, la suite Node en la còpia física ni HTTP/MySQL s'hagin executat en aquest HEAD.** El CI del repositori no es pot donar per verificat a partir de workflows fallits sense traça de passos.

## Gates abans de fusionar / activar

- [ ] Verificar la dependència de la PR backend [#317](https://github.com/orgmeriemprismacat-del/verifactu/pull/317); l'endpoint P06 del SIF **encara no forma part garantida de main**.
- [ ] Executar les proves locals PHP, Node, CI i regressions del client documental i del client SIF compartit.
- [ ] Comprovar `inc/comprovarSessio.php`, classe d'usuari, permisos reals i càrrega de la plantilla/JS; no inferir desplegament de `codi-drive/`.
- [ ] Comprovar entorns i consistència exacta d'URL/path HMAC entre intranet i SIF (`SIF_INTERNAL_UC004_DOCUMENT_API_URL`, `SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH`, `SIF_INTERNAL_API_KEY_ID`, secret), HTTPS, CSRF i limitació d'accés.
- [ ] E2E controlat amb MySQL de `status` i `download`: 200 READY, 401/403 sense permís, 404, 409 UUID no coincident / PDF antic, 503 PDF no disponible, auditoria de document.
- [ ] Prova de factura abans de cobrar i cobrament posterior sobre **el mateix UUID**, sense emissió duplicada; revisar legislació fiscal i PDF/QR.
- [ ] Reconciliar amb `main` del moment de merge i PRs paral·leles, revisar dependències creuades.
- [ ] Cap deploy a producció fins a un GO/NO-GO basat en evidències.

**Estats:** DOCUMENTAT=Sí; IMPLEMENTAT EN BRANCA=Sí; PROVAT=Només JS simulat; VERIFICAT AMB E2E=No; DESPLEGAT=No.
## Addenda: control de destinació d'entorn

Les dues URL AJAX del snapshot #221 eren absolutes a `https://intranet.prisma.cat`; ara els AJAX utilitzen `/ajax/` per mantenir el mateix origen i el document HTML carrega `/js/alumnes-genera-factura-abans-pagar.js?ver=20261009-p06`. **NO** acredita per si sol que l'entorn QA estigui correctament aïllat: també cal revisar la configuració PHP, `inc/comprovarSessio.php`, `mostrarMain.php`, SIF URL i credencials. El CSS de la pàgina conserva enllaços absoluts a la web històrica: revisar-los abans de preproducció, sense confondre CSS amb execució d'operacions.

## Paquet de proves autocontingudes incorporat

- `intranet/tests/test-uc004-p06-browser.cjs`: sis simulacions JS de concurrència, UUID, autorització i separació d'entorns; **6/6 PASS en motor V8 amb mòduls Node simulats** sobre el blob `6cafed39bb47bfde319590709889b6d8a6bb5252`.
- `intranet/tests/test-uc004-access-document-client.php`: nou test PHP amb **9 casos definits**, permisos, identitat, CSRF, secret curt, HTTP sense TLS i UUID/document_id invàlids. **NO executat** en aquest entorn; no s'afirma que passi.
- `intranet/tests/run-uc004-p06.sh`: runner bash que comprova `php` i `node`, fa `php -l` de 8 fitxers inclòs el test, executa els 9 casos PHP i fa `node --check` i les 6 simulacions JS. **NO executat** com a script bash.
- Limitació important: ni aquests tests ni el CI substitueixen les proves d'HTTP autenticat, HMAC real, MySQL, PDF fiscal privat, idempotència i cobrament posterior.

Execució prevista a una còpia íntegra del repositori amb PHP 8.x i Node:

```bash
bash intranet/tests/run-uc004-p06.sh
```

## Addenda: guard del límit SIF → intranet (09/10/2026)

**Troballa de seguretat:** al proxy P06, `Content-Type` absent s'interpretava com `application/pdf`. A més, una resposta d'estat amb HTTP 200 podia ser retransmesa sense comprovar l'UUID contra el sol·licitat (el JavaScript ho rebutjava, però la frontera de confiança del servidor havia de rebutjar-ho igualment).

- Afegit `intranet/SifUc004DocumentResponseGuard.php`, blob Git `f055b88398bd9f800755633669cb13492dd4fa4e`. **Comprovat amb `git hash-object` local: igual al blob GitHub; `php -l` PASS.**
- En `status` correcte obliga `Content-Type: application/json`, `ok === true` i mateix `uuid_factura` (mismatch 409, resposta no JSON/malformada 502).
- En `download` 200 obliga `X-SIF-Invoice-UUID` correcte, `Content-Type: application/pdf` explícit, `X-SIF-Document-Type: PDF` i capçalera `%PDF-n.n`. **No substitueix la validació de PDF íntegre ni el SHA del magatzem SIF**; evita servir HTML/error com a PDF.
- `sifFacturaAbansPagarDocument.php` invoca les dues comprovacions abans d'enviar bytes o JSON. Els noms rebuts només es conserven si són fitxers `.pdf` sanejats.
- `intranet/tests/test-uc004-document-response-guard.php`: **14 proves al repositori**, nou control d'integració estàtic que exigeix que el proxy continuï invocant el guard. Runner `intranet/tests/run-uc004-p06.sh` ampliat.

**Prova real local acotada:** 9/9 regressions dirigides PHP 8.4.24 sobre el guard de SHA exacte, amb entorn de proves autònom (no pas la suite formal de 11 tests de GitHub). Els dos casos estàtics nous de la suite formal **encara no consten executats**. **HTTP/SIF/MySQL, errors de xarxa, sessió i PDF real continuen pendents.** El resultat és *implementat a branca* i *unitat PHP dirigida comprovada*, no desplegat.

## Addenda: tipatge de petició, redireccions i integritat de capçaleres (09/10/2026)

**Troballa: ID fiscal ambigu.** Tant el SIF com el proxy acceptaven un `document_id` mitjançant `(int)`; PHP pot convertir `"1text"` en `1`. Ara `sifFacturaAbansPagarDocument.php` comprova el tipus (`int` o cadena de dígits positius sense zeros inicials), `FILTER_VALIDATE_INT` amb `min_range=1` i `=== false`. S'ha fet la mateixa correcció a `sif/public/api/factures/before-payment-document.php` a la PR #317. `action` i `uuid_factura` es llegeixen només com a strings, sense conversions implícites d'arrays.

**Prova PHP dirigida del predicat:** `1` i `"1"` acceptats; `"01"`, `"1wrong"`, `true`, `false`, `null`, `[]`, `0`, `-4`, `1.2`, overflow, `"+1"` i `" 1 "` rebutjats. Es tracta de la prova del predicat, **no** d'una invocació HTTP de l'endpoint.

**Gestió d'estat:** el proxy retorna `502` per redireccions i respostes 2xx diferents de `200` en la consulta d'estat. No es segueixen redireccions cap a altres orígens.

**Signatura HMAC i protecció de capçaleres:** `intranet/SifInternalDocumentClient.php` rebutja actor ID amb caràcters ASCII de control, valors de rol no textuals, comes, CR/LF o llista canònica de rols de més de 500 bytes. No modifica el client SIF compartit de la resta de casos d'ús. Proves noves a `intranet/tests/test-uc004-access-document-client.php`: ara **13 casos definits**, incloent injecció de capçaleres. El fitxer de proves de resposta de documents conté **14 casos definits**, alguns de contracte estàtic del proxy.

**Evidència i límit:** `php` CLI 8.4.24 ha verificat el predicat d'ID i els patrons de caràcters de control; els dos endpoints actualitzats s'han comparat estructuralment amb els seus blobs exactes de GitHub. El nou guard de resposta manté **9/9** regressions executades en un entorn de prova autocontingut. **Les suites formals completes de 13 i 14 casos, l'HTTP amb HMAC, MySQL i PDF real no consten executades.**

## Validació de transport signat sense MySQL — 09/10/2026 (22 h, Europe/Madrid)

### Risc detectat i correcció a la PR #343

El transport amb cURL ja feia `CURLOPT_FOLLOWLOCATION => false`, però el fallback `file_get_contents` de `SifInternalDocumentClient.php` **no** desactivava explícitament les redireccions HTTP (PHP streams poden seguir un `Location` per defecte). Ara el context conté `follow_location => 0` i `max_redirects => 0`. Cap petició amb headers HMAC ha de ser reenviada a un destí de redirecció.

El parser de capçaleres del client també **reinicia la col·lecció de headers** per cada línia d'estat `HTTP/n.n xxx`, tant a cURL com als streams; evita retenir `X-SIF-Invoice-UUID`, tipus o altres capçaleres d'una resposta `100 Continue` o d'un intermediari quan la resposta final no les proporciona.

### Regressions noves

- `intranet/tests/test-uc004-access-document-client.php` conté ara **15 casos definits**; els dos darrers comproven estàticament que els dos transports rebutgin redirects i que s'aïllin les capçaleres intermèdies.
- `intranet/tests/test-uc004-document-client-loopback.php` (nou): servidor PHP local a `127.0.0.1`, secret exclusiu de prova, sense MySQL. Exercita **4 escenaris** sobre la classe real: status HTTP signat amb JSON i UUID, descàrrega PDF amb capçaleres, HMAC incorrecte i 302 amb ruta destí que no s'ha de visitar. El procés de prova restaura `SIF_INTERNAL_API_ALLOW_HTTP`, mata el servidor i esborra fitxers temporals.
- `intranet/tests/run-uc004-p06.sh` inclou `php -l` del nou test i executa el loopback, a més de les suites PHP i JS existents.
- Sintaxi i integració del nou test revisades documentalment amb GitHub (blob `1591edd4e98a94c75956f8b669dbb22c44dd4ccd`).

**Estat acreditat:** els **6/6** tests JS de la PR #343 han estat reexecutats en V8 amb mòduls Node simulats sobre els blobs GitHub `2db4c4e492c0a99272eae087b74c6ddf25b05705` (test) i `6cafed39bb47bfde319590709889b6d8a6bb5252` (pantalla). **El loopback nou, els 15 casos PHP i el runner bash no s'han executat sobre un checkout complet**: el seu resultat no s'etiqueta com a PASS fins que existeixi log real. MySQL, navegador, PDF fiscal real i desplegament segueixen pendents.

Reproducció amb checkout i PHP CLI 8.4/Node:
```bash
php intranet/tests/test-uc004-document-client-loopback.php
bash intranet/tests/run-uc004-p06.sh
```

Aquestes proves fan peticions únicament a `127.0.0.1` i només habiliten HTTP local en el procés de test; no han d'accedir a servidors públics ni a secrets reals. En cas de procés PHP/port no disponible el test ha de considerar-se bloquejat per infraestructura, no PASS.

### Evidència complementària: semàntica real del PHP HTTP stream

S'ha executat PHP CLI **8.4.24** contra un servidor temporal `php -S 127.0.0.1:35697` amb ruta `/r` que retorna `302 Location: /target`, i una ruta `/target` que deixa un marcador de visita. Resultats observats:

```text
default_stream_body=TARGET
default_redirect_was_followed=yes
patched_stream_body=REDIRECT
patched_redirect_was_followed=no
```

Aquesta execució **demostra en el runtime disponible** que la configuració per defecte segueix redireccions i que `follow_location=0; max_redirects=0` les evita. **No és una execució de `SifInternalDocumentClient`**; el test de loopback que fa servir el client complet es manté com a pendent.

## P06 — Recuperació de cerca d'inscripcions i correcció d'XSS (10/10/2026)

**Dependència absent de `intranet/`:** la pantalla `intranet/js/alumnes-genera-factura-abans-pagar.js` consultava `/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php`, però a `main` només existia a `original/intranet/` i `codi-drive/intranet-actual/` (blob històric `ff4d82f0af7068f92ce420c324c2c70b8c021541`). No era correcte considerar resolta la migració sense aquest diferencial.

**Troballa de seguretat confirmada en codi llegat:** `Intranet::mostrarInformacioInscripcio_generaFactura_Alumnes($dni)` obté dades mitjançant una consulta preparada, però genera HTML concatenant directament `$nom`, `$cognoms`, `$titol`, etc. amb fragments `<td>...</td>` sense `htmlspecialchars()`. La pantalla insereix la resposta amb `$('#resultats-cerca').html(res)`, cosa que obre una via d'XSS si algun valor de BD conté HTML actiu.

**Solució a la PR #343, sense tocar les dues fonts històriques:**

1. Nou endpoint `intranet/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php`, `GET` read-only; inclou `inc/comprovarSessio.php` i el mateix `SifInvoiceBeforePaymentAccess::resolve` que `preview/confirm` **abans de consultar dades**. Sense sessió → 401, sense rol d'edició → 403, entrada invàlida → 422, mètode no GET → 405. `Cache-Control: private, no-store`.
2. `SifUc004InscriptionSearchInput.php`: només cadenes ASCII alfanumèriques, punt i guió, 3–32 caràcters després de `trim/strtoupper`; rebutja arrays, cometes, SQL/HTML i controls. La consulta SQL es manté **preparada amb `WHERE i.DNI = ?`**, `INNER JOIN curs`, filtre original de `FACTURA_RELACIONADA` i `LIMIT 500`. La query revisada s'ha extret del `consultesBD_Web['buscarInfoInscDniData']` real.
3. `SifUc004InscriptionSearchHtml.php`: construcció explícita de la taula i `htmlspecialchars(ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` de tots els valors retornats de BD; els IDs i les classes HTML necessaris per a `addSelectedInscription()` es preserven. No s'invoca el mètode llegat que concatena HTML sense escapar.
4. Els quatre endpoints AJAX P06 (`sifFacturaAbansPagar.php`, `Token`, `Entitats`, `Document`) carreguen `Date.php` i `Intranet.php` abans de deserialitzar `$_SESSION['intranet']`, atès que `inc/comprovarSessio.php` només carregava `Usuari.php` i no `Intranet.php`.
5. `intranet/tests/test-uc004-inscription-search.php`: tests del normalitzador, HTML escapada, resultat buit, fila invàlida i contracte de classe/sessió/SQL. S'inclou a `run-uc004-p06.sh` junt amb lint del nou endpoint i classes.

### Evidència d'execució amb el codi exacte

PHP CLI **8.4.24**. SHA local `git hash-object` contrastat amb GitHub:

| Fitxer | Git blob verificat | Prova |
|---|---|---|
| `SifUc004InscriptionSearchInput.php` | `9f2587ed8d30befff07c02fe68712c53067d77af` | `php -l` PASS i **19/19** casos PHP dirigits |
| `SifUc004InscriptionSearchHtml.php` | `fe1b165d6d11ecc9c76d4b8a9eee376fe3f094fb` | `php -l` PASS i **17/17** comprovacions HTML/XSS/estats |
| `mostrarInformacioInscripcio_generaFactura.php` | `0308820d0fbe48744579e6d0b1e88500649ee37f` | `php -l` PASS; **6/6** casos amb sessions i SQL **simulats** sobre el fitxer real |
| `SifInvoiceBeforePaymentAccess.php` | `6f98c46908f708d0ba5c50ba26f5e74bf876b023` | Classe real utilitzada en aquests sis casos, `php -l` PASS |

Escenaris de controlador (amb mocks deterministes de `ConnexioWeb`, `Intranet` i `Usuari`): 200+SELECT preparada amb text maliciós escapat, 200 sense registres, 401 sense sessió, 403 rol denegat, 422 DNI invàlid i 405 mètode POST. En els quatre casos denegats la consulta BD és **0**; en els dos acceptats és **1**. **Aquest test amb mocks no acredita ni esquema MySQL real, ni càrrega d'objectes en sessió desplegada, ni control de rol sobre usuaris reals**.

### Resten com a bloqueig

Comprovar en QA de la intranet existent: presència dels fitxers llegats de base, sessió real i classes serialitzades, BD Web i camps de `inscripcions/curs`, integritat de la taula per al pas següent, llegibilitat HTML/estils, perfil autoritzat i no autoritzat, i selecció d'inscripcions reals. Verificar que el `LIMIT 500` no amaga registres rellevants. Després executar conjuntament signatura HMAC, PDF/QR, MySQL fiscal i cobrament vinculat a la mateixa factura. **PR #343 continua DRAFT / NO-GO.**

## Addenda 10/10/2026 — Entrada fiscal tipada i rol de sessió

**Troballa:** `intranet/ajax/alumnes/sifFacturaAbansPagar.php` aplicava `(int)` a `entity_id`, i `trim((string)$value)` + cast a `inscription_ids`. En PHP, `"9dades"` pot interpretar-se com el número 9, i `true` com 1. Això no és acceptable a la frontera d'emissió fiscal.

**Correcció aplicada:** nova classe `intranet/SifUc004IssueRequestValidator.php` (blob `b728e490676c665c3f678bb856a8f605ed685778`) per `preview/confirm`: acció textual explícita, 1–200 IDs canònics d'inscripció positius, sense duplicats ni overflow, ordenats, ID d'entitat positiu sense coercions, observacions com a string fins 500 caràcters (límit de bytes conservador sense mbstring), i `expected_fingerprint` hexadecimal de 64 caràcters obligatori a `confirm`. El proxy crida el validador després de sessió/rol/CSRF i **abans de cap petició signada** al SIF. Entrades invàlides retornen 422.

**Evidència real:** `php -l` PASS i `git hash-object` de còpia temporal coincident amb el blob GitHub `b728e490676c665c3f678bb856a8f605ed685778`; **44/44** casos d'entrada vàlida/invàlida executats i correctes en PHP 8.4.24. Afegit `intranet/tests/test-uc004-issue-request-validator.php` amb aquests 44 casos i un contracte estàtic addicional (45 comprovacions definides), inclòs al runner. **El test nadiu complet en checkout encara no consta executat**.

**Defensa de rols:** `SifInvoiceBeforePaymentAccess::resolve` ara rebutja actors de més de 120 bytes o amb caràcters de control i valors de rol no textuals, amb CRLF o coma, abans de construir capçaleres HMAC. Blob validat després del canvi: `bb82d7e578a35ef996eb666007d3fb726732525c` (`php -l` PASS). Els **6/6** casos del controlador de cerca amb sessions i DB simulades s'han repetit amb aquest fitxer **exacte** i mantenen els resultats esperats (200 x2, 401, 403, 422, 405). Afegits **5 tests definits** a la suite d'access/client, ara amb **20** casos totals; execució completa pendent.

**Fronteres no comprovades:** autenticació real, base de dades Web real, semàntica fiscal del `InvoiceBeforePaymentCommandService`, tractament transaccional de `expected_fingerprint`, concurrència, idempotència amb MySQL i cobrament posterior. Continuen en estat NO-GO.

## Resultat executat — test de loopback de client PHP (10/10/2026)

**4/4 PASS.** He executat realment `php intranet/tests/test-uc004-document-client-loopback.php` en un directori temporal aïllat, utilitzant fitxers byte a byte idèntics als de la PR (contrastats amb `git hash-object`):

| Fitxer | Git blob comprovat |
|---|---|
| `intranet/SifInternalDocumentClient.php` | `0e2544c989e4303e7fdfcc4dcb069c61c93f6fe6` |
| `intranet/SifUc004DocumentResponseGuard.php` | `f055b88398bd9f800755633669cb13492dd4fa4e` |
| `intranet/tests/test-uc004-document-client-loopback.php` | `1591edd4e98a94c75956f8b669dbb22c44dd4ccd` |

PHP CLI **8.4.24**: `php -l` PASS per als 3 fitxers; HTTP real només cap a `127.0.0.1`; credencial de prova no productiva. Resultat exacte:

```text
[PASS] real loopback HTTP signed status + UUID + JSON
[PASS] real loopback HTTP signed private PDF representation
[PASS] real loopback HTTP rejects incorrect HMAC signature
[PASS] signed HTTP redirect not followed by client
4 UC-004 loopback HTTP checks passed; NO MySQL or production endpoints
```

**Limitacions:** PHP té `PDO` però NO `pdo_mysql`, `pdo_sqlite`, `curl` ni `mbstring` en aquest contenidor. La prova ha exercitat el **transport PHP streams**, no cURL. El router de test valida HMAC i retorna bytes amb capçalera PDF simulada; no és la classe real `InternalApiAuthenticator` connectada a MySQL ni un PDF fiscal autèntic. No certifica sessió/CSRF real, AEAT, custòdia ni cobrament, ni substitueix el runner integral de la PR.

**Estat actualitzat:** P06 transport HTTP local signat = **VERIFICAT EN LOOPBACK**; integració amb SIF i operació fiscal = **PENDENT/NO-GO**.

## Nova execució de les proves PHP de frontera — 10/10/2026

S'ha reconstruït un directori local de prova, amb cada fitxer contrastat amb `git hash-object` contra el **blob exacte** de la PR #343. Totes les execucions descrites a continuació són sobre PHP **8.4.24** i no requereixen dades de producció:

| Àmbit | Fitxers exactes | Resultat |
|---|---|---|
| HMAC/HTTP en loopback | client `0e2544c9...`, guard `f055b883...`, test `1591edd4...` | **4/4 PASS** |
| `preview/confirm` i camps fiscals | validador `b728e490...`, test `3d1923a1...`, endpoint font `ddf19e54...` | **45/45 PASS** |
| Permisos, rols, CSRF i client documental | access `bb82d7e5...`, client `0e2544c9...`, test `92b116c8...` | **20/20 PASS** |

**Evidència detallada de la suite d'access/client:** rol permès/denegat, identitat absent, token CSRF vàlid/incorrecte/caducat i rotació, HTTP remot sense TLS, secret insuficient, UUID/ID incorrecte, injecció CRLF, rols no textuals/amb comes, prevenció de redirects en cURL i streams, capçaleres intermèdies, actor massa llarg. L'execució retorna:
```text
20 UC-004 PHP unit tests passed (no DB/HTTP)
```

**Evidència de preview/confirm:** 45 validacions de JSON i test de contracte estàtic del proxy `sifFacturaAbansPagar.php`, amb `git hash-object` idèntic al SHA `ddf19e547ac5021960623c6999349533feedb47c`. Resultat:
```text
[PASS] 45 UC-004 preview/confirm request boundary tests (no network/DB)
```

**IMPORTANT — límits:** no s'ha executat encara tot el runner `bash intranet/tests/run-uc004-p06.sh` ni les proves de cerca d'inscripcions i guard/proxy complet sobre un checkout total. El loopback HTTP exercita **PHP streams**, no cURL (extensió no disponible). Tampoc s'han fet HTTP real de SIF amb MySQL, sessions amb dades reals, generació/validació PDF fiscal autèntic, AEAT ni cobrament posterior. Per tant, la PR continua **NO-GO**.

## Proves de regressió actualitzades — 10/10/2026

### Incidència funcional corregida: HTTP 401 local

El proxy `intranet/ajax/alumnes/sifFacturaAbansPagar.php` transformava qualsevol excepció de sessió amb codi `401` en un HTTP `500`, mentre que altres endpoints preservaven `401`. Ara diferencia `401` (identitat/sessió no autoritzada), `403` (permís insuficient) i `500` (fallada inesperada), sense revelar detalls interns. La regla d'error `401` provinent del **SIF remot** es continua transformant en `502` com a incidència del servei intern, no com a error de sessió local.

S'ha ampliat `intranet/tests/test-uc004-issue-request-validator.php` amb un contracte específic que impedeix regressions de `401 → 500`.

### Execució real amb SHA exacte després de la correcció

| Verificació | Git blobs exactes contrastats | Resultat |
|---|---|---|
| Peticions `preview/confirm` | validador `b728e490...`, proxy `37f3b64c...`, test `6a5a4afd...` | **46/46 PASS** |
| Autorització/CSRF/client HTTP | access `bb82d7e5...`, client `0e2544c9...`, test `92b116c8...` | **20/20 PASS** |
| HTTP de loopback signat i PDF simulat | client `0e2544c9...`, guard `f055b883...`, test `1591edd4...` | **4/4 PASS** |

Totes les classes i proves han passat `php -l` en PHP CLI **8.4.24**. Els hashes `git hash-object` de les còpies executades coincideixen amb els fitxers commitats a la PR #343. Es tracta de **70 comprovacions** en aquestes tres suites; les 6 simulacions JavaScript van passar separadament, però no formen part d'aquest total.

**Limitacions obligatòries:** 46 tests de validació de petició inclouen comprovació estàtica del proxy; els 20 tests PHP inclouen asserts i comprovacions estàtiques. La prova de 4 escenaris HTTP fa servir **router local simulat**, no una instància SIF real amb base de dades. En aquest entorn falten `pdo_mysql`, `pdo_sqlite`, `curl` i `mbstring`. No afirmar cap evidència de MySQL, cURL real, sessió d'usuari real, emissió fiscal, QR, pagament o desplegament.
