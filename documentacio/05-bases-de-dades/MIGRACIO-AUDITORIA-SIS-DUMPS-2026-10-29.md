# Migració: auditoria dels sis dumps i preparació reproduïble — 29/10/2026

> **Actualització posterior: 95 taules i 903 camps classificats amb decisions/codi.** Vegeu [classificació, scripts i procediment vigent](MIGRACIO-CLASSIFICACIO-I-PROCEDIMENT-2026-10-29.md).
> Supera les xifres i l’exclusió genèrica de les tres taules administratives de tutors del tall anterior;
> especifica quins models són runtime sense backfill i el nou paquet material UC011.

Continuació de la PR #1410. **Fonts recuperades, estructura i ETL assajats localment;
cap aplicació a DEV/hosting.** Aquest dossier substitueix els bloquejos antics de
transferència i les afirmacions errònies sobre PK/telèfons dels dossiers anteriors.
La conciliació fiscal UC011 continua sota el propietari de #870.

## Fonts i procedència

Els sis fitxers s'han recuperat del lliurament `main/fitxers-bd` al tall
`bb95be488c51ab96be01252af434f083fad696b6`, directament a una carpeta privada fora
del checkout. Les cinc fonts SQL coincideixen amb els SHA ja fixats. SIF arriba
recomprimit en RAR: el SQL extret de 1.238.790.844 bytes queda fixat separadament
amb SHA `5545d753b09a17e9583bcef80772de80678bcb12e1975dc5681325f93fddf7a8`.
No s'afirma identitat binària amb el ZIP anterior: es conserven ambdues empremtes i
la del transport al manifest. No hi ha override lliure dels SHA ni descàrrega a Git.
El codi d'aquesta continuació no incorpora els dumps ni els deltes als seus commits.
Els fitxers que la responsable ja ha pujat a `main` requereixen retirada controlada;
esborrar una carpeta de l'arbre actual no eliminaria les còpies de l'historial.

## Diferències físiques comprovades

| Base | Esquema inicial reconstruït | Canvi preparat/provat |
|---|---|---|
| Original GESTIO | 81 taules, 240 CREATE/ALTER | Font preservada, no executada com a destí |
| WEB | 68 taules, 202 CREATE/ALTER | 89 taules; 34 operacions, 8 triggers, 9 columnes, 2 FK internes; replay sense canvis |
| GESTIO | 14 taules, 42 CREATE/ALTER | Cap columna original absent; `estat` MyISAM→InnoDB guardat |
| INTRA | 17 taules | 5 operacions bàsiques i 10 CREATE UC130 opcionals; 27 taules al clon |
| SIF | 95 taules, 307 CREATE/ALTER, 1.391 columnes, 440 entrades d'índex, 134 FK | 59 candidats additius assajats; clon final 161 taules, 2.125 columnes, 643 entrades d'índex, 207 FK i 119 CHECK |

Els recomptes d'índex són files d'`information_schema.STATISTICS`, incloent parts
compostes. Les 59 proves SIF s'han fet sobre estructura buida; les altres 29 fases
amb gates no s'han executat. No és una prova de migració fiscal amb dades.
L'auditor actual marca 30 fitxers per revisió perquè també detecta la col·lació UUID;
un d'aquests 30 és el cas específic resolt pel guard canònic que s'ha assajat. El dump
omet la col·lació de la taula filla: el planner exigeix revisió sense inventar-ne
el valor efectiu, i el guard consulta les metadades reals abans del DDL.

- L'extractor de dumps eliminava el comptador AUTO_INCREMENT però deixava una coma
  final en 58 ALTER de WEB. Corregit i provat; preserva l'atribut de columna.
- `info_pack.ID`, `reptes_enquestes.ID` i `informe_tutor.id` **ja tenen PK física**.
  Es corregeixen mapes i exclusions; no s'afegeix una segona PK. Hi ha 7 qüestionaris
  i 5 informes absents; els 2 informes preexistents divergents continuen en revisió.
- WEB amplia DNI de 10 a 30 sense estrènyer definicions més amples ni canviar col·lació.
  GESTIO ja té `estat.DNI/SITUACIO/observacions` eixamplats i `factures.import` decimal;
  es preserven, igual que els tres índexs històrics de factures.
- `idpag_sequence` existent té singleton vàlid però falta el CHECK. Nou guard additiu
  separat: comprova esquema/files, lock allocator i quiescència, afegeix només el CHECK.
  El high-water posterior continua separat; el dump ja té comptador suficient.
