# UC-020 / UC-021 — bloqueig SIF de matrícula: fallades PDO no permeten continuar

**Data de revisió:** 2026-10-19. **Repositori:** `orgmeriemprismacat-del/verifactu`. **Main inspeccionat:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **Lot proposat:** PR #1162 (DRAFT, sense merge), codi al canal canònic `sif/`. Aquesta correcció no canvia cap decisió funcional, fiscal, de descompte, de cobrament o de numeració: desplega el requisit ja vigent de transacció, lock i error fail-closed.

## Recorregut i error observat

`sif/src/Service/PrismaStudentCourseCheckoutService.php` llegeix el preu i historial autoritatius i, després de `$sifDb->beginTransaction()`, crida `(new EnrollmentPaymentFlowLockRepository())->lockInscription($sifDb, $enrollmentId)` **abans** dels controls de cobertura, ledger SIF, idempotència, validació de descompte i creació d'intenció Redsys. Això forma part de la serialització conjunta amb UC-021.

A `main`, `sif/src/Repository/EnrollmentPaymentFlowLockRepository.php` blob `f32d4647c90c19405ee48b23640cee689ec396ff`, es feien dues instruccions sense comprovar `prepare/execute`: `INSERT IGNORE` de la fila de coordinació i `SELECT SOURCE_ID ... FOR UPDATE`. Sota `PDO::ERRMODE_SILENT`, un INSERT/SELECT fallit podia passar desapercebut; a més, el valor retornat es considerava prou bo si no era `false`, encara que fos la fila d'una altra matrícula. S'ha reproduït en proves amb PDO sintètic, **no** s'afirma un doble cobrament real.

A `lockRelations()`, la conversió de decimal de text desbordat a `(int)` podia col·lapsar `9223372036854775808` a `PHP_INT_MAX` i bloquejar un identificador diferent. El criteri de prova es limita a IDs positius representables, amb zeros inicials admissibles quan el valor resultant és vàlid.

## Correcció selectiva

**Nou blob:** `dffc0783e25a5ee4993df2a598a2cb2f2e89639c` del mateix fitxer; no s'afegeix cap dependència de manifest ni es toca un propietari aliè.

- Exigeix `inTransaction() === true` i ID positiu abans de consultar.
- Exigeix que `prepare()` doni `PDOStatement` i `execute()` retorni `true` tant a `INSERT IGNORE` com al `SELECT ... FOR UPDATE`. `PDOException` de preparació, execució o fetch es normalitza a `SifException::unavailable` (503) sense SQL privat.
- Manté l'ús de `INSERT IGNORE`: zero files inserides per duplicat és legítim, sempre que el SELECT posterior acrediti **exactament** el `SOURCE_ID` demanat.
- Rebutja absència de fila, identificador incorrecte, 0 o nul i qualsevol falla del lock amb 503 abans de retornar al servei. No modifica SQL, claus, consulta amb `FOR UPDATE` ni la transacció que és propietat del servei.
- Rebutja IDs de text amb desbordament numèric abans de la conversió, evitant aliasing de matrícula i preservant l'ordre creixent/dedupli de `lockRelations()`.
- Recuperació: davant 503, el checkout ha de cancel·lar transacció (el seu `catch Throwable` existent) i exigir reintent/conciliació. El guard no declara el bloqueig adquirit ni crea cap pagament o factura.

## Procedència i propietaris

| Element | Estat |
| --- | --- |
| `EnrollmentPaymentFlowLockRepository.php` | **ADAPTAT** del blob canònic de main, no de `original/` ni `codi-drive/`; SQL persistent |
| `run-uc020-enrollment-payment-lock-pdo-offline.php` | **TEST NOU** en `sif/tests`; PDO real subclasses, però sense connexió |
| `PrismaStudentCourseCheckoutService.php` | **SENSE CANVI**, propietat #1060; queda pendent la fallada PDO dels seus helpers i `assertNoUnsettledIntent` |
| `InvoiceBeforePaymentCoverageRepository.php` | **SENSE CANVI**, propietat d'una PR separada (#1143); cal que un `fetchAll=false` no signifiqui claims absents |
| `RedsysCourseSifBalanceGuard.php` | **SENSE CANVI**; necessita prova/acotació de lectures i moviments sota PDO silenciós abans de GO del checkout |

No es promociona cap directori llegat en bloc, no s'edita el manifest PAY compartit i no es reescriu cap dossier/UML propietari.

## Proves i evidència

[Matriu d'execució, SHA i errors de PDO](../../05-proves-i-evidencies/UC-020/2026-10-19-payment-flow-lock-pdo-30-pass.md). PHP CLI 8.4.24:
- **Origen** `f32d4647c90c19405ee48b23640cee689ec396ff`: 11 PASS / 19 FAIL (exit 1), defectes reproduïts.
- **Codi adaptat** `dffc0783e25a5ee4993df2a598a2cb2f2e89639c`: **30 PASS / 0 FAIL** (exit 0).
- `php -l` del repositori i runner: PASS; fonts i prova executades byte-idèntiques als blobs GitHub.
- No s'ha executat cap connexió real MySQL ni test de dues sessions; la serialització/InnoDB, concurrència i Redsys E2E romanen **NO EXECUTATS**.

**Estat:** codi en PR #1162, **PROVAT offline** però no integrat, no verificat d'entorn i no desplegat. Cap merge, DDL, flags, FTP, dades reals ni creació de pagaments.
