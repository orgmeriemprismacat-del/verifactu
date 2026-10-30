# Migració — contractes històrics i postflight INTRA

Continuació 24 de #1410, després de `0695418`, sota
[EXEC24](../../00-control/01-governanca/EXEC-MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30-24.md).
Completa eines de preparació i revisió de dades. Els 148 SQL SIF, els plans
88/89/90 i MigrationRunner no canvien; no s'ha aplicat cap migració real.

## Existent / construït aquí / justificació / acció

| Existent | Compleció 24 | Justificació | Acció i límit |
| --- | --- | --- | --- |
| ETL de les 11 taules INTRA originals | Comprovació temporal dins els diagnòstics de referències existents | El lector UC023 exigeix una versió activa qualificada del grup ID_RESP | Data literal explícita, cap reparació de dates o responsable |
| Postflight INTRA amb 49/577/81 candidats RBAC a rows_in_original | Origen NULL per a les sis taules noves, amb base de comparació separada | Els candidats no són files de la font ni permisos aprovats; la història operativa existent no ha de ser buida | Recompte i revisió amb l'únic builder de permisos |
| Diagnòstic d'ACL serialitzades | Repeticions, valors desconeguts i tokens invàlids diferenciats | Un token repetit no pot desaparèixer del diagnòstic per deduplicació | Comparació literal, cap grant generat |
| Reconciliador d'història econòmica UC011 amb contracte de cinc CSV | Preparador privat de les cinc projeccions, manifest i descriptor | Els quatre CSV d'identitat existents tenen un altre contracte | No s'executa el reconciliador, classificador o writer propietari |
| Servei de backfill de regals UC017/UC018 | Inventari del contracte i dels seus efectes reals | La presència d'un servei anomenat backfill no el fa equivalent a una còpia | Revisió propietària; cap dret, snapshot o operació creats |
| Gate genèric UC125 | Manca WEB precisada separadament del DDL SIF existent | Les dues taules SIF de consentiment ja existeixen | No recrear-les ni inferir consentiment de mailing |

## INTRA: copiar la separació que ja existeix

S'han contrastat les 14 taules i els 109 camps originals. Onze taules tenen
còpia implementada, amb 1.896 files; les tres exclusions aprovades conserven
2.344 files a la font. La política de dates zero segueix sent explícita:
el mode de revisió deixa tres files pendents; preserve-legacy conserva els
literals, sense substituir-los per NULL o una data actual.

`entitats` i `entitats_resp` ja són dues taules originals. La segona té una PK
ID per versió; ID_RESP identifica un grup històric i no és únic. No cal un
altre ETL ni una FK a ID_RESP.

```mermaid
erDiagram
    ENTITATS {
        int ID PK
        int ID_RESP
    }
    ENTITATS_RESP {
        int ID PK
        int ID_RESP
        datetime DATAI
        datetime DATAF "nullable"
    }
    ENTITATS }o..o{ ENTITATS_RESP : "grup ID_RESP logic, sense FK"
```

El diagrama mostra només les claus i dates necessàries. La relació lògica
admet diverses versions i referències sense grup; no implica una autorització
comercial o fiscal. El lector
[Uc023BillingEntityReadModel](../../intranet/Uc023BillingEntityReadModel.php)
usa DATAI <= instant i DATAF >= instant, amb NULL com a final obert.
Els dos extrems són inclusius: dues versions que toquen en un límit poden
donar dues candidates just en aquell instant.

El diagnòstic compta grups absents, candidates zero/una/múltiples, finestres
invàlides, solapaments estrictes i límits compartits. Un grup o una finestra
no qualificats deixen els recomptes complets i deltes corresponents en NULL;
els subconjunts qualificats tenen nom propi. No s'infereix UTC ni una zona
horària de les columnes DATETIME.

Exemple sobre exports externs revisats, amb SHA explícits i una sortida nova:

```sh
python3 scripts/migration/4bd-2026-10-29/reconcile_current_references.py --help
```

La CLI existent incorpora `--intra-as-of '2026-10-30 00:00:00'`. Cal triar el
literal que es vol contrastar i conservar-ne el context; l'exemple no certifica
l'hora del hosting. Sense aquest argument, la subsecció temporal indica
NOT_ASSESSED i recomptes NULL. El
[SELECT per phpMyAdmin](../../scripts/migration/4bd-2026-10-29/intra_dev/10_nonfiscal_integrity_prepostflight_readonly.sql)
té el mateix valor NULL per defecte. Cal substituir-lo per un text de data
explícit; una data impossible es distingeix d'un paràmetre omès abans del CAST.

Als originals, per aquell literal: 91 entitats, 167 versions, 90 grups,
90 entitats amb una candidata activa i una amb grup absent. Hi ha una parella
amb solapament estricte i 79 que comparteixen límits, preservades sense canvis.
El destí inicial té aquestes dues taules buides: això és una fotografia de
còpia pendent, no una conciliació correcta per haver comptat zero orfes.

## UC011: cinc exports per a una eina existent

El nou
[prepare_uc011_student_history_handoff.py](../../scripts/migration/4bd-2026-10-29/prepare_uc011_student_history_handoff.py)
projecta el contracte `UC011-HISTORY-EXPORTS-V1` del reconciliador propietari.
El [contracte versionat](../../scripts/migration/4bd-2026-10-29/uc011_student_history_handoff_contract.json)
fixa columnes, aliases, fonts i implementació propietària auditada a a44e77e,
encara en #870 oberta. No canvia el perfil seleccionat 126b ni els seus 32 pins.

