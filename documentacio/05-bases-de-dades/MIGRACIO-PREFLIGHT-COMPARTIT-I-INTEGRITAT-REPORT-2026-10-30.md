# Migració — preflight compartit i integritat del report

Continuació 27 de #1410, consolidada sobre `0f7e10a9` a la branca
`codex/4bd-preflight-c27-20261030`, sota
[EXEC27](../../00-control/01-governanca/EXEC-MIGRACIO-PREFLIGHT-COMPARTIT-I-REBUT-FINAL-2026-10-30-27.md).
Completa la qualificació offline de fonts abans de generar el paquet i la
verificació del report després de publicar-lo. Es conserven el productor UC011,
els contractes de dades, MigrationRunner, ledger i 148 SQL.

## Existent / construït aquí / justificació / acció

| Existent | Construït aquí | Justificació | Acció necessària |
| --- | --- | --- | --- |
| Preflight CLI C26 limitat als hashes | Context compartit de fonts i contractes | La preparació ja tenia inspectors aprofitables que aquest mode no cridava | Fer el nou preflight amb el checkout propietari revisat |
| Classificació, DDL/INSERT, baseline i prova de handoff | Composició abans de crear sortida, reutilitzada per prepare | Evitar un altre parser i detectar incompatibilitats abans de generar dades | REVIEW es manté; errors estructurals o de procedència bloquegen |
| Perfil UC011 i evidències de classificació | Vincle i revalidació d’inputs, codi, evidències, fonts SQL i perfil | Un report no ha de dependre d’un fitxer canviat després de la inspecció | Mantenir estables els inputs durant cada execució |
| Verificació C26 del handoff abans del report | Publicació del report propi i comprovacions posteriors | Una modificació durant l’escriptura podia deixar un marcador d’èxit obsolet | Error retira només el marcador propi; no es reparteixen permisos o dades |
| Guard extern de visibilitat de triggers | Preservació dels vuit commits externs i revisió dels dobles PDO | Els tests han de modelar SQLSTATE net; el guard productiu continua estricte | Proves amb PDO simulat, sense concedir permisos ni consultar BD |
| Runners de migració i dry-run del destí | Cap substitució | Qualificar fonts offline no verifica una BD actual | Aplicació posterior segons el procediment consolidat |

## Nou preflight de fonts

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --source-dir /privat/originals \
  --out-private /privat/preparacio-nova \
  --mode preflight \
  --uc011-owner-checkout /privat/checkout-propietari-revisat \
  --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c
