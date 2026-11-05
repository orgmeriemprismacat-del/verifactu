# Pont documental històric i revisió dels pendents — C45

C45 continua la preparació de la PR #1410 sobre C44 i incorpora els dos
commits de main fins a `bab4d32ce6c2b456a4b81d20dc187c78ccd8f320`.
El [contracte C45](../../00-control/01-governanca/EXEC-MIGRACIO-PONT-DOCUMENTAL-I-CONCILIACIO-FONTS-2026-11-05-45.md)
delimita aquesta continuació. C43 i C44 conserven els seus inputs, hashes,
informes i resultats; les eines C44 continuen reproduint aquell tall amb
el checkout C43 congelat.

La migració de dades completa encara té revisions materials. Preparar un
material, importar-lo a un laboratori i aplicar-lo a DEV són estats
diferents. No s'ha executat SQL sobre les quatre BD reals, activat cap
circuit fiscal, desplegat ni fusionat a main.

## Existent / construït aquí / justificació / acció necessària

| Existent | Construït aquí | Justificació | Acció necessària |
| --- | --- | --- | --- |
| MigrationRunner, guards i ledger | Cap substitució ni SQL addicional | Es conserven els 149 SQL SIF i el registre natural | Aplicació estructural posterior amb els procediments canònics C43 |
| Importador històric UC011 | Delegat pur `historicalMaterial` del repositori existent | Comparar exactament el mateix material normalitzat, sense duplicar-ne la fórmula | Conservar separats els pins antics i el perfil C45 |
| Planner, reader, writer, CLI i outbox WEB/SIF | Mode documental històric explícit per a 72 casos | El mode ordinari rebutja històrics; un grup documental històric no és una assignació individual | Pla privat qualificat, perfil del destí real i journal durable abans del commit WEB |
| Outbox i leases existents | Separació de reclamació ordinària/històrica i journal privat del mateix intent | Evitar que un worker ordinari bloquegi un històric i vincular el pla abans de l'escriptura | Quiescència dels workers antics abans d'una futura aplicació |
| Verificador pur dels suplements C44 | Perfil explícit C45 de deu R addicionals | Evidència original i components actuals, conservant els vuit casos i el mode C44 | Comprovar admissió i importació per UC011; cap extensió del permís de 65 |
| Reports bruts de factures i conciliació | Consolidat privat de disposicions | Fer explícit què queda revisat i què continua pendent, sense modificar els reports antics | Resolució o acceptació expressa dels casos pendents abans de declarar completitud |
| Codi WEB de main | Deu fitxers exactes de dos commits | Preservar les millores integrades i revisar els consumidors actuals | Qualificació funcional posterior al hosting |

## Relacions documentals

El diagrama mostra relacions lògiques entre servidors amb línia discontínua.
No afegeix FK entre BD. `FACTURA_RELACIONADA` és un grup documental: no és
l'ID d'una factura original, una assignació econòmica o un permís de PDF.

```mermaid
erDiagram
    GESTIO_factures {
        int id PK
        int factura_relacionada
        string num
    }
    WEB_inscripcions {
        int ID PK
        int FACTURA_RELACIONADA
        int IDPAG
        int CURS
        int ANY
        int MES
        string ENTITAT
    }
    WEB_fact_rels {
        int ID PK
        int FACTURA_RELACIONADA
        string SIF_UUID_FACTURA
        string IDEMPOTENCY_KEY
        string SYNC_STATE
        string FORMA_PAGAMENT
    }
    SIF_historical_invoice_legacy_coverage {
        int ID PK
        string SOURCE_TYPE
        int SOURCE_ID
        string UUID_FACTURA FK
        string IDEMPOTENCY_KEY
    }
    SIF_factura {
        string UUID_FACTURA PK
        string ESTAT_FACTURA
        string ESTAT_AEAT
        string SOURCE_CHANNEL
    }
    SIF_factura_linia {
        int ID PK
        string UUID_FACTURA FK
    }
    SIF_fact_rels {
        int ID PK
        string UUID_FACTURA FK
        int SOURCE_ID
        int FACTURA_RELACIONADA
        string RELATION_TYPE
        int VISIBLE_ALUMNE
    }
    SIF_factura_rectificacio {
        int ID PK
        string UUID_FACTURA_RECTIFICATIVA FK
        string UUID_FACTURA_RECTIFICADA FK
        string MODE_RECTIFICACIO
        string MOTIU
    }
    GESTIO_factures ||..o| SIF_historical_invoice_legacy_coverage : identitat_original
    SIF_factura ||--o| SIF_historical_invoice_legacy_coverage : claim
    SIF_factura ||--o{ SIF_factura_linia : linies
    SIF_factura ||--o{ SIF_fact_rels : origens_documentals
    SIF_factura ||--o{ SIF_factura_rectificacio : rectificativa
    SIF_factura ||--o{ SIF_factura_rectificacio : original
    SIF_factura ||..o| WEB_fact_rels : projeccio_documental
    WEB_inscripcions }o..o{ WEB_fact_rels : grup_documental
```

