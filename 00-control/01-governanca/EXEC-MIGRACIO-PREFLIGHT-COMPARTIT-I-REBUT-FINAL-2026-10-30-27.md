# EXEC-MIGRACIO-PREFLIGHT-COMPARTIT-I-REBUT-FINAL-2026-10-30-27

**Estat:** continuació tècnica de l’encàrrec ACORDAT #1410.
**Font:** «continua» després de `b97fea8c`, 30/10/2026. Preparació reproduïble,
preflight, dry-run i comprovacions de divergència ja formen part de l’encàrrec.
No és una aprovació nova de dades, fiscalitat, permisos, importació o hosting.

## Base i feina aliena preservada

La branca #1410 ha avançat amb dos commits externs a C26: `e6a08db3a`
reforça DirectTriggerMetadataVisibility amb SQLSTATE net després dels fetch,
i `bb411d6b4` afegeix una prova sintètica. Aquesta continuació parteix de
`bb411d6b462fff480332adf0ad5e98d2a5ac6f74`, preserva els dos commits i el guard
més estricte. No els sobreescriu per fer coincidir un rebut anterior.
Els dobles PDO dels tests existents han de modelar explícitament l’estat net
quan correspongui; les proves noves no s’executen sobre una BD real.

El snapshot UC011 propietari es contrasta separadament. No s’adopta el seu
HEAD ni s’equipara el contracte font a44 dels cinc CSV amb el perfil de
writer seleccionat 126b. Els 32 pins seleccionats mantenen la seva autoritat.

## Consolidació posterior i branca controlada

La base final d’aquesta continuació és `0f7e10a99743b27567215b4638c6c358f2211268`.
Després de bb411, sis commits externs han incorporat els quatre dobles PDO
qualificats i un control SQLSTATE posterior a fetchAll a
HistoricalInvoiceIdentityMigrationRecoveryGuard::rows(), amb dos casos nous
HY000/02000. Es conserven íntegrament els vuit commits externs, inclosos els
comentaris i els casos nous. Les nostres quatre adaptacions locals prèvies
queden com a antecedent preservat, sense reemplaçar aquests fitxers externs.

La branca `codex/4bd-preflight-c27-20261030` parteix de 0f7e10a9 i aïlla el
lliurament verificable mentre la branca #1410 continua rebent canvis en
paral·lel. Es prepara una PR d’esborrany dependent de #1410 i s’hi enllaça;
no és una fusió a main ni una adopció automàtica de futurs HEAD.
Aquesta elecció aplica l’opció de continuació controlada ja autoritzada a
l’encàrrec. La integració posterior exigeix revisar qualsevol delta nou.

Els rebuts anteriors de preflight/preparació sobre bb411 i els 45 casos de
la fixture d’identitat s’han de conservar amb aquell tall. El guard nou és
un dels inputs de runtime i de la matriu SIF; el lliurament actual requereix
rebuts nous sobre el conjunt consolidat, sense reetiquetar els anteriors.

La vinculació de fonts permet només el rebase tècnic explícit de la referència
`general:technical_identity_backfill_contract`: fitxer
`sif/src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php`,
SHA anterior `d8716d70c36bae804b6a9ef0b4a9295f0159ac6c6c9defae19e99cbbed4050d4`
acreditat per Git bb411 i el rebut R1, a
`fa8639c6b90319b954226b75e800daefe803e1e5edad2844968b0d3949670f91`,
amb rang complet d’1–321 a 1–324 i l’anchor executionSql conservat. L’absència
de expected_source_sha256 a la referència heretada no autoritza acceptar
altres fonts sense hash o ampliar altres rangs. Les quatre referències del
registre mantenen el seu rang exacte. No canvien rutes, SQL, ledger, criteris
de backfill o aprovacions d’efectes funcionals/fiscals.

## Problemes acreditats

El mode --mode preflight només comprova presència/hashes. La preparació ja
té classificació, DDL, cobertura d’INSERT, baseline, handoff i perfil propietari,
però aquestes comprovacions no formen un preflight compartit, i part de la
prova de handoff es fa després de crear la sortida privada.

