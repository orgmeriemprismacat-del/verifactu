# EXEC-MIGRACIO-TANCAMENT-PREPARACIO-I-LEDGER-WEB-2026-10-31-31

**Estat:** continuació tècnica de l'encàrrec ACORDAT #1410.
**Font:** instrucció «continua fins a acabar la migracio» després de C30
`aff4883f`, 31/10/2026.
**Lliurament:** acabar el desenvolupament de preparació autoritzat, versionat
i reproduïble; distingir-lo de les resolucions materials i l'aplicació posterior.

## Abast finit i mecanismes conservats

Revisar totes les obligacions de migració de les 95 taules i 903 camps, les
polítiques de nous destins i les descomposicions. Una revisió de dades no implica
un migrador absent. Reutilitzar còpia incremental, recuperació estructural,
IDPAG, l'únic splitter RBAC, handoffs UC011 i postflight unificat existents.
No crear un writer alternatiu per fer desaparèixer els estats REVIEW.

Els camps històrics CURS/PACK/GRUP/USOC, preus, consentiments, regals i pagaments
conserven les prohibicions de síntesi d'EXEC03 i els seus propietaris. Les
divergències amb la mateixa PK continuen en revisió sense sobreescriptura.

## Contracte tècnic nou: registre buit de peticions WEB

Preparar `web_dev.subscriptors` com a **NEW_REQUEST_LEDGER_EMPTY**. No atribuir
aquest esquema al DDL original, que continua desconegut, ni reconstruir-hi
peticions o consentiments des de `mailing`. `mailing` conserva el seu paper de
mestre existent i la seva còpia original.

La forma mínima es reutilitza del candidat existent revisat a main
`92f6d7568dc2afb5711e8a94b2ddda0509c1c907`:

- `CORREU VARCHAR(100) NOT NULL` i `DATA DATE NOT NULL`, sense defaults.
- InnoDB i `utf8mb4_unicode_ci`; cap ID, PK, UNIQUE, índex, FK o trigger nou.
- El writer revisat limita el correu a 100 bytes i aporta `CURRENT_DATE`.
  La confirmació continua escrivint el mestre `mailing`; no s'inventa una nova
  semàntica de confirmació, consentiment, duplicats o enviaments.

Promocionar selectivament els dos assets existents: candidat de creació i
diagnòstic SELECT-only de metadades. Conservar els seus bytes i procedència;
no crear un segon candidat SQL equivalent. Integrar-ne l'únic literal CREATE
pinat al contracte i al runner additiu WEB existents, sense executar el wrapper
dinàmic SET/PREPARE/EXECUTE del candidat. Verificar SHA, selecció unívoca,
literal esperat i instrucció additiva abans d'una futura aplicació revisada.

Exigir el prerequisit del candidat: `mailing` ha de ser BASE TABLE, amb columna
`mail` VARCHAR de capacitat mínima 100, NOT NULL i EXTRA buit. Si falta o
divergeix, deixar-ho en revisió; no alterar el mestre per satisfer el requisit.
Reutilitzar la comparació física completa del runner: objecte absent implica
CREATE buit pendent, objecte idèntic implica no-op i objecte parcial, diferent
o view implica REVIEW. Mantenir la revisió DBA, els flags i els grants existents.

Aquest contracte completa la preparació d'una taula nova per al codi revisat;
no aprova un backfill històric ni certifica l'estat del hosting.

## Diagnòstic GESTIO i propietats

Corregir el SELECT-only canònic GESTIO perquè no exigeixi i rebutgi alhora
`legacy_facts_rels_snapshot`, que és staging opcional. Distingir 13 taules
actives requerides, `intranet` retirada però permesa i preservada, i staging
opcional permès. No pressuposar BD buida, copiar la intranet retirada o
generar un writer obligatori per una font sense files o PK acreditada.

Conservar el DDL i la recuperació de `historical_invoice_legacy_coverage` ja
existents. El pas8 estructural i els claims tècnics corresponen a #1410 segons
EXEC15; l'importador i la conciliació fiscal de factures corresponen a #870.
No atribuir a un altre propietari una implementació estructural ja disponible.

## Qualificació i tancament

Provar la nova operació WEB amb reconstrucció descartable i increment sobre
un esquema de laboratori amb dades: CREATE buit, preservació del mestre,
replay/no-op, objectes divergents, prerequisits absents i selecció de font
manipulada. Executar només en esquemes locals exclusius `migration_lab_*`;
cap SQL, inclòs SELECT, sobre els noms DEV o producció.

Provar el diagnòstic GESTIO amb el model obligatori/opcional i actualitzar
la classificació, el procediment consolidat i les proves afectades. Conservar
els rebuts anteriors amb els seus inputs; no reetiquetar-los com a execucions
del codi o contractes nous. Els dumps, deltes, identitats i empremtes de dades
continuen fora de Git.

El tancament distingeix codi preparat, dades en revisió, dependències de
propietaris i aplicació futura. Els passos SIF superiors a14 continuen
LAB-ONLY sota les autoritzacions prèvies; no habilitar DEV ni ampliar
implícitament les excepcions DROP per declarar una compleció global.

Mateixos MigrationRunner, ledger i 148 SQL SIF. Cap SQL a DEV/producció,
DROP/TRUNCATE addicional, ledger manual, grant/seed, factura modificada/reemesa,
cobrament, hash fiscal/AEAT, HMAC, importador propietari, activació, desplegament
o merge. Les resolucions materials i l'autorització d'entorn són fases separades.