```

Aquest mode conserva la interfície i amplia el contingut: hashes, classificació,
DDL i headers d’INSERT, baseline registrat, prova de handoff i perfil font
propietari. Reutilitza els inspectors i lectors existents, inclòs el lector ZIP.
No genera CSV, deltes, permisos o directoris de sortida. No comprova permisos
d’escriptura, identitat del servidor, estat actual del ledger o disponibilitat
de la BD del hosting.

L’assaig real sobre els sis dumps ha acabat amb exit 0 en 50,193 segons,
sense sortida privada. Ha inspeccionat **289 taules físiques** dels sis
exports; això inclou originals i destinacions. La classificació legacy
continua sent **95 taules i 903 camps**, una unitat de recompte diferent.

El resultat és `SOURCE_PREFLIGHT_REVIEW`, amb
TABLE_MODEL_REVIEW_REQUIRED i HANDOFF_SCHEMA_REVIEW_REQUIRED. Els avisos són
vàlids i continuen oberts; exit 0 indica que la inspecció tècnica ha acabat.
No és acceptació de dades, identitats o fiscalitat. Els errors de fonts,
estructura, integritat o evidència obligatòria impedeixen aquest resultat.
La CLI exposa estats, recomptes i codis fixos, sense paths privats o excepcions
originals.

En scope all, ometre el checkout propietari no acredita els dos fitxers
requerits que encara no són a la branca local. Un ref conegut exigeix els
seus pins exactes; un perfil desconegut conserva UNKNOWN/REVIEW i no activa
res. El contracte font a44 dels cinc CSV continua separat del perfil
seleccionat 126b. No s’executa codi propietari per comprovar-ne els bytes.

En scope INTRA només es llegeixen els dos dumps INTRA. No s’inspeccionen
els dumps Gestio/SIF, baseline o perfil propietari, ni es prepara història
UC011 o la seqüència WEB. Es conserven els 56 pins de codi i 40 contractes
del conjunt d’eines per procedència; llegir aquests fitxers de codi no és
executar els seus dominis o accedir a les seves dades.

**SUPERADA PARCIALMENT** la descripció C26 del preflight limitat als hashes.
Es conserven el codi, els rebuts i els resultats anteriors amb el seu abast.

## Preparació i marcador final

Després del preflight, executar la mateixa comanda amb `--mode prepare` i
una carpeta privada nova. La preparació repeteix la qualificació per al nou
instant, i en aquella execució reutilitza el context sense tornar a construir
senceres la classificació o l’auditoria del baseline. Les eines de cada paquet
conserven les seves comprovacions pròpies.

La política de dates per defecte continua review. L’assaig complet amb els
originals usa explícitament preserve-legacy per conservar els literals;
això no autoritza canviar dates ni una política d’aplicació a DEV.

`preparation_report.json` només es publica com a marcador complet després
d’escriure i qualificar un fitxer pendent propi. Es comproven els bytes,
la identitat del marcador i el tancament de fonts/codi/evidències/perfil i
del handoff també després de publicar-lo. Si falla, el procés no retorna
èxit i retira només el seu marcador final reconegut per inode. Una substitució
o un enllaç simbòlic aliè es preserven. La retirada del fitxer propi també
funciona si el directori s’ha reanomenat, mitjançant el descriptor original.

Els fitxers parcials i el pendent privat poden quedar per revisar; no s’han
de convertir manualment en un report acceptat ni sobreescriure. Tornar a
preparar en una carpeta nova. Això és evidència de preparació, no un segon
ledger de migracions o una autorització de l’executor.

Una prova negativa sintètica sobre bb411 ha reproduït el problema anterior:
modificar un CSV just després d’escriure el report podia retornar èxit, tot
i que el verificador real posterior el rebutjava. La prova es conserva com
RED reproduït. Les proves del codi nou també cobreixen canvis de directori,
contingut, identitat i fitxers aliens; els primers rebuts provisionals no
s’etiqueten com a proves del codi corregit final.

## Commits externs i proves

Els commits `e6a08db3a` i `bb411d6b4` del guard DirectTriggerMetadataVisibility
i la seva prova es conserven a la història, juntament amb sis commits externs
posteriors. Aquests incorporen els quatre dobles PDO qualificats i un control
SQLSTATE després de fetchAll a HistoricalInvoiceIdentityMigrationRecoveryGuard::rows(),
amb dos casos nous HY000/02000. Els guards exigeixen SQLSTATE 00000 i no s’han
relaxat. El tall final conserva exactament els fitxers externs, inclosos comentaris
i proves noves; les quatre adaptacions locals anteriors són antecedent preservat,
sense duplicar-les o substituir les versions externes.

Les suites actuals amb PDO simulat han acabat amb 13, 98, 47, 158 i 209 casos
correctes, respectivament. No són proves SQL natives o d’accés a MySQL. Es
conserven els resultats anteriors, distingint fallades latents, incompatibilitat
de dobles i dos problemes de muntatge/permisos del harness. Els contenidors
utilitzats s’han aturat i retirat; no s’ha tocat cap volum de laboratori.

La suite Python actual té 72 casos correctes: 44 del preparador i 28 del
productor sense canvis. Les 67 proves de vinculació de fonts SIF han passat,
amb 451 pins estables i les 86 rutes de domini/quatre tècniques compartides
conservades. El binding actual fixa també el nou SHA del guard d’identitat i
el rang complet de 324 línies. L’excepció a la referència heretada sense SHA
és exacta i està acreditada amb Git i el rebut anterior; no permet ampliar
altres rangs o acceptar altres fonts sense hash, ni aprova efectes funcionals.
No es sumen execucions històriques solapades com a proves noves.
La nova preparació integral dels originals i la comparació d’artefactes tenen
rebuts propis al dossier de proves, separats del preflight sense sortida.

## Tall verificable i integració

La branca principal de #1410 rebia canvis durant els assajos. El primer paquet
sobre bb411 va acabar correctament, però un dels seus pins de runtime va canviar
amb el guard extern posterior. Es conserva aquell resultat com a històric;
el lliurament consolidat té noves proves de components, preflight, bindings,
PHP i preparació integral sobre 0f7e10a9. La recuperació dels fitxers de referència
immutables després del canvi de checkout també queda documentada com a incidència
de preparació de l’entorn, anterior a la CLI, sense modificar-ne els bytes.

La continuació controlada permet revisar aquest conjunt estable en una PR
d’esborrany dependent de #1410. Conserva els vuit commits externs coneguts i
tota la feina C26; no mou ni sobreescriu la branca compartida. La integració
posterior haurà de revisar qualsevol delta nou i requalificar-ne els inputs.
No és una fusió a main ni una declaració sobre HEAD futurs.

## Dades i aplicació posterior

Els cinc CSV UC011, les quatre projeccions d’identitat, material, R i lineage
mantenen els seus contractes. Les 81 identitats no qualificades, 976 divergències
de còpia, tres configuracions i 65 absències/31 divergències administratives
continuen pendents. WEB subscriptors, staging opcional GESTIO i cobertura
històrica SIF mantenen els seus avisos i propietaris. No s’infereixen consentiments,
grants, drets de regal, pagadors o receptors fiscals. gestio.intranet continua
exclosa.

El [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
continua establint l’ordre posterior: exports actuals autoritzats, revisió
estructural i del ledger, dry-run del destí amb l’executor existent, lots
qualificats, postflight de cada projecció, exclusions, IDPAG i permisos.
Aquest preflight no substitueix cap d’aquelles comprovacions.
Els models i [Mermaid ERD](MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30.md#intra-copiar-la-separació-que-ja-existeix)
no canvien en aquesta continuació.

[Proves i límits C27](../05-proves-i-evidencies/MIGRACIO-PREFLIGHT-I-REPORT-FINAL-PROVES-2026-10-30.md).
No es declara completa tota la migració, aplicada a DEV o validada al hosting.
Cap SQL a BD real, ledger manual, grant/seed, factura modificada/reemesa,
cobrament, hash fiscal/AEAT, HMAC, SMTP, activació, desplegament o merge.
