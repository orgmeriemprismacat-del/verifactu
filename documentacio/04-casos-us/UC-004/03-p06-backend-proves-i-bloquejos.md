# UC-004 · A004-P06 · Recuperació selectiva del backend documental (09/10/2026)

**Estat: CANDIDAT FUNCIONAL, NO INTEGRAT A MAIN NI DESPLEGAT.** Branca `feat/uc-004-p06-backend-selectiu-2026-10-09`, creada des de `main@d0bb549aa1d7229ffcc230beca2d1e1fbc651431`. Fonts PR #221, recuperació per **blob SHA exacte**. No s'han incorporat els 88 fitxers de la PR divergent.

## Fitxers recuperats
| Fitxer | Blob Git (base PR #221 o correcció) | Funció |
|---|---|---|
| `sif/public/api/factures/before-payment-document.php` | `a34fc432814c2dbe9456793275465051197ba37f` | API POST signada `status` / `download`; rol UC004, factura `EMESA_ABANS_COBRAMENT=1`, UUID/documentId, PDF i custòdia privada |
| `sif/src/Service/InvoiceBeforePaymentDocumentProjectionService.php` | `cf37badf479e566407162fe4fd56b3f3977288f0` | Job PDF vigent, projector d'estat i bloqueig de descàrrega obsoleta |
| `sif/tests/Unit/InvoiceBeforePaymentDocumentProjectionServiceTest.php` | `570750bb380fd19549295d2be5710a7d835489f5` | 4 proves de representació actual i fallada segura |
| `sif/tests/Integration/InvoiceBeforePaymentDocumentHttpEndpointTest.php` | `a389118d0a620748a8e835b1b482063ac121fe1a` | 2 comprovacions estàtiques d'endpoint; corregida asserció que depenia de salt de línia |

## Comparació de dependències a main

- `sif/src/Repository/InvoiceReadRepository.php`: mètodes `findByUuid`, `findDocumentMetadata`, `findDocumentJobs` existents; identitat de blob amb PR #221 (`6bb35e036580bcb797e70d0fcdc5ae40e98cb180`).
- `sif/src/Service/InvoiceDocumentAccessService.php`: `download(actor, documentId)` existent; mateix blob (`c8a81f2afa767af7e929b62eacb5a3687337d76a`).
- `sif/src/Repository/DocumentAccessRepository.php`, `InternalApiAuthenticator`, `InternalInvoiceBeforePaymentScopeResolver`, `PrivateDocumentStore`, `ResolvedDocumentAuthorizationPolicy` reutilitzats. **Cap d'aquests fitxers modificat.**
- L'endpoint usa `internal_api.invoice_before_payment_document_signed_path` amb fallback `/api/factures/before-payment-document.php`. Cal comprovar configuració equivalent al client intranet abans de preproducció.
- El `main` actual **no inclou** encara el bridge/document JS de PR #221 ni els mètodes `SifInternalDocumentClient::beforePaymentStatus/downloadBeforePayment`. Aquest backend per si sol **no habilita P06 a la pantalla**.

## Proves executades en aquesta represa (sandbox PHP 8.4)

Còpies locals reconstruïdes i comprovades amb `git hash-object` idèntic al blob de GitHub del codi sota prova. Suports `SifException.php` `666b776e462322f5112b52908a178e9a026cc979`, `Assert.php` `d0d2e652fd7129cc9009d9fd1091e0ef1230721f`.

- `php -l`: sense errors en projecció, prova unitària, endpoint PHP i prova de contracte.
- 4/4 proves originals de `InvoiceBeforePaymentDocumentProjectionServiceTest`: **PASS** (job nou PENDING oculta document antic, READY del job vigent, ERROR fail-closed, compatibilitat document pre-job).
- 2/2 proves estàtiques de `InvoiceBeforePaymentDocumentHttpEndpointTest`: **PASS** després de corregir una asserció textual. La prova original fallava pel literal `['invoices' => [` que no existia perquè el fitxer dona un salt de línia després de `[`. La correcció verifica per separat `['invoice_scope'] = [` i `'invoices' => [` sense tocar el control funcional.

**Limitació:** proves executades aïlladament, **no** la suite completa SIF ni endpoint via HTTP/DB real. No hi ha validació de HMAC live, consulta real MySQL, custòdia PDF en entorn o E2E de la UI. Github Actions del PR #221 anterior sense passos disponibles; CI d'aquest HEAD s'ha de comprovar. Cap PASS de preproducció o producció.

## Gates abans de merge/desplegament

- [x] 4 fitxers recuperats sense tocar els serveis compartits ni `codi-drive/`.
- [x] Mètodes repositori i document validats per codi a main.
- [x] Lint PHP i 4 proves unitàries + 2 estàtiques amb SHA contrastat.
- [ ] Confirmar review del control de rol/scope i signedPath real.
- [ ] Test d'endpoint HTTP autentificat i sense credencials (401/403), UUID aliè (409), no UC004 (409), PDF antic (409), READY (200), error storage (503) contra DB controlada.
- [ ] Recuperar selectivament bridge/client/JS (en PR separada), amb inventari d'includes i sense trasllats indiscriminats.
- [ ] Executar suite SIF MySQL completa i CI sobre HEAD final.
- [ ] Provar pantalla→document READY→download per UUID i cobrament posterior, evitar nova factura.
- [ ] Verificar versió de codi/config a preproducció, PDF/QR/seguretat; **no desplegar producció**.

**Criteri:** conservar PR com a **draft** fins validar HTTP/auth/DB/CI i dependències de P06. La integració documental general ja és a main via PR #298.
## Addenda de seguretat i proves dirigides — 09/10/2026, segona represa

### Troballa i correcció

El `assertCurrentDownload($jobs, $documentId)` recuperat de la PR #221 retornava sense comprovar el document quan `latestPdfJob($jobs) === null`. Això permetia demanar un PDF antic de la mateixa factura en absència de cua documental, perquè la comprovació de propietat per UUID i tipus PDF a l'endpoint no garantien la **vigència**.

- **Solució aplicada:** `assertCurrentDownload($documents, $jobs, $documentId)` calcula `project(...)` i només accepta un ID positiu igual a `document_id` quan `download_available === true`. Retorna conflicte 409 per ID antic, document pendent/no disponible, sense PDF o document d'un tipus diferent.
- **Endpoint corregit:** `sif/public/api/factures/before-payment-document.php` ara passa `findDocumentMetadata(...)` i `findDocumentJobs(...)` a la validació de **download**. El `status` ja feia servir ambdues fonts.
- **Test formal:** `InvoiceBeforePaymentDocumentProjectionServiceTest` incrementat de 4 a **8 mètodes**, afegint regressions de fallback sense job i d'última versió no READY; comprovació de contracte de l'endpoint ampliada.
- **Runner sense MySQL incorporat:** `php sif/tests/run-uc004-p06-unit.php` invoca 8 proves unitàries i 3 proves estàtiques de contracte via bootstrap, de forma separada de la suite SIF completa.

### Execució PHP real en entorn aïllat (sense xarxa ni MySQL)

PHP `8.4.24`. S'ha reconstruït el fitxer de servei aïlladament i comprovat amb `git hash-object` **idèntic al blob GitHub `7d7b31d8111ddb3ab6e0101fa91167015eeeee55`**. `php -l`: PASS. Un script de regressió separat ha executat **10/10 verificacions PASS** de fallback, PDF anterior, job més recent, document pendent, no disponible, sense PDF i document no PDF. Aquestes 10 verificacions són **proves dirigides del servei**, no execució de la suite de test del repositori.

**Validació de permisos intranet:** s'ha executat també el fitxer exacte `SifInvoiceBeforePaymentAccess.php` blob `6f98c46908f708d0ba5c50ba26f5e74bf876b023`, `php -l` PASS i **8/8 proves dirigides PHP PASS** sobre edició, identitat, rols i CSRF vàlid, absent, erroni i caducat. No s'ha provat la sessió real del servidor.

**Encara no verificat:** l'execució del runner de 9 tests sobre checkout real, CI verd, HTTP autenticat, signatura HMAC real, base de dades MySQL, custòdia PDF, QR o integració amb cobrament. Cap declaració de producció feta.

### Revisió de coherència de READY

Una segona incoherència del fallback feia que el backend retornés `ARCHIVED` amb `download_available=true`; el frontend de la PR #343, correctament, només mostra el botó quan l'estat públic és `READY`. Ara el servei projecta `READY` per qualsevol PDF pre-job descarregable i conserva l'estat real si no ho és. Afegits tests `testPreJobArchivedRepresentationUsesReadyContract` i `testPreJobNewestPendingBlocksOlderReadyRepresentation`.

**Evidència sobre l'últim blob del servei `40eaf59278ae993a3a1ab88a0b746c474303cf65`:** verificat `git hash-object` de la còpia de prova i `php -l` en PHP 8.4.24; **10/10 PASS** de les proves dirigides de regressió i un onzè cas `ARCHIVED → READY` **PASS**. Es conserva la documentació de les **8/8** proves independents d'autorització i CSRF (blob exacte `6f98c46908f708d0ba5c50ba26f5e74bf876b023`). El runner formal de 11 tests segueix sense resultat acreditat d'execució sobre un checkout íntegre, de manera que no s'etiqueta com a PASS.

### Execució de la classe de tests real

S'ha recuperat i contrastat per `git hash-object` el fitxer **exacte** `sif/tests/Unit/InvoiceBeforePaymentDocumentProjectionServiceTest.php`, blob `f98e7d7cc0ab2b57a069b395f1ce396abf741cf3`; `php -l` PASS, **8/8 mètodes de prova PASS** en PHP CLI 8.4.24 sobre el servei amb SHA exacte `40eaf59278ae993a3a1ab88a0b746c474303cf65`.

**Precisió de l'entorn:** la classe s'ha instanciat mitjançant `ReflectionClass` amb versions mínimes, equivalents per `same` i `throws`, dels suports `Assert` i `SifException`; no s'ha executat la suite original completa ni el runner oficial sobre un checkout Git autenticat. Els **3 tests estàtics de l'endpoint** no s'han executat contra els fitxers de runtime complets en aquest avanç. Resten les proves de MySQL/HMAC/HTTP/QR i deploy.

## Addenda: validació estricta de document_id (09/10/2026)

Una entrada com `{"action":"download","uuid_factura":"...","document_id":"1incorrecte"}` passava el cast permissiu `(int)` i podia interpretar-se com l'ID `1`. El nou endpoint SIF de la PR #317 rebutja explícitament qualsevol identificador que no sigui `int` positiu o cadena decimal positiva, amb `FILTER_VALIDATE_INT` (límit inferior 1, rebuig de desbordaments). `action` i `uuid_factura` també exigeixen cadenes per evitar avisos PHP de conversió d'arrays.

**Proves de predicat en PHP 8.4.24:** `1` i `"1"` acceptats; booleans, arrays, `"1wrong"`, `"01"`, decimals, valors negatius, overflow i prefixos `+` rebutjats. El fitxer `InvoiceBeforePaymentDocumentHttpEndpointTest.php` ara té **4 mètodes estàtics** (un més per exigir absència de casts permissius). El runner `php sif/tests/run-uc004-p06-unit.php` en conté 8 unitàries + 4 estàtiques sobre un checkout real **pendent d'execució completa**. L'evidència del predicat no és prova HTTP/MySQL.
