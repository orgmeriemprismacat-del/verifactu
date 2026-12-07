# UC-047 — Codi propietari reconciliat i validació de codis d'error (22/10/2026)

**Estat:** les correccions del codi propi són a la [PR #946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946). **Sense merge, sense desplegament i sense validació física d'entorn.** El front [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) conserva el bootstrap i manifest del worker; no s'hi ha implementat cap canvi en competència.

## Baseline Git i decisions

- `main` fixat: `0f26c771c20e01863a66637d59e715ebeece1566` (9 commits nous i 11 fitxers actualitzats des del parent anterior de #946).
- Candidata #946 reconstruïda **additivament** en `bbbf2b81d874907a2e1c3650a4c00b0afe5b03f9`: un commit sobre el main fixat, 94 paths propis preservats per blob Git, zero rutes solapades amb els canvis nous de main, **0 behind / 1 ahead** en aquell tall. L'HEAD precedent `e5e57bc537e0da6eda8db65ee262bb0466932787` s'ha preservat a `archive/uc047-before-main-reconcile-20261022-e5e57bc5`.
- Consultats `AGENTS.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, `registre-decisions.md`, decisió `DEC-UC047-STATE-2026-10-16-01` i dossiers UC047. La decisió de resum **últim estat confirmat SIF amb revisions monotòniques** és ACORDADA **a la branca**, no a main. L'antecedent UC047-STATE-01 es conserva **SUPERADA PER** la decisió aprovada. No s'introdueix cap regla fiscal nova.

## Defecte UC047-JOURNAL-ERROR-CODE-01 i codi implementat

`LegacySummaryProjectionJournal::finish()` comprovava l'estat `VERIFIED|RETRY|REVIEW_REQUIRED`, però admetia `VERIFIED` amb `LAST_ERROR_CODE` no nul, o `RETRY` / `REVIEW_REQUIRED` amb error buit/invàlid, que podia generar un esdeveniment d'auditoria ambigu. L'esquema preparat defineix `LAST_ERROR_CODE VARCHAR(40)` tant a peticions com a ítems.

La validació nova —**abans de `beginTransaction()`**— exigeix:
- `VERIFIED` únicament amb `errorCode=null`.
- `RETRY` i `REVIEW_REQUIRED` amb un codi ASCII majúscul, començat per lletra, seguit de lletres, dígits o guions baixos, fins a 40 caràcters.
- Codi absent, buit, minúscul, amb espais/caràcters de control o excedint els 40 bytes: **422** sense cap transacció ni escriptura SIF.

**Font:** `sif/src/Repository/LegacySummaryProjectionJournal.php@2eccf00be34a55d7aed991b0e96aa770accd2ec9`, commit [bc5a6a40](https://github.com/orgmeriemprismacat-del/verifactu/commit/bc5a6a403644da7b6dde6f656ee85f9e19872a18). No altera els imports, la revisió fiscal, la factura, els drets acadèmics ni l'XML.

**Regressió pròpia:** `sif/tests/Contract/uc047-journal-error-code-no-db.php@d93975cd76b0abac62e358020c3616d001230a89`, commit [aec212a3](https://github.com/orgmeriemprismacat-del/verifactu/commit/aec212a303ec5e1c7c85379ff3e746b09835d818), afegit al runner focal `run-uc047-contracts-no-db.php`, al runner canònic `run-uc047-offline.php` i al lint de `.github/workflows/uc047-offline.yml`.

## Execució delimitada, no extrapolable

**Execució local real amb PHP CLI 8.4.24** del **fragment exacte de prevalidació** de `finish()`, verificat per FNV1a64 contra el codi GitHub. Es substitueix la resta del journal per un stub local que registra si s'intenta la transacció.

| Variant de prevalidació | FNV1a64 | Resultat |
| --- | --- | --- |
| Antic blob `a6d6530832ef721d52f9d723738c810b41b98897` | `049002a53eb18bc8` | **4 PASS / 8 FAIL**, exit 1 |
| Nou blob `2eccf00be34a55d7aed991b0e96aa770accd2ec9` | `110b709a04a70013` | **12 PASS / 0 FAIL**, exit 0 |

La prova inclou vuit combinacions invàlides i quatre vàlides en aquest punt de la funció. `php -l` del **contracte oficial** publicat: PASS, amb `git hash-object` local exacte `d93975cd76b0abac62e358020c3616d001230a89`.

**Límit explícit:** **NO EXECUTAT en aquesta iteració** el contracte oficial complet amb `Uc047JournalPdo`, ni `php sif/tests/run-uc047-offline.php` sobre el checkout complet. Els PASS locals de versions anteriors no s'atribueixen a aquest nou HEAD. GitHub Actions [run 39717401982](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39717401982) ha fallat **sense executar cap dels passos** dels jobs `uc047-release` i `uc047-offline`: no és resultat d'execució PHP.

[Evidència JSON amb SHA, prova red-green, reconciliació i límits](../../05-proves-i-evidencies/UC-047/2026-10-22-error-code-prefix-redgreen.json).

## Integració i NO-GO

A #976 continua pendent compondre el manifest `sif/config/pay-domain-deployment.json` amb **vuit fitxers SIF + el lector WEB `inc/SifLegacySummaryReader.php`**, i passar el sisè `summaryWriterDb` separat al `RedsysLegacySyncingProcessor` dins del worker propietari `process-redsys-callback-queue.php`. Els escriptors monetaris CURS/PACK/GRUP conserven responsabilitat pròpia; no concedir permisos comercials al lector `SIF_LEGACY_DB_*` ni al writer mínim de resum.

**NO EXECUTAT:** suite PHP UC047 completa en checkout íntegre, MySQL8/InnoDB/GET_LOCK/dues sessions, permisos, HTTP REGAL, callback Redsys/TPV, SMTP/AEAT i DEV/PRE/PROD. Cap merge, DDL, migració aplicada, FTP/deploy, flags, grants, secrets, cron ni pagaments reals.

**Classificació:** DOCUMENTAT / CODI IMPLEMENTAT EN BRANCA / PREVALIDACIÓ PROVADA LOCALMENT / PROVES COMPLETES I RELEASE NO-GO.
