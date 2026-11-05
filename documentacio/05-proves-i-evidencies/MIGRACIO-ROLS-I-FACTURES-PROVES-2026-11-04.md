# C40 — comprovacions de permisos i factures històriques

Estat: **PROVAT LOCALMENT; NO APLICAT**. Continua #1410 sobre `b1f26f6`.
La [decisió C40](../../00-control/01-governanca/EXEC-MIGRACIO-QUARANTENA-ROLS-I-REVISIO-FACTURES-2026-11-04-40.md)
i la [guia del lliurament](../05-bases-de-dades/MIGRACIO-ROLS-CONEGUTS-I-REVISIO-65-FACTURES-2026-11-04.md)
separen preparació, qualificació tècnica i aplicació posterior.

## Proves realment executades

| Grup | Resultat | Abast i límit |
| --- | --- | --- |
| Suite Python conjunta | 667/667; 0 errors, fallades o omissions; 62,485 s | 139 fonts compilades; no connexió a BD |
| Comprovacions de fonts SIF | 171/171; 0 errors o omissions; 270,215 s | 400 pins estables; 148 SQL canònics, 90 fonts i repartiment 86/4 conservats |
| Motor compartit, MySQL 8.0.40 | 21/21; 0 errors o omissions | 11 casos del perfil administratiu i 10 regressions UPDATE C37; dos servidors propis i esquemes sintètics |
| Builder propietari UC011 | 64/64 candidats ordinaris acceptats tècnicament | PHP 8.4.24 amb mbstring/ctype reals; sense PDO/mysqli, BD, importador o renderer legacy executat |
| Control estàtic | 82 fitxers Python, 148 SQL SIF, 6 fitxers estructurals WEB | PASS estàtic; no acredita execució dels SQL ni hosting |
| Preparació integral amb factures | exit 0; 685,691 s; 859 artefactes vinculats i 63 directoris | 59 implementacions i 56 contractes estables; `application_allowed=false` |
| Postflight amb els dumps aportats | exit 2 REVIEW esperat; 498,524 s; 42 artefactes i 6 directoris | Mateixos 59/56 pins; snapshots històrics, sense frescor ni identitat de servidor acreditades |

Els grups no se sumen com si fossin proves úniques: hi ha suites focalitzades
incloses en la conjunta. Els recomptes d'artefactes són els del manifest del
report; el mateix marcador final queda fora d'aquest inventari.

Les connexions de les proves natives passen exclusivament pels sockets dels
dos MySQL propis, amb identificació de servidor i noms de laboratori. Els dos
servidors s'han aturat comprovant PID, identitat i datadir; les evidències i
els datadirs es conserven. No s'han carregat dades reals ni executat
DROP/TRUNCATE o SQL a WEB/GESTIO/INTRA/SIF DEV.

## Canvis respecte del tall anterior

| Existent | Construït aquí | Justificació i protecció |
| --- | --- | --- |
| Reconciliador administratiu i motor de lots amb represa | Perfil opt-in de còpia absent per a 65 factures, 24 camps originals | Mateix motor; exclusió genèrica intacta; SHA extern, reconstrucció d'origen, UUID/BD, locks, metadades, col·lisions i journal. Les 31 existents divergents queden fora |
| Material històric i builder UC011 de #870 | 64 inputs canònics plans des de registre i renderer originals | Actor PROCESS, sense revisor HUMÀ fictici ni segon importador. CONCEPTE/DETALL preserven el text complet; no s'inventen cobraments, causes AEAT o enllaços d'inscripció |
| Preparador unificat i GeneratedOutputBinding | `--prepare-invoice-migration` compon els dos productors | Només `preflight/prepare`, abast complet i propietari revisat; defaults anteriors conservats; cap PHP o BD invocat pel preparador |
| Builder RBAC únic | Abast restringit opcional i preparació completa de 737 relacions | READ de navegació amb IDs exactes, rols absents en quarantena; gates explícits. No canvia l'autoritzador legacy ni aplica grants |
| MigrationRunner i ledger SIF | Cap substitució | Les 148 migracions i la seva autoritat es conserven. El perfil administratiu gestiona dades GESTIO; UC011 continua sent el writer històric SIF |

Els 3.075 INSERT no fiscals continuen en 60 lots per a 37 destins,
byte-idèntics al tall C39. Els 976 UPDATE, 2.790 camps i 18 taules
conserven les dades de negoci; les metadades lligades al motor compartit
han de reflectir el codi actual. No s'ha d'exigir identitat de tot el pla
UPDATE ni reutilitzar els SHA antics d'implementació.

El material històric per defecte conserva 64.472 registres i els 647
artefactes de dades, byte-idèntics a C39. El manifest regenerat registra
el canvi del generador; no és byte-idèntic. Les proves del constructor
propietari corresponen al perfil revisat `126b54e3f1051af3ef550e44be46d2d2eb60da3c`;
no impliquen execució de la CLI de preview, que necessita configuració
runtime no present al checkout reduït, ni aprovació d'importació.

## Rectificativa i dades preexistents

La rectificativa conserva una revisió tipada pendent al tall C40. La
confirmació posterior de l'anul·lació íntegra i la comprovació del motiu de
baixa es documenten al [suplement factual](../05-bases-de-dades/MIGRACIO-RECTIFICATIVA-HISTORICA-REVISIO-2026-11-04.md),
sense reescriure els artefactes qualificats ni fabricar una classificació
R1–R5 aprovada. No és una ordre de devolució nova ni prova d'una devolució
ja executada.

El postflight manté visibles 65 absències i 31 divergències administratives,
3.075 absències i 976 divergències de còpia no fiscal. Els 749.050 registres
SIF i 118.484 WEB comparats provenen d'una autocomparació dels snapshots;
no són dades migrades. Les referències temporals continuen
`NOT_ASSESSED_EXPLICIT_AS_OF_REQUIRED` i l'INTRA aportat no acredita permisos
operatius després de la còpia.

La verificació independent del paquet, les comparacions de metadades i la
restauració del ZIP es registren a
[l'evidència de paquet complet](migracions-4bd-2026-10-29/continuation40-complete-package-verification.json).
Els logs, originals, payloads i dossiers amb dades personals romanen fora de Git.

## Aplicació posterior

Calen exports frescos, preflights del destí, qualificació de l'importador
propietari i autorització d'aplicació. SIF fora del prefix ja qualificat
conserva els gates LAB-ONLY; UC090 i els altres propietaris no reben autoritat
per aquest lliurament. No s'han executat seeds, grants, cobraments,
esdeveniments fiscals, nous hashes, AEAT, desplegaments o merges a main.
GitHub Actions no es presenta com a PASS sense un resultat remot acreditat.

## Integració del repositori

C40 continua sobre el pare canònic `b1f26f6`, que ja integra el tall de main
`d2a2879`. S'ha revisat també el main posterior observat `6af5cf4`, inclosa
la nova decisió INTRA de separació `public/app`: és staging, sense autoritzar
el cutover del runtime ni noves regles de permisos o migració de BD.

Aquests canvis concurrents no s'incorporen en aquest tall. La modificació
del registre invalidaria els pins de governança qualificats: abans d'una
integració posterior cal conservar tots dos historials i requalificar les
fonts afectades. Publicar C40 a la branca de #1410 no acredita integració
amb aquest main més nou, resolució de conflictes de merge o validació del
nou runtime INTRA. La PR conserva l'estat DRAFT.
