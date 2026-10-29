# EXEC-MIGRACIO-GUARDS-EFECTES-LATERALS-2026-10-29-14

**Estat de l'encàrrec:** ACORDAT, continuació expressa «continua» després del
lliurament `ea80a55d6c8ad7b6cb977abe31b3d71e2ef5ce07` de #1410.
És una correcció tècnica dins l'encàrrec de preparar migracions reproduïbles
sense efectes fiscals. No aprova cap regla fiscal, autoritat de dades,
privilegi nou, recuperació SIF o execució al hosting.

## Problemes acreditats i composició existent

1. `nonfiscal_batch_runner.py` comprova triggers només en les tres taules
   administratives GESTIO. El readback de la fila copiada no detecta una
   escriptura lateral d'un trigger d'INSERT, que pot afectar una taula no
   transaccional i sobreviure al ROLLBACK. Els assaigs anteriors no restauren
   triggers dels dumps i no acrediten absència al hosting.
   Ampliar aquell gate dins el mateix runner a totes les taules copiades:
   exigir visibilitat de metadades acreditada i absència de triggers. S'estén
   conservadorament el bloqueig existent de tots els triggers; no hi ha cap
   trigger d'aquestes taules legacy autoritzat per a la còpia. No ampliar
   allowlists ni habilitar cap trigger.
2. Una llista buida d'`information_schema.TRIGGERS` amb privilegis limitats
   no prova absència. Aplicar a la connexió Python el mateix contracte
   conservador de grants directes ja establert per
   `sif/src/Database/DirectTriggerMetadataVisibility.php`: compte CURRENT_USER,
   grant TRIGGER de taula/esquema, o global només amb partial_revokes desactivat.
   Rols i visibilitat desconeguda queden en revisió. No executar GRANT/REVOKE,
   copiar el servei PHP o crear un executor paral·lel.
3. La comprovació ha de precedir el primer INSERT i mantenir-se sota el lock
   de metadades de la taula, dins la transacció existent. Adquirir-lo amb una
   lectura sense files abans d'inspeccionar els triggers; revalidar el gate
   abans del COMMIT. Provar concurrència CREATE TRIGGER en dos connexions
   locals, inclòs timeout sense bloqueig prolongat. Un control posterior a
   una escriptura lateral irreversible no seria suficient.
4. El prelude canònic estàtic
   `2026_10_14_000000_prepare_web_invoice_relation_outbox.sql` ordena abans del
   prelude dinàmic `_prepare_web_invoice_relation_uuid_compat.sql`, l'únic
   despatxat ara a `WebInvoiceRelationOutboxMigrationGuard` pel MigrationRunner.
   El primer fixa unicode_ci: amb pare 0900 i alguna filla absent pot fallar
   amb FK3780 abans del guard; amb filles divergents ja presents pot registrar
   un no-op abans del rebuig posterior. Reutilitzar el mateix guard també
   abans/després del prelude estàtic. Si manca una filla, exigir el pare
   compatible amb els bytes estàtics; no adaptar SQL automàticament.
   Els inspectors existents han de consultar el mateix guard quan el primer
   pendent sigui un d'aquests preludes; `StructureMigrationPlan` conserva
   la composició amb aquells inspectors, sense un altre analitzador o executor.
   La revisió independent identifica el mateix buit en el fitxer històric
   `2026_10_14_000001_add_web_invoice_relation_outbox.sql` si els preludes ja
   estan registrats i les filles han divergit després. Incloure també aquest
   fitxer en el mateix dispatch: el seu CREATE estàtic exigeix pare ascii_bin
   si falta alguna filla, segons els seus propis bytes; si les dues existeixen,
   aplicar els mateixos controls previs al no-op. Cap canvi d'ordre o SQL.
   La procedència del prelude estàtic és UC013, acreditada pel dossier
   `documentacio/04-casos-us/UC-013/2026-10-26-desbloqueig-execucio.md` i commit
   `ce67d9bfe22dccaf8389e0e46a4039b032992bba`, no UC011.

## Alternatives, proves i límits

Es descarten confiar en metadades invisibles, ROLLBACK/readback com a única
prova d'efectes laterals, desactivar/esborrar triggers, concedir privilegis,
crear un runner alternatiu o reescriure els SQL històrics. El nou gate no
pretén qualificar expressions/defaults/functions, tota la política de privilegis
o canvis d'esquema fora de la taula protegida. Les limitacions s'han de documentar.

Proves sintètiques dels estats de visibilitat i ordre d'execució; assaigs MySQL
reals només en nous `migration_lab_*`, containers sense xarxa. Cap prova antiga
amb DROP es reutilitza sense acotar-la. Verificar preservació de sentinelles,
rebuig abans d'INSERT/DDL/registre i replay. No editar el ledger manualment per
preparar cap fixture o qualificar una migració parcial.

El primer bloc SIF continua bloquejat, amb prefix executable autoritzat zero.
Aquesta correcció d'un preflight posterior no implementa la recuperació global,
no selecciona un perfil UC011 nou ni altera seeds, SQL o hashes canònics.
Les divergències no fiscals i administratives continuen en revisió.

Sense SQL a `web_dev`, `gestio_dev`, `intra_dev`, `sif_dev` o producció;
sense DROP/TRUNCATE, activacions, factures/cobraments/AEAT/hashes fiscals nous,
desplegament o merge. Dades personals, dumps i journals fora de Git.
DOCUMENTAT/IMPLEMENTAT/PROVAT es registren amb evidències reals;
VERIFICAT AL HOSTING/DESPLEGAT continuen pendents.
