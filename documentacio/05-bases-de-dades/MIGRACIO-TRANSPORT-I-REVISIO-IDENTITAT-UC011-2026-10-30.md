# Migració — transport UC011 i revisió d’identitats

Continuació 25 de #1410, després de `fdf9a418`, sota
[EXEC25](../../00-control/01-governanca/EXEC-MIGRACIO-COMPATIBILITAT-TRANSPORT-UC011-2026-10-30-25.md).
S’ha corregit un bloqueig massa restrictiu del preparador dels cinc CSV.
La correcció permet preparar el transport per al lector existent i manté
la revisió material de les dades. No declara completa la migració.

## Què s’ha corregit i què s’ha conservat

C24 impedia emetre el manifest per cinc DNI no ASCII i un cas de trim.
El contracte propietari auditat exigeix subjectes contigus, IDs creixents,
PK globals úniques i límit de grup; no exigeix reproduir l’ordre d’una
collation SQL. El productor ja ordenava segons el token de treball PHP i
l’ID, conservant el DNI original. El requisit addicional era nostre i
bloquejava una lectura que el consumidor admet.

Ara les dues observacions d’identitat continuen al report i no bloquegen
per si soles el manifest. Qualsevol altre codi de revisió, també un codi
desconegut, continua bloquejant. Es mantenen els guards de schema, protocol,
columnes, PK duplicades, imports no expressables exactament en cèntims,
pins de fonts/codi i publicació atòmica. No s’ha netejat cap DNI, canviat
cap ID, deduplicat cap persona ni reconstruït cap import.

El resultat C24 REVIEW/exit2 es conserva com a evidència històrica.
**SUPERADA PARCIALMENT** aquella conclusió de bloqueig del manifest;
no es reetiqueta l’execució antiga com si hagués passat amb el codi nou.

## Existent / construït aquí / justificació / acció necessària

| Existent | Construït aquí | Justificació | Acció necessària |
| --- | --- | --- | --- |
| Preparador C24 dels cinc CSV | Separació de les dues observacions DNI i els bloquejos de transport | Ajustar-se al contracte acreditat del consumidor | Preparar exports privats nous amb pins explícits |
| SourcePreflight i parser UC011 propietaris | Prova amb la classe exacta i funcions pures extretes amb pins | Comprovar la compatibilitat sense duplicar el lector | Executar després els preflights integrals del propietari en el seu context autoritzat |
| Manifest UC011-HISTORY-EXPORTS-V1 | Emissió quan no hi ha bloquejos de transport | El manifest descriu fitxers, sense aprovar identitats o fiscalitat | Revisar les identitats i el contingut abans de reconstruir/importar |
| Workflow de divergències no fiscals | Reauditoria de valors i dels guards existents, sense un altre resolver | 976 files continuen tenint diferències materials de valors exportats | Decisió de dades, prova actual del destí i replantejament abans d’aplicar |
| MigrationRunner, ledger i guards SIF | Cap substitució ni SQL nou a C25 | L’exportador és una preparació de fitxers, no un executor DDL/DML | Aplicació estructural posterior amb el runner i el seu registre |
| Compositor d’evidències SIF | Petit perfil current90-c25 amb bindings documentals actuals | Coordinar el nou registre de governança sense duplicar la matriu | Conservar 86 rutes de domini, quatre tècniques compartides i zero aprovacions implícites |

## Resultat real dels cinc exports

La CLI corregida ha acabat amb exit 0 i estat
`PREPARED_OWNER_SOURCE_INPUTS_DATA_REVIEW_REQUIRED`. Ha emès el manifest amb
els hashes dels cinc CSV. Els cinc fitxers i el JSONL lossless són
byteidèntics als de C24; no s’han eliminat les sis files observades.

| Projecció | Files CSV |
| --- | ---: |
| inscriptions | 118.703 |
| invoices | 63.977 |
| relations, filtrades pel contracte | 77.244 |
| payments existents | 12.056 |
| allocations existents | 12.056 |

El JSONL privat conserva 284.182 files, incloses les 146 relacions excloses
només de la projecció CSV. Les sis observacions són files diferents:
cinc contenen espai Unicode final i una té un control de límit que el trim
PHP tracta diferent. Els literals també són presents al WEB inicial.
Això acredita preservació, sense autoritzar correccions d’identitat o
inferir destinataris/vincles de factures.

El lector SourcePreflight propietari i el parser pur accepten les 118.703
inscripcions: 42.099 grups contigus i **81 files d’identitat no qualificada**,
tractades com a subjectes individuals de revisió. Les sis observacions del
productor i les 81 files del lector són comprovacions diferents; no se sumen
ni s’equiparen. Aquesta xifra de 81 és evidència de l’assaig, no una regla
copiada al productor.

La verificació de compatibilitat usa la classe propietària exacta, funcions
CSV extretes byte a byte i el prefix pur de validació del manifest. No és
l’execució del CLI complet: no s’ha carregat el seu entorn operatiu,
reconstructor, classificador financer, HMAC o writer. El productor continua
indicant `owner_preflight_executed=false`; no afirma executar el lector
per a cada export futur.

`ready_for_owner_source_preflight=true` només indica fitxers preparats.
`ready_for_import`, `eligible_for_import`, `application_allowed`,
`command_enabled` i `invocation_allowed` continuen false.
`source_identity_review_required` i `material_review_required` són true.
La plantilla de comanda és documentació inert, no una invocació habilitada.

