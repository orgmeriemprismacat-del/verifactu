# UC-058 — Rebut manual postclaim i resum d'una única factura (27/10/2026)

**Estat:** implementat en candidata [PR #1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331), no fusionat a `main`, sense desplegament ni flags activats. No s'introdueix una política fiscal nova; es fa complir la vinculació única aprovada per `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01` i els registres `DEC-FRAC-2026-10-11-01/05`.

## 1. Evitar un segon SMTP quan l'estat del rebut manual canvia

**Defecte:** `ManualCourseReceiptDeliveryWorker::processOne()` comprovava `SENDING` després de `claim()` i la relectura del rebut, però si trobava `SENT`, `CANCELLED`, `FAILED`, `PENDING` o una fila absent, llançava una excepció atrapada pel bloc de `PRE_SEND_CONFLICT`. Aquest bloc intentava `delivery->complete(false)`, amb risc de trepitjar una conciliació posterior o d'aturar el consumidor amb un error de transició. No podia demostrar que encara posseïa una fila `SENDING`.

**Correcció:** commit `c1300b06b6f732a179e62ff003bf681af0a1b0b6`, `ManualCourseReceiptDeliveryWorker.php`. La relectura exigeix `stillClaimedForDispatch()` i retorna directament `REVIEW_REQUIRED`, `POSTCLAIM_STATUS_CHANGED`, `sent=false` quan falta la fila o l'estat no és exactament `SENDING`. Aquesta branca **no fa SMTP ni `complete(false)`**; l'inspector i la conciliació humana conserven la responsabilitat del resultat terminal. Les comprovacions existents de UUID, hash, contingut, destinatari i la política `SENDING` ambigu sense reenviament no es modifiquen.

**Regressió:** `sif/tests/run-uc058-manual-postclaim-state-no-db.php`, commit `59cd2a7e78ae9ac3cb7bbad7e7e4dc6ff8d7aed0`, prova deu estats de forma pura amb `ReflectionMethod` sobre la classe real i tres fronteres de font (ordre `claim→relectura→guard→compositor→SMTP`, retorn abans de `complete/send`, i preservació de la resta de guards). No obre PDO real ni envia cap correu.

## 2. Resum UC-047 del rebut original exacte

**Defecte:** `Uc023PostcommitManualNoticeRuntime::verifiedUc047Summary()` acceptava `invoice_count > 0`; un resum amb dues factures `VERIFIED` podia autoritzar `MANUAL_INSTALLMENT_RECEIPT` encara que la primera F1 i el rebut ordinari són d'una única factura fiscal. Els altres dos recorreguts (`Uc023FamilyPostcommitRecovery` i `Uc002OrdinaryManualReceiptPostcommitRuntime`) ja exigien `invoice_count === 1`.

**Correcció:** commit `dc6c907af47b22b3f74c5a434f3982e7080fd45d`, comparació estricta `($summary['invoice_count'] ?? null) === 1`. No canvia cap import, factura, resum WEB, clau idempotent ni SMTP. Regresions negatives addicionals a `run-uc058-postcommit-summary-guard-no-db.php`: `2`, `-1` i `1.0`, a més dels valors invàlids existents; commit `d1b83af95baf7b321accd73e33e3efe6baab8ce0`.

## 3. Qualificació exacta de les proves

- **Executat nativament en PHP 8.4.24 aïllat:** 34/34 assercions dels guards tipificats de UC-023/047/058, i 10/10 del guard `SENDING` manual. S'han contrastat els cossos de les dues funcions contra els blobs GitHub per FNV1a32 (`8908f8d3` i `4624c7ac`); `php -l` correcte sobre els dos harnesses. **Això no és el runner oficial de la PR ni E2E.**
- **Inspecció de font GitHub:** cinc comprovacions de connexió, ordre, resum exacte i configuració del gate sense duplicats.
- **Gate oficial `sif/tests/run-uc058-implementation-offline.php`:** registra **14 suites** després d'afegir el nou runner manual (commit `64a9c6f9832629084dddc46134fdf3480d34a6b1`). Està preparat, **no executat nativament sobre el checkout complet**. Els totals antics de 12/13 suites són històrics superats només en el recompte.
- **Pendent:** la validació PHP completa, MySQL8/dues sessions, reintents, HTTP/HMAC/CSRF, SMTP amb bústia QA, E2E DEV, builder PAY i comprovació de migracions. L'ajornament per la fase conjunta es manté a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

[Evidència amb hashes, commits i proves](../../05-proves-i-evidencies/UC-058/2026-10-27-manual-postclaim-one-invoice-guards.json).

**Tancament d'aquest increment de codi: SÍ en branca.** **Integració a main: NO.** **Acceptació / validació d'entorn: NO.** **Sense SMTP real, FTP, DDL, canvi de flags, CHARGE/F1 nou ni AEAT.**
