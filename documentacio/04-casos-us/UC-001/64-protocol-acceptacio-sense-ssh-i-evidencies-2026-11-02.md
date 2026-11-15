# UC-001 · Protocol d'acceptació i evidències sense SSH (02/11/2026)

**Finalitat:** tancar la **documentació de com s'ha de validar** UC-001 en els entorns reals de PrisMa sense confondre SQL consultiu, suites destructives, emissors fiscals, preflight i verificació a posteriori. **Tall inspeccionat:** `main@dd9fb575890413e0dae155faa0a2c60c76aef890`. **Estat d'aquest document:** redactat i contrastat **estàticament amb scripts GitHub**, no executat en entorn ni aprovat com a ordre de desplegament. Aquest protocol no autoritza API/SQL/PDF en producció ni canvis d'hosting. Complementa [57 — proves i gates](57-matriu-proves-i-acceptacio-2026-10-29.md), [62 — revalidació de main](62-revalidacio-main-2026-11-02.md) i [63 — prova real de Mermaid](63-evidencia-render-mermaid-2026-11-02.md).

## 1. Context i restriccions dels entorns

PrisMa treballa principalment amb **FTP i administració web**; l'operadora no disposa de shell/SSH habitual al hosting. Per tant, haver penjat un script CLI a `pay-dev.prisma.cat` **no** implica que es pugui executar en aquell servidor. No obrir per això cap script de manteniment/diagnosi fiscal mitjançant una URL pública, cron HTTP sense autenticació o un `shell_exec` exposat dins del DocumentRoot.

| Entorn | BD SIF | BD Intranet | Restriccions i tipus de proves |
|---|---|---|---|
| TEST local sintètic | `sif_test*` a localhost, estrictament aïllada | Fixtures/fakes | Execució destructiva de la suite només aquí, després de verificar host i DSN |
| DEV | `sif_dev` | `intra_dev` | Diagnosi i smoke no destructiu; **no** córrer `TestDatabase::fresh()` |
| PRE | `sif_pre` | `intra_pre` | Validació de prestacions, HTTP i fiscalització TEST/PRE autoritzada, sempre amb dades de prova |
| PROD | `factures` | `intranet_prisma` | Fora de les proves destructives; només operació formalment aprovada |

