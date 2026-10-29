# UC-112/40 · Reús genèric Redsys i col·lisió 1062: no ignorar custòdia signada

**Tall:** 17/10/2026 · `main@489c2bcff4a1dae1b95c369c171e817f199a1142`. **Owner:** [PR #852](https://github.com/orgmeriemprismacat-del/verifactu/pull/852) (F-03 i creador genèric), DRAFT sense merge. **Regla vigent:** DEC-UC112-RENEWAL-2026-10-16-01 (nou intent només després de tancament bancari definitiu acreditat sense càrrec). Aquesta correcció de replay **NO** retira intents, no demostra estat bancari ni aprova canvis fiscals.

## Bug resolt en el codi propietari

`RedsysPaymentIntentService::create()` ja preservava `DS_ORDER` literal, EUR/terminal, estat PENDING, snapshots immutables i caducitat `EXPIRES_AT` UTC. Però les dues vies que retornen `idempotency_reused=true` —primera consulta d'un DS_ORDER existent i recuperació posterior a `PDOException` de clau duplicada MySQL 1062— podien **reutilitzar una ordre amb journal signat ja confirmat però amb notificació legacy encara no escrita**. No és segur deduir «intenció sense pagament» de PENDING ni de `redsys_notifications` absent.

**Codi funcional publicat a #852:** commit [`e328dd2d31b219de1d622166fc3635b2db5c64bd`](https://github.com/orgmeriemprismacat-del/verifactu/commit/e328dd2d31b219de1d622166fc3635b2db5c64bd), `sif/src/Service/RedsysPaymentIntentService.php@59b4b040c4223ea6b3fa5470c35f7b19957380a7`.

Les dues vies ara comparteixen `reuseExistingIntent()`: obre una transacció si no n'hi havia cap, fa **rerelectura actual `SELECT ... FOR UPDATE`** de l'intent, exigeix PENDING, immutable `DS_ORDER`, import, font, `IDPAG`, fiscal snapshot, terminal i `EXPIRES_AT`; crida el nou `assertNoBankEvidenceForReuse()` i només retorna `idempotency_reused=true` amb les cinc fonts buides. Si falta el guanyador després de 1062, preserva la PDOException original (podria ser una altra clau única). Les excepcions fan rollback només si la transacció l'ha iniciat aquesta funció; mai no fan `commit` o `rollback` d'una transacció del caller.

**Cinc fonts bloquejants:** `redsys_signed_callback_evidence`, `redsys_notifications`, `payment_transaction`, `payment_external_receipt_claim` i `redsys_callback_queue`. Les lectures són actuals/locking `FOR UPDATE`; per DS_ORDER s'exigeix comparació `BINARY DS_ORDER` i bytes exactes; les reclamacions usen `DS_ORDER|<ordre>`; la cua usa `UUID_INTENT`. La manca d'esquema falla tancat, mai es tracta com a «banc no cobrat». Es conserva explícitament el guard d'assumpció escolar F-03, `EXPIRES_AT=NULL` històric, validació literal d'EUR/terminal i refus de divises alternatives. No es crea cap segon motor ni un altre front competidor.

## Regressions del codi real preparades

**Runner natiu versionat:** `sif/tests/run-uc112-generic-bank-custody-replay-no-db.php@7cf0334bc7fbd1b937abe4cf38262b717a4220f9`, última actualització commit `2215dacdbd8ae9cb6ac1bc343182e4e9d9681cd9`. Exercita **`create()` original i `RedsysPaymentIntentRepository` original amb PDO sintètic**: rerelectura sota lock, cinc fonts, via idempotent ordinària i via 1062, conflicte de clau no DS_ORDER, errors de taula absent, expiració, snapshot/import divergent, transaccions pròpies/del caller, i alta neta d'intent nou. Activa només a nivell de procés local i restaura `SIF_ENV=test` + `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED=1` perquè els casos sintètics evitin tocar la política F-03, PACK o un banc real.

El runner **exigeix 29 assertions** de PASS per sortir 0. Workflow `.github/workflows/uc112-generic-null-expiry.yml@e6991c825576e9a6fdc720772b61cd6d02625ac3` actualitzat per a PHP **8.2 i 8.4**, amb els runners preexistents de 30/38 casos i el nou runner. **Aquesta versió del checkout complet no s'ha executat en aquesta sessió**: no adjudicar-li un PASS ni inferir que CI ha executat passos reals.

**EXECUTAT localment amb PHP 8.4.24:** reproducció controlada de `reuseExistingIntent()` i `assertNoBankEvidenceForReuse()`, PDO de prova i `SifException` simplificat: lint PASS i **17 PASS / 0 FAIL**. Acredita el comportament de la lògica reproduïda, **no un test byte a byte de la classe real**, ni l'execució de `create()` complet o la prova de 1062 integrada. La lectura independent dels blobs GitHub confirma **11/11 controls estructurals del genèric** (amb 21/21 controls totals de PACK+genèric). [Evidència JSON](../../05-proves-i-evidencies/UC-112/2026-10-17-pr852-generic-bank-replay-evidence.json).

## Encara no és un GO

- **MySQL 8:** dues sessions, isolation levels, deadlocks i intercalació real entre callback signat, worker, reús normal i clau 1062 **NO EXECUTAT**. El read `FOR UPDATE` sobre una absència de journal no equival automàticament a una reserva bancària universal.
- **Redsys/AEAT:** signatura HMAC, callback de banc, `CHARGE`, F1, PDF/QR, AEAT, SMTP, migracions, permisos, secrets i allotjament **NO EXECUTAT**.
- **Altres propietaris:** #856 té el reús PACK reforçat però no integrat; #976 té el reús GRUP i el motor administratiu reforçats però no integrats; #1019 manté el lector signat d'estat en branca. La frontera genèrica ja integrada a main via UC-051 s'ha de preservar, no reconstruir-la.
- **Estat:** DOCUMENTAT, IMPLEMENTAT EN BRANCA #852, PROVAT PARCIALMENT en harness local, **NO INTEGRAT A MAIN, NO VERIFICAT EN ENTORN, NO DESPLEGAT**. **UC-112 PARCIAL / NO-GO**; cap merge, flags, DDL, FTP, pagament o desplegament.

**SUPERADA PER aquest tall** només la manca de guarda de custòdia en els dos retorns idempotents genèrics que consta a auditories anteriors; no s'alteren decisions aprovades ni l'ajornament de proves d'entorn.
