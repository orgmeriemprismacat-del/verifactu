# UC-020 — Bloqueig de l'enllaç de pagament davant errors PDO

**Data de revisió:** 2026-10-19 · **main inspeccionat:** `2e896a69ed75921cf65d157b1264f8590341eec5` · **Branca candidata:** PR #1162 DRAFT. Codi canònic SIF, sense alterar `original/`, `codi-drive/`, migracions o flags.

## Recorregut real i defecte

`PrismaStudentCourseCheckoutService::stageAndCreateIntent()` crida `PaymentLinkSourceBlockGuard::assertCourseLinkUsable` dins el lock de pagament abans de consultar claims, ledger, validació comercial i crear la intenció de Redsys. El guard sempre comprova primer la barrera de pagador escolar `GroupSchoolPayerTakeoverGuard`, independentment de la flag de revocació; aquesta regla es manté.

Amb `SIF_PAYMENT_LINK_REVOCATION_ENABLED=1`, el servei consulta `payment_link_source_block` per `SOURCE_TYPE IN ('CURS', 'USOC_ALUMNE')`, `SOURCE_ID` i `IDPAG`. A `main`, la font `sif/src/Service/PaymentLinkSourceBlockGuard.php@ad2013d2689d95cec096c344c92e0f44f1679487` no comprova els valors de `prepare/execute` i interpreta `fetchColumn() === false` com a absència de revocació sense comprovar `errorCode`. Amb PDO silenciós o un estat indeterminat, el resultat tècnic podia habilitar de nou l'enllaç. No és una dada de pagament real ni una revocació que s'hagi reproduït sobre un servidor.

## Correcció i límits

**Nou blob de producció:** `e6295a2667be4dca99925dabf576bdf9460e90f5`. **Test executable:** `sif/tests/run-uc020-payment-source-block-pdo-offline.php@919fe59bd68c18afef3ef3ddaa764ffc0453c0a1`.

- Amb flag OFF, conserva l'ordre: primer valida `idInsc/idpag`, executa `GroupSchoolPayerTakeoverGuard` i no consulta `payment_link_source_block`.
- Amb flag ON, exigeix `prepare()` i `execute() === true`; classifica `PDOException`, `fetchColumn` fallit o SQLSTATE desconegut com `SifException::unavailable(503)`, sense SQL ni detalls del hosting.
- Una consulta executada correctament i sense fila, amb SQLSTATE `00000` o `02000`, continua autoritzant l'enllaç **només si la resta de guards ja han autoritzat el mateix scope**.
- Una fila de revocació trobada continua bloquejant amb conflicte `409`. No es modifica ni el SQL de consulta, ni la titularitat, ni el valor de la flag, ni l'esquema.
- Si la consulta falla, no s'emet una nova intenció Redsys. La transacció, el rollback i qualsevol reintent corresponen al checkout propietari; aquest lot només és la barrera de lectura.

## Procedència, dependències i no duplicació

| Peça | Estat |
| --- | --- |
| `PaymentLinkSourceBlockGuard.php` | **ADAPTAT** des de la font canònica de `main` |
| `run-uc020-payment-source-block-pdo-offline.php` | **NOU**, test sintètic en PR #1162 |
| `GroupSchoolPayerTakeoverGuard.php` | **SENSE CANVI**; la prova substitueix aquesta dependència per un doble, i **no** verifica la política de canvi de pagador |
| `PrismaStudentCourseCheckoutService.php` | **SENSE CANVI**, propietari #1060; pendent el seu `assertNoUnsettledIntent` |
| `RedsysCourseSifBalanceGuard.php` i `EnrollmentPaymentFlowLockRepository.php` | Correccions independents prèviament publicades a #1162 |
| `InvoiceBeforePaymentCoverageRepository.php` | **SENSE CANVI**, font amb propietari #1143 |

No hi ha decisió nova fiscal ni comercial; s'aplica el requisit existent de no transformar un error tècnic en autorització de cobrament.

## Proves executades

[Matriu i hashes](../../05-proves-i-evidencies/UC-020/2026-10-19-payment-source-block-pdo-19-pass.md), amb PHP CLI 8.4.24, PDO sintètic sense connexió, flag local només durant el procés de test:
- Baseline original: **9 PASS / 10 FAIL**, exit 1.
- Font adaptada: **19/19 PASS**, exit 0, `php -l` de font i test PASS.
- Valida la flag ON/OFF, el bloqueig anterior del pagador escolar mitjançant doble, resultats revocats, absència legítima, `prepare/execute=false`, excepcions, SQLSTATE `null`, buit, HY000 i 23000.

**NO EXECUTAT / ajornat:** política real del pagador escolar, MySQL real, HTTP/HMAC, Redsys sandbox, factura/PDF/QR/AEAT, tests de transaccions de dues sessions, DEV/PRE/PROD i desplegament. La PR es manté DRAFT i la UC-020 global PARCIAL/NO-GO. Cap merge, flags al hosting, DDL, FTP ni dades reals.
