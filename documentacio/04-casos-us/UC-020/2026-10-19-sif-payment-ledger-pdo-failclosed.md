# UC-020 / UC-014 — Conciliació del saldo SIF abans del checkout Alumne PrisMa

**Data:** 2026-10-19. **Baseline `main`:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **Propietat del lot:** PR #1162 en DRAFT, sense merge. **Font canònica:** `sif/src/Service/RedsysCourseSifBalanceGuard.php`. Aquesta millora no canvia imports, política fiscal, fraccions o significat dels moviments aprovats.

## Error real de codi i abast exacte

`PrismaStudentCourseCheckoutService::stageAndCreateIntent()` utilitza `RedsysCourseSifBalanceGuard::reconcile()` **dins la transacció** després del bloqueig de matrícula i abans de crear/reutilitzar la `commercial_operation`, la validació AP i la intenció Redsys. La política vigent diu que el saldo llegat és només una projecció: únicament els moviments SIF confirmats i atribuïts poden reduir el deute i permetre la quota següent.

El codi de `main` SHA `f30ed1e9f9297c769d6d9af4238e09d9536e5e77` executava cinc consultes PDO sense comprovar el resultat booleà de `prepare/execute`:
1. `INSERT IGNORE` de `redsys_course_balance_lock`;
2. `SELECT IDPAG, CONTRACT_TOTAL ... FOR UPDATE`;
3. lectura d'intencions `redsys_payment_intent`;
4. lectura de `enrollment_fund_movement`;
5. lectura de `payment_transaction` i suma atribuïda.

En `PDO::ERRMODE_SILENT`, els dos `foreach ($stmt->fetchAll(...))` dels ledgers podien rebre `false`, emetre warning i deixar el saldo confirmat aparentment a **zero**. També `fetchAll=false` de les intencions no era distingit de cap font vàlida. Aquest és un risc de classificació incorrecta, no afirmació d'un cobrament indegut real. El contracte bloquejava el total, però no contrastava `IDPAG` de la fila de lock amb l'obligació actual.

## Correcció

| Element | Font `main` | Font en PR |
| --- | --- | --- |
| `sif/src/Service/RedsysCourseSifBalanceGuard.php` | `f30ed1e9f9297c769d6d9af4238e09d9536e5e77` | `9e3084b629a39028b0c1eb5104bd69f19a894cc9` |
| `sif/tests/run-uc020-course-balance-pdo-offline.php` | No existeix | `8574c9fcf0f9d5d2f5efbe86abaf642f2ca8a4a5` |

- `executeRequired` valida `prepare` i `execute` i transforma `PDOException` en error tècnic `SifException::unavailable(503)`, sense filtració del SQL privat.
- `rowsRequired` exigeix un array de `fetchAll(PDO::FETCH_ASSOC)`; `false` i l'excepció són 503, **mai** absència de moviments.
- `SELECT ... FOR UPDATE` continua bloquejant per `ID_INSC` i comprova **dos camps immutables**, `IDPAG` i `CONTRACT_TOTAL`; si no coincideixen és conflicte `409`, no un nou pagador autoritzat.
- `INSERT IGNORE` continua sent compatible amb un lock existent i el mateix SQL. Absència o fallada de la fila congelada és indisponibilitat 503.
- S'han conservat les cinc consultes, els paràmetres, els `FOR UPDATE`, la política de `EXTERNAL_ALLOCATION/COMPENSATION_ALLOCATION`, la negativa als reemborsaments/reversions, la projecció `PAGAMENT` i el càlcul de `paid_before`. El servei de checkout propietat #1060 no s'ha modificat.

**Procedència:** canvi selectiu de la font executable canònica, sense importar `original/` ni `codi-drive/`; no és un mòdul PAY paral·lel. `sif/config/pay-domain-deployment.json` inclou el servei SIF com a dependència versionada; no es modifica el manifest compartit.

## Fallades, recuperació i proves

[Resultats i runner exactes](../../05-proves-i-evidencies/UC-020/2026-10-19-sif-payment-balance-pdo-47-pass.md). Amb PHP 8.4.24 (PDO sintètic, **sense MySQL real**) s'han executat **47 casos** contra la classe de producció real:
- Baseline `main`: **18 PASS / 29 FAIL**, exit 1; warning i errors tècnics com a saldo buit reproduïts.
- Codi corregit: **47 PASS / 0 FAIL**, exit 0; `php -l` codi i test PASS, hashes exactes contrastats.
- Inclou frac. pendent 90 €, rebut confirmat de 30 €, primera intenció amb `opening_legacy_paid`, conflicte de pagador/total, retards de projecció, cobrament sense assignació, reversió, reemborsament, pagament d'un altre curs, 503 de `prepare/execute/fetch/fetchAll`, i 422 d'identitat/import invàlid.

El consumidor està encapsulat en un `try/catch` transaccional que fa rollback. Si falla la conciliació no s'ha de crear cap altra intenció Redsys, factura ni cobrament; els casos que ja tinguin moviments parcials han d'anar a reconciliació. Aquesta prova NO demostra encara el rollback integrat o la serialització física; només executa el guard real amb PDO simulat.

## Fonts i dependències de propietaris

- **Ja corregit a #1162:** `EnrollmentPaymentFlowLockRepository`, `CommercialOperationRepository`, `DiscountValidationRepository`, participants/línies i `OperationalEventRepository`. Les proves són locals i no un GO de producció.
- **No tocar ni duplicar:** #1060 `PrismaStudentCourseCheckoutService` amb `assertNoUnsettledIntent/one/execute` pendents; #1143 `InvoiceBeforePaymentCoverageRepository` per la cobertura de factura abans de pagament; #1156 lectors WEB AP/Jornada; #963 preview 503; #1052 PriceGuard i USOC; #973 documental sensible. La relació amb #1143 és una dependència de serialització/cobertura, no part d'aquest patch.
- **Pendent d'entorn sense intervenció:** MySQL real, dues connexions i locks InnoDB, permisos/grants, Redsys sandbox, pagaments fraccionats amb ledger, factura SIF/PDF/QR/AEAT, HTTP/SOAP/SMTP, DEV/PRE/PROD i DDL. **NO EXECUTAT.**

**Estats separats:** DOCUMENTAT sí; IMPLEMENTAT en PR #1162; PROVAT offline sí; VERIFICAT en entorn no; DESPLEGAT no. Sense merge, flags, dades, FTP ni desplegament.
