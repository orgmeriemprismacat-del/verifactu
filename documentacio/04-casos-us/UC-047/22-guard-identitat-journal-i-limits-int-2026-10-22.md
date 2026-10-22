# UC-047 — Identitat del journal i límit físic d'intents (22/10/2026)

**Àmbit:** únicament el journal UC-047 dins de la PR propietària [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946). Canvis implementats en branca; **no** fusionats, desplegats ni verificats amb MySQL. No es toca el worker ni el manifest de [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976).

## Fonts i regla

- `main` fixat: `38b9f05253c668960c848f3a91224ff63683ff0a`.
- Llegits `AGENTS.md`, protocol `DEC-GOV-2026-10-11-01`, registre canònic i `DEC-UC047-STATE-2026-10-16-01` (**ACORDADA, només en #946**). La proposta UC047-STATE-01 es manté **SUPERADA PER** aquesta decisió. No es modifica cap política de cobrament o emissió fiscal.
- Migració SIF preparada, **sense aplicar**: `2026_10_16_000047_add_legacy_summary_projection_journal.sql@d4b64210f99b39e90242aab32f4c0bc7113d8aca` declara `ATTEMPTS INT NOT NULL DEFAULT 0`, `UUID_FACTURA CHAR(36)`, `UUID_PAYMENT CHAR(36) NULL` i el `PAYLOAD_JSON` immutable.

## Dos defectes i correccions de codi

**UC047-INT-ATTEMPTS-01.** `LegacySummaryProjectionJournal::beginAttempt()` admetia fins a `PHP_INT_MAX`, però el camp SQL és **INT signat**: amb `ATTEMPTS=2147483647` pretenia incrementar a `2147483648`, fora del rang físic. Ara es denega un nou intent a partir de `2147483647` (409) abans d'escriure cap esdeveniment. Es permet `2147483646 → 2147483647`, que és l'últim increment representable. Commit [d0e45b7f](https://github.com/orgmeriemprismacat-del/verifactu/commit/d0e45b7f562ae77e483fef9c25ba10fcfa68b113). Test al contracte existent `uc047-journal-checkpoint-postconditions-no-db.php@3254f53573bf1978e10149fb94758bcc49b56157` (tres assercions noves).

**UC047-JOURNAL-HEADER-01.** `load()` validava el SHA-256 del `PAYLOAD_JSON` però no el duplicat indexat `UUID_FACTURA/UUID_PAYMENT` de la capçalera SQL. Una divergència del camp indexat podia ser tractada com a petició coherent. Ara compara la factura i el pagament desencadenant del header amb el payload verificat, amb equivalència de majúscules/minúscules UUID i respecte estricte de `NULL`, i falla amb **409** quan no coincideixen. Commit [8853fb94](https://github.com/orgmeriemprismacat-del/verifactu/commit/8853fb94d8fe0b80ff334f52a22d0ddd5fb7f5bb). Nou contracte `sif/tests/Contract/uc047-journal-header-identity-no-db.php@f22eed472c3e86825db5f99f289e08aad0a0a9e4`, incorporat al runner focal, offline i lint CI.

**Journal actual:** `sif/src/Repository/LegacySummaryProjectionJournal.php@a6d6530832ef721d52f9d723738c810b41b98897`.

## Prova PHP executada i límits

He executat **PHP CLI 8.4.24** sobre un banc aïllat que incorpora el cos **exacte** de `LegacySummaryProjectionJournal::load()`, verificat contra el contingut GitHub amb hash `FNV-1a64`. Els dobles de PDO, de les funcions auxiliars i d'excepció són locals: **NO** és una execució de la classe íntegra ni del contracte oficial de la branca.

| Cos de mètode exacte | Empremta FNV64 | Resultat |
| --- | --- | --- |
| Abans, blob `72f86e336466a4b747402bcba33b56d7b7ad33b8` | `449ac44a847325b4` | **5 PASS / 4 FAIL**, exit 1 esperat |
| Corregit, blob `a6d6530832ef721d52f9d723738c810b41b98897` | `af6fdbb4f769d5f8` | **9 PASS / 0 FAIL**, exit 0 |

Els quatre FAIL anteriors corresponen a factura indexada errònia, pagament inesperat, pagament indexat absent i pagament indexat erroni. La prova corregida accepta també la capitalització equivalent d'UUID.

Comprovació PHP de límit numèric: `2147483646` admès per les dues expressions; `2147483647` i `2147483648` acceptats per l'antiga comparació amb `PHP_INT_MAX` però denegats per la comparació amb el màxim d'`INT` signat.

**Traçabilitat:** [evidència JSON](../../05-proves-i-evidencies/UC-047/2026-10-22-journal-header-attempt-redgreen.json), log local SHA-256 `f30028408cd7d7fb5be68bbab325c33dd5839da2a44adec59aa38aa362b951f4`.

**NO EXECUTAT EN AQUEST HEAD:** els contractes oficials nous ni el runner `php sif/tests/run-uc047-offline.php` complet, perquè aquest executor no pot clonar GitHub privat i la CI de GitHub continua amb jobs sense passos. Els **184 PASS del HEAD anterior** no es declaren com a resultat dels nous canvis. Tampoc no s'ha executat MySQL 8, `GET_LOCK` físic, permisos SQL, HTTP WEB, TPV Redsys, SMTP/AEAT, TEST/PRE/PROD, migracions ni builder de release.

## Frontera de propietat

`sif/scripts/process-redsys-callback-queue.php` i `sif/config/pay-domain-deployment.json` continuen propietat de #976. Cal compondre les fonts (8 SIF + 1 WEB) i injectar writer WEB separat amb permisos mínims abans del release, sense reutilitzar `SIF_LEGACY_DB_*` ni el writer de resum per modificar fons comercials. Cap codi competidor en aquest lot.

**Classificació:** codi dels dos guards **IMPLEMENTAT A #946**; mètode exacte **PROVAT LOCALMENT**; contractes complets **PENDENTS D'EXECUCIÓ**; integració i entorn **NO-GO**. Sense merge, DDL, FTP/deploy, flags, grants, secrets, cron ni diners reals.
