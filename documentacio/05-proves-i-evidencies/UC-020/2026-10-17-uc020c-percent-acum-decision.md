# UC-020c — Evidència de les decisions sobre percentatge i ACUM

**Data:** 2026-10-17. **Decisió parcial aprovada:** [DEC-UC020C-2026-10-17-01](../../../00-control/01-governanca/DEC-UC020C-2026-10-17-01.md). **PR:** [#978](https://github.com/orgmeriemprismacat-del/verifactu/pull/978). No equival a merge ni a GO.

## Regressió de paritat percentual àmplia — 17/10/2026

Prova nova `sif/tests/Offline/Uc020cPercentageParityPropertyOfflineTest.php`, **blob SHA `2714b042452edb6bf1528f486d3f82988c26f21e`** (coincideix amb `git hash-object` de la còpia local executada). Executa el **motor productiu WEB** `CourseTemporalPromotionProof` i el **validador productiu SIF** `TemporalCourseSnapshotPolicy` sobre 149 bases en cèntims —petites, pròximes a mitjos cèntims i imports més grans— i els percentatges 1..99.

**Executat amb PHP 8.4.24: `14.343/14.343 PASS`**, amb `php -l` PASS, sense MySQL, pagaments, rellotges externs ni emissió fiscal. Es comprova per a cada cas admissible la reducció `intdiv(base_cents * pct + 50, 100)`, el net, el percentatge, l'empremta i la concordança del snapshot WEB → SIF, fins i tot quan la tarifa actual de `curs` ja és diferent. Les tarifes que arrodoneixen la reducció a zero o el net a zero no són facturables per UC-020c i queden excloses explícitament d'aquesta prova de paritat.

```bash
php sif/tests/Offline/Uc020cPercentageParityPropertyOfflineTest.php
```

La nova prova està inclosa en `.github/workflows/uc020c-temporal-offline.yml`, en el preflight offline conjunt i en el contracte d'aïllament del runner. **No equival a provar MySQL, concurrència, Redsys, AEAT o E2E.** El preflight complet de tots els executors encara no té PASS acreditat.

---

## Resultat de reconciliació

1. WEB `CourseTemporalPromotionProof`: `PERCENTATGE` sempre aplica sobre el preu base original, amb descompte arrodonit a cèntims una vegada. `PREU` ha de correspondre al net. No accepta `PERCENTATGE=0` com a manera encoberta d'introduir un preu fix; l'oferta de net zero no és cobrable per aquest circuit.
2. PAY/SIF `TemporalCourseSnapshotPolicy`: exigeix el mateix percentatge i recalcula sobre el base congelat abans de comprovar hash v2. El guard final `TemporalCourseInvoiceSnapshotGuard` rebutja el mode `AMOUNT` amb origen temporal i els percentatges incompatibles.
3. La migració additiva `2026_10_16_course_enrollment_temporal_snapshot.sql` porta CHECK `PERCENTATGE BETWEEN 1 AND 99` per a promocions temporals cobrables, sense executar-se.
4. ACUM: `CourseTemporalPromotionAccumulationPolicy` consulta `promocions.ACUM` des de la fila WEB seleccionada, abans d'IDPAG i SMTP, i exigeix exactament 1. Rebutja ACUM 0, absent, suplantacions i codis de `trobades`. **ACUM=1 és necessari, no suficient**: el circuit acumulat encara rebutja `COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY`, perquè no hi ha fórmula d'apilament ni snapshot comercial/fiscal doble aprovat ni integració del claim #967. Això és un NO-GO deliberat, no suport funcional d'acumulació ja activat.
5. El selector i el preview TIPUS=15 segueixen en conflicte potencial i no es canvien sense acord; front propietari #963.

## Proves PHP nadiues executades sense BD

Entorn local: PHP CLI **8.4.24**. Els nou fitxers següents s'han recuperat de GitHub i reconstruït al model de fitxers. **Tots els blobs SHA que calcula `git hash-object` sobre els fitxers executats són exactament els remots**. `php -l` PASS dels nou:

| Fitxer | Git blob exacte |
| --- | --- |
| `web/inc/CourseTemporalPromotionProof.php` | `6bd0a3ec2954b480bf28404fa54d1c6e6ff07178` |
| `web/tests/uc020c_temporal_promotion_proof_test.php` | `96b8595c446120462e25c9672f1e8e45904333e3` |
| `web/inc/CourseTemporalPromotionAccumulationPolicy.php` | `59f60813eb58efd89fd2ce3677ac10946d575838` |
| `web/tests/uc020c_accumulation_flag_offline.php` | `81235f15bb08538aaa3aaabc69d1c63cd3ea04b3` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/src/Repository/TemporalCourseSnapshotPolicy.php` | `a39dbf52ba7077297c275905a443e13ee74a72ce` |
| `sif/tests/Offline/Uc020cPercentDecisionOfflineTest.php` | `e72daa258aac4c896318fb37da654d0bda346e71` |
| `sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php` | `e7d1db8f1cc1c0514761a4e5e789a797b49222e8` |
| `sif/tests/Offline/Uc020cTemporalInvoiceSnapshotGuardOfflineTest.php` | `321e3d9c7bb72f706eeb35a342851a37c0ad924e` |

```text
UC-020c pure proof: 53 checks PASS (no DB / no write / no E2E)
UC-020c promo accumulation ACUM necessary-only gate: 26 PASS (no DB)
UC-020c approved percentage WEB-to-SIF: 12 PASS (no DB)
UC-020c final invoice temporal guard: 40 PASS (offline, no invoice)
```

**Total d'aquest tall: 131 comprovacions natives PHP PASS, 9 fitxers amb lint PASS.** No inclou altres proves de tall anterior, ni compta revisió estàtica com a PHP. El test de promocions simulades `uc020c_temporal_mysqli_simulated_test.php` i la suite offline completa han estat modificats i encara **NO EXECUTATS sobre el HEAD final** en aquest tall; cal revisar les regressions amb les versions finals de codi.

Comandes per executar en checkout complet:

```bash
php web/tests/uc020c_temporal_promotion_proof_test.php
php -n web/tests/uc020c_accumulation_flag_offline.php
php sif/tests/Offline/Uc020cPercentDecisionOfflineTest.php
php sif/tests/Offline/Uc020cTemporalInvoiceSnapshotGuardOfflineTest.php
node sif/scripts/preflight-uc020c-code-release.cjs
```

Les primeres quatre s'han executat amb fonts verificades. El preflight conjunt no s'ha executat al model local.

## Contrast estàtic sobre el HEAD conciliat

**19/19 comprovacions estàtiques PASS** sobre els blobs vigents de #978 després de rebase selectiu: comprovació `ACUM` de la fila SQL `promocions` abans del guard de preus, `ACUM=0` denegat, `ACUM=1` encara sense snapshot compost, exclusió de `trobades`, càlcul percentual coherent WEB/SIF, `PERCENTATGE BETWEEN 1 AND 99` en DDL, guard final fiscal només percentual, preflight i CI amb les dues proves noves, helper al manifest i conciliació del registre de decisions UC-069/087/088 de `main`. Aquestes 19 són **verificacions de text de codi**, no PHP natiu ni E2E; no se sumen a les 131 comprovacions PHP.

`sif/scripts/preflight-uc020c-code-release.cjs` passa de 20 a **22 scripts offline**; el seu resultat conjunt continua **NO EXECUTAT / NO ACREDITAT**. Les dades de `web_dev` (rows amb percentatge zero o ACUM), MySQL i els intents Redsys continuen sense verificació física.

## Regles i bloquejos pendents

- **Ordre/base de càlcul del segon descompte** quan `ACUM=1`. Aquest és un punt pendent real, no una regla inferida de la base de dades. Necessita també proveïdor únic de codi #967, snapshot d'ambdues components, fraccionament i fiscalitat.
- **TIPUS=15**, quan concorre amb opcions documentals: preview/PriceGuard #963, no hi ha regla substitutiva confirmada.
- Proves de dues sessions InnoDB, migracions i triggers/grants realment instal·lats, Redsys sandbox, factura AEAT/PDF, E2E DEV/PRE, permisos/flags i CI de GitHub amb steps visibles.

**Cap merge a `main`, cap FTP, cap SQL executat sobre BD ni canvi d'entorns.**
