# Control transversal UC-004 · P06 — 09/10/2026

**Propòsit:** entrada de coordinació dels xats simultanis, Codex i PR. NO acredita desplegament ni homologació fiscal.

## Identificadors i dependències

| Lot | PR | Estat | Abast i criteri |
|---|---|---|---|
| Auditoria inicial | [#298](https://github.com/orgmeriemprismacat-del/verifactu/pull/298) | **FUSIONADA** | Quatre documents auditables sota `documentacio/04-casos-us/UC-004/` |
| Backend PDF fiscal SIF | [#317](https://github.com/orgmeriemprismacat-del/verifactu/pull/317) | **DRAFT / NO-GO** | Endpoint signat, projecció de job/document vigent, config `signed_path`, runner PHP sense MySQL |
| Client + pantalla intranet | [#343](https://github.com/orgmeriemprismacat-del/verifactu/pull/343) | **DRAFT / NO-GO** | Pàgina JS/PHP, consulta d'entitats, AJAX, CSRF, client documental, PDF binari, proves simulades i runner |
| Recuperació antiga de moltes UC | [#221](https://github.com/orgmeriemprismacat-del/verifactu/pull/221) | **DRAFT DIVERGIDA** | Només font de fragments P06; NO fusionar el lot massiu |
| Històric de revalidació | [#166](https://github.com/orgmeriemprismacat-del/verifactu/pull/166) | **OBERTA DIVERGIDA** | Evidència / treball antic, NO sobreescriure canvis de `main` |

## Fronteres de procedència (invariants)

- `original/`: **immutabilitat obligatòria**, base històrica. Mai moure-hi desenvolupaments.
- `codi-drive/`: **còpia d'evidència**, no és automàticament producció. Els SHA dels fitxers traslladats a `intranet/` estan a [05-p06-intranet-integracio-i-proves](../../documentacio/04-casos-us/UC-004/05-p06-intranet-integracio-i-proves.md).
- `sif/`: tot desenvolupat SIF, sense duplicacions ni moviments; PR #317 només toca l'endpoint/document/config/test SIF.
- `intranet/`: només codi nou/modificat per UC-004, sense sobreescriure `intranet/SifInternalApiClient.php` compartit.
- `documentacio-pendent-validacio/`: històric, no vigència automàtica. `documentacio/04-casos-us/UC-004/`: dossier contrastat, **amb pendents explícits**.

## Estat d'evidència per superfície

| Superfície | Documentat | Implementat en branca | Provada | Verificada integrada | Desplegada |
|---|---|---|---|---|---|
| Projecció PDF vigent + fallback | Sí | PR #317 | **Sí, 11 proves PHP dirigides amb SHA exacte** | No | No |
| Autorització/CSRF UC-004 | Sí | PR #343 | **Sí, 8 proves PHP dirigides amb SHA exacte** | No | No |
| UI PDF/polling/UUID | Sí | PR #343 | **Sí, 6 simulacions V8 amb mocks** | No | No |
| Endpoint signat P06/descàrrega privada | Sí | PR #317 | Test estàtic dissenyat; HTTP no executat | No | No |
| Pantalla→SIF→cobrament sobre mateix UUID | Sí, contracte | Components diferenciats | E2E pendent | No | No |

**Regressions corregides:** PDF antic quan `document_job` és buit (409); fallback `ARCHIVED` públic com `READY`; polling obsolet en canvi de UUID; rutes AJAX absolutes de producció substituïdes per URLs relatives en JS; contracte de `SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH` explícit.

## Execució local del HEAD i gates

```bash
php sif/tests/run-uc004-p06-unit.php
bash intranet/tests/run-uc004-p06.sh
```

Aquests runners **estan creats, però no consta execució íntegra de les dues ordres en checkout amb totes les dependències**. Els tests dirigits es van executar en entorn PHP 8.4.24 / V8 aïllat, amb comprovació SHA de les classes PHP provades.

**NO-GO:** falten CI realment operatiu, validació de HMAC amb secret només d'entorn, sessió/CSRF/rol en servidor intranet, MySQL de prova/migracions, prova d'IDOR i PDF antic, generació PDF/QR, error de storage, traça d'auditoria, cobrament posterior i prova de no emissió duplicada. No desplegar producció.

## Estratègia d'integració

1. Recuperar i comparar `main` en el moment exacte del merge, especialment fitxers compartits i versions de les PR simultànies.
2. Validar PR #317 (contracte de PDF vigent) i #343 (consumidor intranet) **conjuntament** sobre entorn controlat abans de fer-ne el cutover.
3. Aplicar PR #317 abans de publicar el nou endpoint consumidor de #343. Cap dels dos merges és automàtic per ser `mergeable`.
4. Conservar les evidències de proves amb commit SHA, versió PHP/MySQL, paràmetres no secrets, horari i resultat; actualitzar tots els estats al dossier de la UC.
5. No fer ni assumir desplegament sense un GO/NO-GO explícit i acreditat.

## Addenda control PR — tercera represa 09/10/2026

Les PR #317 i #343 s'han tornat a reconciliar amb `main@52f520fbac6a07b9727f0e4183298c48f05e1131`, preservant exactament els canvis UC-004. **Cap merge ni deploy**.

| Control addicional | PR | Estat contrastat |
|---|---|---|
| `document_id` canònic sense casts permissius; `action` i `uuid_factura` strings | #317 + #343 | Implementat als dos endpoints i contrastat per lectura de blob; predicat executat amb PHP 8.4, però no HTTP |
| Resposta `status` vinculada al UUID i MIME JSON | #343 | Guard nou `SifUc004DocumentResponseGuard` |
| PDF: UUID, MIME explícit, tipus fiscal i signatura `%PDF-` | #343 | Guard nou SHA `f055b88398bd9f800755633669cb13492dd4fa4e`, `php -l` i 9 regressions dirigides PASS |
| Resposta d'estat amb redirecció/2xx diferent de 200 → 502 | #343 | Implementat, verificació de codi; HTTP real pendent |
| Actor/rol amb CRLF, comes o valors no textuals | #343 | Client signat endurit, 4 tests nous definits, execució integral pendent |

**Tests disponibles a branca:** PR #317: 8 unitats de projecció PDF + 4 contractes estàtics; PR #343: 13 proves PHP d'accés/client + 14 proves PHP guard/proxy (algunes estàtiques) + 6 simulacions Node/V8. **No sumar-les totes com a PASS**, perquè la suite íntegra i els runners locals no s'han executat al HEAD final. Proves dirigides executades: 8/8 unitats del selector PDF en represa anterior, 9/9 del guard nou amb SHA exacte, 6/6 JS V8 i matriu local de tipus d'ID. **No hi ha evidència de prova amb servidor, MySQL, HMAC real, PDF/QR real ni cobrament posterior**.

**Requisit de publicació:** per cada test cal guardar versió de checkout, dependències, logs i resultat; mantenir *NO-GO* fins a prova E2E dels dos canals amb un únic UUID, permisos/CSRF, document antic, reintents i no duplicació fiscal.

## Addenda coordinació 10/10/2026: dependència del GET P06, XSS i validació d'IDs

A la PR **#343 (head `e9a22a835f669f4c70e0f6362521baa080a2e82d`)** la superfície d'intranet P06 passa de 15 a **22 fitxers**:

- Recuperat `intranet/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php`: abans només a `original/` i `codi-drive/`; nova implementació de GET amb sessió, rol, NIF i consulta SQL Web preparada **abans d'enviar cap HTML**, i resultat escapant tots els camps.
- Risc XSS confirmat al mètode històric `Intranet::mostrarInformacioInscripcio_generaFactura_Alumnes` (concatena `nom/cognoms/titol` de BD en HTML sense `htmlspecialchars`) i al JS que usa `.html(res)`. No es promou aquest codi; el nou renderer `SifUc004InscriptionSearchHtml` utilitza `htmlspecialchars(ENT_QUOTES|ENT_SUBSTITUTE)` i preserva els selectors `add-insc-ID`, `titol-ID`, etc.
- Quatre endpoints AJAX P06 fan ara `require_once Date.php/Intranet.php` abans de `unserialize($_SESSION['intranet'])`.
- `SifUc004IssueRequestValidator`: validador `preview/confirm` per 1–200 IDs positius canònics d'inscripció, ID entitat canònic, observacions textuals de longitud acotada i `expected_fingerprint` de 64 hex, sense coercions de `(int)`/array/booleans i sense duplicats. `SifInvoiceBeforePaymentAccess` impedeix CRLF, rols no textuals/coma i actors amb controls abans de signar HMAC.
- Tests/PHP 8.4 sobre blobs exactes: **19/19** normalitzador NIF, **17/17** HTML/XSS, **6/6** controlador amb sessions/DB simulades, **44/44** `preview/confirm` tipat. Proves JS **6/6** simulacions V8. ***No són un E2E ni acrediten MySQL, HMAC contra SIF real, PDF/QR ni cobrament posterior***.
- Afegit `documentacio/04-casos-us/UC-004/06-p06-diagrames-cerca-i-document-fiscal.md` amb seqüència ACTUAL/FINAL, classes i traçabilitat; ampliat `05-p06-intranet-integracio-i-proves.md`.
- PR #317 backend SIF sincronitzada amb el mateix `main@c2688107b515170f114ddc22e0e0f49d0840cea3`, head `94ee37c46a5a3bfee2d8b00390313d70de6776da`. Cap fitxer `original/` o `codi-drive/` modificat.
- **DRAFT / NO-GO**: executar el runner PHP nadiu complet, la prova de sessió de producció en QA, la SELECT sobre esquema MySQL Web, `preview/confirm` amb SIF real i firma HMAC, SQL fiscal/AEAT, PDF privat i cobrament posterior idempotent amb evidències.


## Evidències actualitzades de PR #343 (10/10/2026)

El canal intranet ha executat **70 comprovacions PHP reals** sobre els fitxers exactes de la PR #343 (contrastats per `git hash-object`): `20/20` rols, identitat, CSRF, client HTTP i capçaleres; `46/46` validació de `preview/confirm`; `4/4` HTTP local del client HMAC amb PDF **simulat** i bloqueig de 302. També hi ha `6/6` simulacions de navegador en V8 sobre JS de la branca (no navegador real).

Troballa corregida al proxy `sifFacturaAbansPagar.php`: l'excepció `401` de la sessió **local** abans es convertia en HTTP `500`, ara retorna `401`; la suite passa de `45` a `46` proves. Revisió documental i blocs SHA a `documentacio/04-casos-us/UC-004/05-p06-intranet-integracio-i-proves.md` (branca PR #343).

**NO-GO continua:** MySQL absent del contenidor (`pdo_mysql`/extensió `mysqli` no verificades), cURL absent, SIF remot real, sessió d'intranet real, custòdia fiscal i factura/QR, conciliació de cobrament i proves d'idempotència E2E pendents. No s'ha completat l'execució del runner general de tots els endpoints, només de suites seleccionades amb SHA exacte. Les PR #317 i #343 són esborranys, sense merge/desplegament.
