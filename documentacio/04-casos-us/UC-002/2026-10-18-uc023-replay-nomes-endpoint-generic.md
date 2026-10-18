# UC-002 / UC-023 — El registre genèric no pot crear fraccions noves

**Tall:** 18/10/2026. **Responsabilitat del fitxer:** PR #903, endpoint `sif/public/api/payments/register.php`. **Receptor dedicat de noves fraccions:** PR #929, `/api/payments/installment.php`. **Estat:** IMPLEMENTAT en branca / PROVAT amb PDO simulat / NO INTEGRAT / NO-GO operatiu.

## Regla vigent i defecte revalidat

DEC-FRAC-2026-10-11-01/05 i DEC-GOV-2026-10-11-01: un mateix rebut extern ha de tenir un únic CHARGE, una assignació fiscal íntegra i un lot immutable de matrícula. El canal genèric de cobrament UC-002 no és una altra autorització per crear fraccions UC-023.

La versió anterior del `register.php` de la mateixa #903 mantenia `INSTALLMENT_PAYMENT` a la llista d'assignacions autoritzades i invocava `InstallmentEnrollmentFundAllocationService` després de `PaymentService`. Això podia crear **un CHARGE fraccionat nou** sense passar pel gateway dedicat, la seva identitat de comanda, auditories i semàntica postcommit. També permetia que un replay històric amb el lot absent fos reconstruït per l'escriptor genèric, en comptes de reclamar conciliació.

**SUPERADA PER aquest increment de #903 únicament la creació de fraccions NOVES des del registre genèric.** La ruta per a cobraments ordinaris `INVOICE_PAYMENT` no canvia; la recuperació d'un pagament fraccionat genèric ja confirmat es conserva sense crear diners o lots nous.

## Implementació i flux

- `Uc023GenericInstallmentReplayGate::assertReplayOnly(PDO, payload)` s'executa al `register.php` **dins la transacció de PaymentActionGateway i abans de PaymentService::registerPaymentInTransaction**. No crea escriptures econòmiques ni altera `InvoiceService`.
- Només actua quan l'entrada inclou `INSTALLMENT_PAYMENT`. Exigeix un sol `CHARGE` manual INTRANET, clau idempotent ja present a `payment_transaction` (SELECT FOR UPDATE), `ESTAT=CONFIRMED` i UUID_PAYMENT original.
- Llegeix sota locks **una única** `payment_allocation` i **un únic** `enrollment_fund_movement`, amb mateixa factura, import en cèntims, `INSTALLMENT_PAYMENT`, `EXTERNAL_ALLOCATION`, EUR i `ID_INSC_DESTI` de la comanda. Comprova també que la suma esperada és el mateix import del payload.
- Si no existeix la clau, el pagament no és confirmat, no hi ha lot o qualsevol procedència divergeix: **409**, sense crear un segon cobrament i sense reparar silenciosament dades antigues. Si falta clau o identitat d'entrada: 422.
- Si el registre preexistent és coherent, el flux general continua per `PaymentService`, que verifica el hash íntegre de payload i l'exclusivitat del rebut extern; `InstallmentEnrollmentFundAllocationService` revalida el lot existent. Aquest guard NO substitueix aquestes comprovacions.
- L'entrada `INVOICE_PAYMENT` ordinària retorna de seguida, sense consultes addicionals. No es relaxen els guards de tipus fiscal, rol, HMAC, CSRF, factura rectificada o capacitat.
- **L'alta nova** de fracció sobre F1 existent continua a `sif/public/api/payments/installment.php` (#929). El primer avançament sense F1 encara exigeix atestació manual real i emissor fiscal atòmic, no un fallback genèric.

## Fitxers, SHA i proves

| Fitxer | Git blob verificat |
| --- | --- |
| `sif/src/Service/Uc023GenericInstallmentReplayGate.php` | `82803da31e399d866316a1425041a52375beed7c` |
| `sif/public/api/payments/register.php` (connexió del guard) | `4cd9104c8bc4d8b7a0c1da60bc4fc76e43457ae7` |
| `sif/tests/run-uc023-generic-installment-replay-no-db.php` | `e930b2db48883b408ceafdd9dfcb5f9cb08cf531` |
| `sif/src/Domain/StrictMoneyCents.php` (de main, intacte) | `672e608abc8c76f6a9976e33a1d227776bab649f` |

**Executat localment amb PHP 8.4.24:** els dos fitxers PHP de guard i runner versionat són byte-idèntics al GitHub, i `php -l` de tots dos PASS; **25 PASS / 0 FAIL** amb PDO simulat que verifica els paràmetres `WHERE IDEMPOTENCY_KEY` i `WHERE UUID_PAYMENT`. Inclou dos casos acceptats (UC002 ordinari i replay amb lot), i rebutjos de clau nova/alienada, pagament no confirmat, lot absent/duplicat, matrícula aliena, import o factura alterats, moviment no CHARGE, mètode incorrecte i precondició transaccional absent. Cap nou CHARGE ni email executat.

**NO EXECUTAT:** test combinat d'endpoint amb HMAC real, MySQL 8/dues connexions, conciliació efectiva de replays legacy, tests PHP complets de #903, DEV/TEST/PRE/PROD, permisos i desplegament. El codi només està a #903, que continua DRAFT. Els 503 de la intranet, i la separació #929/#903, es preserven.

**No aprovar l'activació** de la UC només perquè el guard i el runner hagin passat. Si un rebut històric no té un lot reconciliat, cal revisió específica, mai backfill del registre genèric.
