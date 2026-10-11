# UC-003 — Protecció de l'adquisició del callback Redsys (11/10/2026)

**Port selectiu de la PR #340 sobre `main`.** Abast: només `RedsysCallbackQueueRepository::claimNext` i verificació del resultat de `markProcessed`, sense canviar signatures, l'esquema SQL ni el worker actiu.

## Guard nou

1. `claimNext` rebutja `workerId` buit abans d'obrir una transacció. Després de seleccionar amb `FOR UPDATE`, l'`UPDATE` només reclama `QUEUED/RETRY`; si `rowCount() != 1`, llança conflicte i fa rollback. No es retorna cap `PROCESSING` sense confirmació d'haver-lo adquirit.
2. `markProcessed` rebutja, abans de generar SQL, resultats que no indiquen `ok === true` i UUID factura i cobrament no buits. És defensa addicional a `RedsysCallbackWorker::assertCompletedResult`, integrat via #587.
3. Cap canvi de `markRetry`, `markIncident`, `recoverStaleLocks`, signatures o identificadors d'intent.

## Regressió i limitacions

`php sif/tests/run-uc003-claim-acquisition-pure.php` comprova el repositori real amb PDO fals sense MySQL: ID buit, claim perdut i rollback, claim vàlid, dades incompletes abans de SQL i resultat complet. És una simulació: no prova locks MySQL, dues sessions, expiració de leases o callbacks reals. Les proves han quedat escrites però **no executades en aquest HEAD**.

**No està resolt el fencing:** un worker obsolet encara podria actualitzar `PROCESSED/RETRY/INCIDENT` d'un claim posterior perquè encara no s'ha exigit `LOCKED_BY + ATTEMPTS` en totes les transicions. Això requereix migrar signatures conjuntament, revisar callers i executar proves de concurrència a `sif_test` sobre dues connexions.

La PR #340 es manté en DRAFT. Integració de codi no equival a aprovació de desplegament ni autoritza processaments Redsys productius.
