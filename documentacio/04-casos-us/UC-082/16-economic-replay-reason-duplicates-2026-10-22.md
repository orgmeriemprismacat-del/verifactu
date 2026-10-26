# UC-082 — Integritat i unicitat del replay econòmic (22/10/2026)

**Propietari:** PR #992. Revisats `main@0f26c771c20e01863a66637d59e715ebeece1566`, `#992@f735baef10294ab5a5714516a042d56f77ad5c9c`, `#1027@bb2596bcafef2b54f2b31986db108610f2b93cca`, `#918@c1c9cee9d457b5d26979edb8a2186e416514dab1` i `#926@c6ebaaa49a3158c29a49a6f3156fe6d5890ec281`.

## Defecte confirmat per revisió de codi
El replay de `LegacyReconciliationEconomicEvidenceRepository::record()` buscava només un esdeveniment `UC082_ECONOMIC_REVIEW` amb el mateix `AFTER_HASH` i no comparava `REASON_CODE`. Per tant, podia respondre `reused=true` quan la metadata `REASON_CODE` era incoherent o hi havia més d'un event amb igual digest (el primer era escollit per `LIMIT 1`). La consulta `history()` ja rebutjava un motiu inconsistent, però no ho impedia al camí directe de replay.

## Correcció aplicada a la branca propietària
La consulta del replay passa a `SELECT ... REASON_CODE ... LIMIT 2 FOR UPDATE`. Si hi ha duplicats retorna `UC082_ECONOMIC_EXISTING_EVIDENCE_CONFLICT`, amb rollback; si n'hi ha un compara el `REASON_CODE` immutable amb el codi calculat. No elimina ni reescriu events, no executa cap moviment econòmic ni reparació. Es conserven `scope_hash`, `plan_hash`, input hash i evidència SIF/WEB.

## Proves
Dues regressions afegides a `sif/tests/run-uc082-economic-evidence-pdo-doubles.php`: REASON_CODE modificat i dos events amb mateix digest provoquen conflicte, sense nous events ni commit. Prova nominal anterior sense duplicats continua requerida. **NO EXECUTAT en aquest tall:** runner complet, MySQL/InnoDB real, locks, CI PHP (infraestructura amb jobs sense passos), HTTP/DEV/PRE/E2E; no atribuir PASS a tests escrits.

## Dependències
El coordinador i el repositori són de #992; l'atribució/lector de #918, el gate de #1027, RunIdentity de #926 i el manifest de #976 romanen fora d'aquest canvi. No s'alteren original/codi-drive, decisions fiscals, migracions, flags ni `main`. **UC-082 global continua PARCIAL / NO-GO.**
