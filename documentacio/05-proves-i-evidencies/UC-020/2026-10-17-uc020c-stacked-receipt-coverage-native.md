# UC-020c · Recepció fraccionada del snapshot comercial compost — prova real i defecte pendent

**Data:** 2026-10-17 · **PR de prova:** #1089 · **PR propietària del guard:** #978 · **PR d'integració WEB/PAY:** #1097. **Resultat independent:** 16/16 PASS en la prova de cobertura existent del guard, **5/5 casos negatius admesos indegudament (FAIL reproduït)**. Aquest FAIL és un defecte del guard fiscal, no del test ni de MySQL.

## Fonts i SHA exactes en PHP 8.4.24

| Font PHP real | Git blob verificat amb git hash-object local |
| --- | --- |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php` (#978, guard actualitzat) | `59ba2ae17ef1d43b268d4928d2fb8d1cc3ca24b6` |
| `sif/tests/Offline/Uc020cStackedReceiptCoverageGuardOfflineTest.php` (#1089) | `7af59c92f3564b02a3cf7889280b6546f051e3cd` |
| `sif/tests/Offline/Uc020cStackedLedgerCoveragePendingOwnerTest.php` (#1089) | `d5150717a9a2525a7a1bd2cf1852f236378f9507` |

Execucions locals amb el guard PHP **complet i byte-a-byte idèntic** al de GitHub, sense substituir-ne mètodes ni fer crides externes:

- `php -n -l` del guard i de les dues proves, **PASS** de sintaxi.
- `php -n sif/tests/Offline/Uc020cStackedReceiptCoverageGuardOfflineTest.php` → **16/16 PASS**, amb flag SIF posat localment i restaurat amb `finally`; fonts sintètiques congelades 100 € de base, reduccions 20+8 i net72. Accepta pagament72 amb contracte, primera/segona quota36 amb contracte i `paid_before` adequat; rebutja import 0, excessiu, mal format, negatiu o contracte parcial incomplet.
- `php -n sif/tests/Offline/Uc020cStackedLedgerCoveragePendingOwnerTest.php` → **FAIL intencionat (exit 1)** perquè cinc valors invàlids de `payment.paid_before` passen el guard final quan hi ha `payment.contract_total`. Aquests cinc estats requereixen una denegació controlada, i la prova queda com a regressió bloquejant fins que el propietari corregeixi el guard.

## Reproducció del defecte del propietari

La nova comprovació de #978 a `assertTrustedStackedComponents` exigeix `payment.amount` estrictament positiu i ≤ `inscripcions.A_PAGAR`. Si `payment.amount < net`, exigeix només que existeixin les claus `contract_total` i `paid_before`. El valor de `paid_before` **no es converteix ni es verifica** si `contract_total` és present.

Amb rebut actual **36.00**, contracte congelat **72.00**, descompte compost **20.00 + 8.00**, s'han acceptat incorrectament:

| `paid_before` | Motiu de rebuig esperat |
| --- | --- |
| `not-an-amount` | No és una quantitat monetària |
| `null` | No és import numèric congelat |
| `-1.00` | Import acumulat negatiu |
| `999.00` | Import previ superior al contracte |
| `60.00` | Previ + rebut actual = 96, superior a 72 |

**Això acredita el defecte en aquesta barrera PHP**, no necessàriament un bypass complet de tot el ledger PAY/SIF: els altres serveis poden disposar de controls addicionals no verificats en aquesta prova. S'ha de revisar la frontera de recepció, el ledger i l'allocator abans d'afirmar un recorregut realment vulnerable.

## Coordinació i estat de release

**Notificat al propietari:** [comentari de la PR #978](https://github.com/orgmeriemprismacat-del/verifactu/pull/978#issuecomment-6234814951). La correcció de `TemporalCourseInvoiceSnapshotGuard.php` és d'aquesta PR propietària. No crear un patch competidor ni restablir funcionalitat legacy.

**Ús del preflight:** la prova **16 PASS** queda al preflight offline i al workflow #1089. La prova **5 FAIL** es publica però no s'invoca automàticament al preflight verd, perquè es tracta d'un bloqueig pendent del propietari. **No equival a PASS ni està ajornada per intervenció de la responsable**: és un defecte de codi que el front propietari ha de corregir i provar.

**Pendent** revalidar i versionar sobre el nou SHA propietari: imports `paid_before` exactes i no negatius, límits `paid_before + current ≤ contract_total` segons el contracte de fraccionament i la semàntica real de `covered_before`, precondicions d'assignació i serialització del ledger. Mantenir flags OFF i NO-GO fiscal mentre falta aquesta evidència. No s'han fet DDL, pagaments, SMTP, Redesys, factura/PDF/QR/AEAT, FTP, merge o desplegament.
