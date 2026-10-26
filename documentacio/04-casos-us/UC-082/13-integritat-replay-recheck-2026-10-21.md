# UC-082 — Integritat del replay de l'esdeveniment UC082_RECHECK (21/10/2026)

**Propietat:** PR #992, amb base candidata `04c2b5685fcacbfc3affe8d973d4f6a2d9880b09`. Main i altres PR intactes; sense merge, DDL, flags ni deploy.

## Defecte i correcció
Abans, quan el repositori trobava un `UC082_RECHECK` ja enregistrat per UUID_RUN anterior i posterior, retornava el seu `UUID_EVENT` sense validar els camps de `CHANGESET_JSON`: els hashes de pla, versions i les dues garanties `repairs_executed=false` i `resolutions_preserved=true`. Això podia reutilitzar com a idempotent un event parcialment alterat. No implica que la BD real tingui aquest defecte materialitzat.

`LegacyReconciliationRunRepository::linkRevalidation` ara llegeix també el CHANGESET_JSON i comprova el context congelat dels dos lots sota bloqueig abans de reutilitzar l'event. `projection()` també comprova la vinculació amb el lot d'origen, l'hash del pla original, les versions compatibles i els flags de seguretat. Històric invàlid: `UC082_RECHECK_HISTORY_CORRUPTED` i rollback, sense retornar `reused=true` ni presentar-lo com a bon estat. Es manté la mateixa estructura d'events i l'històric.

## Proves afegides
A `sif/tests/run-uc082-batch-no-db.php`: falsificació del hash anterior; consulta i replay la rebutgen; falsificació del flag de resolucions; replay el rebutja; event original torna a ser idempotent. **NO EXECUTAT** sobre PHP real en aquest increment fins a disposar d'un checkout conjunt amb #918 i #926.

## Dependències
#918 té el resolutor UC-053, #926 la identitat de lot, #1027 el gate econòmic i #976 el manifest de release; cap servei d'aquests fronts s'ha duplicat. La prova MySQL/InnoDB de bloquejos i replay append-only continua pendent, així com el desplegament i els permisos.
