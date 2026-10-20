# UC-025 — Identitat d'IDPAG abans de MATCHED (20/10/2026)

**Estat:** correcció pròpia de #916 DRAFT, cap merge ni activació. No toca les quatre classes i endpoint compartits propietat de #927 UC-086; ni `original/`, ni `codi-drive/`, ni BD o entorn.

## Fonts i incidència C-025-MATCH-IDPAG-01

- `main` contrastat a l'inici: `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` (mutable).
- #916 abans d'aquesta correcció: `a8a0dfbd542466d3beb3ac959620ac63184ced29`; #927 `1753c435c067dd1785e5679d4e4717f8e1a0bbf1` no integrada; codi de comparació SIF propi de #916.
- `TpvReconciliationRepository::findRedsysNotificationByOrder()` i `findPaymentsByOrder()` llegeixen explícitament `IDPAG`; `TpvReconciliationService::reconcileRow()` no el comparava abans d'emetre `MATCHED`. Si dues fonts discrepaven sobre IDPAG mantenint mateix `DS_ORDER`, moviment, import i assignació, podia retornar un fals diagnòstic de coincidència. Una coincidència de comanda no prova identitat d'inscripció.
- Les regles DEC-IDPAG/DEC-FRAC i la prohibició d'escriptures econòmiques des del CSV es conserven.

## Implementació

- Després de trobar el pagament SIF candidat, i **abans** de comprovar import, estat i cobertura de factures, s'exigeix que l'IDPAG de la notificació Redsys i del pagament coincideixin de manera literal com a enters decimals canònics positius; suporta valors BIGINT UNSIGNED com a string i números PHP exactes, sense floats ni casts de precisió perduda.
- Un IDPAG absent, no canònic, invàlid o diferent retorna `CONFLICT / SIF_PAYMENT_IDPAG_MISMATCH / REVIEW_PAYMENT_IDENTITY`, amb `automatic_settlement_allowed=false`. No registra pagaments ni modifica la notificació, factura, assignació o matrícula. Tampoc fa reparació automàtica.
- `TpvReconciliationContractTest` cobreix diferència d'IDPAG, absència i desajust de valors BIGINT; actualitza el fixture positiu per incloure el camp obligatori en ambdues fonts.
- `sif/tests/run-uc025-idpag-identity-no-db.php` cobreix comparació exacta sense BD, xarxa ni secrets.

## Validació pendent

Prova del servei complet amb fixture SQLite/MySQL real, concurrència, notificació Redsys signada, callback/worker i HTTP/HMAC sota autorització i en entorn preparat. Els resultats històrics de la #916 no acrediten aquest nou predicat fins que es reexecuti la suite.

**SUPERADA PARCIALMENT** la consideració d'imports i assignacions suficients per obtenir MATCHED al dossier 03, que es conserva per traçabilitat. No és una verificació de liquidació bancària.
