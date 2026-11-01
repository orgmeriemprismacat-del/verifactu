# EXEC-MIGRACIO-PLANS-ESTRUCTURALS-VINCULATS-SERVIDOR-2026-11-01-34

**Estat:** continuació tècnica ACORDADA de #1410/#1441.
**Font:** responsable del projecte,01/11/2026: «continua i prepara tot per
fer la migracio», després de `e8d9824`. Es manté l'encàrrec de preparació
d'EXEC33: cap accés o aplicació real, sense demanar autorització per programar.

## Problema acreditat

Els plans additius WEB/INTRA, d'engine GESTIO estat, d'estructura IDPAG i del
highwater autònom comparen esquema i metadades però no el servidor. Un
reproductor amb dos endpoints simulats, UUID diferents i estructura idèntica
obté plans iguals i entra en un CREATE simulat al destí equivocat.
No s'ha obert cap BD ni executat SQL per acreditar aquesta fallada.

La protecció d'identitat del finalitzador WEB no cobreix els usos autònoms
dels altres executors. Els perfils per esquema del runner de dades tampoc
vinculen automàticament els plans dels executors DDL.

## Correcció dins els executors existents

Reutilitzar un lector compartit d'identitat a `additive_schema_runner.py`:
nom físic de BD i `@@server_uuid`, amb format UUID estricte i normalitzat.
Incloure aquesta identitat als quatre plans, mantenint el camp schema.
Versionar els formats: additiuV2, estatV2, estructuraIDPAGV3 i highwaterV2.
No acceptar plans antics sense identitat; generar i revisar un pla nou.

Abans de GET_LOCK o qualsevol escriptura, comparar la identitat efectiva
amb la del pla revisat. Rebutjar absència, format no canònic o UUID/esquema
diferent. Conservar la recomprovació completa del pla després del lock,
els guards, quiescència, contingut i idempotència; al postflight additiu exigir tots els objectes ALREADY_PRESENT i cap REVIEW.
El canvi no autoritza cap operació que el pla anterior deixava en REVIEW.

L'operador futur continua contrastant l'UUID observat amb la identitat del
servidor esperat abans d'aprovar el pla. No inferir que qualsevol servidor
amb una BD anomenada igual sigui el destí correcte.

## Lliurament i proves

Provar els quatre executors amb endpoints simulats idèntics i UUID diferents:
plaA rebutjat aB abans del lock, plans diferents, UUID invàlid rebutjat,
pla antic rebutjat i mateixa identitat amb replay correcte. No relaxar
les proteccions per fer passar una fixture antiga sense identitat.
Conservar els SQL canònics i els seus hashes; cap taula o camp nou per aquest fix.

Regenerar el paquet privat amb els pins actuals i verificar-lo amb la CLI
existent. Materialitzar-ne un transport privat i un sidecar separat amb
empremta externa del report, checkout revisat, perfil UC011 i instruccions.
El sidecar no s'afegeix a l'arbre pristí verificat. No copiar tot el repositori
com a release de hosting ni publicar dades personals a GitHub.

Revisions materials, propietaris i límits d'EXEC03/13/31/32/33 conservats.
Mateixos148 SQL SIF, MigrationRunner i ledger; prefix>14 només laboratori.
Cap SQL a DEV/producció, writer fiscal nou, sobreescriptura, DROP/TRUNCATE
addicional, grant/seed, cobrament, factura modificada/reemesa, registre/hash
fiscal, activació, desplegament o merge. Preparació no és migració aplicada.
