# UC-023 — Tancament del lot de diagnòstic de ledger, sense cutover (21/10/2026)

**Propietari:** PR #1022 `audit/uc023-workspace-ledger-readonly-20261016`. **BASE:** `main@38b9f05253c668960c848f3a91224ff63683ff0a`. Aquest document **SUPERa PER** als efectes de l'estat del lot la nota inicial del 16/10 i l'apèndix intermedi del 21/10, preservats íntegres a `2026-10-16-revalidacio-main-i-diagnostic-workspace.md`. Les decisions funcional/fiscals no canvien: DEC-GOV-2026-10-11-01 i DEC-FRAC-2026-10-11-01..06.

## Objectiu i fronteres

Només detectar anomalies persistides de cobrament manual fraccionat amb claus `INTRANET|PAGAMENT|COMMAND:%` (quan existeix una assignació `INSTALLMENT_PAYMENT`) i `MANUAL|FRACCIO|EVENT:%`. **No** crear/reparar pagaments, factures, lots, notificacions o auditoria; no modificar `original` ni `codi-drive`. Un resultat sense anomalies en aquestes cinc consultes **no certifica** que el rebut econòmic existís realment ni que el procés fos fiscalment correcte: cal evidència externa, controls dels serveis i proves d'entorn.

A `main`, `intranet/alumnes-pagaments.php` i `intranet/ajax/alumnes/efectuarPagament.php` retornen 503 abans del dispatch. L'API SIF `/api/payments/installment.php` i `ManualInstallmentPaymentService` existeixen però la derivació i els controls nous estan en #929/#903 **OPEN/DRAFT**, no integrats. La prevalidació i el contracte de primera F1 manual **no són** un emissor fiscal homologat. La conciliació de diners després d'un COMMIT ambigu requereix relectura/replay idempotent, mai repetir automàticament el CHARGE o la F1.

## Fitxers del lot

| Fitxer | Estat | Evidència |
| --- | --- | --- |
| `sif/database/diagnostics/2026_10_16_uc023_workspace_installment_readonly.sql` | **ADAPTAT a la mateixa PR #1022; pendent de promoció a main** | 5 SELECT; blob final del SQL `5088dd7f49a70612b53b21a8298af7570826565a` |
| `sif/tests/uc023_workspace_ledger_offline_test.py` | **NOU a #1022**, prova autocontinguda, sense xarxa | 30 fixtures SQLite `:memory:`; blob `ba29ebe389c82068c64144a8eb59732ec6afd97e` |
| `.github/workflows/uc023-workspace-ledger-offline.yml` | **NOU a #1022**, CI de prova només offline | Un job Python i paths propis, sense permisos d'escriptura ni serveis |
| Aquest dossier i l'antecedent del 16/10 | **REVALIDATS** | Històric preservat i estat actual explícit |

