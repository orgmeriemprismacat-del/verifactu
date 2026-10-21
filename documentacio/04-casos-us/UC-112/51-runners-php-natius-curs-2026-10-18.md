# UC-112/51 · Regressions CURS amb PHP natiu i fonts Git exactes (18/10/2026)

**Estat global: PARCIAL / NO-GO E2E.** Aquesta és una continuació efectiva de les proves: tres runners originals i les classes PHP completes afectades **EXECUTATS**, però només en entorn local mínim sense MySQL ni Redsys. Complementa [dossier 49](49-revalidacio-gates-main-ad46034-2026-10-18.md) (predicats estàtics) i [dossier 50](50-runner-offline-triestat-2026-10-18.md) (classificador triestat del runner pare), sense confondre-les amb el conjunt de 34 subprocessos.

## SHA, propietat i regla governant

- `main@ae658a01e82964281ab362dd01c89dd441b589c4` en començar les proves. El front [#1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096) era `2ea08e22b7a5078143f9756b106f18fd21846c1e`; nova revisió d'owner `3848b53925afe21f4f98e1663be979226f236ef4` basada en `main@2e896a69ed75921cf65d157b1264f8590341eec5`. Els cinc blobs crítics (dos serveis CURS i tres runners originals) **coincideixen entre tots dos HEADs de la PR**.
- `CourseIntentSnapshotValidator.php` SHA `b4a64958d7106a5db00baf982f6c37377f9eb90f`.
- `CoursePaymentCommercialStager.php` SHA `38222f95354951cc766f6aae8e7e0d6de003ab4a`.
- DEC-UC112-RENEWAL-2026-10-16-01 (ACORDADA): **mai** renovar un intent pel silenci del callback o per caducitat; únicament després de comprovació bancària definitiva sense càrrec i evidència auditada. DEC-UC106 conserva matrícula/IDPAG impagats i UC-115 continua PAUSADA. No hi ha canvi de regla ni decisió fiscal nova.

## Què s'ha executat exactament

En un arbre local temporal sota `sif/` s'han reconstituït els fitxers **byte a byte** des de GitHub privat (connector autenticat). Tots els fitxers PHP carregats i els tres runners s'han contrastat amb `git hash-object` i el SHA del blob remot; `php -l` ha donat **12/12 PASS**. El runtime és **PHP 8.4.24 CLI**, amb les extensions `ctype` i `PDO` carregades. No és un checkout complet del repositori ni una prova de totes les seves dependències.

| Runner original | Comprovacions | Resultat |
| --- | ---: | --- |
| `run-uc112-course-frozen-nondiscount-no-db.php@c42c87c2` | 83 exemples + 10.100 combinacions de cèntims | **10.183 PASS / 0 FAIL**, exit 0 |
| `run-uc112-course-staging-balance-no-db.php@1cc3fef4` | 39 exemples + 10.100 combinacions de cèntims | **10.139 PASS / 0 FAIL**, exit 0 |
| `run-uc112-course-staging-replay-fakepdo.php@2f5fda65` | 51 comprovacions de creació, replay i enllaç | **51 PASS / 0 FAIL**, exit 0 |
| **Total verificat** | **3 runners originals** | **20.373 PASS / 0 FAIL** |

Els tres processos tenen **stderr buit**. L'[evidència JSON completa](../../05-proves-i-evidencies/UC-112/2026-10-18-runners-originals-php84-sha-exactes.json) conserva tots els blobs SHA, versió PHP, ordres executades, sortides SHA-256, codis de sortida i límits.

Els casos cobreixen: identitat exacta `ID/IDPAG` i alias del snapshot; imports sense `float/bool`, desbordament i formats llegats amb coma; saldo `contract_total - paid_before`; descompte contractual; rebuig de sobrecobraments; inexistència d'escriptures/consultes PDO prematures; transacció obligatòria en `stage()` i `attachIntent()`; creació d'operació, participant i línia; reús amb snapshot fiscal `EXEMPT/E1`, preu, NIF, correu i línia inalterables; impossibilitat de reutilitzar una operació amb `UUID_PAYMENT` o `UUID_FACTURA` confirmats, estats no elegibles o intenció diferent; fracció nova com a esdeveniment comercial diferent.

**Precisió important:** el tercer runner utilitza un **PDO simulat amb els repositoris PHP reals**, no un servidor MySQL. És una prova funcional de les classes i el seu cablejat SQL sintètic, però no acredita locks, restriccions InnoDB, commits ni recuperació en concurrència real.

## Què queda fora i no s'ha de promocionar com a PASS

- **NO EXECUTAT:** runner pare `run-uc112-selective-offline.php` complet de 34 subprocessos en un checkout íntegre, PHP 8.2, MySQL 8 amb dues sessions, migracions, banc/Redsys signat i HMAC HTTP, worker/CHARGE/factura/AEAT/PDF/QR/SMTP, build físic del paquet i DEV/PRE/PROD.
- Un `php -n` nu pot no carregar `ctype`, imprescindible per `ctype_digit()`; no és cap FAIL del camí de producció validat amb extensions requerides.
- F-01 multireceptor, F-03 escola i GRUP/PACK mantenen propietaris i límits separats. La presència de capacitat `NULL` als stagers no certifica una plaça reservada.
- **NO MERGE:** els dos PHP CURS encara existeixen només a la PR #1096, i aquesta addenda no justifica un GO E2E o desplegament.

## Traçabilitat i vigència

**SUPERADA PER aquest dossier** només la frase històrica que els tres runners PHP originals sobre les classes completes «NO EXECUTATS» en qualsevol entorn. Aquesta execució local és verificable i limitada als blobs indicats; no supera cap pendent de proves MySQL/entorn, ni reemplaça els resultats d'altres commits. Conservar `original/` i `codi-drive/` com a fonts de contrast inalterades, i no obrir una implementació competidora de #1096.

**Accions d'aquest lot:** proves locals amb dades sintètiques + documentació i evidència en branca propietària. Sense merge, BD, FTP, banc, migracions, secrets, flags ni desplegament.

## Addenda: runner pare triestat exactament executat

El runner propietari `sif/tests/run-uc112-selective-offline.php@9ba98ba608aed7d7308ac65ac8be3ed4ecfc7e4c` s'ha recuperat també en bytes exactes de GitHub i executat amb PHP 8.4.24:

- `php sif/tests/run-uc112-selective-offline.php --self-test-status`: **6 PASS / 0 FAIL**, exit **0**, sense stderr.
- `php sif/tests/run-uc112-selective-offline.php` **sobre l'arbre temporal parcial**: **8 subprocessos PASS / 0 FAIL / 26 NO EXECUTAT**, exit **2**. Els 8 corresponen a cinc lints i als tres runners CURS originals d'aquest dossier.
- El codi `2` significa que falten precondicions/fitxers del checkout i no es confon amb el codi `1` de FAIL funcional. Cap dels 26 controls no executats s'ha comptat com a PASS, i cap FAIL de runtime s'ha inventat.

**Això continua sense ser l'execució del paquet complet de 34 subprocessos**: quan es disposi del checkout íntegre cal reexecutar-lo amb tots els fitxers. Els hashes de stdout i stderr del runner pare consten en l'[evidència JSON](../../05-proves-i-evidencies/UC-112/2026-10-18-runners-originals-php84-sha-exactes.json), que conserva els resultats originals dels tres runners com a proves independents. Les proves de MySQL/Redsys/AEAT/SMTP/DEV/PRE/PROD continuen ajornades i no certificades.