El pont només prepara una relació WEB absent o reconeix un replay exacte.
Conserva les factures, línies, claims, rectificacions, orígens SIF,
`VISIBLE_ALUMNE`, grants i consentiments. `VERIFIED` qualifica aquesta
projecció documental. `FORMA_PAGAMENT` d'una inserció nova és NULL; no es
dedueix cap moviment financer del document o de l'IDPAG.

Una relació existent amb contingut diferent, PENDING o REVIEW_REQUIRED no
es promociona. Un replay conforme conserva ID, clau i metadades existents.
Els portals continuen exigint els controls de subjecte, document i origen.

## Contracte de preparació i represa

El handoff privat dels 72 casos té SHA256
`d4ff2294f658b97656ce996079a478414bd68e84b09102052be811e13959a17b`.
El conjunt d'identitat/material té SHA
`ef3ccee9e524c7e845c3fadd44719b5f716be923563eb4a0a82caa4268410f2a`.
La comprovació dels 86 membres originals contra WEB, amb els set camps
ID/grup/ANY/MES/CURS/IDPAG/ENTITAT, dona el digest
`ad39386bbe64b2a9c0837efe504721acacc649e302e428f86f28bfbcfea431f7`.
NULL i zero es distingeixen. Els plans d'un servidor LAB no serveixen per
autoritzar un servidor DEV.

El conjunt és el tall revisat C43. Si un dump nou afegeix factures o canvia
un dels seus membres, el guard el deixa en revisió: cal contrastar el nou
material i versionar-ne un suplement abans d'ampliar el conjunt. No es
reutilitza el SHA dels 72 com a permís per a totes les factures futures.

Abans de l'escriptura, el recorregut existent revalida el claim real,
capçalera, línies, relacions, parent i detalls tipats de la rectificativa,
material normalitzat i context WEB complet. En una R, el UUID del parent
es resol pel claim real; aquesta és l'única substitució permesa respecte
del material d'origen. Es conserven separats els hashes d'origen i destí.

El journal privat registra el SHA del pla complet, cas, destins, intent i
lease, amb lock i fsync abans del commit WEB. Cal emmagatzemar-lo en suport
durable i conservar-lo amb el rebut d'aplicació; un directori temporal
efímer no és suport d'operació. La resposta ambigua d'un commit requereix
rellegir el mateix cas sota el mateix pla. No es modifica manualment el
ledger ni s'utilitzen camps tècnics per amagar una aprovació.

El preparador és un mode de la CLI de previsualització existent. Exemple
per al laboratori aïllat o una aplicació controlada posterior, amb rutes i
SHA aportats pel responsable de l'entorn:

```sh
php sif/scripts/preview-web-sif-invoice-projection-uc011.php \
  --prepare-historical-plan \
  --source-cases="$PRIVATE_DIR/source-cases_PRIVATE.json" \
  --source-cases-sha256=73bd305807dfdaddbc298ec7697f1441d43bec8ca4ac190c3a9680768777c000 \
  --handoff-zip="$PRIVATE_DIR/reviewed-handoff_PRIVATE.zip" \
  --target-profile="$PRIVATE_DIR/targets_PRIVATE.json" \
  --target-profile-sha256="$REVIEWED_TARGET_PROFILE_SHA256" \
  --out-private="$PRIVATE_DIR/new-plan_PRIVATE.json"
```