El SQL està alineat amb `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `factura_linia` i `fact_rels`. El vincle d'origen ha de coincidir per **UUID_FACTURA, SOURCE_ID i ID_FACTURA_LINIA**; la mateixa factura sola no acredita un lot.

## Defectes corregits en aquest lot

1. **C i E, mateixa línia real:** requerir `fact_rels.ID_FACTURA_LINIA = m.ID_FACTURA_LINIA`; una relació ORIGIN en una línia veïna, o NULL, ha de tornar com a anomalia.
2. **A, import zero/negatiu:** `p.IMPORT <= 0`; un CHARGE i una assignació zero podien quadrar i passar invisibles. El valor zero no prova un cobrament.
3. **D, referència econòmica directa:** les claus `MANUAL|FRACCIO|EVENT:%` han de tenir referència no buida, exacta (sense espais sobrants), no sintètica `FRACCIO|%` i no han de crear `DS_ORDER` manualment. Aquests criteris es contrasten amb `ManualInstallmentReceiptIdentityPolicy` en #929; el diagnòstic no converteix una referència en atestació bancària.

A/B/C inspeccionen la via workspace; D/E la manual directa. No s'han afegit consultes de mutació ni un executor econòmic paral·lel. Els registres històrics `MANUAL|FRACCIO|ID_INSC:%` continuen fora del contracte de noves altes i requereixen revisió diferenciada, sense backfill.

## Proves, evidència i límits

**PASS local reproduïble (sense cap servidor de BD):** 30/30 fixtures sintètiques sobre SQLite en memòria per a A-E, incloent casos positius, zero, imports discrepants, referències, `DS_ORDER`, manca/duplicació de lots, origen de línia aliena/NULL i variants excloses. El fitxer SQL de la prova local coincideix per `git hash-object` amb el blob publicat `5088dd7f49a70612b53b21a8298af7570826565a`. El runner local tenia el mateix conjunt funcional de 30 casos; **no s'ha executat encara el fitxer exacte del test després de publicar-lo a GitHub**. També s'ha executat `python3 -m py_compile` sobre el runner local. La correcció de referència/DS_ORDER mostra red/green reproduït amb el predicat anterior (0 anomalies) i el nou (1 anomalia).

Per reproduir després de fer checkout d'aquesta branca:

```bash
python3 sif/tests/uc023_workspace_ledger_offline_test.py
```

**Revisió estàtica PASS:** 5/5 consultes SELECT, cap DML/DDL al cos net de comentaris, consulta A amb import positiu i consulta D amb referència externa / no-DS_ORDER. **NO EXECUTAT / NO ACREDITAT:** runner exacte publicat a GitHub, CI amb passos visibles, parseig i execució de cinc SELECT en MySQL 8 real, proves dues sessions/locks, dades DEV/TEST/PRE, HMAC/HTTP, banc, emissor F1, reversions, notificacions, PDF/QR/AEAT i E2E de la UI. SQLite **no** valida comportament de collations, `DECIMAL` ni sintaxi del motor MySQL. No s'han executat consultes sobre cap BD real.

## Solapaments i pendents

- **#929 OPEN/DRAFT `0a0751fe1a68fd19e22f0f60b9903735510fc0ed`**: receptor HMAC, contracte d'atestació i primera F1, transacció/locks, referència real; no tocar els seus fitxers.
- **#903 OPEN/DRAFT `c88afcfd20e218b9250c0d88f2f4c614721a8ae0`**: consumidor INTRANET, 503/cutover, ACK, notificació i projecció WEB; no retirar el 503.
- **#1145 OPEN/DRAFT `c96fb425c4b2dc3a24ef9ef6879acea703c740b0`**: diagnòstic de correlació/terminal i audit trails; no duplicar-lo.
- **#1083/#1067 OPEN/DRAFT**: dependència del nucli fiscal emissor manual; **#702**: lifecycle i proves transversals. Cap d'aquests fronts no es considera integrat.
- **Requisits d'entorn posteriors:** esquema SIF exacte (`sif_dev`/`sif_test`/`sif_pre`), dades sintètiques aïllades, grants de només lectura per a diagnòstic, comprovació de `DECIMAL`, comparació de collation i `fact_rels` migrat, autorització fiscal/operativa i proves reals abans de GO.

**Estat:** implementació específica del **lot read-only #1022 preparada i publicada en branca**, pendent de verificació MySQL i promoció autoritzada. **UC-023 global PARCIAL / NO-GO**, primera F1 manual real, atestació bancària i consumidor sense integrar. Cap merge, desplegament, migració BD, flags, secrets, FTP o ús de dades reals.


## Revalidació executada del runner remot i dos falsos negatius addicionals — 21/10/2026

**SUPERADA PER AQUEST TALL** la frase d'aquest dossier segons la qual el runner exacte de GitHub no havia estat executat. Primer s'han reconstruït **byte-idènticament** al runtime de prova el SQL remot `5088dd7f49a70612b53b21a8298af7570826565a` i el runner remot `ba29ebe389c82068c64144a8eb59732ec6afd97e`, amb `git hash-object` coincident per a tots dos. El runner exacte anterior s'ha executat amb Python 3.13.5, SQLite `:memory:` i `PRAGMA query_only=ON`: **30 PASS / 0 FAIL**, sense MySQL, HTTP ni entorns PrisMa.

S'ha reproduït el fals negatiu de `DS_ORDER = '   '` amb les cinc SELECT: la consulta D anterior retornava 0 files tot i que `ManualInstallmentReceiptIdentityPolicy` (#929, propietària) només accepta `ds_order` buit o absent en una **alta nova** directa. A més, `TRIM(referencia) <> referencia` depèn de la semàntica de comparació de cadenes del motor i de la collation (pot ignorar espais finals), i per això no és una detecció fiable per als espais finals a MySQL amb `PAD SPACE`.

**Correcció del mateix diagnòstic, sense segon writer:** D ara comprova `(p.DS_ORDER IS NOT NULL AND LENGTH(p.DS_ORDER) > 0)` i `LENGTH(TRIM(p.REFERENCIA_BANCARIA)) <> LENGTH(p.REFERENCIA_BANCARIA)`. Dos nous fixtures cobreixen `DS_ORDER` només espais i referència amb espais finals. El test local amb els fitxers modificats ha donat **32 PASS / 0 FAIL** i `python3 -m py_compile` PASS; els blobs del lot actual han de coincidir amb els SHA publicats a GitHub abans de considerar la prova byte-idèntica. **No executat:** MySQL 8 amb la collation efectiva, execució de les cinc consultes a dades de DEV/PRE, concurrència, canal HTTP, banc i E2E. El resultat SQLite només prova semàntica de les fixtures, no comportament real de MySQL. Els 30 PASS previs continuen com a evidència del SHA anterior, no se sumen als 32.

**Fronteres inalterades:** #929/#903/#1145/#1083/#1067; cap merge, DDL, dades reals, flags, FTP o desplegament. La branca #1022 només diagnostica; la UC-023 global continua PARCIAL / NO-GO.


## Continuació del 21/10 — detecció de referència bancària duplicada entre cobraments confirmats

**Defecte reproduït abans de corregir-lo:** dues transaccions `payment_transaction` diferents, totes dues `CONFIRMED`, amb la mateixa `REFERENCIA_BANCARIA='BANK-1'`, però amb `UUID_PAYMENT` diferents i una clau externa diferent, no generaven cap anomalia per a la fracció UC-023 de workspace (consulta A) ni per a la manual directa (consulta D). Les dues comprovacions anteriors retornaven `set()`. El repositori propietari `PaymentRepository::findByExternalReceipt` (#929) usa `BANK_REFERENCE` com a identitat externa i rebutja una referència que apunta a diversos pagaments; el diagnòstic s'ha alineat amb aquesta frontera, sense alterar el writer.

**Correcció read-only:** A i D afegeixen un `EXISTS` correlacionat per `UUID_PAYMENT` diferent i referència bancària igual després de `TRIM`, limitat a altres files `CONFIRMED`. Una referència de transacció pendent no s'assumeix automàticament com a segon cobrament econòmic. El control travessa canals perquè la mateixa identitat bancària no és propietat d'una pantalla. Si hi ha duplicat, **revisar**, mai fusionar registres, completar ingressos ni repetir l'operació. Aquest diagnòstic és una inspecció limitada dels pagaments confirmats: no certifica totes les claims externes de `payment_external_receipt_claim` ni substitueix el ledger complet.

**Prova red/green i SHAs:** SQL `c9f3accb0d63a54800bb533b88caf06ad221b59a`; runner `988fa959158eaabfe8270769cae4a7923214ea49`. `git hash-object` dels dos fitxers executats coincideix amb els blobs GitHub preparats. Abans del predicat, les fixtures de duplicitat A i D no detectaven cap anomalia; en una prova de mutació del SQL corregit es va reproduir el FAIL esperat `workspace-duplicate-external-receipt: expected ['A'], got []`. Amb els nous predicats, **36 PASS / 0 FAIL** sobre SQLite 3.46.1 / Python 3.13.5, `PRAGMA query_only=ON`, més `python3 -m py_compile` PASS. Quatre casos addicionals: duplicat confirmat workspace, pagament diferent no confirmat, duplicat confirmat directe i referència independent directa. El còmput **36** substitueix els 32/30 històrics, no s'hi suma. [Log amb les 36 sortides](../../05-proves-i-evidencies/UC-023/2026-10-21-workspace-ledger-36-sqlite-offline.log).

**NO EXECUTAT:** MySQL 8 real, comprovacions de collation/índexs/cost de la subconsulta sobre dades voluminoses, dues sessions, activació de fonts externes, banc/comptabilitat, HMAC/HTTP, primera F1 manual, outbox, documents, AEAT i entorns. Les dades de test són exclusivament sintètiques en memòria. #929, #903, #1145 i l'emissor fiscal no es modifiquen. **Implementació pròpia de diagnòstic preparada en aquesta PR; UC-023 global PARCIAL / NO-GO**. Cap merge, DDL, FTP, flags ni dades reals.


## Revalidació del 21/10 — DS_ORDER de workspace i lots externs a una altra factura

**Vigència d'aquest increment: SUPERADA PER aquest tall la fotografia anterior de 36 proves**, conservada íntegrament. Base Git revisada abans del canvi: main `38b9f05253c668960c848f3a91224ff63683ff0a`, #1022 `4b83b54ab51f701447af2b3861c72a4a525dbe7c`; #929 `0a0751fe1a68fd19e22f0f60b9903735510fc0ed`, #903 `c88afcfd20e218b9250c0d88f2f4c614721a8ae0`, #1145 `c96fb425c4b2dc3a24ef9ef6879acea703c740b0` no estan fusionades.

**Fals negatiu A, ordre bancari manual inventat:** `ManualInstallmentPaymentPayloadBuilder::forWorkspacePayment` de #929 rebutja `ds_order` al payload del workspace (no forma part de la allowlist). No obstant això, la consulta A admetia una fila econòmica confirmada `INTRANET|PAGAMENT|COMMAND:...` amb `DS_ORDER='123456789'` o fins i tot `DS_ORDER='   '`. El nou `HAVING` afegeix `(p.DS_ORDER IS NOT NULL AND LENGTH(p.DS_ORDER)>0)`; no modifica el writer ni inventa un DS_ORDER. Les fixtures per a tots dos casos exigeixen anomalia A.

**Fals negatiu B, segon lot en una factura diferent:** la consulta B només comptava `EXTERNAL_ALLOCATION` de la factura de `payment_allocation`. Si existien el lot correcte i un altre lot d'`EXTERNAL_ALLOCATION` del **mateix UUID_PAYMENT**, però amb altra `UUID_FACTURA`, B i C podien retornar zero anomalies. Ara B exigeix també que el recompte global d'`EXTERNAL_ALLOCATION` de tot el pagament sigui exactament un, mitjançant subconsulta correlacionada read-only. Es deixa fora del recompte global un moviment d'altre tipus (`COMPENSATION_ALLOCATION`), per evitar confondre una evidència diferent amb un lot extern duplicat. El SQL és un detector: no aprova l'atribució real ni crea/repara cap lot.

**Regressió red/green reproduïda:** amb ambdós predicats retirats de la còpia sintètica, les dues fixtures afectades retornen **0 anomalies (defecte)**; amb el nou SQL retornen **1 anomalia** cadascuna. Executat a l'espai local temporal `/mnt/data/uc023_verify` sense accés a sistemes de PrisMa. SQL `fc37d6eebf19ddfcc3a75d357908f2e9f0e097fc`; runner `8d754837f93a987b6473459148fb9c4cc9b473f1`; els dos `git hash-object` locals coincideixen amb els blobs GitHub creats. **40/40 PASS, 0 FAIL** amb Python 3.13.5 i SQLite in-memory, `python -m py_compile` PASS; [sortida completa](../../05-proves-i-evidencies/UC-023/2026-10-21-workspace-ledger-40-sqlite-offline.log). Aquest recompte **substitueix**, no suma, els 36/32/30 anteriors. El workflow dedicat s'ha preservat, no s'ha interpretat cap job amb `steps=[]` com a PASS.

**NO EXECUTAT i fora del tancament del lot read-only:** parser/executor MySQL 8 real, cost i collation de subconsultes sobre dades d'entorn, dues sessions, migracions, HMAC/HTTP, navegador, banc/atestador, primer emissor manual fiscal atòmic, PDF/QR/AEAT, avisos i WEB/PRE/PROD. Els 503 de la INTRANET no s'han retirat. Cap canvi a #929/#903/#1145/#1083/#1067 ni a original/codi-drive. **#1022 funcionalment implementada en branca; UC-023 global PARCIAL/NO-GO.** Cap merge, DDL, FTP, flags, secrets o desplegament.

---

## Revalidació del 22/10/2026 — conflicte amb una claim bancària externa

**SUPERADA PER AQUEST TALL la cobertura anterior limitada a duplicats de `payment_transaction.CONFIRMED`.** El diagnòstic anterior (`SQL@fc37d6eebf19ddfcc3a75d357908f2e9f0e097fc`, 40 fixtures executades) només comparava transaccions confirmades. Una `payment_external_receipt_claim` `BANK_REFERENCE|...` o l'àlies històric `BANK_REF|...` pot apuntar a un **altre** `UUID_PAYMENT` encara que la transacció visible d'aquell pagament no estigui confirmada. `PaymentRepository::findByExternalReceipt` consulta aquestes reclamacions i no permet atribuir-les a un segon cobrament. Un diagnòstic que no les llegeix podria declarar el pagament coherent per error.

**Implementació en la mateixa PR #1022, sense tocar l'escriptor:** als SELECT A i D s'afegeix un `EXISTS` només de lectura que compara `payment_external_receipt_claim.RECEIPT_VALUE` amb `TRIM(payment_transaction.REFERENCIA_BANCARIA)`, limita `RECEIPT_TYPE IN ('BANK_REFERENCE','BANK_REF')` i exigeix `claim.UUID_PAYMENT <> p.UUID_PAYMENT`. Una claim del **mateix** pagament o d'una referència diferent no és una anomalia. La columna `RECEIPT_VALUE` no s'embolcalla amb `TRIM`: el writer canònic ja normalitza la referència i així el filtre conserva la possibilitat d'utilitzar l'índex únic `(RECEIPT_TYPE, RECEIPT_VALUE)`. Aquestes comprovacions exigeixen la migració **ja versionada, però no executada aquí**, `sif/database/migrations/2026_10_04_000033_add_payment_external_receipt_claim.sql`. Si la taula no existeix físicament, **no executar aquest diagnòstic fins a validar l'esquema i el pla de migració amb autorització separada**.

**Codi i proves:** SQL `4cf092691430a6777dfab4644255be618645530a`; runner `52823bd31fe63490bc2b498bd88ef2b08b60424f` amb **48 fixtures definides** en total. Els vuit casos nous cobreixen workspace/directe × claim de BANK_REFERENCE/BANK_REF aliena, claim pròpia i referència diferent. Les fixtures reforcen `PRAGMA foreign_keys=ON`, `payment_transaction.UUID_PAYMENT` clau primària i FK de la claim amb pagament propietari real, també quan aquest està `PENDING`. La revisió estàtica del SQL confirma **5/5 SELECT, cap DML/DDL i les dues noves comprovacions de claim**.

**Prova local independent executada (no és la suite completa):** reproducció SQLite amb FK activada i consulta de reclamació equivalent: **8 PASS / 0 FAIL**, cobrint els vuit casos nous. El runner exacte complet del nou blob **NO EXECUTAT** en aquest tall; no atribuir-li `48 PASS` sense execució. Els **40 PASS** del blob anterior segueixen com a evidència històrica, no se sumen automàticament a la nova suite. [Evidència específica](../../05-proves-i-evidencies/UC-023/2026-10-22-claims-externes-offline.md).

**Pendents i fronteres:** MySQL 8 real, la collation efectiva, `EXPLAIN` dels predicats amb dades sintètiques aïllades, comprovació física de la migració #33 i 48 fixtures executades des del checkout; CI amb passos/logs, HTTP/HMAC, fonts bancàries, emissor F1 manual, concurrència, PRE/PROD i revisió fiscal. #929, #903 i #1145 continuen OPEN/DRAFT sense merge i no s'han editat. Cap backfill, DML, migració, flag, FTP ni desplegament. **Perímetre de codi read-only #1022 implementat en branca; UC-023 global PARCIAL / NO-GO.**


### Revisió de la integritat de fixtures — 22/10/2026

**SUPERADA PER aquest increment** l'afirmació anterior que totes les vuit fixtures de reclamacions havien quedat preparades de manera compatible amb la FK: el primer runner amb `PRAGMA foreign_keys=ON` no inseria `payment_transaction(OTHER)` per als casos `workspace-other-bank-claim` i `direct-other-bank-claim`. Aquestes dues fixtures haurien fallat en executar el setup per violació de FK, sense demostrar cap defecte del SQL productiu.

**Correcció exclusivament de proves, sense noves regles de negoci:** el runner ara crea el pagament `OTHER` (`PENDING`, referència `DIFFERENT`) abans d'inserir cadascuna d'aquestes dues claims. Les altres quatre claims alienes ja creaven `OTHER`, i les dues claims pròpies referencien el pagament `P` creat pel setup. La verificació textual de les vuit fixtures del nou blob confirma aquests casos. **Aquest control és revisió estàtica, NO una execució dels 48 casos**. El microtest de vuit variants de claim amb FK activada executat anteriorment continua documentat separadament.

**Versió de prova corregida:** runner Git blob `aeaaa2044815dce3973dd80bc6c0c7a78bb986d2`. SQL del mateix lot inalterat `4cf092691430a6777dfab4644255be618645530a`. Per donar la suite de 48 com a PASS cal executar el runner exacte en un checkout de la PR amb Python i, posteriorment, provar el SQL amb MySQL8. CI sense passos executats i instal·lació física de `payment_external_receipt_claim` encara pendents. Cap merge, DDL, dades reals, flags, FTP ni desplegament.
