# UC-047 — PROJECTION_KEY verificat entre resum WEB i historial (18/10/2026)

**Estat: IMPLEMENTAT EN BRANCA #946 / PROVAT LOCALMENT AMB PDO SIMULAT / NO-GO MySQL, release i entorn.** No s'ha fet merge, DDL, FTP, desplegament, cron ni activació de flags.

## Fonts i decisions revalidades

- **Main llegit:** `de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`, 52 commits davant la base `f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc` de #946 a l'inici d'aquest lot. Els fitxers de codi UC047 són propietat de #946; el manifest PAY i worker de #976 no es modifiquen.
- **Governança:** `AGENTS.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, registre, dossiers UC047/03–07 i **DEC-UC047-STATE-2026-10-16-01** (acordada, encara només a #946). No és una decisió fiscal nova. Es conserva l'antecedent **SUPERADA PER** (UC047-STATE-01).
- **Registre de decisions**, reconciliat selectivament a #946 al commit `acd4f7c6f38cb6799cdcefbb48668edbb5e189b5`: main `registre-decisions.md@15eaa05ba2370419836795209e28c7f3ba966011` + l'entrada acordada UC047 de #946, sense perdre l'entrada UC078 nova de main. No és un merge/rebase ni integració a main.
- Repositori **anterior** `sif/src/Repository/VersionedLegacySummaryRepository.php@1a4b0b8353eac76585876b01c1b5aaac6f7c7ba1` → **nou** `@bd890c23baffd27674f68167570d2d2edf26f890`; [commit de correcció](https://github.com/orgmeriemprismacat-del/verifactu/commit/78c9668d9f82a40ea570e09d626bcefe9bf097ef).
- Dependències del test: `sif/src/Exception/SifException.php@666b776e462322f5112b52908a178e9a026cc979` i `sif/src/Repository/LegacySummaryRevisionRepository.php@f5586836d5d28f53d3e332eb2e2ea056da226d33`. Prova nova `sif/tests/Contract/uc047-projection-key-provenance-no-db.php@121a6789106b7254ea0e2d32e609b993d4b5f4a9`.
- Runner offline afegeix la prova en procés independent `sif/tests/run-uc047-offline.php@c3c31d84a51c274e7d7f0689bcc4fc7e7523d48f`; workflow de lint `.github/workflows/uc047-offline.yml@fd8a20bbf1a3e0ce7419bf1211c5fdb1af03e48e`.

## Defecte reproduït UC047-PROJECTION-PROVENANCE-01

L'estat actual i l'historial immutable WEB conserven `PROJECTION_KEY` (hash de la petició durable UC047). El repositori versionat llegia/validava `VERSION_NO`, `NUM_VISIBLE`, `ESTAT_COBRAMENT` i `SNAPSHOT_HASH`, **però no comprovava la clau de procedència**.

Amb un estat WEB existent, una clau actual corrupta o diferent de la corresponent fila històrica de la mateixa revisió podia donar `ALREADY_SYNCED`. Amb la nova revisió, una clau que no s'actualitzés després de l'UPDATE podia donar `UPDATED`; anàlogament, una història INSERT amb clau incorrecta podia passar la postcondició. Aquests resultats podrien permetre que el journal SIF acabés en `VERIFIED` sense concordança de procedència a WEB. La fallada ha estat reproduïda **amb dobles PDO**, no afirmem que hagi passat a dades reals.

**Regla de correcció (dins de la decisió vigent):**
1. La revisió WEB existent ha de portar una clau de 64 caràcters hexadecimals vàlida, i ha de coincidir amb la clau de la seva història immutable.
2. La postcondició de qualsevol `INSERT`/`UPDATE` comprova número, estat, hash, revisió **i clau**. Una divergència és 409 i la transacció WEB propietària de la invocació ha de revertir.
3. No es requereix que una petició de reintent amb **la mateixa revisió i el mateix estat** tingui el mateix `PROJECTION_KEY` de la petició original, perquè el mateix estat SIF pot ser revalidat per una petició posterior. En aquest cas s'exigeix concordança entre **state i història ja guardats**, i es manté `ALREADY_SYNCED` sense afegir història.
4. No es canvia SIF.factura, pagaments, assentaments, numeració, QR/PDF, AEAT, emails ni saldo. No s'afegeix DDL.

## Execució local i resultats

**PHP 8.4.24**, prova sense servidor a `Contract/uc047-projection-key-provenance-no-db.php`, amb les **tres fonts PHP del repositori comprovades byte a byte mitjançant SHA Git**.

| Cas | Codi anterior | Corregit |
| --- | --- | --- |
| Mateixa petició: idempotència | PASS | PASS |
| Mateixa revisió amb una altra petició legítima: idempotència | PASS | PASS |
| Clau de state diferent de history | FAIL | PASS (409) |
| Clau d'història diferent de state | FAIL | PASS (409) |
| Clau actual malformada | FAIL | PASS (409) |
| UPDATE de revisió amb clau antiga persistida | FAIL | PASS (409) |
| INSERT d'historial amb clau incorrecta | FAIL | PASS (409) |

**Codi anterior: 2 PASS / 5 FAIL (exit 1)**. **Codi corregit: 7 PASS / 0 FAIL (exit 0)**. Lint del nou repositori i test **PASS**. La prova nova està publicada en el mateix HEAD de #946 i el seu blob `121a6789...` coincideix amb el PHP realment executat.

**NO EXECUTAT:** suite agregada `run-uc047-offline.php` sobre un checkout complet de #946; CI GitHub Actions sobre el nou HEAD; MySQL, InnoDB real, locks i dues sessions, grants, PHP/mysqli HTTP REGAL, workers CURS/PACK/GRUP/REGAL, Redsys, SMTP, AEAT, DEV/PRE/PROD. No reutilitzar els 18 PASS del lector com a resultats d'aquest nou HEAD global.

## Consolidació i següents dependències

| Fitxer | Classificació / propietat |
| --- | --- |
| `sif/src/Repository/VersionedLegacySummaryRepository.php` | **ADAPTAT A #946**; invariant de procedència i postcondicions |
| `sif/tests/Contract/uc047-projection-key-provenance-no-db.php` | **NOU A #946**; test real dirigit |
| `sif/tests/run-uc047-offline.php`, `.github/workflows/uc047-offline.yml` | **ADAPTATS A #946**; contracte executable incorporat |
| `00-control/01-governanca/registre-decisions.md` | **RECONCILIAT EN BRANCA**, no a main; revalidar si main canvia |
| `sif/config/pay-domain-deployment.json` i `sif/scripts/process-redsys-callback-queue.php` | **#976**; no editats, coordinació pendent de manifest + sisè writer |
| `original/` i `codi-drive/` | REFERÈNCIA IMMUTABLE; no editats |

El manifest de main consultat encara manca **vuit paths SIF més un lector WEB**. #976 ha de compondre les fonts i el writer quan correspongui, sense donar permisos comercials al lector de `SIF_LEGACY_DB_*`. La correcció d'aquest lot no converteix la UC en **VERIFICADA** ni en **DESPLEGADA**. Seguiment [issue #1142](https://github.com/orgmeriemprismacat-del/verifactu/issues/1142).
