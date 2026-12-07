# UC-078/18 — Enduriment d'abast documental: àlies UUID i scopes ambigus

> **ACTUALITZACIÓ VIGENT · 27/10/2026, SUPERADA PER aquest increment la fotografia 69/69 de sota:** la mateixa PR #1362 incorpora també el **guard de tipus de les projeccions `FULL`**, al blob `ResolvedDocumentAuthorizationPolicy.php@4044d82d5f908e7110de404be353c1b9c7ea6cdc`. Les dues vies (abast per factura i global) només accepten **`is_string($projection)`**; un objecte amb `__toString() = FULL`, una excepció dins `__toString()` o un array ja no concedeixen accés ni generen avisos PHP. **Reproducció prèvia amb el blob `e621acd9`: 14/20 PASS, 6 FAIL esperats. Després del fix: 20/20 PASS nous + 16 PDF-only + 20 UUID document/factura + 18 àlies + 15 scope canònic = 89/89 PASS, 7/7 lint**, PHP 8.4.24 en subconjunt local amb SHA Git byte-idèntics. [Evidència detallada](../../05-proves-i-evidencies/UC-078/2026-10-27-tipus-projeccions-scope-89-no-db.json). El nou runner `sif/tests/run-uc078-scope-projection-types-no-db.php@4590bb7247e62093af12f0dfc6ef60c2983963f7` i el workflow UC-078 actualitzat formen part de la branca, **no main ni servidor**. Cap nou rol, permís o format. Altres fronts #1363 (UC-080) i #1288 QA no modificats. `69/69` és només el resultat històric previ, **no** s'acumula a 89. Prova HTTP/MySQL/checkout complet i deploy no executats.

