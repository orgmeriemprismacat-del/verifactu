# UC-015 · Integració candidata PACK WEB–PAY–SIF sobre main, sense merge

**Tall de reconciliació:** 18/10/2026, `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **Candidat integrador propietari:** PR #1099, branca `integration/uc016-consolidacio-selectiva-20261017`. Rebase selectiu autoritzat només sobre la branca, **no** és un merge a `main` ni un desplegament. Seguir `AGENTS.md`, registre canònic i `DEC-GOV-UC-DEV-2026-10-16-01`: codi en branca, integració en main, proves, verificació i deploy tenen estats independents.

## Regles vigents, històric i procedència

- `DEC-FRAC-2026-10-11-01..06` i `DEC-INT-PACK-GRUP-2026-10-12-01`: un cobrament real = un CHARGE, amb assignacions de factura/inscripció per cobertura neta; descompte en línia separada i cèntims exactes. La factura única general de #240 és **SUPERADA PER** la decisió de cobertura fiscal.
- La implementació de `web/ajax/enviarInscripcioPack.php` + tres helpers comercials, proves i notificacions prové **literalment de #1138** (SHA d'antic HEAD `a0aca003e93d213328f66f665f292a5e3d8d5ada`, revalidada i reconstruïda en la pròpia #1138 sobre el `main` actual). La #1138 continua oberta: importar-ne blobs exactes a l'integrador **no significa que #1138 s'hagi fusionat**.
- Els imports de `RedsysPackInvoiceService.php` i la prova `PackMoneyExactnessTest.php` provenen **literalment de #1154**, encara PR oberta; no recórrer al `number_format((float))` de l'origen.
- El lector privat de gp2/V1 i regressió + dossier procedeixen **literalment de #1161**, també PR oberta. Clau `params.keyEncriptar` absent/buida → HTTP 503, no fals token invàlid 400.
- Retorn PAY–SIF/WEB, controls de sessió per `IDPAG`, API de consulta d'estat, protecció davant doble pagament i components GRUP/Pack: integrador #1099 basat en #1006, amb codi divergents conciliat selectivament. Dels **82 paths** de #1006, **81** són al delta integrador; el document restant `UC-015/35-revocacio-nonce-pack-idpag-2026-10-18.md` es preserva com a evidència del seu propietari, sense reintroduir el seu codi per damunt del #1099.
- **Correcció monetària pròpia del front propietari #1099**, documentada a [42-percentatge-pack-descriptiu-import-centims-2026-10-18.md](42-percentatge-pack-descriptiu-import-centims-2026-10-18.md): contrastar el percentatge descriptiu calculat a partir de `PACK_DISCOUNT`, no calcular descompte a partir de `PACK_DISCOUNT_PCT`.

**No tocar `original/` ni `codi-drive/`**, ni restaurar `realitzaPagamentPackAutomatic.php` legacy fiscal. Les diferències amb aquests orígens són sovint millores deliberades, no absències.

## Conciliació de les quatre rutes que divergien amb main

Entre `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919` (base #1099 precedent) i el `main` del tall actual, **152 commits i 230 rutes modificades**, només quatre coincidents amb els paths de la integradora:

1. `sif/config/pay-domain-deployment.json`: **unió additiva des de main**, no còpia de l'antic #1099: 969 SIF (964 a main + 5), 124 WEB, **681 WEB-runtime** (676 main + 2 integrador + 3 helpers #1138), totes rutes úniques. Preserva `DocumentDownloadId.php` i les noves dependències fiscals UC087 de `main`.
2. `sif/config/pay-web-dependencies.json`: unió de 76 rutes main amb 6 privades PAY, **82 rutes úniques**, conserva quatre helpers fiscals UC087 nous de main. No vincular PAY a còpies privades de codi-drive.
3. `web/inc/GroupBillingConfirmation.php`: es preserva el model multisesió per `IDPAG` de l'integrador **i** el reforç nou de `main`: revocació del nonce anterior *només* per la sessió/grup editat després d'un CSRF legítim, fins i tot amb nova dada fiscal invàlida, més nom de pagador Unicode i XML segur. No una implementació competidora d'UC128.
4. `web/pagina_confirmar_facturacio_grup.php`: es preserva el guard `GroupBillingHandoffPolicy` (WEB→PAY només mateix entorn, confirmació posterior PAY→PAY), tipus POST i pagador editable `nif` del front UC016, sense perdre la recuperació 422, camps de document fiscal i resum a pantalla del nou `main`. Els POST arrays no es poden convertir en text abans dels guards.

**Cap altra ruta del delta propietari #1099** ha estat substituïda per una versió antiga de `main`. Els fitxers canònics no modificats per la integradora s'hereten del nou `main`.

## Recorregut executable i límits

1. Catàleg WEB i POST `enviarInscripcioPack.php`: preus autoritatius en cèntims per `PackEnrollmentMoneyAllocator`, reserva `IDPAG`, `RID/RH1` no falsejables, `inscripcions` amb `PACK_ORDINAL` i preu/descompte/net, primer SMTP intern de recuperació pre-insert, COMMIT i avisos postcommit independents amb codi d'incidència en resultat ambigu. Idempotència d'UC107 sense crear una segona alta quan no se sap si MySQL ha fet COMMIT.
2. Enllaç privat gp2/V1, intercanvi a cookie opaca PAY, consumidor de lectura i errors controlats. No activar cutover ni acceptar secret absent.
3. Validació server-authoritative `PackPaymentGate`: unitat fiscal per `IDPAG`, components/ordre i imports comercials exactes, no arrodoniment de descompte monetari des de `PACK_DISCOUNT_PCT`. Confirmació editable amb CSRF i nonce/IDPAG; pagador declarat no s'identifica amb el titular bancari ni necessàriament amb receptor fiscal.
4. Intenció signada PAY→SIF, `DS_ORDER` confirmat, callback Redsys signat, cua i worker; només crear un CHARGE i assignacions atribuïdes segons ledger, traça `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `factura`, `factura_linia`, relacions, outbox. La projecció WEB es fa després d'acreditar cobertura SIF.
5. Retorn i estat PAY–SIF només lectura vinculats a intent/sessió; no confondre pàgina de retorn, success del banc o SMTP amb pagament/factura definitiva. Dades inconsistents o fracàs recuperable → REVIEW, mai segona ordre o factura per conjectura.

