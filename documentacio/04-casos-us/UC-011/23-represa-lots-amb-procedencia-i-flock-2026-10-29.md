# UC-011 — Represa de lots amb procedència comprovable i bloqueig per lot

**Data:** 29/10/2026. **Propietari:** PR #870. **Migracions estructurals, claims i ledger:** PR #1410, intacta. Contrast de codi: `main@bb95be488c51ab96be01252af434f083fad696b6`, `#870@303a40f227605cfa996912589e784b1ea7bcdb1d` abans d'aquest lot.

## Defecte reproduït

El publicador nou del dossier 22 evita sobreescriptures, però `finishBatch()` continua generant dos fitxers independents: `batch-NNNNNN.jsonl` i `batch-NNNNNN.manifest.json`. Una caiguda entre les dues publicacions deixa només el JSONL i el reintent anterior el classificava com `IMMUTABLE_BATCH_CONFLICT`, sense recuperació automàtica. La represa per hash JSONL sol tampoc no seria suficient: amb dues exportacions diferents que produeixin el mateix JSONL, s'hi podria associar erròniament la procedència de la segona.

## Implementació

Nova classe `sif/src/Service/HistoricalStudentPrivateBatchPairPublisher.php`, sense BD ni nous numeradors:

1. Obre un fitxer `.batch-NNNNNN.lock` amb permisos privats i obté `flock(LOCK_EX)` per serialitzar totes les comprovacions i publicacions del mateix lot. Comprova inode/dispositiu i rebutja lock symlink. Els fitxers lock es conserven perquè els workers posteriors utilitzin el mateix bloqueig.
2. Abans del JSONL, publica exclusivament `.batch-NNNNNN.intent.json` amb contracte `UC011-PRIVATE-BATCH-INTENT-V1`, el nom del lot i SHA-256 exactes del JSONL **i del manifest esperat**. El manifest fixa `source_fingerprint_sha256`; l'intent impedeix vincular a un orfe una procedència diferent amb sortida casualment idèntica.
3. Publica JSONL i manifest amb el `HistoricalStudentPrivateAtomicPublisher` existent, sense `rename()` ni sobreescriptura.
4. Una represa amb intent vàlid i fitxers coincidents retorna `RECOVERED` i completa els fitxers que falten; reexecució completa `REUSED`; lot nou `WRITTEN`. Cap conflict no s'interpreta com a èxit.
5. Compatibilitat: dos fitxers complets antics i hashes exactes es poden reutilitzar sense afegir-hi intent; un **JSONL orfe antic sense intent** exigeix revisió humana, perquè no es pot demostrar la seva procedència. Un manifest sense JSONL o qualsevol digest divergent es rebutja.
6. `rebuild-uc011-student-economic-history.php` reutilitza aquesta classe per al recorregut real `finishBatch` i exposa `batches_recovered` separat de `batches_written` i `batches_reused`. No crea fons, factures ni assentaments fiscals.

## Proves i evidència

Runner independent exacte: `sif/tests/run-uc011-private-batch-pair-no-db.php`.

**PHP 8.4.24 real:** 14/14 escenaris executats cinc vegades = **70 PASS, 0 FAIL**; `php -l` PASS en classe i test. Casos: hash i permisos, replay, recuperació JSONL+intent, divergència, manifest sense JSONL, orfe legacy sense intent, intent sol, compatibilitat legacy completa, manifest diferent, symlinks, directori insegur, vuit processos amb mateix contingut (1 escrit/7 reutilitzats), vuit processos amb continguts diferents (1 escrit/7 conflictes) i vuit processos de recuperació (1 recuperat/7 reutilitzats). Fonts executades amb autoloader real del repositori; SHA de GitHub ha de coincidir amb l'evidència de cada fitxer.

S'afegeixen tres regressions al runner real `sif/tests/run-uc011-student-economic-batch-no-db.php`: recuperació d'un manifest interromput, bloqueig de JSONL legacy sense intent i refús de canvi de fingerprint del manifest d'origen. **Aquests casos del CLI integral estan versionats, però encara no executats sobre un checkout complet**.

[Acta de 70 controls i SHA](../../05-proves-i-evidencies/UC-011/2026-10-29-batch-pair-70-php-checks.json).

## Límits

El control de fitxers exigeix un directori privat local amb semàntica `flock`/hard link adequada. No s'ha acreditat en el filesystem remot del hosting ni en NFS. Les proves no utilitzen MySQL8, dades personals, SIF real, xarxa, AEAT ni cobraments. La PR #870 continua DRAFT; #1410 conserva el DDL i les dades. **NO-GO** per importar, desplegar o fusionar fins a conciliar els bloquejos restants i executar les proves d'entorn corresponents.