L’última comprovació de fonts/codi i del handoff també precedeix l’escriptura
de preparation_report.json. Una modificació durant aquesta escriptura pot
quedar fora d’aquella comprovació; s’ha de reproduir i corregir amb fixtures
sintètiques, conservant l’assaig anterior com a antecedent.

## Compleció dins les eines existents

Compondre un únic context de preflight de fonts que facin servir tant la CLI
preflight com prepare(), abans de crear cap sortida o emetre deltes. Reutilitzar
els inspectors, parsers, classificació, validació DDL/INSERT i proves de handoff
existents. La preparació reutilitza aquest context, sense repetir sencera
la classificació o l’auditoria de baseline a la mateixa execució.

El context captura els hashes de les fonts, codi i contractes, les evidències
de classificació i el perfil propietari qualificat. Comprovar-los de nou quan
acaba el preflight i als límits de la publicació del report final. El mode
preflight no genera CSV/lots/permisos ni crida constructors, classificador,
reconstructor, HMAC, writer, runner SQL o connexió a BD.

Separar errors tècnics de les revisions vàlides de baseline/material/model.
Una revisió continua sent revisió i no autoritza aplicació; una procedència,
estructura, integritat o evidència obligatòria absent/divergent bloqueja.
No transformar falta de checkout propietari en evidència de completitud.
El scope INTRA omet totes les lectures i contractes exclusius de Gestio/SIF.
La sortida de la CLI exposa només estats, recomptes i codis qualificats,
mai files, literals, paths privats o excepcions originals.

Qualificar el report final després de l’escriptura: verificar-ne els bytes i
la identitat i repetir el tancament de fonts/codi/evidències i del handoff.
Un error no pot retornar èxit ni deixar un report propi acceptat com a final.
No sobreescriure o eliminar fitxers aliens, substituïts o no qualificats;
reutilitzar els patrons d’integritat i publicació privada del projecte.

**SUPERADA PARCIALMENT** la descripció operativa de C26 que limitava el mode
preflight als hashes; es conserva com a fotografia del codi i de les proves
anteriors. El nou resultat acredita fonts i contractes offline, sense certificar
la BD actual, el hosting, permisos efectius, cobertura fiscal o una importació.
El dry-run del destí continua en l’executor no fiscal existent, separat.

## Proves, propietaris i límits

Cobrir l’absència de sortida i d’ETL durant preflight, errors de classificació,
DDL/INSERT i handoff, perfil propietari absent/divergent, REVIEW conservat,
separació INTRA i modificacions als límits d’escriptura del report. Executar
la CLI amb els originals privats i tornar a preparar el paquet complet;
comparar lots i artefactes amb els talls anteriors, amb pins abans/després.
Les proves PDO són sintètiques sense BD, amb rebuts separats de les natives
anteriors. No reetiquetar C26 ni les proves del propietari com a execucions noves.

Es conserven el productor dels cinc CSV, les quatre projeccions d’identitat,
material, R i lineage. No hi ha un altre parser, migrador, reconciliador o writer.
Els 148 SQL, plans88/89/90, MigrationRunner i ledger conserven els seus bytes.
Es conserva el guard extern de visibilitat ja descrit, sense modificar-ne
la política estricta ni els SQL o el registre.
Les 976 divergències, 81 identitats, 65 absències/31 divergències administratives,
configuració, permisos i tres avisos de model mantenen els gates i propietaris.

Cap SQL o connexió a web_dev/gestio_dev/intra_dev/sif_dev o producció.
Cap DROP/TRUNCATE, ledger manual, grant/seed, factura modificada/reemesa,
cobrament, hash fiscal/AEAT, secret HMAC, SMTP, activació, desplegament o merge.
Dumps, deltes, CSV, IDs, literals i empremtes de dades fora del repositori.
La compleció de la migració global i la validació funcional del hosting
continuen separades dels resultats locals.
