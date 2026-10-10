# Execució manual de comprovacions dels workflows — F3

> **Integració documental de la PR #484 (2026-10-10).** Informe basat en el tall històric indicat. Aquesta PR no integra ni executa la prova PHP F3 proposada a #484, no comprova BD i no habilita producció.\n\n**Acta històrica, no reexecutada en aquest lot:** 2026-10-10 · **Branca:** `docs/f3-exclusio-validada-2026-10-10` · **Commit inspeccionat:** `b866c29163f22035c3cb69c857f41ba1353b7412`.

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

**Conclusió:** els passos estàtics executables sense checkout han estat comprovats i els pendents reals estan identificats; **no es disposa d'evidència suficient per marcar el YAML complet PASS**. No s'ha executat cap test contra `sif_dev`, `sif_test`, `sif_pre` ni `factures`; no s'ha accedit a BD productiva.

## 5. Runner F3 sense MySQL: sintaxi PHP realment executada

S'ha afegit `sif/tests/run-f3-no-db.php` com a invocador del test real `testRejectsF3ForAllEntryChannelsAndSeries()`. No connecta amb MySQL ni AEAT. S'ha copiat el fitxer **sense modificar-ne cap byte** a un entorn amb PHP 8.4.24 i s'ha executat:

```text
php -l run-f3-no-db.php
No syntax errors detected in run-f3-no-db.php
```

El hash blob Git del fitxer local i el retornat per GitHub són **idèntics**: `0e5f7b9b33de6099ef5113858c6e2a928a3cdd4c`.

**Resultat:** `php -l` del runner = **PASS verificat**. **NO s'ha executat el runner mateix**, perquè l'entorn local no disposa del bootstrap i classes completes del checkout privat.

### 5.1 Prova PHP aïllada del fragment F3

S'ha creat al **directori temporal de treball** (no al repositori) una reproducció del bloc:

```php
if ($payload['type'] === 'F3') {
    throw SifException::validation(
        'F3 is intentionally outside the declared SIF PrisMa 1.0.0 functional scope'
    );
}
```

Amb una excepció `SifException::validation(...)` que retorna codi 422, s'ha executat amb PHP 8.4.24 una bateria aïllada de les tres fonts INTRANET/ECOMMERCE/REDSYS per les sèries A/R i un contrast dels set tipus F1/F2/R1..R5:

```text
No syntax errors detected in f3-guard-fragment-smoke.php
F3 guard fragment smoke: 6/6 PASS; 7 non-F3 types unaffected
```

**Qualificació correcta:** `PASS` de la **lògica aïllada reproduïda**, no de `InvoicePayloadValidator.php` carregat des del checkout ni del test PHP complet del repositori. Aquest exercici no comprova tota la validació dels camps ni integració, DB o AEAT.

## 6. Execució equivalent a YAML en un checkout autoritzat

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

Per executar **només** el test F3 amb PHP i el checkout complet, sense cap base de dades:

```bash
php -l sif/tests/run-f3-no-db.php
php sif/tests/run-f3-no-db.php
```

Aquestes comandes són **reproduïbles**; només el `php -l` del runner copiat s'ha executat en aquesta revisió. El test funcional continua **NO EXECUTAT** en un checkout.


## 7. Criteri de merge d'aquesta PR

Es pot revisar la decisió i la matriu F3 com a documentació contrastada; el test regressiu s'ha d'executar realment sobre un checkout del HEAD, o bé documentar formalment una excepció de qualitat limitada al seu abast abans del merge. La mera existència de `.yaml` o un informe estàtic no substitueixen proves PHP/MySQL.

La implementació dels gates del worker/API és propietat de les PR #313/#324. No duplicar el seu codi a la PR #484.