**Límits obligatoris:** `SharedReceiptWorkerBridge` a main/candidat segueix amb `SharedSingleRecipientWorkerBoundary::assertSupported`: el motor fiscal **N receptors / N F1 / 1 CHARGE no existeix encara**. #856 és propietària del preflight/consentiment F-01, sense executor fiscal multireceptor complet, pendent validació fiscal. #899 conserva l'owner del pagador precharge; #945 conserva el confirmador PACK i defectes POST arrays, documentats per handoff. Cap política fiscal nova ni canvi de flags aquí.

## Proves / declaració de fi de desenvolupament

- **PASS efectivament executat localment amb PHP 8.4.24:** l'algorisme monetari aïllat sobre fórmula exacta d'enters: 10 casos de frontera + 100.000 propietats PASS (no és el runner complet). La #1161 acredita proves sintètiques pròpies del lector, no execució d'aquest integrador.
- **PENDENT d'execució en checkout íntegre sense entorn real:** `php web/tests/uc015_pack_fraction_checkout_test.php`; `php web/tests/uc015_pack_enrollment_money_no_db.php`; `php web/tests/uc015_gp2_cookie_denial_no_db_test.php`; `php web/tests/uc016_group_billing_session_isolation_no_db.php`; `node sif/tests/uc016_shared_consolidation_contract.test.cjs`; `node sif/tests/uc016-main-manifest-union-check.cjs --self-test`; `node sif/scripts/check-uc015-pack-release.cjs --strict`; `php -l` del codi modificat en un checkout real. Cap PASS inventat.
- **NO EXECUTAR sense BD específica de proves:** `sif/tests/run-uc015-tests.php` crida `TestDatabase::fresh()`. Proves MySQL8 dues connexions, replays, Redsys TEST signat, outbox SMTP, PDF/QR/AEAT, WEB-DEV/PAY-DEV, PRE i PROD dependran de dades/configuració d'entorn i autorització formal.
- CI amb `runner_id=0`, `steps=[]` és **NO EXECUTAT / fallada infra**, no prova PHP funcional FAIL. No activar `SIF_SHARED_RECEIPT_ATOMIC_ENABLED`, `SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED`, ni cap token cutover.

## Estat i gates posteriors

**Codi PACK de destinatari fiscal únic:** candidat integrat en branca quan existeixen tots els fitxers de la unió, **no és main ni GO**; falta verificar-ne conjuntament la compatibilitat funcional. **Multi-receptor:** pendent de desenvolupament real (no només proves). La certificació final del cas d'ús exigeix comprovació del HEAD exacte, integració autoritzada, proves de codi i després E2E de l'entorn, sense DDL/FTP/merge per aquesta tasca.
