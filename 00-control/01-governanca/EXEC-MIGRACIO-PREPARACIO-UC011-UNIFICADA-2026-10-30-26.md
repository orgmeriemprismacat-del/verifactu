# EXEC-MIGRACIO-PREPARACIO-UC011-UNIFICADA-2026-10-30-26

**Estat:** continuació tècnica de l’encàrrec ACORDAT #1410.
**Font:** «continua» després de `03d523a7`, 30/10/2026. Autoritza completar la
preparació reproduïble amb les eines existents; no aprova dades, identitats,
importació, fiscalitat, permisos o desplegament.

## Problema acreditat i abast

El preparador general disposa dels sis originals pinats i ja compon els
quatre CSV tècnics d’identitat, material de factures, rectificatives i
lineage. Omet, però, el productor dels cinc CSV d’història econòmica de C24/C25:
cal una altra comanda per preparar-los. La separació del writer propietari
és obligada; la manca d’orquestració del productor offline no ho és.

Compondre el productor existent `prepare_uc011_student_history_handoff.py`
dins `prepare_four_db_migration.py`, només amb scope=all i els mateixos
originals Gestio/SIF i hashes ja qualificats. Fer servir una carpeta privada
filla nova, sense sobreescriure. Mantenir la CLI autònoma per als exports
SIF posteriors explícitament pinats; no ampliar la política de fonts del
preparador integral ni introduir-hi un bypass de frescor.

## Contractes i preservació

Reutilitzar el productor i el seu descriptor sense modificar-los. No crear
un altre parser SQL/CSV, lector UC011, classificador d’identitats o financer,
reconstructor, writer, HMAC, executor DDL o ledger. Els quatre CSV d’identitat
anteriors i el paquet material conserven els seus contractes i carpetes.

Afegir el productor als pins de runtime i el descriptor als contractes del
preparador, amb aquest annex. El report integral ha de distingir el nou
handoff, el seu hash, la fase de snapshots originals i els pendents de
transport/identitat/material. Validar procedència, fitxers i flags d’autoritat;
errors de contracte o publicació no poden acabar amb un report final d’èxit.
Una revisió de dades vàlidament produïda continua com a revisió, sense
manifest si hi ha un bloqueig real ni promoció a importació habilitada.

El productor continua sense executar el preflight propietari. Les comprovacions
pures C25 conserven el seu abast i pins: no es declaren novament executades
per aquesta orquestració. Preparar un manifest no valida les 81 identitats
ni una operació econòmica. La plantilla de comanda continua inert.
`ready_for_import`, `eligible_for_import`, `application_allowed`,
`command_enabled` i `invocation_allowed` continuen false.

El perfil seleccionat 126b i els seus 32 pins es conserven. El contracte
font a44 dels cinc CSV no és un perfil de writer seleccionat, ni s’hi passa
el ref126b com si fos una autoritat equivalent. Les branques main i #870
es contrasten separadament, sense adoptar els seus HEAD automàticament.

**SUPERADA PARCIALMENT** la instrucció operativa C25 que exigia una comanda
separada per preparar els cinc CSV dels snapshots originals. Es manté la
separació de revisió/importació i de contractes; la CLI autònoma continua
vàlida. Els resultats i rebuts C25 es conserven sense reetiquetar-los.

## Proves i límits

Proves de composició amb el productor real sobre fixtures sintètiques,
rebuig de procedència/flags/fitxers/manifest divergents i preservació de REVIEW.
Preparació integral real sobre els dumps privats, amb pins abans/després;
comparar els lots no fiscals i els cinc CSV/literals amb el tall anterior.
Scope INTRA no ha d’invocar la fase d’història Gestio/SIF.

Les 976 divergències no fiscals i revisions administratives no es resolen
per aquesta composició. Els pendents de model WEB, staging opcional GESTIO,
cobertura històrica SIF, permisos i propietaris mantenen els seus gates.
Cap modificació dels 148 SQL, plans88/89/90, MigrationRunner o ledger.

Cap SQL o connexió a web_dev/gestio_dev/intra_dev/sif_dev o producció.
Cap DROP/TRUNCATE, grant/seed, ledger manual, factura modificada/reemesa,
cobrament, hash fiscal/AEAT, secret HMAC, SMTP, activació, desplegament o merge.
Dumps, deltes, CSV, IDs, literals i empremtes de dades fora del repositori.
La compleció global i validació al hosting continuen separades de les
proves locals; no es declara executada o completa tota la migració.
