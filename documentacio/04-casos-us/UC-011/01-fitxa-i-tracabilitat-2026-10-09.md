# UC-011 — Fitxa funcional, inventari executiu i traçabilitat (09/10/2026)

<!-- functional-review-139:2026-10-16 -->
> **Revisió funcional parcial 16/10/2026 · UC-011.** La importació històrica ha de conservar l'origen i el tractament NO_VERIFACTU del builder, sense convertir la consulta d'un document antic en emissió nova.
> [Contrast, UML, fonts i criteri específic](revisio-funcional-2026-10-16.md). Tall `5693958af0e6f79311f35b75797d9f0b5db231cd`; no certifica totes les afirmacions de la fitxa ni proves/producció. Els estats antics es conserven com a antecedents del seu tall.
<!-- /functional-review-139 -->

## Addenda funcional i traçabilitat — 10/10/2026

**Tall vigent:** `main@b0e78ccddde6be4e216fa4e75a60441e480bd65e`, amb canvi candidat `#338@f230c15551d81e39cec0e878aa3b82052433aebf` **no integrat**. Les referències antigues a la PR #222 més avall corresponen al tall anterior. **PRODUCCIÓ NO VERIFICADA; NO-GO PROD**.

| Acció | Actor/canal | Origen → mètode o fitxer | Dades i dependències | Estat i evidència | UML |
|---|---|---|---|---|---|
| A-12 revisada: reclamar origen `legacy_id` | Operador CLI no-production | `HistoricalInvoiceMigrationService::importHistoricalInvoice` → `assertLegacySourceBinding` → `reconcileLegacyIdentity`; `HistoricalInvoiceLegacyCoverageRepository::findClaim/claim` | `fact_rels` exactament una `HISTORIC_WEB_FACTURES/HISTORIC_LINK`; `historical_invoice_legacy_coverage` (`SOURCE_TYPE`,`SOURCE_ID`,`UUID_FACTURA`,`IDEMPOTENCY_KEY`) amb tres UNIQUE | **IMPLEMENTAT només #338**; 16 proves d'integració definides, **NO EXECUTADES MySQL** | U-09/U-10 |
| A-16: preflight d'integritat del backfill | Operador tècnic CLI no-production | `sif/scripts/preflight-uc011-legacy-coverage.php` → `HistoricalInvoiceLegacyCoveragePreflight::inspect` | SELECT read-only de `fact_rels`, `factura`, ledger i claims; estats `NOT_APPLIED`, `APPLIED`, `LEDGER_HASH_MISMATCH`, `PARTIAL_TABLE_WITHOUT_LEDGER`, `LEDGER_WITHOUT_TABLE` | **IMPLEMENTAT només #338**; 9/9 proves locals simulades registrades anteriorment, **no prova SQL/MySQL** | U-09/U-11 |
| A-17: migració excepcional amb gate | Administrador migracions, CLI entorn controlat | `MigrationRunner::migrate` → `HistoricalInvoiceLegacyCoveragePreflight::inspect` només abans del fitxer UC-011 | ledger `sif_schema_migration`; migració de claims i backfill; DDL MySQL amb commit implícit | **IMPLEMENTAT només #338**; 4/4 proves de gate amb PDO simulada i 8/8 contracte SQL reportades, **NO EXECUTAT MySQL ni CI** | U-10/U-11 |

**Fitxers principals comprovats i SHA de blob:** `sif/src/Service/HistoricalInvoiceMigrationService.php` main `3a30f77e19b0f675ba2eb774ae186036e3cdfc07` / #338 `e9a7c8d87b3e00212fa3740d75671955d331363c` (mètodes `importHistoricalInvoice` ~36–51, `assertLegacySourceBinding` ~58–116 i `reconcileLegacyIdentity` ~120–155); `sif/src/Database/MigrationRunner.php` main `fdb678ee862188e634e833ae2e7b6e949045c460` / #338 `d896ab8be5ddc173bd3e8696d013a5420e3c763b` (gate de `migrate`, ~41–55); `sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php` #338 `4501cb6a259510c1590e53a44774970542340f3b` (`inspect`, ~12–145); `sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql` #338 `60f5281411f27442afe8833560b9d01886fac6db`.

**Criteris d'acceptació d'A-12/A-16/A-17:** (1) detectar origen nul, repetit, orfe, ambigu o sense `fact_rels` històrica; (2) confirmar una sola factura/UUID/clau per origen i rebutjar divergències amb 409 + rollback; (3) preflight net i ledger SHA coherent abans de DDL; (4) demostrar backfill, recuperació de DDL parcial, concurrència i reintents sobre MySQL 8 descartable; (5) regressió de `MigrationRunner`, E_FACT i UC-004/007/010; (6) evidència de CI efectiva amb passos; (7) registre d'evidències de preproducció i aprovació fiscal. **Tots els criteris runtime MySQL/preproducció encara PENDENTS.**

