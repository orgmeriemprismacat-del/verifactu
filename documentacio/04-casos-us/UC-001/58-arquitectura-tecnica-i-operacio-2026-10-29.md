# UC-001 · Arquitectura tècnica, fronteres i operació (29/10/2026)

**Main inspeccionat:** `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Estat:** document tècnic preparat a PR #1414. No substitueix l'[arquitectura global WWW/PAY](../../01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md), els [entorns SIF](../../../sif/config/ENVIRONMENTS.md), els runbooks AEAT o PDF ni l'[API 54](54-contracte-api-issue-2026-10-29.md).

## 1. Responsabilitats i propietaris del codi

| Component / ruta real | Responsabilitat | Frontera |
|---|---|---|
| [`sif/public/api/factures/issue.php`](../../../sif/public/api/factures/issue.php) | HTTP POST, cos cru, HMAC, rol, policy, construir dependències, resposta/error; invoca PaymentActionGateway si hi ha payment | **Servidor a servidor**; prohibit navegador directe |
| [`InternalApiAuthenticator`](../../../sif/src/Service/InternalApiAuthenticator.php) + [`InternalApiRequestRepository`](../../../sif/src/Repository/InternalApiRequestRepository.php) | Signatura i actor; reclamació durable `internal_api_request` fora de la transacció fiscal | Seguretat; nonce anti-replay distint d'idempotència de factura |
| [`InternalInvoiceIssueScopeResolver`](../../../sif/src/Service/InternalInvoiceIssueScopeResolver.php) | Aplicar rols `invoice_issue.write_roles` | Autorització, cap rol implícit de lectura |
| [`InternalInvoiceIssuePayloadPolicy`](../../../sif/src/Service/InternalInvoiceIssuePayloadPolicy.php) | Rebutjar AEAT natiu, rectificativa genèrica, UC004 i REDSYS; actor autenticat | No modificar per permetre dreceres de productors |
| [`InvoicePayloadValidator`](../../../sif/src/Service/InvoicePayloadValidator.php) | Validació tipus/IVA/destinataris/imports exactes/traça/línies | Abans d'any/locks/seqüència |
| [`InvoiceService`](../../../sif/src/Service/InvoiceService.php) | Emissió/reús, bloquejos, cobertura comercial, any/seqüència/cadena, payment, PDF job, auditors | Autoritat única per crear factura; servei compartit per altres rutes |
| [`TransactionRunner`](../../../sif/src/Database/TransactionRunner.php) | BEGIN/COMMIT/ROLLBACK i `503` en ACK ambigu | No reexecutar callback automàticament |
| [`FiscalSequenceRepository`](../../../sif/src/Repository/FiscalSequenceRepository.php) | Número següent per sèrie/any, `FOR UPDATE` | Sempre dins transacció |
| [`InvoiceRepository`](../../../sif/src/Repository/InvoiceRepository.php) | Graf immutable, snapshot, hash/control, fiscal_queue, relacions, outbox WEB opcional | No fer HTTP WEB/AEAT dins commit |
| [`FiscalSnapshotFactory`](../../../sif/src/Aeat/FiscalSnapshotFactory.php), [`RegistrationSnapshot`](../../../sif/src/Aeat/RegistrationSnapshot.php), [`FiscalMapper`](../../../sif/src/Aeat/FiscalMapper.php) | Font d'identitat i mapeig natiu AEAT des de snapshot immutabilitzat | Caller no escriu camps AEAT |
| [`PaymentRepository`](../../../sif/src/Repository/PaymentRepository.php), [`PaymentActionGateway`](../../../sif/src/Service/PaymentActionGateway.php) | Cobraments inicials/assignacions i traça d'acció quan aplicable | Productors UC-002/086 han de preservar fonts de fons |
| [`DocumentJobRepository`](../../../sif/src/Repository/DocumentJobRepository.php) | Idempotència del treball documental per factura/tipus/versió | `ensurePending` en commit, render després |
| [`run-document-worker.php`](../../../sif/scripts/run-document-worker.php) | Consum real del job i custòdia privada | UC-080 i documents; no torna a emetre |
| [`run-aeat-worker.php`](../../../sif/scripts/run-aeat-worker.php) | Enviament AEAT de registres ja persistits | UC-008/009/054; mode/gates propis |
| [`sync-web-invoice-relations.php`](../../../sif/scripts/sync-web-invoice-relations.php) | Projecció eventual a WEB | Outbox durable, no transaction distribuïda amb WEB |
| [`intranet/Uc001InvoicePageCutoverGate.php`](../../../intranet/Uc001InvoicePageCutoverGate.php) | Preflight estàtic i release pins per UI consulta UC-007 | No prova permisos HTTP ni equival a GO |
| [`intranet/SifLegacyInvoiceMutationGuard.php`](../../../intranet/SifLegacyInvoiceMutationGuard.php) | Consulta cobertura SIF abans de permetre operació legacy | First-SIF, fail-closed; cap mutació fiscal antiga quan SIF governa |
| [`intranet/factures-historiques.php`](../../../intranet/factures-historiques.php) | Lector històric, rol FULL i documents custodiats | No carregar `sif/src` físic a INTRANET |

## 2. Límits transaccionals reals

~~~mermaid
flowchart TD
    A[Entrada HTTP HMAC] --> N[Nonce anti-replay durable]
    N --> P[Scope i policy del caller]
    P --> V[Validacio fiscal i monetaria]
    V --> T[BEGIN transaccio SIF]
    T --> K[Locks d'origen i cerca de key FOR UPDATE]
    K --> E{Clau fiscal existent?}
    E -->|Si| R[Comparar hash del payload original i payment]
    R --> RP[Recuperar UUID, estats, auditoria i PDF job si aplica]
    E -->|No| COV[Comprovar cobertura comercial i fiscal]
    COV --> SEQ[Reservar any, numero i cadena fiscal]
    SEQ --> G[Crear factura, linies, ALTA, control i hash]
    G --> Q[Crear cua AEAT i relacions de factura]
    Q --> PAY[Crear payment inicial si aplica]
    PAY --> DOC[Crear PDF job i auditories de factura]
    RP --> BC[beforeCommit i terminal UC086 si aplica]
    DOC --> BC
    BC --> CM{ACK del COMMIT confirmat?}
    CM -->|Si| ACK[Resposta amb UUID i estats]
    CM -->|No o incert| REC[Conciliar per idempotency_key i graf persistent]
    ACK --> WP[Workers postcommit si existeixen feines pendents]
~~~

**Diferència de branques revalidada contra `InvoiceService::createOrReuseInvoice()` i `reuseInvoiceAfterDuplicateKey()` a `main@0654d87f1fc8b04aba96ddbe10086393998ee27f` (02/11/2026):** el camí de **reutilització** no crida `createInvoiceGraph`, no reserva nova numeració, no crea un altre ALTA ni una nova cua fiscal. Verifica el hash d'idempotència, el payment original i la cobertura, registra la traça del reús i pot consultar/assegurar el PDF job existent. Només el camí de **factura nova** reserva seqüència i cadena, persisteix el graf fiscal, el pagament inicial quan pertoca i els jobs/outboxes. Les dues branques poden executar el callback `beforeCommit` dins la transacció; el `REQUESTED` del gateway UC-086, si n'hi ha, precedeix aquest `BEGIN`. L'ACK del COMMIT incert exigeix conciliació i mai una segona emissió per defecte. El diagrama anterior connectava erròniament «crear o reutilitzar» amb «crear ALTA» sense cap bifurcació; aquest gràfic **el substitueix**, sense canvis de runtime.

La reclamació anti-replay HMAC ocorre **abans** del begin fiscal. Quan es presenta `payment`, l'endpoint registra/inicia el context de `PaymentActionGateway` abans del `scope` i la `policy`; les denegacions poden deixar evidència de seguretat/auditoria sense `factura`. Un `ROLLBACK` fiscal no desfà necessàriament aquest nonce.

`InvoiceRepository::createInvoiceGraph` persisteix SIF i, amb `SIF_WEB_FACT_RELS_OUTBOX_ENABLED=1`, encola la projecció WEB en la mateixa transacció. **El worker** actualitza WEB per separat. Si WEB no està disponible, s'ha de resoldre l'outbox sense generar una altra factura.

La cua AEAT i el PDF job poden estar creats encara que el transport/render es mantingui pendent. `COMMIT` confirmat no assegura `PDF READY`, enviament/acceptació AEAT ni notificacions. Si el commit no està confirmat, resposta `503` i conciliació abans de reintentar la comanda.

### Aclariment d'atomicitat del registre de pagament UC-086

[PaymentActionAttempt](../../../sif/src/Service/PaymentActionAttempt.php) diferencia dues fases: `REQUESTED` **durable abans** de la transacció, i resultat terminal `SUCCEEDED`/`REUSED` (o rebuig/fallada segons l'escenari) amb les proteccions d'atomicitat pròpies. [PaymentActionGateway](../../../sif/src/Service/PaymentActionGateway.php) utilitza el callback `beforeCommit` de l'emissor per gravar el terminal dins la mateixa transacció que la factura/assignació quan aquest camí és aplicable. Si el commit queda incert, la petició pot romandre `REQUESTED` per conciliació; no s'ha de representar tot el journal com una única inserció al final del flux. El diagrama 52 és una vista reduïda; la semàntica autoritativa d'UC-086 preval.

L'idempotency fingerprint fiscal exclou quatre camps de traça (`request_id`, `correlation_id`, `actor_role`, `actor_type`) però **manté actor creador i dades econòmiques**. Un reintent HTTP exigeix nonce HMAC nou i payload materialment equivalent, no un `ID_PAG` nou ni un actor diferent per forçar emissió.

## 3. Seguretat, dades personals i controls fail-closed

| Risc | Control al codi / documentació | Validació pendent |
|---|---|---|
| Actor/rol falsificat | HMAC de cos cru, actor/rol/timestamp, nonce durable i rols whitelisted | HTTP real, rotació de clau/secret per entorn |
| Replay d'HTTP | `internal_api_request.REQUEST_ID` únic | Dues peticions simultànies/nonce repetit |
| Replay fiscal o doble factura | `factura.IDEMPOTENCY_KEY` únic, hash payload original, locks i consulta per clau | MySQL8, dos processos, faults de commit |
| Dades AEAT injectades pel client | `InternalInvoiceIssuePayloadPolicy` i `InvoicePayloadValidator` prohibeixen arbres natius | HTTP 422 i inspecció de registre congelat |
| Client envia cobrament Redsys com si fos autoritzat | Redirecció a callback/handler validat; l'endpoint genèric el rebutja | E2E UC-003/014 |
| Rols lectura confosos amb mutació | `Uc001InvoicePageActorMode`, `Uc001InvoicePageCutoverGate`, `SifLegacyInvoiceMutationGuard` | Sessió autèntica, CSRF de rectificativa i 410 legacy |
| Dades històriques corruptes | Parser positiu i `503` en `factura_relacionada` invàlid o MySQLi incert | Diagnosi agregada #444 amb dades de test/DEV |
| Accés indegut PDF | `InvoiceDocumentAccessService`, `PrivateDocumentStore`, hash i tipus | Custòdia/path real sense symlink / exfiltració |
| Exposició de secrets o dades fiscals | `sif/config/ENVIRONMENTS.md`, docroot públic separat, fitxers privats fora public | Hosting FTP, `.htaccess`, TLS, logs sanejats |

**Observabilitat:** l'emissor afegeix `operational_event` i `sif_audit_event` amb actor, canal, correlació, resultat, UUID i hash de l'estat; el registre AEAT/control i els intents del worker són dominis separats. **No** confondre aquests logs amb el registre d'esdeveniments reglamentari NO VERI*FACTU.

**Protecció de dades:** no pujar HMAC, NIF/DNI reals, PDF amb dades personals, paths privats o payloads fiscals no sanejats a GitHub. Als exemples, usar identificadors sintètics i referències al log restringit.

### Addenda de topologia vigent a 02/11/2026

Després de la revalidació [62](62-revalidacio-main-2026-11-02.md), s'ha de llegir aquest document juntament amb les decisions de 30/10: [INTRANET-DEV/PRE al mateix host](https://github.com/orgmeriemprismacat-del/verifactu/blob/main/00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md) i [WEB-DEV public/app/vendor](https://github.com/orgmeriemprismacat-del/verifactu/blob/main/00-control/01-governanca/DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01.md). La configuració actual de SIF apunta DEV a `https://intranet-pre.prisma.cat/intranet-dev` i PRE a `https://intranet-pre.prisma.cat/intranet-pre` (valors canònics sense barra final); el host `intranet-dev.prisma.cat` **no existeix**. `web/public/` és ara la frontera HTTP de WEB, `web/app/` és privat i `web/vendor/` allotja les biblioteques; la PR #1439 està fusionada a main. El SIF manté l'autoritat fiscal a PAY, sense canviar la seva regla de numeració. **Les rutes defaults i les decisions no són prova d'aïllament de sessions ni de funcionament real de hosting.** Les declaracions de layout WEB antigues d'aquest dossier es consideren superades si contradiguessin aquests documents.

