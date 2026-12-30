# UC-001 · Matriu de proves, acceptació i evidències per SHA

**Baselined:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`, consulta 29/10/2026. **Estat:** pla executable documentat, PREPARAT a [PR #1414](https://github.com/orgmeriemprismacat-del/verifactu/pull/1414); **no hi ha proves executades en aquesta auditoria**. Distingeix **test escrit**, **test executat per un SHA** i **acceptació en hosting**. No atribuir els PASS del 09–18/10 al commit actual.

## 1. Suites canòniques llegides a main

| Nivell | Ordre o fitxer | Abast acreditable si s'executa | Prerequisits / limitacions |
|---|---|---|---|
| No BD | `bash sif/tests/run-uc001-code-complete-no-db.sh` | Wrapper de política d'emissió, JS/lectors Intranet, guard MySQLi simulat, documents històrics i unitàries | PHP, Node, Python, bash; fixtures, sense hosting ni MySQL |
| Unitari | `php sif/tests/run-uc001-reviewed-tests.php --unit` | Validació payload, mapper preliminar, year, rols/policy, idempotència, proves estàtiques d'endpoint | `mb_strlen` obligatori; el test `InvoiceIssueHttpEndpointTest` comprova text font, NO HTTP real |
| Integració MySQL local | `php sif/tests/run-uc001-reviewed-tests.php --mysql` | `IssueInvoiceTest`, `InvoiceIssueContentionTest`, `InvoiceIssueSignedHttpTest` (PHP loopback), PDF recovery, audit, UC004 i altres | **Pot recrear BD de proves**; el runner usa `TestDatabase::fresh()` i bloqueig. NOMÉS sif_test* local protegit, mai hosting/producció |
| Boundary específic | `php sif/tests/run-uc001-issue-boundary.php` | Política genèrica: actor, REDSYS/UC004/rectificatives i AEAT natiu | Pura, NO prova HTTP |
| Històric | `bash intranet/tests/run-uc001-historical-documents.sh` | Lector documents, DOM, HTTP fixture amb permisos sintètics | NO demostra sessió del servidor ni bytes històrics reals |
| Guards legacy | `bash intranet/tests/run-uc007-legacy-relation-mysqli.sh` | NULL/0/buit/invàlids, fetch fail-closed, primera consulta SIF | Fakes, NO diagnosi de BD real #444 |
| Verificació sobre factura prova preexistent | `php sif/scripts/verify-invoice-issue-preproduction.php UUID_FACTURA` | Checks read-only factura/registre/cadena/cua/control/auditoria | Només `test/preproduction/preprod`, exigeix UUID existent autoritzat, no crea factures |

**Advertiments executables:** no executar un `--mysql` en entorn amb dades reals, ni `verify-invoice-issue-preproduction.php` sense entorn de test/pre confirmat. Aquest document no ha llançat cap d'aquestes ordres. El CLI read-only s'ha d'utilitzar només sobre una factura prèviament emesa per un escenari de prova autoritzat del canal.

## 2. Matriu requisit → acció → fitxer → expectativa → evidència → estat

| ID | Flux / cas límit | Prova escrita a main | Assert/criteri d'acceptació | Estat al tall |
|---|---|---|---|---|
| T001-01 | Mètode HTTP incorrecte | `InvoiceIssueSignedHttpTest` | GET → 405, no mutació fiscal | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-02 | Petició sense signatura / rol lector | `InvoiceIssueSignedHttpTest`, `InternalInvoiceIssueScopeResolverTest` | 401 / 403, cap factura | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-03 | Nonce HMAC reutilitzat | `InvoiceIssueSignedHttpTest`, `InternalApiAuthenticatorTest` | Mateix UUID HMAC → 409 i no facturació nova | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-04 | Petició vàlida | `InvoiceIssueSignedHttpTest`, `IssueInvoiceTest` | 200, 1 factura + 1 ALTA + 1 cua + 1 PDF job, actor servidor, PDF pendent | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-05 | Replay de la mateixa clau i payload amb UUID HMAC nou | `InvoiceIssueSignedHttpTest`, `IssueInvoiceTest` | 200, `idempotency_reused=true`, UUID/número iguals | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-06 | Mateixa key, payload diferent | `InvoiceIssueSignedHttpTest`, `PayloadIdempotencyValidatorTest` | 409, cap segona factura, número no consumit | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-07 | F3/R* / REDSYS / UC-004 per porta genèrica | `InternalInvoiceIssuePayloadPolicyTest`, `InvoicePayloadValidatorTest` | 422 o exclusió prevista per capa; `InvoiceService` compartit no queda trencat | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-08 | AEAT natiu del caller | `InternalInvoiceIssuePayloadPolicyTest`, `InvoicePayloadValidatorTest` | 422 abans d'emissió | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-09 | Inconsistència total/línies, float/subcèntims | `InvoicePayloadValidatorTest` | 422, sense arrodoniment fiscal silenciós | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-10 | Identificació fiscal i domicili | `InvoicePayloadValidatorTest`, `FiscalIssuerAddressSnapshotTest`, UC-087 | F1 sense dades obligatòries rebutjada; PDF/AEAT iguals a snapshot | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-11 | Exempció IVA sense causa o quota no-zero | `InvoicePayloadValidatorTest` | 422; aprovació fiscal d'E1–E8 segueix separada | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-12 | Any acadèmic vs fiscal, creuament 31/12 | `FiscalYearResolverTest`, `IssueInvoiceTest` | Any server Europe/Madrid, rollback en canvi d'any | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-13 | Dues connexions, mateixa clau | `InvoiceIssueContentionTest` | 1 factura, 1 registre, 1 cua, 1 PDF job, 1 seqüència, 1 cadena | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-14 | Concurrència amb payload canviat | `InvoiceIssueContentionTest` | segon comandament divergent rebutjat 409 | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-15 | Cobertura comercial per `uuid_operation` | `IssueInvoiceTest`, `CommercialCourseInstallmentInvoiceCoverageTest` | Font ja coberta → 409; excepte variants fraccionades expressament autoritzades | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-16 | Línia comercial d'altra operació/importe diferent | `IssueInvoiceTest` | Conflicte abans de comprometre graf fiscal | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-17 | Payment inicial / moviment i data explícits | `IssueInvoiceTest`, `PaymentPayloadValidatorTest` i suites UC-086 | CHARGE, alloc, UUID i import coherents; missing movement_date denegat | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-18 | Retry amb payment esborrat o divergent | `IssueInvoiceTest` / tests d'idempotència | 409, no recrear cobrament ni nova factura | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-19 | Hash i encadenament fiscal | `InvoiceIssuePreproductionVerificationTest`, `AeatIntegrityTest` | ALTA/control/cua/hash/ordre coherents, detecció de manipulacions | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-20 | PDF job i recuperació | `InvoicePdfJobRecoveryServiceTest`, `FiscalDocumentJobProcessorTest` | job idempotent, READY no es regenera, lease/retries i custòdia intacta | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-21 | Consulta UC-007 vs edició UC-005 | `run-uc001-code-complete-no-db.sh`, tests Intranet/UC-007 | Read-only no exigeix flag d'edició; mutadors legacy 410; dependències/pins efectius | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-22 | Marcadors històrics NULL/0/buit/invàlid i fallada MySQLi | `run-uc007-legacy-relation-mysqli.sh` | SIF primer, 409 si cobertura, 503 si corrupció/error, no silencis | TEST ESCRIT; EXECUCIÓ NO VERIFICADA |
| T001-23 | Postcommit WEB, AEAT i notificació | Suites de projecció/AEAT/UC-014/019 | Reintentar outbox/worker i mai reemetre factura | DEPENDÈNCIA COMPARTIDA; NO CERTIFICADA AQUÍ |
| T001-24 | Preparació i acceptació per entorn | `verify-invoice-issue-preproduction.php` i preflight | Resultat per SHA, registre real de prova, evidència/sense dades personals, decisió formal | SENSE EVIDÈNCIA D'EXECUCIÓ AQUEST TALL |

Els tests `InvoiceIssueSignedHttpTest` i `InvoiceIssueContentionTest` són exercicis amb **MySQL sintètic local / PHP loopback** segons el seu codi. Que existeixin no demostra que s'hagin executat al HEAD actual; no inventar PASS ni totals d'asserts.

### Reconciliació posterior: inventari exacte i accés al servidor (02/11)

Els resultats d'aquesta matriu són un **pla**, no execució. Per evitar interpretacions errònies, els controls s'han ampliat amb [65 — inventari de 89 mètodes `test*` en 11 fitxers](65-inventari-tests-exacts-i-buits-de-cobertura-2026-11-02.md), que distingeix test de lectura de font, HTTP loopback, MySQL sintètic i readback en PRE. L'operador de PrisMa sense SSH té el [64 — protocol de validació sense exposar CLI per HTTP](64-protocol-acceptacio-sense-ssh-i-evidencies-2026-11-02.md).

**Alerta operativa:** el runner `--mysql` crida `TestDatabase::fresh()`, que pot executar migracions/seed i truncar dades d'un esquema **sintètic** `sif_test*` local: **no executar a DEV/PRE/PROD**. Els verificadors `preflight-invoice-issue.php` i `verify-invoice-issue-preproduction.php UUID_FACTURA` són **només CLI**, el segon limita entorns a TEST/PRE i necessita `proc_open` per al subprocess preflight. **La sintaxi i renderització dels 9 Mermaid es va verificar de debò**, segons [63](63-evidencia-render-mermaid-2026-11-02.md), però no tanca cap gate funcional.

## 3. Gates de publicació

| Gate | Requisit | Resultat d'aquesta auditoria |
|---|---|---|
| G0 Documentació/decisions | Contracte, estat PR i fonts reconciliats | PREPARAT a PR #1414, manca integració i revisió final |
| G1 Sintaxi/no-DB | Wrapper UC001 verd en checkout exacte | NO EXECUTAT |
| G2 MySQL local | Suite unit + mysql sintètica, bloqueig d'idempotència, nombre registre únic | NO EXECUTAT |
| G3 HTTP i permisos | POST HMAC real, rol, anti-replay, errors, fallades transport | NO EXECUTAT |
| G4 Fiscal/document | snapshot/QR/PDF, cadenes i worker amb reintents; mode SIF | NO EXECUTAT |
| G5 DEV/PRE | Entorns reals, DDL i dades conciliades, proves de compra CURS i cobrament | NO VERIFICABLE AQUEST TALL |
| G6 Declaració i release | Versió declarada, classificació normativa, signatura i aprovació formal | PENDENT EN DOSSIER GLOBAL |

Un gate verificador de preproducció **només lectura** no substitueix la prova d'emissió real de test ni el transport AEAT. Seguretat HMAC, disponibilitat de workers i permisos de dades s'han de provar en el canal desplegat.

### Addenda de cobertura compartida i CI contrastada (02/11)

La taula de T001-18/19 i el pla de validació d'ACK han estat contextualitzats al [65](65-inventari-tests-exacts-i-buits-de-cobertura-2026-11-02.md): els scripts `run-uc020b-commit-acknowledgement-offline.php`, `run-uc002-postcommit-ack-guard-offline.php` i `PaymentActionReconciliationTest.php` aporten cobertura **parcial** de l'ACK incert/conciliació, però **no** substitueixen el test de `issueInvoice` després de pèrdua d'ACK. La PR #1414 té un workflow amb `failure` ([run 41404049642](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/41404049642)), `steps=[]`, logs 404 i cap artefacte. **No atribuir la fallada al PHP ni donar-la per superada.** La prova de facturació i un CI verificable resten pendents.

### Evidència dirigida executada el 02/11 — TransactionRunner

El [document 65](65-inventari-tests-exacts-i-buits-de-cobertura-2026-11-02.md) incorpora l'execució **real** de quatre suites originals: `TransactionRunnerFailureTest.php` (**5/5 PASS**), `TransactionRunnerTest.php` (**6/6 PASS**), `PayloadIdempotencyValidatorTest.php` (**5/5 PASS**) i `InternalInvoiceIssueScopeResolverTest.php` (**3/3 PASS**), per tant **19/19 PASS**, amb **PHP 8.4.24**, exit 0 i `git hash-object` coincident amb cinc blobs GitHub de `main@dd9fb575890413e0dae155faa0a2c60c76aef890`. Els onze casos cobreixen begin/commit fallits, excepció després de durabilitat possible, rollback i cap segon callback. La prova usa **dobles de PDO, cap BD**. Els gates de la taula següent són els del **runner de conjunt** i de l'entorn, que **no** s'han executat: aquest PASS és una evidència unitària dirigida independent, no un PASS de G2/G3 o E2E.

## 4. Plantilla per registrar evidències reproduïbles

Per a cada test o conjunt de proves, versionar en `documentacio/05-proves-i-evidencies/` o carpeta d'evidències acceptada pel repo un registre **sanejat** que contingui:

~~~json
{
  "uc": "UC-001",
  "sha_tested": "<SHA_COMPLET_REAL>",
  "branch_or_release": "<REF>",
  "environment": "<LOCAL_SINTETIC|TEST|PRE>",
  "datetime_utc": "<ISO8601>",
  "command_or_http_case": "<COMANDA_EXACTA_SENSE_SECRETS>",
  "php_version": "<VERSIO_REAL>",
  "database_schema_migration_manifest": "<REF_DDL_VERIFICAT>",
  "result": "<PASS|FAIL|BLOCKED|NOT_RUN>",
  "assertions_passed": null,
  "assertions_failed": null,
  "exit_code": null,
  "log_path_or_run_url": "<ENLLAC_VERIFICAT>",
  "fixtures": "<SINTETIQUES_I_SANEJADES>",
  "limitations": ["<LIMITS_REALS>"]
}
~~~

No incloure NIF/DNI reals, secrets HMAC, URL de custòdia ni bytes PDF sensibles. Un valor `null` significa encara no recollit, **no zero errors**. No enregistrar `PASS` sense output/exit code. Si la suite falla per runner sense passos/mbstring/BD, classificar **BLOCKED/INFRASTRUCTURE**, no «regressió de codi» sense prova.

## 5. Criteri de tancament documental

La fitxa 53, contracte 54, matriu fiscal 55, UML 56 i aquesta matriu han d'estar revisats, coherents i integrats a main; els blocs de dades i seguretat requereixen contrast amb les migracions finals. La documentació ha d'indicar quines proves estan escrites vs executades i per quin SHA.

**No es pot declarar DOCUMENTACIÓ COMPLETA per haver creat els documents** si queda una contradicció amb el codi actual, un diagrama físicament incorrecte, una especificació sense propietari o una evidència de compliment necessària sense vincular. Aquest criteri és independent de la completitud de codi i del GO de desplegament.
