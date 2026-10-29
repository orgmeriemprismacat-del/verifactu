# SIF: protecció de les cinc taules del dashboard sense ledger

**Estat:** implementat i provat localment en la branca de #1410. No és una
migració aplicada ni una autorització per executar el runner a DEV.

Font d'abast: [acord 11](../../00-control/01-governanca/EXEC-MIGRACIO-POSTFLIGHT-FK-I-GUARDS-2026-10-29-11.md).
Via d'aplicació i pendents del conjunt:
[procediment consolidat](../05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).

## Problema corregit i reutilització

`MigrationRunner` ja crida `SifUnregisteredDashboardSchemaGuard::assertBefore`
abans del fitxer `2026_10_11_000001_add_sif_panel_dashboard.sql`. El guard
comparava noms i ordre de columnes, i una part d'índexs i FK. Per exemple,
`TITLE VARCHAR(179)` podia passar tot i requerir-se `VARCHAR(180)`; el
`CREATE TABLE IF NOT EXISTS` canònic conservaria aquesta divergència.

Es reforça aquest mateix guard. No es crea executor, migració, adopció de DDL,
parser SQL operatiu ni registre alternatiu. No es modifica el fitxer canònic,
la crida del runner, els seeds o el ledger. El guard continua executant només
SELECT; qualsevol divergència detectada bloqueja abans d'aquesta migració.
Això no fa atòmics els altres passos que el runner pugui haver executat abans.

## Contracte que es comprova

Es conserven els estats inicials coneguts: zero taules, o les cinc completes
amb InnoDB i zero CHECKs. Una instal·lació parcial continua bloquejada. La
presència dels vuit CHECKs canònics sense ledger també continua bloquejada;
aquest canvi no adopta una execució parcial anterior.

Per a les 52 columnes es comparen tipus i mida/precisió, signe, nullable,
default, EXTRA, charset, col·lació i absència d'expressió generada. Només
s'accepta equivalència de metadades MySQL: amplada de presentació d'enters,
capitalització/espais del tipus i de `CURRENT_TIMESTAMP(6)`, i el marcador
`DEFAULT_GENERATED` sobre aquella mateixa expressió. No es normalitzen dades,
longituds, defaults literals ni valors divergents.

Els índexs han de conservar noms, ordre, columnes, unicitat, BTREE, parts
completes, ordre ascendent, visibilitat i absència d'expressió funcional. Es
comproven tots els FK de les cinc taules: els dos noms i vincles canònics,
l'esquema referenciat, l'ordre i les regles. `NO ACTION` i `RESTRICT` són
equivalents per a aquests FK MySQL; `CASCADE` o un FK addicional bloquegen.
Qualsevol trigger visible sobre les cinc taules bloqueja. Les comprovacions
de files invàlides que ja existien es conserven.

La col·lació default de la taula no es qualifica: la captura inicial té
defaults heretats `utf8mb4_0900_ai_ci` amb columnes explícites
`utf8mb4_unicode_ci`. Es comprova la col·lació de cada columna, sense
inventar una conversió de taula. Tampoc es qualifiquen aquí altres opcions
físiques de taula més enllà del motor.

## Visibilitat de triggers: prova necessària

MySQL pot ocultar triggers a `information_schema.TRIGGERS` si falta el
privilegi `TRIGGER`. Per a les cinc taules existents, zero resultats només
s'accepta després de provar un grant directe `TRIGGER` global, de l'esquema
actual, o de cadascuna de les cinc taules, a les metadades estructurades
`USER_PRIVILEGES`, `SCHEMA_PRIVILEGES` i `TABLE_PRIVILEGES`.