**Topologia Intranet real:** DEV = `https://intranet-pre.prisma.cat/intranet-dev/`; PRE = `https://intranet-pre.prisma.cat/intranet-pre/`; les dades de cada instal·lació/BD han d'estar segregades encara que comparteixin host. Les URL són de navegació, no credencials. [Decisió d'entorn](https://github.com/orgmeriemprismacat-del/verifactu/blob/main/00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md).

## 2. Eines reals versionades: execució, efectes i requisits

| Eina | Interfície real comprovada | Fa canvis? | Requisits / ús segur |
|---|---|---|---|
| [`sif/tests/run-uc001-code-complete-no-db.sh`](../../../sif/tests/run-uc001-code-complete-no-db.sh) | Bash CLI | No fiscal/BD segons contracte de fixtures, però genera processos i dades locals sintètiques | PHP, Node, Python i bash; no prova servidor |
| [`sif/tests/run-uc001-reviewed-tests.php --unit`](../../../sif/tests/run-uc001-reviewed-tests.php) | PHP CLI | No BD en el mode unitari | Necessita `mb_strlen`; els asserts HTTP d'una unit són estàtics |
| [`sif/tests/run-uc001-reviewed-tests.php --mysql`](../../../sif/tests/run-uc001-reviewed-tests.php) | PHP CLI | **SÍ: aplica migracions, seed i TRUNCATE en BD sintètica local** | `TestDatabase::fresh()`; `SIF_ENV=test`, host `localhost/127.0.0.1`, `dbname=sif_test*` i verificació de `SELECT DATABASE()` |
| [`sif/scripts/preflight-invoice-issue.php`](../../../sif/scripts/preflight-invoice-issue.php) | **PHP CLI obligatori**, amb JSON resultat | Consultes de configuració i esquema, no emissió; no substitueix inspecció completa de columnes | Requereix accés a runtime i BD de l'entorn seleccionat; **no és endpoint HTTP** |
| [`sif/scripts/verify-invoice-issue-preproduction.php UUID_FACTURA`](../../../sif/scripts/verify-invoice-issue-preproduction.php) | **PHP CLI obligatori**, `UUID_FACTURA` existent | Consultes de només lectura / verificació; no crea factura | Només `test`, `preproduction` o `preprod`, necessita `proc_open` per cridar el preflight com a subprocessos |
| [`sif/scripts/go-no-go-preproduction.php`](../../../sif/scripts/go-no-go-preproduction.php) | Script de gates de release global | Inspeccionar explícitament el runtime abans d'utilitzar-lo; no usar-lo com una ordre de desplegament | Tractar checks UC-001 i globals separadament; no assumir PASS per presència del fitxer |
| [`MigrationRunner::inspect()`](../../../sif/src/Database/MigrationRunner.php) | Mètode PHP read-only que consulta esquema i ledger | No aplica DDL en `inspect()`; `migrate()` **SÍ** | Consulta del manifest complet `sif_schema_migration`, hashes i part dels invariants d'esquema |

**No confondre:** el **preflight** comprova entre d'altres que existeixen les taules `internal_api_request`, `sif_audit_event`, `operational_event`, `factura`, línies, registre/control, seqüència/cadena, `fiscal_queue`, `fact_rels`, `commercial_operation`, les seves línies, `operation_line_invoice_link`, `payment_transaction` i `payment_allocation`. **No** verifica per si sol cada columna, índex, FK ni el SHA del ledger; l'auditoria de migracions és un gate separat.

**Regles específiques de PRE:** `preflight-invoice-issue.php` exigeix a PRE/PROD identitat completa del sistema AEAT i `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` i `SIF_UC007_QUERY_ENABLED` actius de forma coherent. En tots els entorns comprova OpenSSL, key-id/secret/rols HMAC, camps de l'emissor requerits pel PDF i connectivitat SIF. Una flag activada localment **no autoritza activació en un servidor real**.

**Punt crític:** `TestDatabase::fresh()` crida `MigrationRunner::migrate()` i després `TRUNCATE TABLE` en taules de l'esquema sintètic; la limitació a `sif_test*` és un guard de codi que **no** justifica executar la suite en una BD compartida accidentalment mal configurada. Confirmar l'aïllament abans de qualsevol prova destructiva, no copiar credencials de DEV/PRE a una suite local.

## 3. Matriu de passos segura i tancament de cada gate

| Gate | Condició prèvia | Acció autoritzable per l'operador | PASS acreditable | Si no es pot executar |
|---|---|---|---|---|
| G-DOC | PR #1414 i SHA fixat | Revisar 51–64 i fonts/diff; render 9 Mermaid segons [63](63-evidencia-render-mermaid-2026-11-02.md) | Sintaxi/render documentals, no funcionalitat | Registrar PENDENT, no inventar PASS |
| G-CONF | Entorn i secrets instal·lats de manera privada | Sol·licitar output sanejat del preflight **per CLI de personal autoritzat** | Booleans del preflight, exit code i entorn/versió | **BLOCKED — NO CLI**, no exposar preflight per HTTP |
| G-SCHEMA | SELECT a BD correcta, permisos i schema conegut | Consultes `information_schema` de [59](59-bd-migracions-i-traçabilitat-2026-10-29.md), [61](61-ordre-migracions-i-gates-outbox-2026-10-29.md) i ledger SHA per fitxer | Llista completa compatible de taules/columnes/FK/versions | **PENDENT**, mai aplicar una migració «per provar» |
| G-UNIT | Checkout local i dependències sintètiques | Suite no-BD i `--unit`; capturar stdout/exit | Resultats del SHA executat | INFRA BLOCKED si falta `mbstring` o runtime |
| G-MYSQL | **BD sintètica dedicada `sif_test*` a localhost**, permís explícit per netejar-la | `--mysql` local amb entorn `SIF_ENV=test` | Nombre asserts i tests, runner i DB versionats | **NO EXECUTAR** contra DEV/PRE/PROD |
| G-HTTP | Endpoint PRE de test/secret i actor fictici autoritzats | Test servidor-a-servidor HMAC i rol, nonce nou, mateixa key en replay | 405/401/403/422/409/200, UUID/seq únics i traça | PENDENT si Redsys/host/HMAC no estan configurats |
| G-READBACK | Factura **de prova** real existent, entorn PRE/TEST i via CLI autoritzada | Verificador read-only, recull flags sanitaris | 1 ALTA, 1 cua, 1 control, hash enllaçat, audit i any/número coherents | **BLOCKED — NO CLI**; no publicar un endpoint ad hoc |
| G-WORKERS | Credencials i modes de prova aprovats | Proves dels workers AEAT/QR/PDF amb plans i logs propis UC-008/009/080 | ACK de transport i document custodiat sense duplicar | No atribuir el resultat a UC-001 si no hi ha prova |
| G-RELEASE | Decisions de negoci i fiscal, backup i aprovació formal | Acta GO/NO-GO per SHA i entorn, només després de gates | Aprovació explícita i evidència conservada | **NO-GO** si hi ha gates obligatoris oberts |

**Ordre temporal recomanat:** documentació → local no-BD → local MySQL sintètic → revisar esquema/config real per lectura → HTTP TEST/PRE → verificador de factura de prova → workers/QR/AEAT → acta. No hi ha una ordre implícita de desplegar pel fet d'haver arribat a la darrera fila.

## 4. Com obtenir evidència amb el hosting quan no hi ha SSH

La via preferible és un **operador autoritzat de hosting** (o una consola d'administració privada realment disponible) que executi els scripts CLI existents sota el mateix runtime i amb els secrets del servidor ja configurats, i retorni només els **JSON/booleans i codis de sortida sanejats**, sense imprimir credencials. Cal confirmar si el hosting permet `proc_open` i accés a la BD des d'aquell runtime; sense aquests prerequisits, el verificador no es pot declarar executat.

**Alternativa parcial** quan no hi ha cap execució CLI permesa: consultes **SELECT** de només lectura a `information_schema` via una eina administrativa existent, per acreditar esquema/ledger, i proves HTTP HMAC amb client autoritzat. **Això no equival** a executar els verificadors de hash/chain de PRE ni a superar G-READBACK.

No proposar: un `verify.php` o `preflight.php` afegit a `public/`, un endpoint temporal que accepti un UUID/SQL arbitrari, exposar en un navegador el JSON de preflight o moure `runtime-secrets.ini` al webroot. Aquestes solucions canvien la superfície de seguretat d'un SIF i requereixen un projecte separat d'accés segur, no aquesta PR de documentació.

## 5. Evidència que s'ha de registrar exactament

**Identitat:** `main_sha`, `sif_release_sha`, `commit_doc_sha`, `SIF_ENV` no sensible, data/hora UTC, BD esperada i BD real anonimitzada, PHP i MySQL versions. **Procés:** comanda o cas HTTP, rol/canal de test, exit status, mètodes invocats i hash dels logs. **Fiscal:** només UUID sintètic/de prova, valors derivats sanititzats (`invoice_present`, `single_alta_record_present`, `single_fiscal_queue_item_present`, `single_alta_control_present`, `fiscal_snapshot_hash_valid`, `internal_fiscal_hash_valid`, `previous_fiscal_hash_link_valid`, `queue_payload_matches_immutable_record`) i estat real de worker en l'entorn autoritzat. **Aprovació:** qui valida, què falta, decisions d'ajornament o de NO-GO i vincles a prova íntegra custodiada.

**Privacitat:** `preflight-invoice-issue.php` pot incloure `errors.sif_database` de l'excepció; **no publicar el JSON brut** sense revisar-lo. El verificador aplica una rutina `sanitizeEvidence` per eliminar camps amb noms de secrets/NIF/email/billing, però **la sortida encara pot contenir UUID, número, ordre fiscal i correlació** i s'ha de limitar a l'entorn de QA. El SIF no necessita cap NIF real ni cap PDF amb dades personals a GitHub per acreditar aquest flux.

### Registre de compliment parcial real del G-UNIT (02/11)

S'han executat **19/19 PASS** de quatre suites unitàries originals (`TransactionRunnerFailureTest.php`, `TransactionRunnerTest.php`, `PayloadIdempotencyValidatorTest.php` i `InternalInvoiceIssueScopeResolverTest.php`) en un directori efímer local, amb `PHP 8.4.24` i exactament els **deu blobs GitHub** de fonts, interfície, asserts i els quatre tests, verificats mitjançant `git hash-object`; evidència detallada a [65](65-inventari-tests-exacts-i-buits-de-cobertura-2026-11-02.md). És una excepció concreta a l'afirmació històrica «G-UNIT no executat» d'aquesta fotografia inicial: **G-UNIT PARCIAL**, perquè el runner global UC-001 (que exigeix `mb_strlen`/mbstring, absent al runtime d'aquesta execució) **no** s'ha executat. La suite MySQL/destructiva continua NO EXECUTADA; no s'ha tocat cap BD ni cap entorn remot.

## 6. Estat real d'aquesta auditoria i criteri de finalització

- **Documentació del procediment:** PREPARADA, basada en scripts existents i en els controls de la base `main@dd9fb575890413e0dae155faa0a2c60c76aef890`.
- **G-DOC Mermaid:** PASS documentat a 63; la semàntica de les relacions dependents de BD real continua pendent.
- **G-UNIT/G-MYSQL/G-CONF/G-HTTP/G-READBACK/G-WORKERS:** **NO EXECUTATS AQUÍ**, no es poden substituir per una llista d'ordres o per haver carregat codi via FTP.
- **G-RELEASE:** PENDENT d'acceptació, NO-GO de desplegament no derivat únicament de la documentació.

Aquest protocol no executa SQL, no modifica factures, no recarrega tokens ni activa AEAT/SMTP. El material pendent que depèn del hosting és un **bloqueig d'evidència d'entorn**, no un defecte de documentació que es pugui declarar resolt escrivint més prosa.
