# UC-069 · Preparació de les rutes HTTP d'INTRANET sense activació

**17/10/2026 · IMPLEMENTAT EN BRANCA #944 / FLAG OFF / NO-GO.** És una preparació tècnica reversible del cutover, **no** una aprovació de desplegament, activació, migració, dades reals, fiscalitat internacional ni proves d'entorn. Main de contrast inicial: `40a7c5cfae8b277d2aa4dbe923025b81388d72bb`. La PR #944 continua OPEN/DRAFT.

## Contracte executiu

Les sis entrades UC-004 en `intranet/` havien conservat un **503 incondicional**. Això feia impossible exercitar la implementació preparada ni tan sols després d'una publicació controlada. S'ha convertit en un guard **server-side literal**: `getenv('SIF_UC004_INTRANET_HTTP_ENABLED') !== '1'` retorna exactament el mateix JSON `UNAVAILABLE` i **HTTP 503 abans de sessió, CSRF, queries, signatura, documents o emissió**. No es llegeix el host, el navegador o un paràmetre GET/POST per inferir l'entorn. Valor absent, `0`, `true`, `yes`, `01` o amb espais continuen bloquejats.

**Cap flag ha estat activat ni configurat al hosting.** En una futura fase d'entorn, la responsable haurà d'autoritzar expressament la publicació de la release amb les dependències i, separadament, l'activació del valor literal `1` en el host i entorn escollits. El canvi a Git no activa la ruta. No s'estableix cap valor per defecte ON.

## Inventari precís de rutes afectades

| Ruta relativa a INTRANET | Funció després d'un futur GO | Estat sense flag |
| --- | --- | --- |
| `alumnes-genera-factura-abans-pagar.php` | Pàgina de selecció/confirmació fiscal | 503 |
| `ajax/alumnes/sifFacturaAbansPagarToken.php` | CSRF de sessió autoritzada | 503 |
| `ajax/alumnes/sifFacturaAbansPagarEntitats.php` | Lector autoritzat d'entitats | 503 |
| `ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php` | Cerca de les inscripcions | 503 |
| `ajax/alumnes/sifFacturaAbansPagar.php` | Preview i confirmació HMAC UC004-V2 | 503 |
| `ajax/alumnes/sifFacturaAbansPagarDocument.php` | Estat i descàrrega PDF per UUID | 503 |

Amb el flag ON, les rutes continuen subjectes a les verificacions ja codificades de mètode, sessió, permisos reals, CSRF, JSON tipat, país/receptor, `billing_document`, rol de SIF, autenticació HMAC i fingerprint. No és autorització de factura per l'existència del flag: l'evidència versionada s'exigeix igualment al SIF; no es restaura cap escriptura fiscal antiga. La classe `intranet/Date.php`, procedència **idèntica** a `original` i `codi-drive` (blob `567fc49567a90297169cca4cc81d81625e3833ca`), és ara la dependència de classe declarada als endpoints, no un generador fiscal.

## Proves preparades i separació d'estats

Nou runner `php -n intranet/tests/test-uc069-http-release-gate-no-db.php`: **48 invocacions reals en PHP CLI amb release OFF** (sis rutes × vuit valors de flag fals/no canònic), sense crear sessions, tocar la BD o trucar serveis; sis inspeccions addicionals comproven la posició del bloqueig, **54 assercions esperades**. El runner està connectat a `.github/workflows/uc069-confirmation-pure.yml`, juntament amb lint dels sis endpoints. El fet d'afegir-lo al workflow **no** és un PASS executat; consignar resultat real i SHA quan es reexecuti.

**NO EXECUTAT expressament:** el recorregut amb flag ON, sessió real i credencials, MySQL 8 i locks, HMAC/TLS d'entorn, PDFs/QR/AEAT/SMTP, Redsys ni cap flux E2E/hosting. El test OFF no infereix completitud dels executors o de la titularitat del destinatari. El circuit internacional IDOtro continua OFF. Decisions fiscals per receptors múltiples i NIF censal segueixen els seus fronts.

## Dependències de consolidació

- **#944:** aquest gate, els validadores, adaptadors UC004 i evidència immutable en `billing_profile_history` i `sif_audit_event` (no main).
- **#852:** client signat HMAC i `InvoiceService` central; fallback de TEST HTTP corregit al front propietari per aquesta represa, sense duplicar-lo a #944.
- **#945/#942:** captura/identificació UC087/128 i barrera IDOtro OFF; **#871:** precisió monetària; **#856:** multireceptor; **#885:** checkout CURS.
- Les versions de `00-control/01-governanca/registre-decisions.md` de #944 i main han divergit i s'han de reconciliar **sense perdre cap acord** durant la integració futura autoritzada.

**Tancament:** codi de cutover preparat i bloquejat per defecte; **UC-069 global encara no acabada ni desplegada**. Per al GO cal integració coherent de fronts i proves reals diferides. Cap merge, rebase, FTP, DDL, flag ON ni dades reals.

## Evidència revalidada 17/10/2026 · gate encara OFF

[Manifest exactament distingit per abast](../../05-proves-i-evidencies/UC-069/2026-10-17-intranet-gate-off-local.json): **48/48 PASS de PHP** sobre els sis prefixes literalment reproduïts (downstream omès expressament), amb vuit valors falsos/absents; **6/6 PHP lint** sobre aquests prefixes aïllats, i **6/6 comprovacions estàtiques** dels fitxers complets GitHub publicats. La prova formal `test-uc069-http-release-gate-no-db.php` està **versionada i connectada al workflow, però no executada sobre un checkout complet**; no se li atribueixen falsament 54 PASS. Flag ON, sessions/CSRF, MySQL, HMAC i documents reals ajornats.

El fallback central de TEST HTTP ja s'ha corregit **a la PR propietària #852** per [`b8fbd50`](https://github.com/orgmeriemprismacat-del/verifactu/commit/b8fbd50aa85f0963bfd52f6bce3eabd3f36c2234), sense duplicar `InvoiceService` en #944. #1006 és la nova propietària del confirmador PACK abans portat per #1003 (tancada sense merge). Continuen **NO INTEGRATS** i sense proves d'entorn aquests fronts. Cap flag activat.