**Data:** 27/10/2026. **Baseline `main` contrastada:** `85f5205795b3e4051810d6a3d2fc499ae1733cfb`. **PR pròpia:** [#1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362), branca `audit/uc078-pdf-only-document-delivery-20261027`, OPEN/DRAFT; aquesta correcció encara **NO ÉS A MAIN**. [Evidència nova](../../05-proves-i-evidencies/UC-078/2026-10-27-invoice-scope-alias-guard.json). [Dossier 17 (tall anterior)](17-continuacio-implementacio-i-reconciliacio-uc080-2026-10-27.md). Aquest increment no substitueix la decisió fiscal `DEC-UC078-FORMATS-2026-10-16-01`, no activa formats nous i no edita secrets o rutes.

## Defecte nou reproduït (D3)

La política `ResolvedDocumentAuthorizationPolicy::canDownload` ja exigia document `TIPUS=PDF`, coincidència de `document.UUID_FACTURA` amb la factura, i `FULL` en l'abast de l'actor. També establia que un `invoice_scope['invoices'][uuid] = MINIMAL` explícit prevalgués sobre `invoice_scope['all']=true` + `projection=FULL`.

**Desviació real:** els UUID fiscals es comparen sense distingir majúscules, però les claus d'array PHP són sensibles a majúscules. Amb factura `uuid` en minúscules, un permís específic `invoices[UUID_MAJÚSCULES] = MINIMAL` i el rol global `FULL` produïen **ALLOW**, no DENY. Així mateix, un àlies en majúscules coexistint amb una clau exacta `FULL` era acceptat silenciosament. Un `invoices` de tipus malformat (`null`, `false`, nombre o cadena) quedava ignorat i la política queia al `FULL` global.

**Reproducció prèvia executada amb PHP 8.4.24:** `run-uc078-invoice-scope-aliases-no-db.php` contra blob Git de política anterior `f5d9172e6ea0e3d789aee0f0f338f5c5c199592f`: **10/18 PASS, 8 FAIL esperats**, exit code 1. Això prova un defecte de contracte pur; **no acredita que el productor HMAC actual generi aquests scopes ambigus ni un accés HTTP explotable**. `InternalInvoiceScopeResolver` fa normalment scopes globals controlats al servidor; el guard és defensa en profunditat.

## Correcció executable publicada en #1362

| Fitxer | Origen / nou blob | Acció |
| --- | --- | --- |
| `sif/src/Service/ResolvedDocumentAuthorizationPolicy.php` | `f5d9172e...` → **`e621acd99ff446c56468b4180df55cc8ecbebcd7`** | **ADAPTAT en branca**: si `invoices` existeix però no és array, DENY; si conté una clau per al mateix UUID amb majúscules/minúscules diferents (encara que hi hagi una clau exacta), DENY abans d'avaluar `FULL` global. Preserva `PDF`, identitat document-factura i `FULL/MINIMAL`. |
| `sif/tests/run-uc078-invoice-scope-aliases-no-db.php` | **`cb07fed83d2b3a84746760d05508605476e2dbb1`** | **NOU en branca**: 18 casos amb àlies, scopes explícits i globals, conflictes, esquemes malformats, permisos vàlids no afectats |
| `.github/workflows/uc078-pdf-custody.yml` | `main@e19b2dec...` → **`49781a710b0718a7062d785de5ab72e2e45efe76`** | **ADAPTAT en branca**: lint i runner de scopes UUID amb els 3 runners existents; no editar el workflow compost propietat de #1288 |
| `sif/config/pay-domain-deployment.json` | `main@e94a10e1...` | **JA CONSOLIDAT**: la política executable ja hi és; no cal tocar manifest ni copiar codi-drive |
| `InvoiceDocumentAccessService`, `FiscalDocumentAccessRepository`, `InternalApiRequestRepository` | PR #1363, UC-080 | **PENDENTS DE PROMOCIÓ PER ALTRE FRONT**, no modificar aquí |
| Runners QA compostos UC-078 | PR #1288 | **PENDENTS DE PROMOCIÓ PER ALTRE FRONT**, no duplicar |

No es modifica `original/` ni `codi-drive/`, ni el model fiscal, numeració, factura, hash, worker, parser HMAC, mètodes PDO o arxius custodiats. La política fail-closed d'àlies evita permisos contradictoris sense concedir cap dret nou: no normalitza silenciosament les claus malformades ni reconstrueix l'actor.

## Proves realment executades en aquest increment

**PHP CLI 8.4.24 local, fonts byte-idèntiques als SHA Git indicats, sense BDs, HTTP, HMAC, PDF real ni hosting.**

| Test | Resultat |
| --- | --- |
| Baseline runner nou contra política anterior | **10 PASS / 8 FAIL esperats** |
| `php sif/tests/run-uc078-invoice-scope-aliases-no-db.php` corregit | **PASS 18/18** |
| `php sif/tests/run-uc078-recipient-pdf-only-no-db.php` | **PASS 16/16** |
| `php sif/tests/run-uc078-document-invoice-binding-no-db.php` | **PASS 20/20** |
| `php sif/tests/run-uc078-download-scope-no-db.php` | **PASS 15/15** |
| `php -l` contracte, política i 4 runners | **PASS 6/6** |
| Execució nativa checkout complet, proves combinades #1362 + #1363 + #1288 | **NO EXECUTAT** |
| MySQL8, HTTP/HMAC, rols/empresa/grup, custòdia, QR òptic, notificacions | **NO EXECUTAT** |
| Crash físic PDF #696 | **AJORNAT expressament** |

**TOTAL actual reexecutat del perímetre pur UC-078: 69/69 PASS, 6/6 lint.** Els 51 controls previs s'han reexecutat sobre **el nou blob** `e621acd9`, no es tracta només de sumar resultats antics. Els 8 FAIL del baseline són reproduccions esperades, no FAIL pendents després de la correcció.

## Comprovació de CI — sense resultat PHP atribuïble

El commit d'aquest increment ha generat el workflow [UC-078 PDF custody run 40446698269](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/40446698269): **`status=completed`, `conclusion=failure`**, job `uc078-pdf-custody` amb **`steps=null`** a la resposta GitHub disponible. Sense passos ni stdout/stderr de PHP no es pot afirmar que hagi fallat una prova ni declarar CI PASS; **EXECUCIÓ NADIUA DE GITHUB ACTIONS NO ACREDITADA**. Els 69/69 PASS i 6/6 lint precedents són execucions PHP locals sobre blobs exactes, no aquest run. No demanar ni forçar merge per aquest estat.

## Recorregut i dependències preservats

**Emissió `InvoiceService`** → `document_job` PDF dins commit → **worker CLI només PDF** → renderer amb QR i snapshot → custòdia privada/hash immutables → metadata `READY/ARCHIVED` → **INTRANET autenticada i HMAC** → `DocumentDownloadId` estricte → policy PDF+identitat+scope sense àlies → lectura privada SHA-256 → auditoria durable (correcció #1363, no main) → bytes al client. Erros de permisos/document no reemeten ni refan PDF; els jobs terminalitzats segueixen el seu circuit de recuperació, amb crash #696 ajornat.

**Dependències explícites:** #1363 UC-080 és propietària d'autocommit, auditoria i anti-replay; #1288 de la QA composta. Els HEAD de les tres PR són independents; un PASS pur d'aquest increment **no certifica** la composició en MySQL/HTTP o el servidor. Conservar les correccions ja integrades a main per #1170, #1177, #1289, #1360 i #1361. Històrics de dossiers 12/13 i 16/17 preservats; l'últim estat d'implementació d'abast és aquest dossier 18, sense invalidar-ne decisions funcionals.

## Lliurament i NO-GO

- **DOCUMENTAT:** sí en branca, amb evidència i SHA.
- **IMPLEMENTAT:** guard d'àlies + PDF-only + identitat documental en branca #1362, no en main.
- **PROVAT:** les 4 suites pures i lint anteriors en PHP 8.4.24.
- **VERIFICAT EN ENTORN:** no.
- **DESPLEGAT:** no.
- **Pendents:** combinar els HEAD actuals #1362/#1363/#1288 en checkout complet (sense merge), proveir fixtures exclusives i autoritzades per MySQL i HTTP, validar rols i receptors reals sense dades personals, custòdia i llegibilitat òptica del PDF final, permisos, URLs/flags i incident/recovery. Cap nou criteri fiscal aprovat.
- **No autoritzat:** merge, FTP, desplegament, migracions de BD, activació de flags, SMTP, AEAT o simulació de crash físic #696.
