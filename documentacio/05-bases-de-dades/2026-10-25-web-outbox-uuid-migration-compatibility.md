# Compatibilitat del bootstrap de l'outbox WEB — 25/10/2026

Implementat en la continuació de revisió UC130. Provat amb MySQL local sintètic; no s'ha executat DDL al hosting, no s'han canviat flags ni permisos operatius i no hi ha desplegament.

## Problema reproduït

`2026_06_02_000001_create_sif_core.sql` defineix `factura.UUID_FACTURA` com a `CHAR(36)` amb la col·lació `utf8mb4_unicode_ci` heretada de la taula. La migració històrica `2026_10_14_000001_add_web_invoice_relation_outbox.sql` defineix els dos UUID fills amb `ascii_bin`. MySQL 8 rebutja les claus foranes entre aquests camps i interromp el bootstrap nou.

La migració històrica no s'edita. El seu SHA256 es conserva literalment:

`69de262736a672fb95456355d29c20b7d51aaf96246bdc71c03dc759d9ccec15`

## Correcció additiva

La nova `2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql`, escrita el 25/10, ordena deliberadament abans de la històrica `000001`. Només crea les dues taules d'outbox absents, amb el charset i la col·lació del UUID pare real. Els altres camps, tokens ASCII, índexs, claus foranes i estat mantenen la definició històrica.

Quan després s'executa la migració històrica, els seus `CREATE TABLE IF NOT EXISTS` conserven les taules ja compatibles i el runner registra el hash històric original. No hi ha excepció al control de checksums ni es modifica cap entrada aplicada del ledger.

`WebInvoiceRelationOutboxMigrationGuard` és una comprovació de metadades de només lectura, executada pel `MigrationRunner` abans i després d'aquesta prelude concreta. Exigeix el UUID pare `CHAR(36) NOT NULL` en InnoDB i valida els UUID fills, columnes requerides, tokens, índexs i FK de qualsevol taula d'outbox ja existent. Una definició desconeguda o incompatible queda bloquejada abans de crear taules d'outbox; no s'intenta corregir-la alterant columnes o dades.

El SQL dinàmic només utilitza noms de charset/col·lació retornats per MySQL i validats com a identificadors. No llegeix valors UUID, documents ni dades personals. No afegeix una dependència de `CREATE ROUTINE`, i el runner continua utilitzant l'advisory lock de migració de cada esquema. MySQL DDL no és atòmic: el ledger només es registra després d'executar i validar tota la prelude.

No canvia la taula `factura`, cap UUID existent, cap fila de cua o esdeveniment, cap import, cap dada WEB o cap regla fiscal. Una instal·lació històrica amb UUID pare/fills ASCII compatibles conserva la seva definició i totes les files. Una aplicació parcial amb la primera cua compatible recupera només la taula d'esdeveniments absent.

## Evidència executada

Comanda sobre la imatge local PHP 8.4.27, host Docker exclusiu `uc130-test-mysql`, esquemes fixos `uc130_migration_*`:

```sh
SIF_OUTBOX_MIGRATION_MYSQL_TEST=1 \
UC130_MYSQL_HOST=uc130-test-mysql \
UC130_MYSQL_PASSWORD=<contrasenya sintètica de la fixture> \
php sif/tests/run-web-outbox-migration-compat-mysql.php
```

Resultat: **125 comprovacions PASS**, MySQL **8.4.13**, **102 migracions reals i tots els seeds**, cap fitxer SQL exclòs. Inclou:

- Bootstrap complet del `MigrationRunner`, comprovació literal de tots els hashes i inspecció final completa satisfactòria.
- Replay complet sense modificar el ledger ni les dates d'aplicació.
- Instal·lació històrica compatible amb hash i timestamp antics preservats, dades pare/cua/esdeveniment intactes i replay idempotent.
- Aplicació parcial amb cua existent preservada i FK correcta de la nova taula d'esdeveniments.
- Rebuig d'una cua incompatible o d'un pare no transaccional abans de crear l'outbox i sense registrar la prelude o el SQL històric.
- Confirmació final que els bytes del SQL històric continuen amb el mateix SHA256.

La fixture s'atura sense executar-se si no rep l'opt-in i el nom exacte del host Docker. Elimina els seus quatre esquemes i fitxers temporals en acabar. Aquest resultat elimina l'exclusió temporal de la migració a les proves UC130; no acredita una aplicació al hosting ni substitueix la revisió prèvia a una migració operativa.
