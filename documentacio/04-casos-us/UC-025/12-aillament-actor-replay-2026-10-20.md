# UC-025 — Aïllament d'actor en la recuperació d'un diagnòstic TPV (20/10/2026)

**Estat:** correcció de seguretat proposada en la mateixa PR #916 (DRAFT). No integrada a main, no desplegada i no validada en entorn. **NO-GO** per a execució real. Sense merge, rebase, FTP, dades reals, flags ni migracions.

## Tall i procedència

- Main consultat: `2e896a69ed75921cf65d157b1264f8590341eec5`.
- #916 abans d'aquest canvi: `46cc9689f064bf272c48884056dea7fcdfdf6d88`; codi desenvolupat a `audit/uc-025-025a-reconciliation-2026-10-15`.
- #927 UC-086: `1753c435c067dd1785e5679d4e4717f8e1a0bbf1`, DRAFT. És propietària del `reconcile.php`, `TransactionRunner`, `PaymentActionGateway` i `PaymentActionEventRepository`; **no s'han editat**.
- Governança: `AGENTS.md`, DEC-GOV-2026-10-11-01, DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01 i dossier UC-025 00–11. No és una nova regla fiscal ni permet reparacions econòmiques.
- Procedència històrica: `codi-drive/intranet-actual/ajax/alumnes/analitzarFitxerTPV.php` (blob `eb105544b12a77c7d52750dc07b5c8d64a77b3e0`) només per contrast; no modificat.

## Defecte C-025-REPLAY-ACTOR-01

`TpvReconciliationService::reconcileAttempt()` recuperava un `reconciliation_run` amb `IDEMPOTENCY_KEY`, comprovava tipus/origen, `INPUT_HASH`, estat `COMPLETED` i identitat de files. **No comparava** `STARTED_BY` amb l'actor HMAC autenticat. Si un altre actor autoritzat coneixia la clau i les dades suficients, podia recuperar una resposta diagnòstica vinculada a una revisió aliena. Això és un risc de segregació de consultes, no una acreditació de cobrament duplicat.

## Canvi i recuperació

- En la branca #916, abans de llegir/proyectar ítems d'un run preexistent, exigir `STARTED_BY` string no buit i comparació literal constant-time amb `actorId`. Absència, tipus imprevist o actor diferent ⇒ 409, fail-closed, sense tornar detalls del diagnòstic. No s'intenta corregir l'històric.
- El mateix actor i la mateixa clau, hash i files continua recuperant el `uuid_run` immutable. Un nou `review_id` explícit pot iniciar un diagnòstic separat, preservant-ne l'històric. **No** fer reintent després de COMMIT incert ni segona transacció dins d'una acció causal UC-086.
- El client INTRANET ja conserva el `review_id` dins sessió de l'actor; aquest nou control és la **segona frontera SIF**. No crea `payment_transaction`, `factura`, `redsys_notifications`, devolucions ni notificacions; només les escriptures diagnòstiques ordinàries de `reconciliation_run/item` quan pertoqui.

## Proves i acceptació

- `sif/tests/run-uc025-replay-owner-no-db.php` — runner PHP aïllat del mètode real: mateix actor, altre actor, prefix, diferència de caixa, STARTED_BY absent, nul, buit i no string; no requereix MySQL, SQLite, mbstring ni xarxa.
- `sif/tests/Integration/TpvReconciliationReplayTest.php::testReusedReviewIsScopedToOriginalActor` — test amb BD sintètica: primer diagnòstic, reintent d'actor B 409, recuperació d'actor A i recompte immutable de run/item, cap payment.
- **Executat el 20/10 (PHP CLI 8.4.24, aïllament local):** runner `run-uc025-replay-owner-no-db.php` amb els bytes exactes del blob publicat `854f87f1c841fd446ae82f8c135e95fb6d45249d`; classe `SifException` exacta de main (`666b776e462322f5112b52908a178e9a026cc979`); mètode `assertReplayOwner` copiat a una classe mínima de suport, **no el fitxer de producció íntegre**. Resultat **8 PASS / 0 FAIL**; `php -l` dels tres fitxers locals: **3 PASS**. Directori temporal retirat, sense xarxa ni SQL. [Evidència](../../05-proves-i-evidencies/UC-025/2026-10-20-replay-owner-local.json).
- **NO EXECUTAT en aquest increment:** servei PHP complet, test d'integració SQLite/MySQL, suite contractual PHP (no hi ha `mbstring` ni controlador PDO SQLite al runtime local), HMAC real, sessions, concurrència, CSV bancari, navegador i entorns. Els PASS antics del 18/10 no es consideren reexecutats.
- **Pendent d'entorn:** MySQL 8, bloqueig/replay concurrent, HMAC, permisos reals, contracte #927, format CSV bancari, ACL INTRANET, connexió WEB read-only, rutes i gates OFF. L'issue #887 correspon a la verificació física de l'IDPAG persistent, no a un altre codi writer d'aquesta UC.

**SUPERADA PARCIALMENT** la qualificació implícita als dossiers 03 i 08 segons la qual bastaven hash, clau i identitat de files per garantir una recuperació autoritzada; els documents es conserven com a històric. Cap canvi a `original/` o `codi-drive/`.
