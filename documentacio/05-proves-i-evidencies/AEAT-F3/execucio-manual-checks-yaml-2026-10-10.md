# Execució manual de comprovacions dels workflows — F3

**Data:** 2026-10-10 · **Branca:** `docs/f3-exclusio-validada-2026-10-10` · **Commit inspeccionat:** `b866c29163f22035c3cb69c857f41ba1353b7412`.

**Tipus d'evidència:** comprovacions estructurals i de contracte **executades** sobre el contingut exacte dels fitxers GitHub de la branca; **no** execució dels scripts PHP de les suites `.yaml`. No és un resultat equivalent a GitHub Actions en un runner amb checkout i MySQL.

## 1. Condicions de l'entorn d'execució

- **PHP disponible:** CLI 8.4.24; **Node disponible:** 22.16.0.
- **Inaccessible al runner local:** checkout complet del repositori privat; el terminal no pot resoldre `github.com`, per tant no pot fer `git clone`/checkout.
- **Dependències mancants:** `pdo_mysql`, `mbstring`, servei MySQL 8 i comanda `mysql`.
- **Disponible per contrast:** lectura autenticada de blobs SHA exactes de GitHub i execució directa de comprovacions estàtiques sobre el seu contingut.

Per això no és lícit informar que `php sif/tests/run-tests.php`, `php sif/tests/run-uc006-tests.php`, `run-uc014-tests.php`, `run-uc015-tests.php` o `run-uc111-tests.php` han passat. Tots aquests runners requereixen un checkout i alguns MySQL. **Estat: NO EXECUTATS**.

## 2. Comprovacions executades de les definicions .yaml

S'han inspeccionat **12 workflows** de `.github/workflows/`, inclosos `sif-checks.yml`, `sif-tests.yml`, `uc006-sif-checks.yml`, `uc014-sif-checks.yml`, `uc015-sif-checks.yml` i `uc111-integration.yml`.

| Comprovació realment executada | Resultat | Abast |
| --- | --- | --- |
| Presència estructural de `jobs:` i `uses:/run:` | **24/24 PASS** | Inspecció textual; no parser YAML complet |
| Existència de rutes literals de fitxers de lint/runner als workflows | **307/307 PASS** | Contrast contra l'arbre complet del commit, sense executar les ordres |
| Anàlisi de passos amb comandes de lint/test | **328 referències de comanda identificades** | Inventari; no equival a 328 execucions |
| Comprovació de precondicions MySQL/PHP | **BLOQUEJAT** | Falten `pdo_mysql`, `mbstring`, MySQL i checkout privat |
| Execució literal de les ordres `php -l`, `node --check`, `php sif/tests/run-*.php` | **NO EXECUTADA** | No es disposa dels fitxers localment; no es declara PASS |

## 3. Checks executats sobre les fonts exactes de F3

S'han aplicat **14 comprovacions estàtiques** a `InvoicePayloadValidator.php`, `InvoiceService.php`, el test F3, auditor SQL, CLI, preflight, worker, API i runner global; el contrast de l'ordre de validació del servei s'ha repetit amb la seqüència exacta `validate()` → `createOrReuseInvoice()`.

| Contracte | Resultat |
| --- | --- |
| Rebuig explícit F3 abans de l'allowlist | PASS |
| Excepció de validació F3 | PASS |
| Allowlist F1/F2/R1..R5 sense F3 | PASS |
| Validació central abans de crear/reutilitzar factura | PASS |
| Test F3 específic present | PASS |
| Matriu de test INTRANET/ECOMMERCE/REDSYS i sèries A/R | PASS (6 casos definits; no executats en PHP) |
| Test de resposta de validació 422 | PASS (assercció present; no executada) |
| Consultes de l'auditor F3 només lectura | PASS |
| Retorn de `f3_count`, `f3_absent`, distribució de tipus | PASS |
| Codis d'error del CLI F3 | PASS |
| Preflight CLI consulta l'auditor F3 | PASS |
| Runner global requereix MySQL | PASS (precondició identificada) |
| Gate F3 de `run-aeat-worker.php` de main | **PENDENT #313** |
| Gate F3 del preflight HTTP API de main | **PENDENT #324** |

**Resultat del contrast estructural F3: 12/14 PASS i 2 mancances funcionals ja obertes**. No són dos tests PHP fallits, sinó dos guards que encara no han estat integrats a `main`.

## 4. GitHub Actions i límits

Els runs de GitHub Actions inspeccionats per a aquesta PR han acabat amb `conclusion=failure`, però els jobs consultats retornaven `steps=null` o cap pas; tampoc no es disposava de logs del job. No és correcte etiquetar aquests runs ni com a suites PASS ni com a fallades de codi PHP.

**Conclusió:** els passos estàtics executables sense checkout han estat comprovats i els pendents reals estan identificats; **no es disposa d'evidència suficient per marcar el YAML complet PASS**. No s'ha executat cap test contra `sif_dev`, `sif_test`, `sif_ptre` ni `factures`; no s'ha accedit a BD productiva.

## 5. Execució equivalent a YAML en un checkout autoritzat

Aquesta és la reproducció manual dels passos pertinents, amb l'entorn MySQL de proves disponible i sense tocar producció:

```bash
php -v
php -m
find sif -name '*.php' -print0 | xargs -0 -n1 php -l
node --check codi-drive/intranet-actual/js/sif-registres-aeat.js
php sif/tests/run-tests.php
php sif/tests/run-uc006-tests.php
php sif/tests/run-uc014-tests.php
php sif/tests/run-uc015-tests.php
php sif/tests/run-uc111-tests.php
```

Per executar **només** el nou test F3 sense MySQL, en un checkout real amb PHP i el bootstrap disponible:

```bash
php -r 'require "sif/tests/bootstrap.php"; require "sif/tests/Unit/InvoicePayloadValidatorTest.php"; (new \\Prisma\\Sif\\Tests\\Unit\\InvoicePayloadValidatorTest())->testRejectsF3ForAllEntryChannelsAndSeries(); echo "PASS F3\\n";'
```

Aquestes comandes són **reproduïbles però no executades aquí**. No s'han de copiar al servidor PROD sense adaptar el procés d'acceptació.

## 6. Criteri de merge d'aquesta PR

Es pot revisar la decisió i la matriu F3 com a documentació contrastada; el test regressiu s'ha d'executar realment sobre un checkout del HEAD, o bé documentar formalment una excepció de qualitat limitada al seu abast abans del merge. La mera existència de `.yaml` o un informe estàtic no substitueixen proves PHP/MySQL.

La implementació dels gates del worker/API és propietat de les PR #313/#324. No duplicar el seu codi a la PR #484.
