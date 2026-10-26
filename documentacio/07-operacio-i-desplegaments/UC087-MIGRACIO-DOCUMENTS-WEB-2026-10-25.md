# UC-087 · Migració documental WEB, compatibilitat i verificació diferida

**25/10/2026 · PR #1307 · codi en branca, NO integrat ni desplegat.**
Procediment preparat, **NO executat**: cap consulta a MySQL, DDL, PHP natiu,
HTTP, FTP, secret o flag modificat. Les proves natives i d'entorn continuen
ajornades fins que se n'autoritzi l'execució.

## Defectes corregits

La migració anterior imposava `utf8mb4_unicode_ci` a `DNI` i sempre el reduïa
exactament a 30 caràcters. Això podia canviar la comparació de documents d'una
instal·lació amb una altra collation o truncar una columna ja més ampla. La
versió preparada ara conserva charset, collation, default, comentari i
`NOT NULL` de `DNI`, usa `GREATEST(30, longitud existent)` i manté els índexs.
No canvia la clau acadèmica `DNI/CURS/ANY/MES` ni classifica files històriques.

El preflight PHP admetia columnes generades amb el tipus i amplada aparents
correctes: el writer hauria fallat en inserir-hi dades després de reservar
IDPAG. `Uc087EnrollmentSchemaGuard` ara exigeix metadades `EXTRA` llegibles i
rebutja columnes generades abans de qualsevol lock/reserva dels cinc escriptors.
El guard continua llegint `information_schema` a la mateixa connexió WEB.

## Fonts fixades i estructura coneguda

Fonts consultades a `main@175bb506144a2b13223f310a83e5a79e8eb4536f` i a
`#1307@fb2a293e789b2b2041f7ead283f67c95a5e62d89`:

| Font versionada | Blob | Contrast estàtic |
| --- | --- | --- |
| `web/database/bootstrap/web_dev_2026-10-10.sql` | `3bd79d719f7fea584112a419430c0820b1aed395` | Baseline MyISAM/latin1, `DNI VARCHAR(10) NOT NULL` |
| `web/database/schema-next/web_dev_greenfield_2026-10-10.sql` | `1268df21ce052bd17ee21cf10786d45a0f9bceab` | InnoDB/utf8mb4, `DNI VARCHAR(10) NOT NULL` |
| `web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql` | `2ae815c0acd1dd4c74e6072065c6e804c0520778` | InnoDB/utf8mb4, mateixa columna acadèmica |
| Migració UC-087 anterior | `381fd33f74f6549e2cec17b9ef724683cd41b55b` | Amplada i collation fixes, dues columnes nullable |

Les variants PRE versionades tenen la mateixa estructura acadèmica. No són
una fotografia dels servidors actuals. La baseline té PK `ID`, índex **no
únic** `dni(DNI)` i `cerca per curs(ANY,MES,CURS)`; greenfield afegeix índexs
sobre IDPAG, factura, data i baixa. En la baseline de 30 UTF8MB4, l'índex
simple `dni` ocupa com a màxim 120 bytes de contingut; no s'afegeix cap índex
únic, compost de tipus/país o prefix. Els índexs i FK reals encara s'han
inspeccionar, perquè una instal·lació pot tenir variants no versionades.

Els SQL datats de bootstrap/greenfield/separació es conserven com a
snapshots. Els README de `schema-next` i `schema-candidates` requereixen el
complement UC-087 abans del nou backend; no es presenta un dump antic com a
esquema complet. Per a la futura BD `web`, exportar només l'estructura PRE
**real i validada després de totes les migracions**, i migrar les dades de
`gestio` en el seu front independent. No copiar dades PRE a PROD.

## Diferències d'entorn encara no verificades

| Entorn | WEB | PAY/SIF corresponent | Estat d'aquesta revisió |
| --- | --- | --- | --- |
| DEV | `web_dev` | `sif_dev` / PAY-DEV | Esquema i dades reals NO consultats |
| PRE | `web_pre` | `sif_pre` / PAY-PRE | Esquema i dades reals NO consultats |
| PROD actual | `gestio` | `factures` / PAY-PROD | Cap autorització d'ALTER ni accés exercit |
| PROD futura | `web` | `factures` / PAY-PROD | Promoció DDL PRE validada i ETL separada pendents |

No hi ha una BD WEB TEST oficial confirmada. No usar la WEB de producció com
fixture ni connectar WEB-DEV a PAY-PROD. Fonts: `sif/config/ENVIRONMENTS.md` i
el procediment de transició de la BD WEB.

## Seqüència quan hi hagi autorització expressa

1. Fixar entorn/BD/conjunt de fitxers i SHA de release. Fer còpia restaurable,
   guardar `SHOW CREATE TABLE`, metadades d'índexs i estadístiques agregades.
   Aturar els writers durant el canvi i la comparació. No confiar en un
   `START TRANSACTION`: DDL fa commit implícit.
2. Executar separadament
   [`UC087_STUDENT_DOCUMENT_PREFLIGHT_READ_ONLY.sql`](../../web/database/diagnostics/UC087_STUDENT_DOCUMENT_PREFLIGHT_READ_ONLY.sql)
   sobre la WEB seleccionada. El diagnòstic només retorna estructura i
   recomptes; no exporta números de documents ni dades d'alumnes. Comparar
   motor, charset/collation **de DNI**, nul·labilitat/default, índexs i FK.
   Una taula MyISAM necessita el front de conversió InnoDB propi; aquesta
   migració no la converteix silenciosament.
