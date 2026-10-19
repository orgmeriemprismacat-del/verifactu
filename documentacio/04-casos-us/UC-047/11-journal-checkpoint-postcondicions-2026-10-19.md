# UC-047 — Postcondicions de journal abans de VERIFIED (19/10/2026)

**Resultat:** codi i regressió publicats a la PR propietària [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946). **Només el mètode exacte `finish()` s'ha provat localment amb persistència simulada**. No s'ha executat la suite completa ni MySQL real. PR DRAFT, sense merge, DDL, FTP, flags, cron ni desplegament.

## Fonts de veritat i abast

- `main` consultat: `2e896a69ed75921cf65d157b1264f8590341eec5`. Candidata #946 abans d'aquest lot: `5e5602c31aa8d769527f714faf399ff309d95ec9`. Segons compare, 135 commits actuals a main no estan presents a la candidata i hi ha 36 commits de diferència a favor de la branca; això **no** és una ordre per fer merge/rebase. Cal conciliació selectiva abans d'integració autoritzada.
- Consultats AGENTS.md, DEC-GOV-2026-10-11-01, registre de decisions i dossiers UC047/03–10. **DEC-UC047-STATE-2026-10-16-01**, aprovada i documentada a #946, obliga a preservar revisió/estat vigents sense inventar emissió o cobrament. Es manté l'històric de la proposta UC047-STATE-01 **SUPERADA PER** aquesta decisió.
- Fitxer corregit `sif/src/Repository/LegacySummaryProjectionJournal.php`: blob anterior **`699821c837b904647d00c38954ae3bf1e5edca7d`**, blob nou **`3e727c200042d8608b9b56f824870a5896037cc7`**; [commit f5065d7c](https://github.com/orgmeriemprismacat-del/verifactu/commit/f5065d7c422252a9a4e820925f6d088bd53411fe).
- `sif/tests/Support/Uc047JournalPdo.php` adaptat: **`1b282ce53dfa946272e4ecb5c61a4d54362b7988`**, commit [8d11bd14](https://github.com/orgmeriemprismacat-del/verifactu/commit/8d11bd1409ab94215c6fac807a1a93bd781a1213).
- Contracte nou `sif/tests/Contract/uc047-journal-checkpoint-postconditions-no-db.php`: **`90db6f5bba27b454bc802f08620973f485e7224f`**, commit [50b8817d](https://github.com/orgmeriemprismacat-del/verifactu/commit/50b8817ddc65bd44f8df5e9cf6cae65e2543bd6b).

## Defecte UC047-JOURNAL-CHECKPOINT-01

Després del commit WEB, el journal SIF `LegacySummaryProjectionJournal::finish()` actualitzava els outcomes per relació i la capçalera de la petició, i afegia l'esdeveniment terminal. Considerava l'`execute()` SQL com a prova suficient que `UPDATE` havia persistit el resultat esperat.

Un `execute()` pot retornar èxit si la clàusula `WHERE` no ha actualitzat cap fila. Sense verificació de postcondicions, una petició podia quedar enregistrada amb estat global `VERIFIED` i outcomes `PENDING` o amb capçalera no actualitzada. Risc reproduït amb PDO simulat; no s'ha detectat al servidor real.

## Correcció acotada

1. El journal continua executant-se en una única transacció pròpia, sense escriptures a `factura`, `payment_transaction`, `payment_allocation` ni `fact_rels`.
2. Després de cada `UPDATE sif_legacy_summary_projection_item`, fa una `SELECT RESULT, LAST_ERROR_CODE ... FOR UPDATE` amb identificació vinculada per `PROJECTION_KEY/SOURCE_TYPE/SOURCE_ID`. Confirma que resultat i codi d'error són exactament els esperats.
3. Després d'actualitzar `sif_legacy_summary_projection`, llegeix `STATUS, LAST_ERROR_CODE ... FOR UPDATE` i comprova la capçalera.
4. Davant divergència o fila absent retorna **409**, provocant rollback de tots els checkpoints/events d'aquesta transacció. No deixa un fals `VERIFIED`. Un reintent posterior pot reprendre la petició durable.
5. No s'usa `rowCount()===1` com a condició, perquè un UPDATE idempotent sobre una fila ja igual pot retornar zero segons el connector/MySQL. La comprovació per lectura és la prova de postcondició.
6. `RETRY` i `REVIEW_REQUIRED` continuen guardant el codi d'error operatiu, sense convertir-lo en error fiscal ni en una nova operació de cobrament.

## Execució i evidència

**Banc de mètode exacte**, PHP **8.4.24**: `finish()` extret de la font GitHub (blob `3e727c2...`). El text local del mètode coincideix amb l'extret, mida **3314 bytes**, empremta **FNV-1a 64: `e12830010e859d1b`**. El banc empra implementacions substitutives de `transaction/load/query/event` i PDO simulat. **Això NO és la classe completa de producció executada amb DB real**, ni el contracte oficial agregat de #946.

| Situació | Mètode anterior | Corregit |
| --- | --- | --- |
| Nominal, esdeveniment VERIFIED | PASS | PASS |
| UPDATE d'ítem silenciós rebutjat amb 409 | FAIL | PASS |
| Rollback quan falla l'ítem | FAIL | PASS |
| UPDATE de capçalera silenciós rebutjat amb 409 | FAIL | PASS |
| Rollback quan falla la capçalera | FAIL | PASS |
| RETRY conserva l'error `DEPENDENCY_UNAVAILABLE` | PASS | PASS |

**Abans: 2 PASS / 4 FAIL, exit 1. Després: 6 PASS / 0 FAIL, exit 0.** `php -l` de les dues variants locals: PASS.

S'ha preparat també el contracte **complet** `uc047-journal-checkpoint-postconditions-no-db.php` contra la classe real i la classe PDO de suport versionada. S'ha incorporat al runner privat `sif/tests/run-uc047-offline.php` i al lint del workflow `.github/workflows/uc047-offline.yml`. **Encara NO s'han executat aquests executables oficials sobre un checkout complet.**

[Evidència JSON de SHA, resultats i límits](../../05-proves-i-evidencies/UC-047/2026-10-19-journal-checkpoint-postconditions.json).

## Traçabilitat i límits

- Els fitxers del journal, PDO de suport, test, runner i CI són **propietat de #946**. `original/` i `codi-drive/` intactes.
- `sif/config/pay-domain-deployment.json` i `sif/scripts/process-redsys-callback-queue.php` continuen sota el front [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976). A main i a #976 falten les **vuit fonts SIF + lector WEB** al manifest; el worker #976 no injecta el writer separat. No modificar-los amb implementació competidora.
- **NO EXECUTAT:** MySQL 8, InnoDB real, `GET_LOCK`/dues sessions, crash després del commit WEB, prova de permisos/grants, suite UC047 completa, CI funcional, E2E Redis/HTTP REGAL/Redsys, SMTP, AEAT, DEV/PRE/PROD i migracions.
- Estat global: **IMPLEMENTAT EN BRANCA / PROVAT FOCALMENT / NO INTEGRAT / NO VERIFICAT ENTORN / NO DESPLEGAT — UC047 NO-GO.**