| CSV | Font existent | Files dels dumps aportats |
| --- | --- | ---: |
| inscriptions | gestio.inscripcions, 15 camps; DATA PAG es projecta com DATA_PAG |118.703|
| invoices | sif.factura, 7 camps |63.977|
| relations | sif.fact_rels, 5 camps; només els dos SOURCE_TYPE del contracte |77.244|
| payments | sif.payment_transaction, 7 camps |12.056|
| allocations | sif.payment_allocation, 5 camps |12.056|

Són projeccions de registres existents; no es creen cobraments o assignacions.
Els literals privats JSONL conserven també les 146 relacions fora del filtre:
284.182 files lossless en total. No es col·lapsen duplicats, NULL, buit o zero.
Només s'ajusta la representació monetària quan el valor és exactament expressable
en cèntims; no hi ha float, arrodoniment o reconstrucció d'import.

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_uc011_student_history_handoff.py \
  --gestio-dump /privat/gestio-original.sql \
  --sif-snapshot /privat/sif-export.sql \
  --expected-gestio-sha256 SHA256_ORIGINAL_APROVAT \
  --expected-sif-sha256 SHA256_SIF_REVISAT \
  --out-private /privat/handoff-historia-nou
```

La font gestio continua fixada al dump original. Un export SIF actual exigeix
addicionalment `--current-sif-sha256`; no acredita frescor o identitat del servidor.
Els fitxers es creen fora del repo, sense sobreescriure, i fonts/codi es
comproven abans i després. No es genera cap clau HMAC o UUID ni s'invoca el CLI
propietari. Les proves d'interfície usen només els seus validadors purs.

**El resultat sobre les fonts reals és REVIEW, exit 2.** Cinc DNI no ASCII i
un cas amb retall d'espais diferent requereixen revisió; no s'ometen ni es
normalitzen les files per fer passar el consumidor. Els cinc CSV es conserven
per a revisió, però no s'emet un source-manifest acceptat i command continua
NULL. Això no és admissibilitat econòmica, bancària o fiscal aprovada.

## Regals i consentiments: propietaris i efectes separats

La còpia directa de gestio.regal a WEB conserva els seus 21 camps. El servei
HistoricalGiftEntitlementBackfillService ja existeix, però també crea operacions
PAID/BILLABLE, snapshots de preu i impost EXEMPT/0, drets ACTIVE amb data actual
i events; pot actualitzar una operació pendent a PAID. El catàleg el registra
com EXISTING_OWNER_TOOL_REVIEW_ONLY, amb automatic_data_write=false i autoritat
d'execució no establerta per aquesta migració. UC017/UC018 han de contrastar-ne
el tractament material. USAT o FACT_REL no autoritzen aquests efectes.

UC125 conserva un pendent precís: el model WEB subscriptors i l'adaptador de
sol·licitud/confirmació/baixa. SIF communication_consent i
communication_consent_event ja tenen DDL i són al dump inicial, amb 16/17
columnes. No es creen de nou. Mailing té còpia incremental implementada:
16.058 files origen, 16.038 destí, 16.002 iguals, 20 absents i 36 divergents.
Aquestes divergències són part del recompte copiable existent, no un afegit
als 976 casos. No se'n deriva consentiment per inferència.

## Aplicació posterior i verificació

Seguir el [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md):
exports pinats i inventari dels canvis parcials; estructura amb els runners
existents; dry-run/còpia no fiscal/verify; postflight de totes les projeccions;
referències i IDPAG; permisos i handoffs propietaris amb els seus gates.
Els cinc CSV d'història econòmica són una fase de revisió separada del builder
material i del writer UC011. Les dues taules INTRA es copien amb l'ETL existent.

La classificació de les fonts legacy continua cobrint 95 taules i 903 camps.
La preparació integral ha acabat amb sortida 0 en 417,107 segons, amb 55 fonts
de runtime, 36 contractes, 83 evidències, 15 referències i els 32 pins UC011
estables. Les 3.075 candidates dels 60 lots i 37 destins són byteidèntiques al
paquet C23 i als talls anteriors contrastats. No s'ha aplicat cap lot.
El perfil SIF current90-c24 només actualitza quatre bindings documentals i
una evidència d'abast; conserva les 86 rutes de domini i quatre tècniques
compartides. El compositor pot regenerar el report actual; la matriu pública
C23 es conserva com a fotografia estructural, sense duplicar-la en bloc.

Els [resultats i límits C24](../05-proves-i-evidencies/MIGRACIO-CONTRACTES-HISTORICS-INTRA-PROVES-2026-10-30.md)
distingeixen comprovació de codi, exports reals REVIEW, fixtures sintètiques,
calibració SQL fallida i intents anteriors. Les proves SIF de C23 conserven
els seus bytes i abast; no es reetiqueten com una execució nova.

No hi ha SQL a BD reals, ledger manual, grants, seeds, factures modificades,
cobraments, hashes fiscals/AEAT, SMTP, activació, desplegament o merge.
Queden revisions de dades, contractes propietaris i validació posterior del
hosting; aquest lliurament no declara completa tota la migració.
