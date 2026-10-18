# UC-020 · Composició real de les barreres de pagament SIF: 27 PASS sense base de dades

**Data:** 19/10/2026. **Tall inicial de main:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **Branca:** PR #1162, DRAFT / no merge / NO-GO. Prova de composició de **dues classes de producció**, no de tot el checkout.

## Sources, hashes exactes i execució

| Component / runner | Blob Git idèntic a la font PHP local |
| --- | --- |
| `sif/src/Service/GroupSchoolPayerTakeoverGuard.php` | `170bd1fdcf6e4c54d202de4e5c953e2852124c8a` |
| `sif/src/Service/PaymentLinkSourceBlockGuard.php` | `e6295a2667be4dca99925dabf576bdf9460e90f5` |
| `sif/src/Exception/SifException.php` (reutilitzat) | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/tests/run-uc020-pay-guards-composed-pdo-offline.php` | `de8af659571050bf2258bda25efebb41438310a6` |

```sh
php -l sif/tests/run-uc020-pay-guards-composed-pdo-offline.php
php sif/tests/run-uc020-pay-guards-composed-pdo-offline.php
```

**Verificat en PHP 8.4.24 CLI:** **27 PASS / 0 FAIL**, procés `exit 0`; `php -l` PASS. Els quatre fitxers s'han contrastat amb `git hash-object` i les respostes de GitHub. En la mateixa comprovació local s'han tornat a executar sense errors els altres quatre runners d'aquest increment: 30+47+19+46 escenaris. **Total de cinc suites noves en aquest tall: 169 PASS / 0 FAIL**, nou lints PHP PASS. No sumar això com a CI ni com a prova E2E.

## Què cobreix i què no

A diferència de `run-uc020-payment-source-block-pdo-offline.php`, aquesta prova **no substitueix per un doble** la classe `GroupSchoolPayerTakeoverGuard`: instancia les dues classes reals. Només simula PDO/PDOStatement, `SELECT DATABASE()`, descoberta de l'esquema, fila d'assumpció del deute escolar i, si escau, revocació de l'enllaç de pagament.

Els 27 casos acrediten: flag de revocació OFF / ON amb ordre correcte; absència de taula opcional en DEV amb flags OFF; entorn productiu amb flag OFF; cessió escolar `COMMITTED` bloquejant el link de l'alumne **abans** de la consulta opcional; revocació de link individual amb escola sense cessió; absència real SQLSTATE `02000`; SQLSTATE de revocació desconegut denegat amb 503; injecció `query=false`, `PDOException` i errors `prepare/execute/fetch` a cada una de les quatre lectures de la cadena. Els errors no causen una cinquena consulta ni permeten crear intencions bancàries.

Durant el desenvolupament es va corregir el doble sintètic: `PDO::query()` executa SQL dins la crida i no disposa d'un `PDOStatement::execute()` posterior; no s'atribueix aquesta correcció del test a un defecte productiu. L'execució final acreditada és 27/27 PASS.

**Límit explícit:** no invoca `PrismaStudentCourseCheckoutService::stageAndCreateIntent()` complet ni `RedsysPaymentIntentService`; no fa transaccions MySQL, locks reals, concurrència ni desplegament. Les dues flags només es configuren dins el procés PHP sintètic i es restauren a OFF. No s'han consultat ni alterat els entorns WEB/PAY de l'usuari.

**Dependències pendents:** #1060 (checkout AP / intents), #1143 (coverage d'F1 abans de pagament), #976 (repositori Redsys), #1156/#963 WEB, #1052 PriceGuard i #973 documental. Els E2E, MySQL, HMAC, Redsys, fiscal AEAT/PDF/QR i permisos queden NO EXECUTATS.

**Estat:** PROVAT offline en branca i documentat; encara NO INTEGRAT A MAIN, NO VERIFICAT D'ENTORN, NO DESPLEGAT, UC-020 global PARCIAL/NO-GO. Cap merge, DDL, FTP o canvi de flags.