3. Revisar la part de metadades/`SET`/`SELECT reviewed_migration_statement`
   de la [migració](../../web/database/migrations/2026_10_24_uc087_student_document_type.sql)
   abans d'autoritzar el bloc `PREPARE/EXECUTE`. Un esquema incomplet,
   inesperat o parcial produeix `UC087_SCHEMA_MIGRATION_ABORTED_RUN_PREFLIGHT`:
   és un marcador SQL deliberadament invàlid i `PREPARE` falla abans de DDL.
   No continuar ni canviar les precondicions per evitar l'error.
4. Amb esquema compatible, el DDL generat fa **un únic ALTER InnoDB** per
   ampliar DNI i afegir els dos camps `NULL DEFAULT NULL`. Això conserva
   `NULL/NULL` per a totes les files antigues. No requereix `CREATE ROUTINE`.
   El default/comentari es citen amb `QUOTE`; si la sessió té
   `NO_BACKSLASH_ESCAPES`, el generador s'atura: revisar el procediment i la
   configuració abans de qualsevol execució, sense canviar-la automàticament.
   Si ja hi són les dues columnes compatibles i DNI té almenys 30, el mateix
   fitxer genera una consulta `UC087_ALREADY_APPLIED`, sense repetir ALTER.
5. Executar separadament
   [`UC087_STUDENT_DOCUMENT_POSTFLIGHT_READ_ONLY.sql`](../../web/database/diagnostics/UC087_STUDENT_DOCUMENT_POSTFLIGHT_READ_ONLY.sql).
   Comparar esquema, collation/default, índexs, nombre de files, màxima
   longitud i grups duplicats amb el preflight. En una primera aplicació,
   totes les parelles antigues han de continuar `NULL/NULL`. Una amplada
   històrica superior a 30 no s'escurça ni s'oculta. Un postflight amb columnes
   absents fallarà; no desplegar per això una versió tolerant que les ignori.
   Les classificacions guardades es contrasten de manera exacta: el tipus
   amb comparació binària i el país amb dos bytes ASCII i regex sensible a
   majúscules. La collation habitual `utf8mb4_unicode_ci` no ha d'amagar
   tipus com `dni`, `DNÍ` o `DNI ` ni països com `fr` o `FR` amb salt de línia.
   No es passa una cadena binària al motor ICU de MySQL 8; el catàleg complet
   de països continua essent responsabilitat del validador de l'aplicació.
6. Publicar conjuntament els formularis/JS, handlers/helpers i dependències
   WEB/PAY del mateix entorn. Amb esquema vell, columnes generades o
   metadades no disponibles, el nou backend falla tancat abans d'IDPAG.
7. Executar només quan s'autoritzin els runners PHP preparats de document,
   schema i col·lisió; UC107 MySQL8 de concurrència/locks/replay/idempotència;
   CURS/USOC/PACK/TALLER/GRUP amb documents de 30 i 31, històrics, receptor diferent,
   edició fiscal i bloqueig IDOtro OFF abans de Redsys. Completar HTTP,
   navegadors i acceptació DEV/PRE. No hi ha GO operatiu fins a aquestes
   evidències i les dependències propietàries #1006/#856.

Si falla l'ALTER, no repetir a cegues: conservar error, rellegir estructura i
conciliar. L'atomicitat prevista de MySQL8/InnoDB **encara no s'ha provat**
a l'entorn. Un desplegament antic no justifica un rollback automàtic a
`VARCHAR(10)` ni eliminar els camps: això podria truncar/perdre dades noves.

## Proves i límits

**Executat:** `python3 web/tests/uc087_student_schema_migration_static.py`,
**15/15 comprovacions de fonts PASS** (12 del lot anterior i tres del
postflight exacte). És inspecció textual de preservació,
ordre/precondicions i diagnòstics de només lectura; no executa, parseja ni
certifica SQL/PHP/MySQL. El runner PHP d'esquema afegeix negatius per columna
generada i metadades absents, preparats i **NO EXECUTATS**. El suport de
transaccions reals, sintaxi MySQL8, metadata/SQL modes, índexs personalitzats,
recuperació de fallades, PHP natiu i desplegament continua pendent.

**Decisions preservades:** sense revisió d'autenticitat documental; regla
UC107 històrica; col·lisions preventives de #1314; IDOtro fiscal OFF. No es
confon validació de format acadèmica amb autorització de facturació.

## Composició i capacitat USUARI · continuació33

El [dossier UC087/33](../04-casos-us/UC-087/33-continuacio-preus-capacitat-i-runtime-2026-10-25.md) afegeix cinc helpers acadèmics als manifests existents; el gate de font comprova nou fonts i tres includes, sense haver construït cap paquet. No fer una publicació selectiva que ometi Uc087LegacyStudentAccount, EnrollmentDocumentInput, EnrollmentSchemaGuard, GroupStudentDocument o StudentDocument.

El guard USUARI consulta el tipus físic a la mateixa connexió després de recuperar un replay original: exigeix INT signat NOT NULL escrivible, sense canviar-lo. No aplicar una ampliació d’aquesta columna ni substituir fora-de-rang per0 sense contracte UC106. El rang es comprova abans de nous claims/IDPAG/SMTP; compte0 manté la denegació del portal. Verificar aquest contracte real a cada entorn abans de publicar, a més del pre/postflight existent. Cap DDL, publicació ni prova d’entorn executada en aquesta continuació.
