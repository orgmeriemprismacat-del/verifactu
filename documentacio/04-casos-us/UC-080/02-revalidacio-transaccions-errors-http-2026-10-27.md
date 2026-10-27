# UC-080 · Continuació: claim HMAC durable i errors HTTP privats (27/10/2026)

**Estat:** IMPLEMENTAT EN BRANCA PR #1363, NO INTEGRAT A MAIN, NO DESPLEGAT. No és certificació de la UC completa.

**Codi base revalidat:** `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb`. `AGENTS.md`, registre de decisions, protocol obligatori, DEC-UC078-FORMATS-2026-10-16-01 i dossiers UC-007/036/055/078/080. La PR [#1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) continua propietària exclusiva de la política PDF-only + binding de l'UUID document/factura: no s'ha copiat a #1363. La PR [#1188](https://github.com/orgmeriemprismacat-del/verifactu/pull/1188) té el seu circuit de previsualització/notificació; sense duplicar-lo.

## 1. Defecte i correcció A — replay HMAC en transaccions reversibles

`InternalApiAuthenticator::authenticate()` verifica la signatura HMAC i només accepta la petició si `InternalApiRequestRepository::claim()` ha reclamat `REQUEST_ID` a `internal_api_request`. Això requereix *durabilitat*, no simplement que `PDOStatement::execute()` hagi retornat `true`: si un caller comparteix una transacció posteriorment revertida, l'identificador podria tornar a ser admès amb els mateixos headers/signatura.

**Abans:** `InternalApiRequestRepository.php@a5d0ff91152416d3c8692439c20767cddf87078e` comprovava `prepare/execute=false` però no `PDO::inTransaction()`. La regressió sintètica reproduïa el cas d'acceptació dins una transacció externa.

**Després:** `InternalApiRequestRepository.php@aa0e7fa5eb06cf5733ffa373081449f532b6b586` rebutja 503 abans de `prepare` si hi ha transacció oberta i també després de l'INSERT si aquest ha iniciat una transacció implícita. `23000` conserva 409/replay, altres errors PDO no poden donar autenticació. No s'executa `commit` o `rollback` de la transacció del caller: es falla tancat. No es modifica la signatura, la finestra temporal, els secret ni la BD.

`sif/tests/run-uc080-hmac-claim-no-db.php@e991fe6f16bc80b99f544ff70a86a5667a1108e7`: 19/19 PASS (claim únic, replay, error SQL silenciós, Prepare/Execute false, clau duplicada amb exception, transacció existent, transacció implícita i recuperació). **No és encara una prova real de transacció PDO MySQL**.

## 2. Defecte i correcció B — text sensible als errors HTTP

El `POST /api/documents/download.php` arribava a `JsonResponse::fromThrowable`, que serialitza `Throwable::getMessage()` sense discriminar errors interns. Si la configuració, MySQL o un fitxer privat fallava amb dades sensibles al missatge, els retorns 500/503 podrien exposar informació de diagnòstic al client signat.

**Abans:** `sif/public/api/documents/download.php@c5f40c25cf019e518207ef6e8fe8b73732348166`. La prova que copia el PHP canònic a un runtime sintètic i injecta una excepció amb marcador privat reprodueix **FAIL esperat**: el servidor lliura literalment el marcador al JSON. Aquest exemple és sintètic; no s'afirma cap filtració a PAY real.

**Després:** `sif/public/api/documents/download.php@f99005cc59cdee75716d4ad9ce0979f0bee612be` conserva l'estatus exacte 500/503 però retorna `Document service unavailable` per qualsevol excepció 5xx. Per 4xx previstos deixa el contracte existent (403 accés denegat, 409 integritat, 405 mètode). Headers `no-store`/`nosniff`, control de mida 128 KiB i HMAC abans de validar l'ID queden intactes. No s'ha reescrit el `JsonResponse` transversal ni el controlador del front UC-036 en altres rutes.

`sif/tests/run-uc080-http-errors-no-db.php@f149210f99f86c958583cd806040981e33ed19ef`: còpia exacta del controlador i `JsonResponse` real amb configuració local que llança errors sintètics. **15/15 PASS**: GET 405, runtime/SQL 500 redacted, storage 503 redacted i 403/409 compatibles. `php -l` dels PHP implicats PASS. Prova en PHP CLI, no HTTP de xarxa ni hosting.

## 3. Resultats i procedència de codi (sense inventar integració)

| Component | Acció | Estat |
| --- | --- | --- |
| `sif/src/Repository/InternalApiRequestRepository.php` | Guarda la durabilitat del claim anti-replay (transaccions explícites i implícites) | **Adaptat només en #1363** |
| `sif/public/api/documents/download.php` | Redactar excepcions 5xx sense ampliar rutes ni formats | **Adaptat només en #1363**, respecta codi UC-036 de main |
| `sif/src/Service/InvoiceDocumentAccessService.php` | Guard pre/post auditoria durable anterior, sense PDF-only duplicat | **Adaptat només en #1363** |
| `sif/src/Repository/FiscalDocumentAccessRepository.php` | Detectar errors `prepare/execute=false` | **Adaptat només en #1363** |
| `sif/src/Service/ResolvedDocumentAuthorizationPolicy.php` | PDF-only i vinculació document-factura | **PENDENT PR propietària #1362**, no a main |
| `sif/config/pay-domain-deployment.json` | 9/9 components operatius declarats al tall main (inclòs download.php) | **Ja consolidat**, no editat |
| `original/` i `codi-drive/` | Fonts històriques; no restaurar descàrrega fiscal antiga | **Sense modificacions** |

**SUPERADA PER aquest document:** la fotografia de l'auditoria anterior en què l'anti-replay no comprovava transaccions reversibles i les respostes 5xx tornaven `Throwable::getMessage()`. Els 17/17 de descàrrega, 15/15 antics de claim i 21/21 d'una branca amb PDF-only duplicat són registres històrics, no nova prova de tot el HEAD.

## 4. Matriu PASS/FAIL/NO EXECUTAT

| Prova | Estat | Resultat verificat |
| --- | --- | --- |
| `run-uc080-document-access-no-db.php` | PASS local | 17/17 |
| `run-uc080-hmac-claim-no-db.php` | PASS local | 19/19 |
| `run-uc080-http-errors-no-db.php` | PASS local | 15/15 |
| `php -l` de 13 fitxers PHP revisats | PASS local | 13/13 |
| Pre-fix anti-replay de transacció | FAIL esperat | guard absent, reproduït en PDO simulat |
| Pre-fix resposta 500 exposa marcador sintètic | FAIL esperat | exit 255 del runner contra blob antic de main |
| PR composta amb full checkout i execució CI real | NO EXECUTAT | els workflows anteriors de GitHub han reportat `steps=[]` |
| MySQL 8 amb autocommit OFF, lock/rollback i claims concurrents | NO EXECUTAT | no executar sense TEST sintètica autoritzada |
| HTTP HMAC complet, ACL externa i sessió | NO EXECUTAT | dependències de rols i entorn |
| QR òptic del PDF real PAY-DEV/TEST | NO EXECUTAT | no acreditar a partir de test sintètic |
| Crash físic PDF #696 | **AJORNAT EXPRESSAMENT** | no executar en aquesta fase |

[Evidència JSON de la continuació](../../05-proves-i-evidencies/UC-080/2026-10-27-transaccions-i-errors-http.json) amb SHA Git dels fitxers executats i límits. Els fitxers de test nous s'afegeixen al workflow UC-080; el manifest PAY no necessita fitxers runtime nous ni s'ha modificat. No s'ha generat cap factura, cobrat, notificat, enviat a AEAT, fet DDL o desplegat.

## 5. Pendents de la UC (no inventar decisió)

- Les peticions amb HMAC invàlid, ID malformat o document inexistent **no sempre tenen una fila `fiscal_document_access`**, perquè `UUID_FACTURA` és obligatori i FK. No crear una factura/fila falsa per poder auditar la denegació. Si es vol un journal transversal d'intents sense factura, aprovar-ne contracte, dades mínimes i retenció i reutilitzar el servei d'auditoria existent; no dissenyar DDL competitiu en aquesta PR.
- Accés extern alumne/empresa/receptor i tokens de caducitat/revocació: **no implementats per aquest front**, pendents de model d'identitat/representació i política aprovada; `FULL` és rol del canal intern, no prova d'autorització externa.
- Validar conjuntament #1362 (política document/factura/PDF) i #1363 (accés/journal), reconsultant els HEAD abans de merge. #1188 i #1288 continuen en els seus fronts.
- Postpublicació autoritzada: revisar `SIF_UC080_DOCUMENT_ENABLED`, key/secret HMAC per entorn, URL del servei, `SIF_DOCUMENT_ROOT` privat, permisos 0600/0700, esquema `internal_api_request`/`fiscal_document_access`, PHP 8.4, MySQL 8, error_reporting/display_errors, logs privats i no-store. **No activar el flag** ni fer FTP/migracions sense autorització separada.

**Conclusió:** implementació additiva del perímetre tècnic d'UC-080 en branca, no una declaració de UC finalitzada o validada al hosting. Proves sintètiques locals correctes i verificacions integrades encara pendents.

## 6. Contrast nou de dependències sense activar res

- **Esquema versionat (inspecció estàtica):** `sif/database/migrations/2026_09_29_000009_add_internal_api_replay_guard.sql@3ceb5aea757ce007dd45afda509cee33b998fd61` declara `internal_api_request` amb `UNIQUE KEY uq_internal_api_request_id (REQUEST_ID)` i motor `InnoDB`. És el requisit físic del 409 per replay; **no s'ha comprovat que la migració existeixi al MySQL desplegat**, ni s'ha executat.
- **Composició parcial amb UC-078:** `#1362@d41ad866322e40b9d7fab9b84ded91bcd5953b18`, política `ResolvedDocumentAuthorizationPolicy.php@e621acd99ff446c56468b4180df55cc8ecbebcd7`. Sobreposada temporalment a un subconjunt local de fonts exactes UC-080: `run-uc080-document-access-no-db.php` **17/17 PASS** i cinc controls de PDF, XML, QR, UUID aliè i clau scope amb majúscules/minúscules ambiguës **5/5 PASS**. Després s'ha restaurat el blob main `6a98804ccda22444475253631369e042809510ea`. **No s'ha fet merge ni s'ha alterat cap branca #1362/#1363 per aquesta prova.** Revalidar el HEAD propietari al moment d'integració.
- **CI observada:** [run 40447166057](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/40447166057), conclusió `failure` però job `document-access-no-db` amb `steps=[]`; no existeix prova PHP començada. Continua sent un bloqueig d'infraestructura, no un FAIL de lògica executada.

Aquest contrast addicional **no eleva l'estat de la UC a VERIFICADA** en MySQL, HTTP/ACL, navegador o hosting.