**No són funcions noves d'UI:** cap pàgina, modal, botó, JS ni endpoint HTTP d'importació UC-011 a #338. `original/` segueix immutable i la consulta intranet SIF-first continua governada per altres UC. CSRF no aplica al CLI; l'autorització forta del futur canal productiu només existeix com a candidata separada #222.

**Distinció formal (10/10):** DOCUMENTAT (aquest addendum i fitxa prèvia); IMPLEMENTAT (#338, només branca); PROVAT (9+4+8 proves sense MySQL registrades a #338 en tall anterior); VERIFICAT (font i SHA GitHub, coherència estàtica); DESPLEGAT (NO VERIFICAT); PENDENT (MySQL, CI, preproducció, custòdia original real, autorització release, lot reconciliat).

---


**Tall:** `main@f237ad44d5728f9ee6a0f530fe60087fd363307b` amb contrast PR #222 (`25dc437a2fd91dfa2630fb18ac0480fd6db48154`). **Estat: documentat parcial, desenvolupament productiu candidat, acceptació NO VERIFICADA.** Complementa [l'auditoria de fonts](00-auditoria-contrastada-2026-10-09.md), no substitueix les evidències de runtime.

## Identitat, actors i objectiu

- **Títol:** UC-011 — Importar factura històrica sense reemetre-la.
- **Actor principal a main:** operador tècnic o procés **CLI no productiu** amb accés autoritzat al fitxer JSON i a la BD SIF, sense endpoint públic.
- **Actors secundaris:** responsable fiscal/operatiu que aprova lot i evidència (FINAL; el gate està implementat només al PR #222), sistema legacy `web.factures`, operador de custòdia documental, serveis de consulta SIF i intranet.
- **Objectiu:** preservar identitat, número visible, data, receptor, línies, totals, fiscalitat coneguda i relacions de factures ja emeses. `HISTORICAL`, `NO_VERIFACTU`, `MIGRACIO`, sense emissió ni pagament nou.
- **Fora d'abast:** generar factura retrospectiva AEAT, reenviar registre fiscal, crear cobrament artificial, activar producció automàticament, suport multiemissor transversal sense canvi d'esquema.

## Precondicions, autorització i postcondicions

**main / implementat:** `PHP_SAPI=cli`; `SIF_ENV` diferent de `prod/production` per preview i process; JSON vàlid; número visible, data d'emissió, receptor, totals i línies vàlids; coherència sèrie/any/seqüència/tipus; DB disponible. Process obre transacció, comprova número i `fiscal_sequence`; cerca clau idempotent sota lock, inserta o reutilitza; preserva `E_FACT` i audita. La clau igual amb hash material diferent és conflicte, no reús silenciós.

**FINAL / només #222:** procedència `HISTORIC_WEB_FACTURES + legacy_id` unívoca, emissor configurat únic, preflight per candidat amb idempotència exacta, document privat amb bytes i hash comprovat, autorització actor/rol/release/lot amb HMAC i anti-replay, resultat `sif_pre` aprovat i *production gate* explícit. Tota manca ha de fallar tancada.

**Postcondició èxit:** a `factura` i `factura_linia` consta l'històric; a `fact_rels` l'origen; a `factura_documents` hi pot haver metadada opcional; els esdeveniments `operational_event` i `sif_audit_event` registren l'operació; resposta amb UUID, número, estat AEAT i correlació. **No** escriu `factura_registres`, `fiscal_queue`, `payment_transaction` ni `payment_allocation`; no modifica `fiscal_sequence` ni `fiscal_chain_state`.

**Excepcions i alternatives:** JSON no vàlid o dades incompletes → error; número ocupat per altra identitat o per davant del checkpoint fiscal → conflicte; reintent exactament equivalent → reutilització; mateix idempotency key i payload material divergent → conflicte; relacions `E_FACT` incompletes/atribuïdes a altra factura → error i rollback; preflight sense decisió de coexistència → fail-closed. Els codis HTTP 409/422 en CLI provenen d'excepcions de domini, no d'una ruta HTTP de migració.

## Inventari per superfície i acció

| ID | Pàgina/canal i acció | Codi / mètode | Escriptura / consulta | Estat |
|---|---|---|---|---|
| A-01 | CLI preview, carregar JSON i validar | `sif/scripts/preview-historical-invoice-migration.php:16–25`; `HistoricalInvoicePayloadBuilder::build` | Validació, sense DB ni preflight transaccional | **main** |
| A-02 | CLI process, importar o reuse | `sif/scripts/process-historical-invoice-migration.php:18–45`; `HistoricalInvoiceMigrationService::importHistoricalInvoice:35–46` | `factura`, línies, relacions, audit + transacció | **main**, NO PROD |
| A-03 | Idempotència / fiscal_sequence | `HistoricalInvoiceMigrationRepository::findByIdempotencyKey:50–61`; `HistoricalInvoiceMigrationPreflight::assertSafe:9–59` | SELECT FOR UPDATE; número fiscal i hash material | **main** |
| A-04 | Legacy `E_FACT` | `HistoricalInvoiceMigrationService::reconcileBeforePaymentCoverage:48–116` | `invoice_before_payment_coverage` per origen INSCRIPCIO/ORIGIN | **main**, comportament E2E pendent |
| A-05 | Inventari read-only del llegat | `sif/scripts/inventory-historical-invoices.php`; `HistoricalInvoiceInventoryService::inventory:11+` | SELECT `web.factures` + SIF, agregats, divergències | **main**, lot real pendent |
| A-06 | Preflight de lot i cut-over | `sif/scripts/preflight-historical-invoices.php:56–99` | Checks read-only, `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` i `SIF_UC007_QUERY_ENABLED` | **main**, entorn pendent |
| A-07 | Custòdia d'original privat | `sif/scripts/custody-historical-invoice-document.php`; `HistoricalInvoiceDocumentCustodyService::custody:39+` | Storage privat + evidència/document metadata | **main** no-production; PROD candidat #222 |
| A-08 | Guard mutuació legacy | `intranet/SifLegacyInvoiceMutationGuard.php:12+,204+` | Consulta SIF, 409/503 en condicions previstes | **main**, servei compartit |
| A-09 | `/alumnes/factura/`: cercar/consultar | `codi-drive/intranet-actual/js/alumnes-factura.js:245–283` via `alumnes/sifFactures.php` | Consulta UC-007 SIF-first / fallback; **no executa UC-011** | CÒPIA CONTRAST, NO PROD |
| A-10 | Formulari factura: guardar | `original/intranet/js/alumnes-factura.js:360–380` → `original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php:17–28` | Mutació legacy via GET | **ORIGINAL**, no acreditar desplegament |
| A-11 | Modal anul·lació | `original/intranet/ajax/alumnes/anularFactura_Factures.php:17–20` | Mutació legacy via GET | **ORIGINAL**, no acreditar desplegament |
| A-12 | Claim `legacy_id` | `HistoricalInvoiceLegacyCoverageRepository::claim/findClaim`; migració `historical_invoice_legacy_coverage` | UNIQUE (SOURCE_TYPE, SOURCE_ID) i FK a `factura` | **només #222** |
| A-13 | Preflight per candidat | `HistoricalInvoiceCandidatePreflightService::check`; factory builder emissor | Contrasta idempotència, font, `E_FACT`, emissor | **només #222** |
| A-14 | Importació productiva | CLI process candidat + `InternalApiAuthenticator`, `HistoricalInvoicePreflightEvidenceVerifier`, `HistoricalInvoiceProductionGate` | Preflight SHA-256, actor/rol signat, anti-replay, release/lot | **només #222**, deshabilitat per defecte |
| A-15 | Reconciliació material i custòdia governada | `HistoricalInvoiceMaterialEvidenceVerifier`; `HistoricalInvoiceReconciliationEvidenceVerifier`; `HistoricalInvoiceCustodyProductionGate` | Inventari material/bytes originals i prova `fully_reconciled` | **només #222**, evidència real pendent |

**Cap formulari, modal ni JS nou d'importació al navegador** està justificat. La pantalla d'intranet és **upstream / consulta / cut-over**; les seves accions d'edició pertanyen al govern de factures llegades i altres UC, no al procés CLI d'UC-011.

## Taules i coherència transaccional

- **Font:** `web.factures` (via `ConnectionFactory::makeLegacy`); camps `id, factura_relacionada, TIPUS, any, ordre, num, data, import, E_FACT` entre altres (SELECT a `HistoricalInvoiceInventoryService:22+`).
- **Destí principal:** `factura` (inclou `UUID_FACTURA, IDEMPOTENCY_KEY, IDEMPOTENCY_PAYLOAD_HASH, NUM_VISIBLE, ESTAT_FACTURA, ESTAT_AEAT`), `factura_linia`, `fact_rels`, `factura_documents` opcional.
- **Proveniència / cobertura:** `invoice_before_payment_coverage` per E_FACT ja existent a `main`; `historical_invoice_legacy_coverage` (nova, només #222) amb UNIQUE `SOURCE_TYPE + SOURCE_ID`, `UUID_FACTURA` i `IDEMPOTENCY_KEY`. Backfill incompatible ha de fallar i requerir conciliació; no esborrar conflictes silenciosament.
- **Traça:** `operational_event`, `sif_audit_event` dins la transacció (segons `HistoricalInvoiceMigrationService::appendAudit`).
- **Exclusions:** no crear registre AEAT, no tocar `fiscal_chain_state`, `fiscal_sequence`, `fiscal_queue` ni escriure ledger de pagaments.

## Matriu traçabilitat UC → acció → fitxer → dades → diagrama → prova

| Acció | Estat a main / #222 | Fitxer principal | Dades/contracte | UML | Prova disponible (execució en aquest tall) |
|---|---|---|---|---|---|
| A-01 | Implementat / millorats #222 | `preview-historical-invoice-migration.php` | normalització, data, imports | U-01 / U-02 | `HistoricalInvoiceMigrationPreviewScriptTest` (**NO EXECUTADA**) |
| A-02 | Implementat / complement #222 | `HistoricalInvoiceMigrationService.php` | insert/reuse + audit | U-01 / U-03 | `HistoricalInvoiceMigrationServiceTest` (**NO EXECUTADA**) |
| A-03 | Implementat / complement #222 | `MigrationRepository.php`, `MigrationPreflight.php` | locks / key / fiscal_sequence | U-02 / U-03 | `HistoricalInvoiceMigrationGovernanceTest` (**NO EXECUTADA**) |
| A-04 | Implementat / reforç #222 | `MigrationService.php` | `invoice_before_payment_coverage` | U-03 | `HistoricalInvoiceMigrationServiceTest` (**NO EXECUTADA**) |
| A-05/A-06 | Implementat / més checks #222 | `InventoryService.php`, `preflight-historical-invoices.php` | read-only source/claim/docs | U-04 | `HistoricalInvoiceInventoryServiceTest`, `HistoricalInvoicePreflightScriptTest` (**NO EXECUTADES**) |
| A-07 | Implementat no-prod / gate només #222 | `HistoricalInvoiceDocumentCustodyService.php` | originals, hash, storage | U-05 | `HistoricalInvoiceDocumentCustodyServiceTest` (**NO EXECUTADA**) |
| A-08/A-09 | Guard main / estat PROD desconegut | `SifLegacyInvoiceMutationGuard.php`, JS `alumnes-factura.js` | consulta SIF, cut-over | U-06 | `HistoricalInvoiceLegacyCutoverGuardTest` (**NO EXECUTADA**) |
| A-10/A-11 | ORIGINAL | endpoints GET | `web.factures` | U-06 | Sense test runtime verificat |
| A-12/A-13 | Només PR #222 | `HistoricalInvoiceLegacyCoverageRepository.php`, `CandidatePreflightService.php` | claim/unicitat + preflight per candidat | U-07 | `HistoricalInvoicePreflightLegacySourceBindingTest` (**NO EXECUTADA**) |
| A-14 | Només PR #222 | `ProductionGate.php`, `PreflightEvidenceVerifier.php` | HMAC/rol/gate/sha | U-07 | `HistoricalInvoiceProductionCliTest` (**NO EXECUTADA**) |
| A-15 | Només PR #222 | `MaterialEvidenceVerifier.php`, `ReconciliationEvidenceVerifier.php` | hash material i custòdia | U-07 | `HistoricalInvoiceReconciliationEvidenceScriptTest` (**NO EXECUTADA**) |

Vegeu [UML U-01–U-07](02-uml-actual-final-2026-10-09.md). `PROVAT` significa haver executat un test amb logs; presència d'una classe Test no ho acredita.

## Dependencies, permisos i seguretat

- Compartits amb **UC-007** (consulta SIF/cut-over), **UC-004** (factura abans de pagar/E_FACT), **UC-001/005** (emissió/rectificació i protecció de mutacions), **UC-010** (go/no-go i governança del release); altres UC de cobrament poden consumir els mateixos repositoris, sense autoritzar canvis cross-UC en aquesta branca.
- CLI no té CSRF de formulari perquè no és HTTP. **Això no exonera de garantir autenticació forta i permisos** abans d'acceptar un canal productiu; #222 proposa HMAC timestamp/request anti-replay i rols.
- La consulta HTTP/JS a intranet ha de mantenir sessió, rol, origen i CSRF en **les mutacions** corresponents; els GET del snapshot original són risc d'herència, no prova de vulnerabilitat desplegada.
- No publicar NIF/CIF complets, paths físics, payloads amb dades personals ni secrets/HMAC als registres d'evidència de la PR. Custòdia privada i hash/metadata mínims.

## Acceptació i estat final

- **Documentat:** aquest tall identifica la superfície principal, el model de dades, el comportament, errors i pendents; part dels UML històrics encara no ha estat validada íntegrament.
- **Implementat:** CLI no-productiu i serveis de `main`; futures garanties a #222 no són encara implementació a `main`.
- **Provat:** només consta la presència de suites i les metadades de CI; no s'ha executat cap prova nova en aquest tall.
- **Verificat:** existència de fitxers/metadades/blobs i coherència estàtica del perímetre revisat. **NO VERIFICAT** el resultat MySQL/E2E.
- **Desplegat:** **NO VERIFICAT**.
- **Pendent crític:** portar #222 per talls coherents sobre `main` recent, validar migració/backfill, tests amb runner real, inventari real, preflight `sif_pre`, custòdia original, criteri single-issuer, cut-over, autorització productiva i `fully_reconciled`. **NO-GO PROD**.

No moure cap executable ni fusionar #222 com a paquet fins complir els criteris. El lliurament d'aquest PR documental és **APTE PER REVISIÓ**, no la certificació de la UC.

## Protocol d'execució de proves i evidència pendent (no executat en aquesta PR)

**Comanda verificada com a existent**: `sif/tests/README.md` documenta a Windows PowerShell el helper `sif/scripts/local-test.ps1`. Des de l'arrel del repositori, **únicament amb BD sintètica `sif_test`**, si el responsable de proves ha verificat els secrets i les connexions:

```powershell
./sif/scripts/local-test.ps1 -Action Start
./sif/scripts/local-test.ps1 -Action Migrate
./sif/scripts/local-test.ps1 -Action Test
./sif/scripts/local-test.ps1 -Action Preflight
./sif/scripts/local-test.ps1 -Action GoNoGo
./sif/scripts/local-test.ps1 -Action Stop
```

**ADVERTIMENT DE DESTRUCCIÓ:** `-Action Test` neteja les taules de negoci/control de `sif_test` segons l'actual `sif/tests/README.md`; **mai** executar amb dades a conservar ni amb `SIF_ENV=production`. Aquest bloc és un protocol documental, no una afirmació que s'hagi invocat. No copiar els exemples d'env ni cap token/HMAC real a Git.

| Pas d'acceptació | Evidència exigida | Situació d'aquest tall |
|---|---|---|
| PHP syntax i unit tests | `php -l` sobre fitxers nous, tests builder/factory/gates, log + exit code + commit | **NO EXECUTAT** |
| MySQL 8 esquema i transacció | migració i backfill en BD descartable; duplicat legacy_id, idempotent reentrant, col·lisió -> rollback | **NO EXECUTAT** |
| Preflight candidat / single issuer | emissors absent/incompatible, `E_FACT`, fiscal_sequence, hash payload divergent | **NO EXECUTAT** |
| Cua/efecte fiscal negatiu | cap `factura_registres`, cap `fiscal_queue`, cap avanç de `LAST_NUM`, cap cobrament inventat | **NO EXECUTAT** |
| Custòdia material | original PDF/XML sintètic, SHA-256 bytes, reintents, material hash i canvi posterior | **NO EXECUTAT** |
| Cut-over UC-007 | sessió/rol/CSRF dels mutadors, amb flags, bloqueig 409 i error 503 quan consulta falla | **NO EXECUTAT** |
| Autorització PRE / PROD | proveïdor d'identitat, HMAC signat i anti-replay, release/lot/rol/payload exacte, secret absent -> denegar | **NO EXECUTAT** |
| Lot controlat `sif_pre` | inventari complet, identitat única i originals privats, preflight verd del mateix payload, conciliació `fully_reconciled` | **NO VERIFICAT** |
| Estat CI / runners | run real amb `runner_id` assignat, passos i artefactes de tests, no només l'estat de workflow | **NO VERIFICAT** |

**Format mínim del registre de prova:** timestamp ISO Europe/Madrid, `main` SHA i SHA del PR, entorn/DB no sensibles, comanda, resultat `exit_code`, número de casos executats, identificadors d'evidència, error reproduïble i responsable de validació. Els fitxers d'evidència amb dades personals o documents originals han de romandre en custòdia privada i no a Git.

Aquest test plan s'aplica al candidat funcional futur i NO autoritza el merge de la PR #222. Una PR merament documental pot revisar-se sense l'execució de migracions, però això no tanca la UC.