La prova es limita al `CURRENT_USER()` autenticat, amb comparació binària de
GRANTEE i esquema. No usa els grants d'altres comptes ni infereix rols.
Amb `@@partial_revokes` actiu, un grant global pot tenir restriccions sobre
una BD i deixa de ser prova suficient: cal el grant directe d'esquema o els
cinc de taula. Si el valor no es pot acreditar, el guard també bloqueja.
Comptes amb usuari `[a-zA-Z0-9_.-]+` i host `[a-zA-Z0-9_.:%-]+` són
qualificables; altres grafies, només rols, metadades invisibles o un error de
consulta deixen l'estat en revisió. Tampoc s'interpreten patrons ni escapats
dels grants de BD: cal coincidència exacta. No s'executa `GRANT` ni s'eleven permisos.
Zero taules conserva el retorn inicial sense requerir aquest privilegi.
L'aplicació futura necessita acreditar els permisos efectius de la connexió
de migració; aquestes proves no acrediten els permisos del hosting.

## Procedència de la fixture

[Fixture de metadades](../../sif/tests/Fixtures/unregistered-dashboard-metadata-2026-10-28.json),
limitada a aquestes cinc taules: cap fila de negoci, dada personal o secret.

| Evidència | SHA-256 |
| --- | --- |
| SQL canònic `2026_10_11_000001_add_sif_panel_dashboard.sql` | `fce9f310d1233f3931589b50bb0addf7fc6456bcc71b619d9c7786c20569c33a` |
| Snapshot SQL inicial SIF, conservat fora del repositori | `5545d753b09a17e9583bcef80772de80678bcb12e1975dc5681325f93fddf7a8` |
| Captura privada prèvia de metadades aïllades | `859258e3418db56b5ec947c24e5cc0eb6e5f4a6c52da2436dc82ca1c6aa7fed8` |

La captura inicial correspon a MySQL 8.4.13 i les mateixes metadades inicials
ja s'havien contrastat a 8.0.40. Les proves comproven el hash del SQL canònic
per impedir que una modificació canviï silenciosament la fixture.

## Proves executades

PHP 8.4, contenidor efímer sense xarxa:

- `php sif/tests/run-dashboard-unregistered-guard-no-db.php`: **59 PASS / 0 FAIL**.
  Fixture independent, derives de metadades, grants correctes/incomplets,
  altre compte/esquema, rols no qualificats, partial revokes i error de consulta,
  estats parcial/zero CHECK,
  dades invàlides i repetició sense escriptures.
- MySQL **8.0.40**, socket d'un laboratori aïllat:
  `PRISMA_DASHBOARD_GUARD_MYSQL_SOCKET=/ruta/lab/mysql.sock php sif/tests/run-dashboard-unregistered-guard-mysql.php`:
  **18 PASS / 0 FAIL**. Cinc taules reals de fixture, default heretat,
  VARCHAR/nullable/default/charset/precisió divergents, índexs prefixats,
  invisibles, descendents i funcionals, FK CASCADE i fora d'esquema,
  FK extra, trigger desconegut i CHECKs preexistents.
- Lint dels tres PHP modificats o afegits: **3/3 correctes**.
- Regressió del planificador existent
  `php sif/tests/run-structure-migration-plan-no-db.php`: **13 PASS / 0 FAIL**.

La prova MySQL crea exclusivament esquemes nous `migration_lab_*`. La
fixture inicial es construeix dels CREATE canònics pinats, ometent les vuit
línies CHECK abans de crear les taules; no els retira d'una BD existent.
Després només el guard actua, amb una connexió que rebutja instruccions
distintes de SELECT. Els 18 casos mantenen idèntics catàleg i recomptes
abans/després, zero files de negoci i zero taules de ledger. No s'executen
DROP, TRUNCATE, seeds, `MigrationRunner::migrate()` ni activacions fiscals.
Els esquemes de prova es conserven per inspecció.

No s'ha executat aquest guard a MySQL 8.4 en aquesta ronda, a les quatre BD
DEV ni al hosting. La captura prèvia 8.4 acredita les metadades d'origen,
no una execució nova del guard. Les proves directes tampoc acrediten el
recorregut complet ni l'escriptura posterior del ledger del runner: aquest
recorregut continua subjecte als pendents i prohibicions del procediment.
