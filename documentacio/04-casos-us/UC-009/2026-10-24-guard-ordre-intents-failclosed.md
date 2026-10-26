# UC-009 — Regla fail-closed per a la segona fila d'intents AEAT (24/10/2026)

**Abast:** només la conciliació `REVIEW` / `UNCERTAIN`, sense enviament SOAP ni modificació del worker. **Candidata:** PR #1297 (successora de #1147); **font propietària:** PR #1026. No modificar `original/` ni `codi-drive/`.

## Defecte reproduït

A la font `sif/src/Service/AeatLatestSubmissionAttemptGuard.php` (Git blob anterior `a4d6ccb60c9a29196f3eb19c9b8187eb5cf1471c`), `assertUnambiguousMaximum()` rebutjava únicament dues files amb `ATTEMPT_NO` positiu i igual. Si la segona fila contenia `NULL`, `'2e0'` o un número superior al primer, **retornava sense conflicte**, tot i que les dades no acreditaven un màxim únic i coherent. Reproducció offline sobre còpia del blob exacte (PHP CLI, sense dades reals):

- fila màxima 2 i segona fila 1: ALLOWED (correcte);
- segona fila 2: BLOCKED 409 (correcte);
- segona fila `NULL`, `'2e0'` o 3: ALLOWED (defecte).
 
La columna de BD està tipificada; aquests casos són defenses contra dades o resultats anòmals i contra una projecció inconsistent. **No hi ha constància que aquest defecte s'hagi produït al hosting.**

## Correcció publicada en la candidata

`AeatLatestSubmissionAttemptGuard` rebutja amb conflicte 409 la segona fila amb número nul, zero, malformat o superior/igual al primer. Compara les cadenes decimals positives normalitzades per longitud i ordre lèxic, **sense float**, i manté el `SELECT ... LIMIT 2 FOR UPDATE` i la comparació d'identitat de l'intent seleccionat. L'error es propaga: la conciliació no actualitza l'estat fiscal ni autoritza un segon SOAP.

Proveniència: `a4d6ccb60c9a29196f3eb19c9b8187eb5cf1471c` → blob candidat `50df73477038927355e7367ee51fa92d39b57e55`. El runner `sif/tests/run-uc009-latest-attempt-pure.php` (font `426f91a47a0d1d7de3da9cef2e98ab9d6a2faf6a`; candidat `116c2826ff0342497aeec4cb7f2bf77a3ca0e92c`) incorpora **quatre regressions addicionals**, i exigeix 24 casos en lloc de 20.

## Evidència i límits

- **PASS real:** `php -l` sobre el guard modificat (PHP CLI disponible).
- **PASS real 9/9:** harness local amb la classe PHP exacta (SHA Git blob `50df73477038927355e7367ee51fa92d39b57e55`), excepció `SifException::conflict` simulada i `PDO/PDOStatement` simulats. Inclou única fila, segona fila inferior, empat, NULL, notació exponencial, zero, ordre invertit, text no decimal i decimal inferior amb zeros inicials. No és el runner oficial del repositori i el seu bootstrap no equival al d'entorn.
- **PASS real 24/24, 0 FAIL:** runner oficial `run-uc009-latest-attempt-pure.php` executat amb PHP CLI 8.4.24 des d'un arbre aïllat, reconstruït byte-idèntic al blob Git `116c2826ff0342497aeec4cb7f2bf77a3ca0e92c` i amb la classe real byte-idèntica al blob `50df73477038927355e7367ee51fa92d39b57e55`. S'ha utilitzat un `autoload.php` mínim i un shim local de `SifException::conflict` que emet 409; **no** és l'execució en checkout complet ni prova la classe real d'excepció del projecte. `php -l` del guard i runner PASS.
- **NO EXECUTAT:** checkout complet amb dependències reals; MySQL real/locks, transaccions concurrents, flux HTTP, AEAT TEST, mTLS, preproducció/producció i GitHub Actions sense runner.
- **Cap operació real:** sense SQL executat contra bases, FTP, migracions, flags, 503, secrets, SOAP ni merge.

**Regla vigent:** `REVIEW` només es reconcilia amb intent màxim inequívoc, dades persistides coherents i proves d'evidència exactes. Si hi ha contradicció o falta la segona fila vàlida esperada, fallar tancat i revisar sense reintentar automàticament.

**Dependències externes sense tancament:** #723 i #732 (requisits històrics AEAT); proposta UC-054 de capçal pendent de ratificació. Aquesta correcció no presumeix la seva aprovació ni acredita la UC-009 global com a desplegada.