- `estat` és l'única taula MyISAM del destí GESTIO. Nou pla/conversió guardada només
  ENGINE, provada sobre les 371 files reals amb fingerprint, comentaris, amplades,
  col·lació i comptador preservats; replay sense canvis.
- SIF: 58 migracions registrades, 146 canòniques, 88 pendents, 0 SHA divergents.
  El fitxer immutable `2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql`
  fallava amb error 3780 al laboratori: dues columnes UUID heretaven 0900 mentre la factura és
  unicode_ci. `UsocFundScopeMigrationGuard`, dins del runner canònic, fixa el SHA
  original i adapta exclusivament la col·lació de les dues columnes noves. Comprova
  tipus, índexs, FK, CHECK i represa; parcial/divergent queda REVIEW. Només el runner
  registra el ledger. No s'ha canviat el SQL històric ni cap UUID/fila antiga.

## Dades: recompte i tractament

| Perímetre no fiscal | Origen | Destí | Coincidents amb projecció aprovada | Divergents/revisió | Absents preparats | Absents amb data zero, revisió |
|---|---:|---:|---:|---:|---:|---:|
| WEB, 63 taules contractades (60 amb files) | 329.266 | 328.972 | 328.006 | 966 | 281 | 13 |
| GESTIO, 10 taules no fiscals | 163.547 | 162.670 | 162.618 | 52 | 877 | 0 |
| INTRA, 11 taules de càrrega | 1.896 | 0 | 0 | 0 | 1.893 | 3 |

Total: **3.051 files candidates en 58 lots / 35 taules**, més 16 dates zero excloses
per defecte. Les 1.018 divergències bloquegen l'aplicació de les taules afectades.
44 són el conflicte explícit entre credencials antigues de GESTIO i la projecció
inert de DEV: cap password existent s'ha sobreescrit. La resta de camps es conserva.
Els informes privats tenen recompte per taula, PK d'incidències i hashes dels lots;
l'evidència versionada publica només recomptes i fingerprints de codi/fonts.

El comparador anterior confonia representació i contingut: 118.212 inscripcions,
609 regals i 150 responsables només canviaven INT→VARCHAR del telèfon. La comparació
ara exigeix DDL acreditat d'origen i destí i valor textual exacte; conserva zeros
inicials i distingeix NULL, buit i zero. **409 inscripcions tenen canvis reals**.
`curs.ID_CURS` i `packs.ID_CURS` són VARCHAR: el lineage ja conserva aquests codis.

En el laboratori incremental s'han restaurat **75 files preexistents**, com a màxim
3 per taula amb delta; no és una restauració completa de les dades de destí.
Dry-run: 3.051 absents, sense conflictes nous contra aquella mostra. Selecció explícita
de 22 taules sense conflictes: **2.810 inserides i verificades** en 45 lots, interrupció
després de 3 lots i represa correcta. Les 75 files inicials resten intactes; les 241
candidates de les 13 fases de taules amb conflictes no s'apliquen. El report manté
`review_required=true` i `all_batches_visited=false`: no presenta la selecció com a GO global.

L'assaig INTRA complet separat preserva 1.896/1.896 files amb `preserve-legacy`, o
1.893 amb la política per defecte. Passwords/configuració inerts, RBAC només preview:
54 + 596 + 87 candidats, 9 camps ACL anòmals; cap concessió ni notificació fabricada.

## Relacions i anomalies preservades

- Ponts existents: 63.977 parelles grup–UUID WEB/SIF coincidents, cap parella absent,
  cap UUID de pont sense factura, 77.390 relacions SIF, 13.267 referències explícites
  INSCRIPCIO sense orfes. Aquest control no prova drets de tot el grup ni contingut fiscal.
- A l'original: 118.703 inscripcions; 8 IDPAG no positius; 1.822 sense candidat `curs`
  per ANY/MES/CURS i 4 amb candidat ambigu; 360 sense candidat al model independent `cursos`.
- PACK: cap capçalera/curs candidat absent; 64 components repetits. GRUP: 6 IDPAG de
  contactes duplicats, 9 contactes sense matrícula i 613 matrícules G sense responsable.
- 1 `recent_titulat` sense matrícula; 59.087 dates de baixa zero són sentinelles,
  16.523 baixes tenen data, 438 d'aquestes no tenen motiu. No es converteixen en devolucions.

