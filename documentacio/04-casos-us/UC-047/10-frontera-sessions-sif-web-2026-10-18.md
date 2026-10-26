# UC-047 — Separació de sessions SIF/WEB abans de projectar (18/10/2026)

**Estat:** correcció implementada a la PR propietària [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946), amb prova focal executada. **No està a main, no s'ha executat MySQL/worker real ni hi ha deploy. UC-047 continua NO-GO.**

## Fonts i decisió

Main observat: `ad46034fa540eb50013149d2db46b833623e7eac`; PR #946 oberta DRAFT i PR #976 oberta DRAFT. S'han consultat AGENTS.md, el protocol i el registre de decisions, la DEC-UC047-STATE-2026-10-16-01 (aprovada i documentada **només en #946**), els dossiers UC-047/03–09, els canvis de #946 i el contracte pendent de #976. **SUPERADA PER DEC-UC047-STATE-2026-10-16-01:** proposta històrica UC047-STATE-01; es manté l'històric sense alterar la política ni la font econòmica SIF.

Fitxers executables verificats amb SHA Git:

- Processador anterior: `sif/src/Service/RedsysLegacySyncingProcessor.php@e1cbe3e72bb9c0af828e7010aa0cb59e496ea9f7`.
- Processador corregit: `sif/src/Service/RedsysLegacySyncingProcessor.php@dbf9ebbc0f7c61c29f5e8ef59df9cdd5fb7eb8ff` — commit [93713d3d](https://github.com/orgmeriemprismacat-del/verifactu/commit/93713d3d0cba850ada78944e3f8e2e8b50eeea75).
- Excepció real: `sif/src/Exception/SifException.php@666b776e462322f5112b52908a178e9a026cc979`.
- Test versionat: `sif/tests/Contract/uc047-worker-writer-preflight-no-db.php@0b3700cc9c25cede935bc08ce1350ded6389b9e8` — commits [1f6e61d3](https://github.com/orgmeriemprismacat-del/verifactu/commit/1f6e61d3a404340c3fe3bd440ad8f5f22ce97f98) i [4c88d004](https://github.com/orgmeriemprismacat-del/verifactu/commit/4c88d0049df3bc669da0382e966956756aaf0a35).

## Defecte UC047-SIF-WEB-PDO-ALIAS-01

El preflight anterior de `RedsysLegacySyncingProcessor::process()` exigia el writer de resum diferent del **lector comercial**, però no assegurava que el writer o lector WEB fossin objectes de connexió diferents del **PDO fiscal SIF**. Tampoc rebutjava un lector WEB que ja estigués dins d'una transacció. Això podia deixar arribar les vies comercials a la mutació abans que `LegacySummaryRecoveryService::project()` descobrís un PDO SIF/WEB compartit i retornés 409. Els serveis monetaris tenen les seves pròpies transaccions; el resum no les pot usar com a transacció distribuïda.

El defecte s'ha reproduït **amb l'objecte real de processador i dobles de PDO/serveis**, no s'ha observat en MySQL productiu. El procés amb writer al PDO SIF i lector comercial al PDO SIF, així com el lector dins transacció activa, generava esdeveniments monetaris en el banc sintètic sense el 409 esperat.

## Correcció a la mateixa PR #946

Després de l'èxit confirmat del productor SIF i abans de cap projecte monetari WEB, `process()`:
1. Continua exigint un writer de resum present (503), diferent del lector (409) i sense transacció pròpia (409).
2. Ara també denega **writer o lector WEB exactament iguals al PDO de SIF** (409, `UC047_WEB_SESSION_MUST_DIFFER_FROM_SIF`).
3. Denega un **lector WEB amb transacció activa** (409, `UC047_WEB_COMMERCIAL_READER_TRANSACTION_ACTIVE`).
4. Conserva l'ordre monetari → resum → notificació amb connexions independents. Els jobs no vinculats a UC-047 no necessiten connexió de resum.
5. No inventa una verificació física del servidor a partir de la identitat PHP de l'objecte: la validació de DSN, base, permisos i hosts reals continua essent un gate operatiu de #976 i els entorns.

~~~mermaid
sequenceDiagram
    participant Bank as Callback validat
    participant Fiscal as SIF
    participant Worker as RedsysLegacySyncingProcessor
    participant WEB as WEB comercial
    participant W as Writer de resum WEB
    Bank->>Fiscal: Liquidació confirmada
    Fiscal-->>Worker: ok + UUID_FACTURA + UUID_PAYMENT
    Worker->>Worker: Preflight identitat i transaccions dels 3 PDO
    alt Connexió absent, compartida o transaccionada
        Worker-->>Bank: Error 409/503 sense projector comercial WEB
    else Sessions vàlides
        Worker->>WEB: Projecció monetària pròpia
        Worker->>W: Resum versionat, journal i comprovacions
        Worker-->>Bank: Resultat verificat / notificació posterior
    end
~~~

No hi ha cap canvi a `InvoiceService`, `payment_transaction`, `payment_allocation`, numeració, XML, AEAT, PDF, SMTP, flags o dades.

## Resultats de proves executades

PHP CLI **8.4.24**, amb els fitxers reals de producció/test i excepció comprovats byte a byte mitjançant `git hash-object` respecte dels blobs GitHub. Els serveis monetaris/notifications i PDO són dobles; l'algoritme `process()` és la implementació real. Sintaxi del processador i de la prova: **PASS**.

| Mateix test de 17 casos | Abans | Després |
| --- | --- | --- |
| Writer absent, alias lector i transacció writer, guards previs | PASS | PASS |
| Writer igual PDO SIF, lector igual PDO SIF, lector amb transacció activa | FAIL (3) | PASS (3) |
| Versions PACK i CURS d'alias al PDO SIF, PACK amb lector transaccionat | FAIL (3) | PASS (3) |
| Jobs no relacionats, guard fiscal, ordre compartit, retirat i GRUP | PASS | PASS |
| Ordre PACK monetari→resum i CURS monetari→resum→notificació | PASS | PASS |

**Resultat antic: 11 PASS / 6 FAIL, exit 1. Resultat corregit: 17 PASS / 0 FAIL, exit 0.** Prova augmentada del contracte introduït al [dossier 09](09-preflight-writer-abans-projector-monetari-2026-10-18.md), conservant els 9 PASS de la seva fotografia anterior com a historials del seu test més curt.

**Evidència:** [JSON amb ordres, SHA, resultats i límits](../../05-proves-i-evidencies/UC-047/2026-10-18-sif-web-pdo-session-guard-no-db.json).

El contracte ja està referenciat al runner privat `sif/tests/run-uc047-offline.php` i al lint del workflow de #946. **La suite agregada completa i el workflow de GitHub no s'han executat en aquesta iteració**. No convertir el PASS focal en PASS del paquet.

## Dependències / NO-GO

- Manifest PAY `sif/config/pay-domain-deployment.json` al main revisat encara sense **8 paths SIF + 1 WEB** de UC-047. Fitxer sota responsabilitat [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), no editat aquí.
- Bootstrap `sif/scripts/process-redsys-callback-queue.php` de #976 continua sense injectar el sisè argument `?PDO $summaryWriterDb` de #946. Cal una connexió validada de WEB amb privilegis de resum mínims, **mai** augmentar els permisos de `SIF_LEGACY_DB_*` de lectura.
- Les vies comercials CURS/PACK/GRUP han de resoldre els seus writers monetaris als respectius fronts; no reutilitzar el writer de resum per a `PAGAMENT`, `DATA PAG`, `INSC CURS` o saldos.
- **NO EXECUTAT / expressament ajornat**: MySQL8 real, dos processos/GET_LOCK, grants i DSN físics, HTTP WEB amb mysqli natiu, Redsys/worker E2E, CLI globals, SQL migracions, SMTP/AEAT, DEV/PRE/PROD, flags i deploy. No hi ha prova de durabilitat o atòmicitat interservidors.
- `original/` i `codi-drive/`: intactes. No es dupliquen implementacions de #976.

**Estat de lliurament:** DOCUMENTAT I IMPLEMENTAT EN BRANCA: SÍ. PROVAT FOCALMENT: 17 PASS. INTEGRAT A MAIN / VERIFICAT ENTORN / DESPLEGAT: NO. **UC-047 NO ACABADA.**
