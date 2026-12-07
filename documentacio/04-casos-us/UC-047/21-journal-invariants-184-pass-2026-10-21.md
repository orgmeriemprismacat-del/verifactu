# UC-047 — Journal: estats terminals i ítems persistits abans del WEB (21/10/2026)

**Estat:** dues correccions implementades a la PR propietària [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946), amb tests PHP realment executats sobre els fitxers Git exactes; no s'ha fet merge ni cap operació d'entorn. DEC-UC047-STATE-2026-10-16-01 és la regla ACORDADA de la branca, no encara de main.

## Errors reproduïts i correccions

**UC047-JOURNAL-TERMINAL-FENCE.** `LegacySummaryProjectionJournal::finish()` permetia canviar directament el checkpoint `REVIEW_REQUIRED` a `VERIFIED`, o reviure un `SUPERSEDED`, sense l'operació auditada de reobertura ni un intent nou. La regressió local anterior acceptava un VERIFIED il·legítim i acabava en excepció al provar la reobertura. **Solució:** només permetre `finish()` quan `STATUS=PENDING`; qualsevol altra situació produeix 409 abans de mutar ítems, capçalera o historial. La reobertura legítima `REVIEW_REQUIRED → RETRY → beginAttempt(PENDING) → VERIFIED` continua funcionant. Prova específica `uc047-journal-illegal-transition-no-db.php`: **7 PASS / 0 FAIL** amb el nou codi.

**UC047-JOURNAL-ITEM-PREFLIGHT.** `beginAttempt()` donava per vàlid un `INSERT` d'ítem quan `execute()` retornava true, fins i tot sense fila en `sif_legacy_summary_projection_item`. La fallada s'acabava descobrint a `finish()` **després** del commit independent de WEB. **Solució:** rellegir, dins de la mateixa transacció SIF, cada ítem de font amb `SELECT RESULT, LAST_ERROR_CODE ... FOR UPDATE`. Es requereix una fila amb resultat operatiu conegut. Si falta o és corrupte, 409 i rollback de la capçalera, dels ítems i de l'event `ATTEMPT`, **abans d'escriure WEB**. Reintents amb ítems ja presents conserven la idempotència. El mateix test amb UPDATE/INSERT simulat silenciós dóna **abans 0 PASS / 6 FAIL, després 6 PASS / 0 FAIL**.

## Fitxers i SHAs

| Ruta | SHA Git del codi actual |
| --- | --- |
| `sif/src/Repository/LegacySummaryProjectionJournal.php` | `081d5e0212547f207c3c7445a09cbfb67085d2b4` |
| `sif/tests/Support/Uc047JournalPdo.php` | `b0af03f286802bd9246fec73117243eaf09acccf` |
| `sif/tests/Contract/uc047-journal-illegal-transition-no-db.php` | `e9ecc4b647c2adf1694c25d8bb22ba7b481e6706` |
| `sif/tests/Contract/uc047-journal-begin-item-no-db.php` | `8f904954dfcfe63d563f1d43d42526e8e3775073` |
| `sif/tests/run-uc047-contracts-no-db.php` | `5347c5db56ddc645bbffa17ef55593c382dc9bcb` |

Codi corregit en commits `b1b7259c` i `93428fc6`. Tests, doble PDO i runners publicats a la mateixa branca; el contracte figura també al runner canònic `sif/tests/run-uc047-offline.php` i al lint del workflow.

**Execució:** PHP CLI 8.4.24 amb fitxers locals comparats per `git hash-object` contra els blobs GitHub. Els 11 processos de `php sif/tests/run-uc047-contracts-no-db.php` donen **184 PASS / 0 FAIL, exit 0**. SHA-256 de la sortida agregada `41b3d80d0fc8a4d3bba8db35e5b3794ea0a67984e729947ba95a3dae4cd91b34`. Es mantenen verdes les 18 regressions originals del journal, les 7 d'estats terminals i les 6 del nou preflight; també els contractes de pagaments, cursor, lector i REGAL.

[Evidència JSON](../../05-proves-i-evidencies/UC-047/2026-10-21-journal-invariants-184-pass.json).

## Consolidació de la PR apilada #1169

La [PR #1169](https://github.com/orgmeriemprismacat-del/verifactu/pull/1169) aporta el test d'historial orfe `uc047-web-orphan-history-no-db.php@224330bbb1903ec4ad58f1ee523a016ad0f612ff`, ja **idèntic dins #946**. El seu únic document exclusiu, `06-regressio-historial-orfe-reader-2026-10-18.md@3faccb731fe044624a18f09720a8c80e0252bce5`, s'ha **copiat íntegrament** a #946 i indexat. No s'ha fusionat ni tancat #1169 per no intervenir en treball concurrent; els dos elements ja existeixen al propietari #946 i no necessiten una segona implementació.

## Límits i bloquejos

Els tests utilitzen PDO/mysqli **simulats**, no demostren durabilitat física MySQL8, `GET_LOCK`, concurrència de dues sessions ni autoritzacions/grants. La suite UC047 **completa** `run-uc047-offline.php` no s'ha executat sobre un checkout íntegre del repositori. Les execucions antigues d'Actions tenien jobs `failure` amb **zero passos PHP**.

**#976 continua amb la propietat exclusiva del manifest PAY i del bootstrap del worker:** encara falten 8 fitxers SIF i un lector WEB al manifest i el sisè writer de resum separat al processador. No reutilitzar el lector WEB o el writer mínim del resum per modificar fons comercials CURS/PACK/GRUP.

**Estat:** implementat a #946, provat focalment **184 PASS**, NO-GO per a integració/release fins a composició i proves reals. No merge, DDL, FTP/deploy, flags, grants, cron, activació de worker ni cobraments.