## 4. Configuració, entorns i migracions

- Fonts de configuració: [sif/config/sif.php](../../../sif/config/sif.php), [sif/config/ENVIRONMENTS.md](../../../sif/config/ENVIRONMENTS.md); secrets i claus segregats per entorn. **No** donar per validat el valor d'una flag al servidor per la seva existència a una plantilla.
- `SIF_ENV` i BD física han de coincidir; el servidor WEB/INTRANET del mateix entorn consumeix PAY/SIF autoritzat. El SIF PROD no és el servidor DEV, i el directori `sif/public/` és DocumentRoot exposat; el privat es manté fora.
- Controls a confirmar abans de release: identitat fiscal emissor/versió, modes AEAT `SIF_AEAT_MODE`, endpoint TEST/PRE/PROD, certificat, configuració PDF/QR, jobs/worker, `SIF_WEB_FACT_RELS_OUTBOX_ENABLED`, `SIF_UC001_INVOICE_PAGE_ENABLED`, `SIF_UC007_QUERY_ENABLED`, permisos d'Intranet, claus HMAC i pins revisats.
- SQL base i additius: [migració SIF inicial](../../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql), [control funcional i treballs](../../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql), [hash idempotent](../../../sif/database/migrations/2026_09_21_000007_add_idempotency_payload_hashes.sql), [nonce HMAC](../../../sif/database/migrations/2026_09_29_000009_add_internal_api_replay_guard.sql), [outbox WEB](../../../sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_outbox.sql).
- El fet que aquests fitxers existeixin a `main` **no prova que els 145 scripts de `sif/database/migrations` s'hagin aplicat en el seu ordre correcte ni que hi hagi dades de backfill suficients**. Vegeu [59 — inventari físic UC-001](59-bd-migracions-i-traçabilitat-2026-10-29.md).