Són anomalies ja presents a la font, no errors reparats automàticament. No s'infereixen
FK noves entre els dos models de cursos ni s'uneixen alumnes per DNI/correu.
Els 21 diagnòstics SELECT de WEB s'han executat en els clons inicial/final buits:
prova de sintaxi/camps; els recomptes de negoci anteriors provenen de lectura offline real.

La revisió de 34 INSERT en 18 fitxers PHP també identifica dependències de consumidor:
`web/ajax/mailingNou.php` escriu `subscriptors(CORREU,DATA)`, taula absent de les fonts
i del DDL canònic; queda pendent de contracte del mòdul, sense inventar-ne estructura.
Els callbacks legacy `realitzaPagamentAutomatic.php` i `realitzaPagamentRegalAutomatic.php`
encara escriuen `factures` de WEB. No s'afegeix aquesta taula al WEB: la seva retirada
del recorregut actiu és un gate de cutover WEB→PAY/SIF. Aquests casos impedeixen
presentar l'esquema assajat com a validació funcional de tots els endpoints.

## Matriu UC011 / UC090

| Frontera | Contracte i responsable | Resultat i gate |
|---|---|---|
| #1410 → UC011/#870 | 4 CSV tècnics, IDs originals i SHA; adaptador propietari existent | 64.472 legacy, 63.977 SIF, 77.390 relacions, 0 claims |
| Conciliació material UC011 | Codi intacte #870 a e5de27f514a45d9ea771d06554e1175b7010234c | 63.946 claims absents/conflictius, 494 documents absents, 24 duplicats, 6 components incoherents, 2 números originals invàlids; 17 números SIF invàlids |
| Permís d'importar històric | #870, #737, #561 | Totes les 64.472 files no elegibles; ready=false/fully_reconciled=false |
| Identitat acadèmica UC090 | ID, IDPAG, camps de baixa/canvi originals | No inferir transferències, càrrecs, saldo, refunds, drets o snapshots |
| DDL UUID de transferències UC090 | Guard dins MigrationRunner + SQL original immutable | Error 3780 resolt localment; gate offline/DBA conservat per canvi d'esquema |
| Nous circuits PAY/Redsys/fiscal | Propietaris UC i proves de hosting | Sense activació, cobrament, AEAT ni hashes fiscals nous |

El recompte de 494 usa el normalitzador propietari de NUM_VISIBLE i valida components
abans de comparar. No substitueix aritmèticament les antigues 499 claus per tuples
sèrie/any/ordre: són criteris diferents. Cap coincidència numèrica autoritza importació.

## Proves i reproducció

MySQL 8.4.13 en contenidors `--network none`, Unix socket, exclusivament esquemes
`migration_lab_*`; PHP 8.4 i Python 3.12. **112 unittest del directori 4bd, 6 ledger,
11 RBAC i 17 PHP/MySQL del guard = 146 proves correctes**, sense skips en aquest tall.
Addicionalment, 34 proves del codi propietari #870 i l'adaptador/CLI real passen offline.
Lint Python/PHP, gate estàtic i 3 Mermaid ERD validats. CI remot no acreditat.

Reproducció del cas amb dades privades: `test_private_four_db_mysql.py`, configurant
`PRISMA_TEST_FOUR_DB_SOURCES`, `PRISMA_TEST_FOUR_DB_BUNDLE` (directori batches),
`PRISMA_MIGRATION_DB_SOCKET` i `PRISMA_MYSQL_LAB_CONTAINER`. Crea schemas nous i copia
els inputs immutables a un paquet temporal sense reutilitzar journals d'un altre destí.
No necessita ni accepta noms de bases reals al mapa de laboratori.

[Procediment ordenat i ordres](MIGRACIO-PREPARACIO-EXECUTABLE-2026-10-29.md).
[ERD dels models i descomposicions](MIGRACIO-MODELS-ERD-2026-10-29.md).
[Evidència agregada](../05-proves-i-evidencies/migracions-4bd-2026-10-29/auditoria-sis-dumps.json).

**DOCUMENTAT / IMPLEMENTAT / PROVAT localment. DESPLEGAT: NO.** Preparació executada
no equival a migració real executada. L'aplicació controlada posterior exigeix resoldre
l'autoritat de les divergències, dates zero i ACL, revisar els gates SIF i coordinar
UC011/UC090. Cap merge a main, SQL a DEV/PROD, DROP/TRUNCATE o circuit fiscal activat.
