# UC-112/35 · Identitat Redsys literal abans del guard escolar (propietari #852)

**Data:** 17/10/2026. **Abast únic:** reconciliar el creador genèric `sif/src/Service/RedsysPaymentIntentService.php` de la PR [#852](https://github.com/orgmeriemprismacat-del/verifactu/pull/852) amb les proteccions bancàries que ja formen part del `main`. **NO** es fusiona cap PR, no es desplega ni s'aplica cap migració/flag.

## Font de veritat i procedència

- `main@04f2d65dadc08b91f0449bb32157fe5e251b5dd2`; codi genèric `RedsysPaymentIntentService.php@4c6af7971804e6a61b8742a035d6cc7db5e5b02a`.
- Abans de corregir, la branca #852 aportava correctament el control **UC-112 SQL NULL vs venciment invàlid** i el guard F-03 de `GroupSchoolPayerTakeoverGuard`, però retrocedia a `dsOrder` permissiu de 40 caràcters, `currency` de tres lletres i `terminal` de vint caràcters; normalitzava ordre i terminal i comprovava aquests camps després del guard F-03 (que pot llegir MySQL).
- **Codi actualitzat dins la mateixa PR propietària:** commit `2ddfdbb7123582e6c13d6b197c7b34defed48e38`, nou blob `93f879c02d7b0eee68340fadcd65c004bb42fe1c`. Reutilitza exactament els tres mètodes de main, **sense reescriure la lògica pròpia de #852**, i mou la validació abans del guard.
- Les classes modernes SIF no tenen una còpia executiva equivalent a `codi-drive/` o `original/`; aquells arbres no s'han modificat ni són destinació de cap promoció. **SUPERADA PER aquest tall** només la interpretació que el candidat #852 podia substituir sense revisió el contracte bancari de main; el fix de `EXPIRES_AT` continua propietat seva i encara no és a main.

## Contracte executable preservat

`RedsysPaymentIntentService::create()` primer valida snapshot, IDPAG, origen i import; **abans de consultar l'assumpció escolar o qualsevol snapshot/ledger legacy** fixa aquests tres valors:

- `ds_order`: seqüència **literal** amb quatre dígits inicials i fins a vuit alfanumèrics més, sense trim; el callback signat i la identificació persistida han de concordar.
- `currency`: únicament EUR (`978` a Redsys); conserva la transformació `strtoupper` de main, però no accepta `USD`, `978` textual ni espais.
- `terminal`: identificador textual de **1–3 dígits**; no retalla espais i no accepta longituds arbitràries.

Després manté `GroupSchoolPayerTakeoverGuard`: CURS/USOC comproven ID_INSC/IDPAG; GRUP consulta la revocació per assumpció escolar. No es canvia la política fiscal, l'operació o les claus signades. L'objecte intent persisteix exactament `$dsOrder`, `$currency` i `$terminal` prevalidats.

Es manté, separadament, l'enduriment aprovat de UC-112 per a reús de `PENDING`: `EXPIRES_AT === null` històric és possible, però camps absents, buits, explícits invàlids o vençuts **no** poden tornar al TPV. La retirada per falta de callback continua condicionada a **DEC-UC112-RENEWAL-2026-10-16-01**, prova bancaria de tancament definitiu sense càrrec, no al simple silenci de Redsys. DEC-UC106 conserva matrícula, i UC-115 resta PAUSADA.

## Proves versionades i execucions acreditades

- **Nou runner sobre la classe original quan es disposi del checkout:** `sif/tests/run-uc112-generic-bank-identity-owner-no-db.php@d13c10eb51e7aa680898be3f2d63ae86145bfd47` (28 casos dels tres validadors privats i 10 refusos `create()` abans de SQL, amb PDO que llança error si rep una consulta).
- **Runner anterior conservat:** `sif/tests/run-uc112-generic-null-expiry-owner-no-db.php` (30 casos en tres zones). Els dos s'executen al workflow `.github/workflows/uc112-generic-null-expiry.yml@4964968fc240cad71cbcfa28ae5506b23fe79819`, preparat per PHP 8.2 i 8.4.
- **Inspecció directa dels blobs GitHub:** 10/10 controls PASS (tres mètodes byte a byte respecte de main, ordre pre-SQL, guard escolar i NULL estricte). Composició de quatre **HEADs independents** #976/#856/#852: 11/11 predicats estàtics PASS, **no** un arbre integrat ni un programa executat.
- **PHP 8.4.24 executat localment:** el fitxer de test exacte és idèntic al blob de GitHub (verificat amb `git hash-object`); lint **PASS** i **38 PASS / 0 FAIL** sobre una rèplica aïllada dels tres mètodes i del pròleg `create()`. **No** és una execució de la classe de producció completa: no hi havia un checkout complet del repositori en aquest entorn. Les proves específiques de MySQL/Redsys/CI PHP de codi real es mantenen NO EXECUTAT, no PASS inferit.
- [Evidència JSON amb SHA i límits](../../05-proves-i-evidencies/UC-112/2026-10-17-pr852-bank-identity-reconciled.json).

**Comandes per a una execució real en un checkout íntegre de la branca #852:**

```bash
php -l sif/src/Service/RedsysPaymentIntentService.php
php -l sif/tests/run-uc112-generic-bank-identity-owner-no-db.php
php sif/tests/run-uc112-generic-bank-identity-owner-no-db.php
php sif/tests/run-uc112-generic-null-expiry-owner-no-db.php
```

## Reexecució addicional de compatibilitat SQL NULL (17/10/2026)

S'ha executat **també** `sif/tests/run-uc112-generic-null-expiry-owner-no-db.php` amb PHP **8.4.24**, fent servir un fitxer de test **idèntic byte a byte** al blob GitHub `84be3df0e5c973d7ac2d47f52b6eea6d75275af2` (`git hash-object`): `php -l` **PASS** i **30 PASS / 0 FAIL** en tres zones horàries. Aquesta execució reutilitza la **mateixa classe parcial local mirall**, a la qual s'han incorporat els mètodes temporals de la font original; **no és una execució sobre la classe completa del checkout**. Agregat local: **68 PASS / 0 FAIL** (38 validadors/creació + 30 reús/NULL), sense BD ni banc. Els tests complets de les classes originals continuen no executats en aquesta sessió, i el CI de GitHub no certifica el seu resultat. [Evidència detallada](../../05-proves-i-evidencies/UC-112/2026-10-17-pr852-bank-identity-reconciled.json).

## Dependències i estat final

- **#976** és propietari dels hooks GRUP, rerelectura de cinc termes immutables i replay amb journal/claim/cua abans del resultat idempotent.
- **#856** és propietari del reús PACK fraccionat, del DS_ORDER literal i del venciment estricte; el seu guard F-01 multireceptor NO habilita cap emissió multireceptor.
- **#852** és propietari exclusiu del guard genèric SQL NULL + reconcilació de la identitat bancària descrita aquí; no fusionar la resta de la PR F-03 només per UC-112.
- **#1019** conserva el lector signat de consulta d'estat CURS/USOC. En main ja existeixen el motor de retirada, repositori, dues CLI i les vuit declaracions de paquet, però no els deltes específics de #976/#856/#852.

**DOCUMENTAT i IMPLEMENTAT EN BRANCA** per a aquest delta; **PROVAT parcialment** en estàtica/PHP d'extracte; **PROVAT sobre checkout complet**, MySQL, banc, HTTP, worker, factura, correus, AEAT/PDF **NO EXECUTAT**; **INTEGRAT A MAIN: NO**; **DESPLEGAT: NO**. La UC-112 global continua PARCIAL i no ha de declarar-se acabada amb aquesta PR.

**No s'ha fet:** merge, migra-ció, escriptura fiscal, FTP, desplegament, execució de `--apply`, exposició de secrets o activació de flags.