El perfil privat explicita el mode `isolated-lab` o `controlled-dev`, els
dos esquemes i UUID reals, i les connexions de lectura. El mode LAB comprova
socket local, procés propi i xarxa desactivada; DEV exigeix la parella
exacta i configuració de desenvolupament. L'existència del mode DEV al
codi no acredita ni autoritza que s'hagi executat en aquest encàrrec.
Les credencials no es passen a l'argv ni es mostren a stdout. El pla és
privat i no s'ha de carregar al repositori ni a una carpeta WEB pública.

Preflight del mateix worker, sense crear journal ni enllaços:

```sh
php sif/scripts/sync-web-invoice-relations.php \
  --historical-plan="$PRIVATE_DIR/new-plan_PRIVATE.json" \
  --historical-sha256="$REVIEWED_PLAN_SHA256" \
  --journal-dir="$DURABLE_PRIVATE_DIR/web-documentary-journal" \
  --mode=preflight
```

Requereix la configuració SIF de desenvolupament i els comptes de lectura
`WEB_BRIDGE_READ_*`. Una futura aplicació utilitza `--mode=apply --max=20`,
els comptes `WEB_BRIDGE_WRITE_*` i els tres flags existents/específics que
declara la CLI: `SIF_WEB_FACT_RELS_OUTBOX_ENABLED`,
`SIF_WEB_FACT_RELS_WORKER_ENABLED` i `SIF_WEB_HISTORICAL_DOCUMENTARY_ENABLED`.
No s'activen en aquesta guia. Cal repetir els lots fins que
`scope_remaining=0` i `outbox_scope_complete=true`; `processed=0` per si sol
no acredita completitud. Conservar el mateix pla i journal durant les
represes. La qualificació de 72 casos no amplia el seu conjunt.

## Assaig natiu del pont

L'[evidència C45](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation45-historical-web-native-qualification.json)
separa els intents i conserva els errors. El primer assaig completa les
proteccions ordinàries, lease caducat, rollback real, commit ambigu i
PENDING sense sobreescriptura, però falla en obrir el segon worker amb
error de connexions MySQL 1040. El driver de prova retenia les connexions
del pare. Alliberar-les abans dels dos processos corregeix aquest límit;
no s'ha relaxat el writer ni reiniciat o buidat la fixture per ocultar-lo.

La represa del primer laboratori passa 738 comprovacions amb dos processos
PHP/PDO independents. La seva verificació de replay, sense aplicar dades,
passa 595 comprovacions:
72 relacions WEB, 72 outbox DONE i els 80 documents del subgraf SIF i les
86 inscripcions preservats. Els intents es conserven separadament, sense
sumar les comprovacions repetides.

Després de qualificar les rutes privades del desplegament PAY pla, una
segona fixture nova passa **762 comprovacions en una única execució fresca
amb el codi final**. Inclou totes les fallades injectades, els dos processos,
les 72 insercions i la represa, amb els deu hashes de codi estables durant
l'assaig. La primera fixture i els resultats R10 es conserven intactes.
Cap dels dos subgrafs és una restauració nova de les 169 taules ni una
execució nova del MigrationRunner.

El runner optatiu versionat és
`sif/tests/run-web-invoice-historical-native-private.php`; requereix els
inputs privats, hashes externs i perfil del procés aïllat. No utilitza
dades reals incorporades al codi ni noms de BD DEV/producció.

## Revisions de factures

| Recompte | Significat |
| --- | --- |
| 495 | Buits d'identitat SIF de l'inventari original |
| 64 + 8 + 10 = 82 | Materials preparats: 64 ordinàries, vuit R anteriors i deu R C45; no equival a 82 imports |
| 275 R + 17 A = 292 | Revisions materials restants després de la qualificació pura C45 |
| 121 | SL de 2015 excloses de SIF i conservades a GESTIO |
| 31 | Diferències brutes GESTIO conservades: 17 àlies i 14 casos protegits |
| 9 + 5 = 14 | Nou explicacions documentals i cinc diferències materials de les factures existents |

Els reports originals 64/310/121 i 302 no es reescriuen. Les deu R tenen
evidència de retorn acordat i cobrament previ contrastada amb el PHP que
escrivia FRACCIO, les anotacions i el callback TPV. No es presenta això
com a prova d'una devolució bancària ni s'amplia el «SI» dels set casos C43.
Els perfils de font antic i actual es verifiquen separadament.