Per generar un paquet nou, seguir els arguments i pins del
[procediment C24](MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30.md),
amb una carpeta privada nova. La CLI `--help` del
[preparador existent](../../scripts/migration/4bd-2026-10-29/prepare_uc011_student_history_handoff.py)
conserva la interfície. Un export SIF més recent necessita el seu hash explícit;
no hereta una acreditació de frescor del dump inicial.

## Estructura, dades preexistents i propietaris

Els 148 SQL SIF, els plans 88/89/90, MigrationRunner i el ledger no canvien.
No hi ha un SQL autònom nou ni una inscripció manual al registre. El
[procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
continua establint l’ordre i la coordinació dels runners. Les eines de
còpia directa i partició no fiscal, reconciliació IDPAG, handoffs UC011 i
builder únic de permisos mantenen les fronteres existents.

La reauditoria de còpia identifica 976 files i 2.790 camps divergents;
cap dels camps és equivalent només per decimals o escapament després del
descodificador aplicat. Les 411 equivalències int→text permeses ja estaven
separades. Això no prova corrupció ni decideix quina versió és autoritativa.
Tres paràmetres de configuració es revisen separadament, sense copiar secrets.
El dossier administratiu de factures continua amb 65 claus literals absents
i 31 files divergents; no s’ha acreditat equivalència de claus MySQL ni
normalització addicional de les 31 files i no s’ha creat un writer fiscal.

UC011 conserva el perfil seleccionat 126b i els seus 32 pins. El contracte
CSV s’ha contrastat separadament a a44e77e; les nou rutes pertinents no han
canviat al snapshot consultat de #870, `93bc8bfb`. La branca sí té altres
canvis, inclòs CoveragePreflight: no es presenta sencera com a immutable ni
adoptada. Main s’ha contrastat al snapshot `3bca3eb9`; els tres fitxers de
diferència respecte del tall anterior són de preflight, sense migracions,
ledger o contracte CSV. Són fotografies consultades, no HEAD perpetus.

INTRA manté les onze còpies i tres exclusions originals, el postflight
qualificat per data i l’únic builder de permisos. `gestio.intranet` continua
exclosa. Regals UC017/UC018 i l’adaptador WEB de consentiments UC125 continuen
amb els seus propietaris i gates; l’existència d’un servei amb efectes
comercials no n’autoritza el backfill. No s’han alterat els models:
[Mermaid ERD i límits C24](MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30.md#intra-copiar-la-separació-que-ja-existeix).

El pla conserva tres avisos estructurals diferents: WEB `subscriptors`
no té DDL canònic ni autoritza derivació històrica de `mailing`;
GESTIO `legacy_facts_rels_snapshot` té un DDL opcional però no és al dump,
i la font buida sense PK no acredita una còpia amb claus úniques;
SIF `historical_invoice_legacy_coverage` té migració propietària canònica
pendent al dump inicial. Aquesta última també conté DML i conserva els
seus gates: no és un CREATE lliure ni una reparació manual del ledger.
Aquests avisos no signifiquen tres DDL inexistents ni es resolen emetent
un altre paquet SQL autònom.

La preparació integral C25 ha acabat amb exit 0 en 467,099 segons: 55 fonts
de runtime, 37 contractes, 83 evidències (81 del repositori i dues del
propietari), 15 referències, 148 SQL i 32 pins UC011 estables abans/després.
Cobreix 95 taules i 903 camps. Les 3.075 candidates en 60 lots i 37 destins
són byteidèntiques als talls C12/C19/C20/C21/C22/C23/C24 contrastats.
És una preparació sense connexió, amb les revisions de dades conservades;
no una prova d’aplicació actual a DEV. El handoff de cinc CSV és una fase
separada del preparador integral i es comprova amb els seus propis rebuts.

## Com s’arriba a l’aplicació controlada

1. Obtenir exports actuals autoritzats fora del repo, amb hash i identitat
   de cada destí; inventariar qualsevol execució estructural parcial.
2. Fer preflight i dry-run estructural amb els runners existents, comprovant
   contractes físics i ledger sense modificar-lo manualment. El mode de
   laboratori qualificat no implica autorització per als passos protegits a DEV.
3. Regenerar el pla no fiscal i revisar dades absents, divergents i orfes.
   Aplicar només lots qualificats; el workflow existent revalida el destí
   actual i el bloqueja durant l’aplicació. Revisió externa, per si sola,
   no fa desaparèixer un conflicte ni autoritza sobreescriptura.
4. Verificar cada projecció, exclusions, referències, IDPAG i les finestres
   INTRA amb un instant literal explícit. Construir permisos amb l’eina
   propietària, sense inferir grants de tokens legacy.
5. Lliurar els paquets UC011 privats al seu propietari; superar identitat,
   cobertura i reconciliació material abans de qualsevol reconstrucció.
   Separar aquesta fase de la importació, fiscalitat i operació bancària.
6. Guardar postflight i recompte de cada domini, revisar les dependències
   i validar després el hosting. Cap resultat local acredita aquell entorn.

Els [resultats C25](../05-proves-i-evidencies/MIGRACIO-TRANSPORT-IDENTITAT-UC011-PROVES-2026-10-30.md)
separen les proves actuals de les evidències anteriors i dels intents fallits.
Aquest lliurament no ha executat SQL ni connexions a BD, grants, seeds,
ledger manual, modificacions de factures, cobraments, hashes fiscals/AEAT,
SMTP, activació, desplegament o merge. Les decisions materials i l’aplicació
posterior continuen pendents; l’export compatible no és una migració executada.
