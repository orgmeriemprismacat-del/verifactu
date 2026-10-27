> **ADDENDA DE CONSOLIDACIÓ 27/10/2026:** la descripció inferior del writer transversal `SifAuditEventRepository` com a classe de main sense canvis és la fotografia de la fase anterior. La PR #1363 l'ha **adaptat mínimament** perquè cap `INSERT` que retorni `false` en mode PDO silenciós es presenti com a audit confirmat. [Dossier 06](06-auditoria-transversal-pdo-failclosed-2026-10-27.md) i [evidència 22+263 proves locals](../../05-proves-i-evidencies/UC-080/2026-10-27-writer-audit-silent-failure.json). **No** és un canvi d'esquema, de permís o de la DEC-UC080. Sense merge i pendent MySQL/hosting.

# UC-080 · Auditoria de denegacions abans de resoldre la factura (27/10/2026)

**Estat del lliurament:** codi i proves en [PR #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363), **OPEN/DRAFT**, no a `main`, no desplegat. **Baseline de `main`:** `85f5205795b3e4051810d6a3d2fc499ae1733cfb`.

## Regla aprovada, sense canvi de fiscalitat

[DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01](../../../00-control/01-governanca/DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01.md) (aprovació expressa de la responsable, 27/10/2026) ordena aprofitar `sif_audit_event` i el repositori `SifAuditEventRepository` per denegacions anteriors a identificar una factura. No es genera cap `UUID_FACTURA`, factura, pagament, saldo, PDF ni registre AEAT. `fiscal_document_access` continua sent el journal de document/factura **quan el document és conegut**.

No és un sistema de credencials ni de tokens externs: els actors i permisos d'alumne/empresa/representant s'han de verificar en el seu canal/UC propietaris. No aprovem rols, titularitats ni grants nous per aquesta decisió. El circuit intern continua signat amb HMAC, anti-replay i `FULL`; el guard PDF-only i coherència document/factura pertanyen a [#1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362), que **no** queda integrat per aquesta PR.

## Implementació del recorregut

**Fitxer canònic adaptat:** `sif/public/api/documents/download.php`. Reutilitza `SifAuditEventRepository.php@413ec87fa534d139ed7a7ad024f9032e510c7ba2` i la taula existent de `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql@7853919c63bbe39d712ffb715c89f1283badbdd9`; **cap fitxer nou de runtime ni migració** i el manifest PAY ja inclou el repositori. El POST continua amb `no-store`, límit 128 KiB abans de config/SQL/HMAC i validació del `document_id` només **després** d'autenticació signada.

| Fase | Error / situació | Journal | Identitat segura |
| --- | --- | --- | --- |
| Abans de PDO | GET (405), body >128 KiB (413), config/connexió fallida | **no** s'afirma fila SQL; logs del servidor si disponibles | no es carrega actor o payload al journal |
| Autenticació HMAC/replay | 401/409, claim o autenticació indisponible | `sif_audit_event`, `AUTHENTICATION_REJECTED/UNAVAILABLE` | **UNAUTHENTICATED**, `ACTOR_ID=NULL`, `REQUEST_ID` nou del servidor, mai header |
| HMAC correcte, JSON malformat | 422 `Invalid JSON` | `sif_audit_event`, `INVALID_JSON` | actor i request-id **ja autenticats** |
| HMAC correcte, ID malformat | 422 `Invalid document id` | `sif_audit_event`, `INVALID_DOCUMENT_ID` | actor autenticat, `RESOURCE_ID=NULL` |
| Scope rebutjat abans del lector | 403/5xx | `sif_audit_event`, `SCOPE_REJECTED/UNAVAILABLE` | actor autenticat; no s'atribueix cap factura |
| Document inexistent | 404 | `sif_audit_event`, `DOCUMENT_NOT_FOUND` | request-id HMAC, **cap UUID fiscal inventat** |
| Document trobat però fora d'abast, CREATED, custòdia absent o hash erroni | 403/503/409 | **només** `fiscal_document_access` del servei canònic | factura i document coneguts |
| Document READY/ARCHIVED, bytes llegits i auditoria confirmada | 200 | **només** `fiscal_document_access` `ALLOWED` | no equival a lectura humana |

**Contracte d'auditoria transversal:** `ACTION=DOCUMENT_DOWNLOAD_ATTEMPT`, `RESOURCE_TYPE=FISCAL_DOCUMENT`, `RESOURCE_ID=NULL`, causes enumerades, `RESULT=DENIED/FAILED`, `SOURCE_CHANNEL=INTERNAL_API`, entorn conegut i timestamps del writer. Ni body JSON, ni NIF, email, URL/fitxer privat, IP, secrets, signatura o token en clar. Actor/ID de petició només quan el pas HMAC retorna actor verificat. Quan no, UUID de correlació aleatori del servidor i actor `UNAUTHENTICATED`.

**Frontera fail-closed:** `PDO::ERRMODE_EXCEPTION` és obligatori per al writer transversal existent; transacció oberta abans o després del journal → no es confirma l'auditoria. Una fallada de persistència no es converteix en èxit i la resposta 503 conserva text genèric, sense excepcions SQL. No s'ha canviat el comportament global de `SifAuditEventRepository` ni d'altres UC; `ConnectionFactory::make()` ja estableix `ERRMODE_EXCEPTION`. No es promet auditoria durable si no hi ha connexió SQL o si l'entorn no conté la taula/migració.

## Evidència reproduïble en local

`php sif/tests/run-uc080-unresolved-attempt-http-no-db.php`: **87 PASS / 0 FAIL** en PHP 8.4.24, sobre l'endpoint **exacte** `1ae94a0698c8d1cfe714922bdb13e73b270d8cd0`, `SifAuditEventRepository` **exacte** `413ec87fa534d139ed7a7ad024f9032e510c7ba2` i `src/autoload.php` canònic `90a706911186688d3f4e81cdcd3ef137dddadbd8`. El runner versionat té blob `26bf2194cceb114ac58d0f33865aec56cfca0436`. PHP CLI obre un servidor **només 127.0.0.1**, copia els bytes exactes de l'endpoint i injecta configuració/connexió PDO, autenticador HMAC i servei de documents **simulats**; escriu files sintètiques a un fitxer temporal i el destrueix després. Comprova classificació, absència d'UUID, actor no fiable absent, request-id verificat en casos post-HMAC, no duplicar un 403 de document conegut, 405/413 pre-DB, errors SQL/transaction 503 i no-filtració de missatges interns. **No** és un E2E HMAC ni MySQL de veritat.

Regressions natives també executades al mateix subconjunt de fonts: `run-uc080-hmac-claim-no-db.php` **19/19 PASS**, `run-uc080-document-access-no-db.php` **17/17 PASS**, `run-uc080-http-errors-no-db.php` **15/15 PASS**. `php -l` dels nou fitxers rellevants **PASS**. Aquest recompte és **d'aquest entorn local**, no de GitHub Actions: als últims runs de la PR, els jobs han aparegut amb `steps=[]` i no acrediten execució PHP. Evidència versionada específica [2026-10-27-unresolved-access-audit-local.json](../../05-proves-i-evidencies/UC-080/2026-10-27-unresolved-access-audit-local.json).

## Codi, decisions i dependències encara pendents

- **PROMOGUT/ADAPTAT en #1363:** únicament `sif/public/api/documents/download.php` per al nou journal, decisió + índex i runner/CI. El writer de `sif_audit_event` és **ja consolidat** i no es copia ni es reescriu. `original/` i `codi-drive/` no s'han modificat; la descàrrega llegat 410 es manté.
- **PENDENT D'INTEGRACIÓ:** guards de UC-078 de la PR #1362 (PDF-only, UUID coherent). No descriure els HEAD de la PR com a codi de main.
- **PENDENT DE DETERMINAR EN ALTRES FRONTS:** canals externs d'alumne/empresa, representació verificada, expiració/revocació dels tokens, auditoria de llistats de documents. Cap opció externa nova s'ha activat; és una dependència funcional i de seguretat, **no una decisió imprescindible per completar aquest lot intern**.
- **POSTERIOR AL DESPLEGAMENT AUTORITZAT:** verificar que l'usuari PDO del PAY pot fer `INSERT` a `sif_audit_event`, existència real de la migració/schema `internal_api_request`, autocommit, rols HMAC, secrets i URL per entorn, `SIF_DOCUMENT_ROOT` privat, HMAC/HTTP real, antiflood, retenció de logs i privacitat en TEST. Crash físic PDF #696 continua **AJORNAT EXPRESSAMENT**.
- **SUPERADA PER aquesta continuació:** la menció al README anterior que la ubicació dels intents sense UUID fiscal continuava pendent de decisió. Es manté el text antic com a fotografia de la fase prèvia.

**Estats:** DOCUMENTAT (decisió/codi a PR); IMPLEMENTAT (només en branca); PROVAT (87 + 19 + 17 + 15 locals sense BD real); VERIFICAT al hosting = NO; DESPLEGAT = NO. Cap merge, FTP, activació de flags, DDL, SMTP, AEAT ni operació amb dades reals.