Les [deu R s'han importat i repetit realment al laboratori](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation45-uc011-ordinary-r10-native-qualification.json) amb el servei
UC011 ordinari sense modificar: deu imports i deu replays idempotents.
Els guards de cobertura i numeració s'han executat; no s'ha passat pel
permís de 65, staging o una preflight simulada. Comptadors, cadena, ledger,
noranta documents preexistents i els 72 outbox del pont s'han preservat.
El ledger d'aquesta fixture és una restauració literal dels 149 registres
qualificats C43; no són 149 migracions executades de nou en aquest assaig.
Només s'han creat els deu documents històrics i l'auditoria tècnica prevista;
cap cobrament, devolució, registre AEAT o hash fiscal. El runner optatiu és
`sif/tests/run-uc011-source-backed-r10-native-private.php` i requereix els
inputs privats i hashes externs. Això no acredita una importació a DEV.

Les cinc diferències materials protegides inclouen una modificació
retrospectiva d'import anotada a l'original, dos anys d'emissió diferents
i dues diferències de grup administratiu. Aquestes dues últimes no
contradiuen per si mateixes els vincles tipats de rectificació ja existents
a SIF. Es conserven totes les versions, sense reimportar o corregir cap
factura històrica. El dossier privat permet revisar els casos individuals.

Les disset A no s'han convertit en factures manuals. Es conserven els sis
vincles ajornats; els altres casos necessiten la cobertura o classificació
acreditada que exigeix el contracte UC011/UC004. E_FACT indica factura
electrònica i no decideix si es va emetre abans de cobrar. No es posa un
flag fals a zero ni s'inventa INSCRIPCIO/ORIGIN per superar la unicitat.

La quarantena de rols 10/11/12/72 i els controls UC090 es conserven. La
reproducció d'un grup documental no crea consentiment, cobertura o dret
individual.

## Ordre de lliurament i aplicació posterior

El mateix compilador i preparador admeten el perfil explícit
`current91-c45`, SHA
`fb679d7074807b38a7ff620066c805c971c22bef5e37f3e28dd654a8da58f60b`.
Qualifica 350 inputs amb quatre rebindings delimitats i 90 fonts runtime
amb quatre canvis; conserva els 58 contractes i els 149 SQL. La lectura
PHP dels diagnòstics també queda vinculada al hash actual i als anchors
originals. Un canvi futur no enumerat es rebutja. C43/C44 continuen
reproduint-se amb els seus pins i checkout congelat.

Preparació completa del tall amb codi C45, sense BD:

```sh
python3 -B "$REPO_DIR/scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py" \
  --mode prepare --scope all --zero-date-policy preserve-legacy --batch-size 100 \
  --source-dir "$KIT_DIR/sources/originals" \
  --out-private "$C45_PREPARED_DIR" \
  --uc011-owner-checkout "$KIT_DIR/sources/uc011-reviewed-profile" \
  --uc011-owner-ref 126b54e3f1051af3ef550e44be46d2d2eb60da3c \
  --prepare-invoice-migration --invoice-candidate-scope all-sif-id-gaps \
  --source-profile current91-c45 \
  --source-profile-sha256 fb679d7074807b38a7ff620066c805c971c22bef5e37f3e28dd654a8da58f60b
```

Verificar el paquet nou amb `--mode verify-package`, `--prepared-dir`,
`--expected-report-sha256` del rebut nou i els mateixos dos arguments de
perfil. El SHA esperat s'obté del lliurament independent de la preparació,
no s'accepta per defecte qualsevol report que hi hagi al directori.

El postflight del mateix preparador requereix `--mode postflight`,
`--source-dir`, `--out-private`, `--scope all`, `--zero-date-policy
preserve-legacy`, `--current-targets-manifest`, el seu SHA extern,
`--intra-as-of` explícit i els dos arguments del perfil C45. No rep els
flags d'owner o preparació de factures. Per reproduir el tall C43 es pot
reutilitzar el V2 real generat pel postflight C44 i els seus quatre inputs;
el template transportat al kit necessita que les rutes es vinculin amb
el launcher existent, com explica la guia C44. No editar els reports ni
les identitats físiques per fer passar la comprovació.

Un postflight amb els exports complets C43 encara mostra els 72 enllaços
absents d'aquell tall. L'assaig C45 els comprova en un subgraf aïllat nou.
Cap SQL d'export antic s'ha modificat per presentar-lo com un export complet
posterior a C45. El traspàs requereix un postflight nou amb exports coherents
del destí efectivament aplicat.

La [passada completa C45](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation45-current-code-full-preparation-and-postflight-verification.json)
està executada amb aquest perfil:

| Comprovació real | Resultat |
| --- | --- |
| Preparació completa | exit0, 594,284 s; 860 artefactes/63 directoris, 60 lots/3.075 INSERT i 976 UPDATE/2.790 camps |
| Verificador canònic del paquet nou | exit0, 2,483 s; report `0a7705c6d31a64fd3f98247bdcb62509dee2332512523072d5d631760e03a7f8` |
| Comparador amb C43 | 849 artefactes idèntics i onze JSON amb canvis complets de metadades estrictament delimitats; SQL, CSV i payloads intactes |
| Postflight complet | exit2/REVIEW qualificat, 879,919 s; quinze artefactes vinculats, report `fa33ca57bb28ac3b557bb701ea02d294fd5a3d1a68ec5ae4bc4702ee02803a4e` |
| Comparació del postflight | dotze artefactes idèntics i tres JSON amb hashes de codi/perfil i propagacions exactes; dades i estats REVIEW intactes |

El comparador versionat conserva el mode C44 i admet explícitament
`--reproduced-canonical-checkout`, `--source-profile current91-c45` i el seu
SHA, amb el checkout C43 com a referència. Verifica els dos paquets amb els
seus verificadors, aïlla els imports del codi actual en un procés nou i
revalida 352 fonts de context després de comparar els artefactes. La
comparació real és el rebut
`9ba6b5c5f03bccc50c7b61ef6f211756625b4f20cf34aac0b866c2dbb43a78a6`.

La referència transportada del postflight C43 no conservava dos directoris
de diagnòstic buits. Per comprovar-la amb el binder s'han reconstruït només
en una còpia descartable dels mateixos setze fitxers, amb tots els hashes
exactes. El kit, els reports i els exports originals no s'han editat.

1. Conservar el kit C44 i regenerar-lo amb els checkouts fixats segons la
   [guia de reproducció](MIGRACIO-KIT-REPRODUCCIO-C44-2026-11-04.md).
2. Revisar el delta C45 i els perfils privats addicionals; verificar-ne els
   SHA externs. No sobreescriure els pins C43/C44 amb els actuals.
3. En el tall real posterior, obtenir exports coherents i perfils físics
   reals dels quatre servidors. El sistema original continua actiu; MAX(ID)
   i la data d'exportació no detecten totes les modificacions.
4. Aplicar l'estructura i els lots no fiscals en l'ordre de la
   [guia C43](MIGRACIO-TRASPAS-CONTROLAT-C43-2026-11-04.md), amb preflight,
   dry-run, registres de represa i postflight canònics. Cap SQL autònom
   SIF antic ni escriptura manual del ledger.
5. Importar els materials admesos pel mateix UC011, mantenint hold,
   numeració i exclusions. El lot de 65 i els casos ordinaris separats
   conserven els seus límits. Resoldre o acceptar expressament les revisions.
6. Preparar el pla documental amb els claims efectivament importats, els
   86 membres esperats i el perfil del servidor real. Aturar els workers
   anteriors. Revisar el preflight i el pla privat abans de l'aplicació
   futura del mateix writer/outbox.
7. Fer replay i postflight global amb exports posteriors coherents; comparar
   història, comptadors, cadena, origins, drets i dades no fiscals. Registrar
   els exclosos i pendents separadament; no exigir files en taules que només
   s'omplen per activitat operativa posterior.
8. Qualificar funcionalment WEB→PAY al hosting abans del tall definitiu.

La CI C44 té 39 jobs sense runner ni passos registrats. El text de les
anotacions continua necessari per atribuir-ne la causa. Les proves locals
no certifiquen CI remota ni validació del hosting.