## 5. Operació i recuperació, sense executar ordres destructives

1. Fixar el SHA del checkout i revisar preflight de `sif/scripts/preflight-invoice-issue.php` i `sif/scripts/go-no-go-preproduction.php`. No activar flags ni reconfigurar certificats com a part de l'auditoria documental.
2. En local a BD sintètica protegida, executar `run-uc001-code-complete-no-db.sh` i després `run-uc001-reviewed-tests.php --unit` / `--mysql`, amb prerequisits i dades autoritzades. [Matriu 57](57-matriu-proves-i-acceptacio-2026-10-29.md).
3. Comprovar que un POST signat crea 1 factura, 1 ALTA, 1 control/cua, número únic; repetir amb nova signatura HMAC i mateixa clau/negoci i verificar reús.
4. Després d'un error de commit o resposta perduda, consultar persistència i correlació originals. **No** crear una idempotency_key distinta per «recuperar» un timeout.
5. La generació i custòdia de PDF, l'enviament AEAT, la sincronització WEB i SMTP es reintenten segons els runbooks dels seus propis workers, preservant el `UUID_FACTURA`.
6. Revalidar separat: `sif/scripts/verify-invoice-issue-preproduction.php UUID_FACTURA` és **read-only** en TEST/PRE, no emet res ni valida per si sol tota la compra WEB/REDSYS.
7. Documentar versió, entorn, flag config sanejada, tests, propietaris d'errors, resultat i decisió explícita GO/NO-GO a registre operatiu. Cap merge documental és un GO.

## 6. Dependències i límits

**Consumidors:** WEB/UC-014, PACK/GRUP UC-015/016/088, Redispatch Redsys UC-003, emissió manual/abans de cobrar UC-002/023/004, rectificació UC-005/074, lectura UC-007, registre/AEAT UC-008/009, PDF/QR UC-080, auditories econòmiques UC-086 i identitat/dades fiscals UC-087/128. Cada UC documenta el seu propi guard comercial i esquema additiu, sense redibuixar el nucli SIF complet.

**No verificat:** SQL/permissions de servidor, cron workers real, escenaris de concurrència PRE/PROD, document immutabilitzat real, transport AEAT, la declaració responsable publicada, dades migrades i les sessions reals d'Intranet. La lectura de codi no acredita ni nega per si sola cap desplegament.
