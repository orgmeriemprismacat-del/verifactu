# Migració de models: inscripcions, factures i rols — 29/10/2026

Aquesta migració conserva les dades originals i reconcilia les projeccions ja existents.
**No és una còpia 1:1 de totes les taules, ni una reconstrucció retrospectiva de tots els
esdeveniments del negoci.** SQL canònic per a estructura; scripts ETL amb contractes per
als registres. Implementació a #1410; fiscalitat històrica propietat de #870.

Els ERD mostren claus i recorreguts, no totes les columnes. `legacy` indica una categoria
funcional, no un tipus SQL acreditat del dump. Les definicions precises de destí són als
SQL canònics i als contractes estructurals JSON. Línia discontínua: correspondència lògica
entre fonts/serveis, **sense FK distribuïda ni autorització per crear la relació**.

## Inscripció i identitat acadèmica

```mermaid
erDiagram
    ORIGINAL_inscripcions {
        legacy ID PK
        legacy IDPAG
        legacy FACTURA_RELACIONADA
        legacy ANY
        legacy MES
        legacy CURS
        legacy Grup
    }
    WEB_inscripcions {
        legacy ID PK
        legacy IDPAG
        legacy FACTURA_RELACIONADA
        legacy ANY
        legacy MES
        legacy CURS
        legacy Grup
    }
    WEB_cursos {
        legacy id_Curs PK
        legacy ANY PK
        legacy MES PK
        legacy CURS PK
    }
    WEB_curs {
        varchar ID_CURS PK
        legacy ANY
        legacy MES
        legacy CURS
    }
    WEB_info_pack {
        int ID PK
        int ID_PACK
    }
    WEB_packs {
        legacy ID PK
        legacy ID_PACK
        varchar ID_CURS
    }
    WEB_respGrups {
        legacy ID PK
        legacy IDPAG
    }
    WEB_course_enrollment_pricing_snapshot {
        int ID_INSC PK
        bigint IDPAG
        decimal BASE_AMOUNT
        decimal DISCOUNT_AMOUNT
        decimal NET_AMOUNT
    }
    ORIGINAL_inscripcions ||..o| WEB_inscripcions : "mateix ID original"
    WEB_cursos }o..o{ WEB_inscripcions : "candidats ANY MES CURS revisio"
    WEB_curs }o..o{ WEB_inscripcions : "join PHP ANY MES CURS revisio"
    WEB_curs ||..o{ WEB_packs : "ID_CURS verificat"
    WEB_info_pack }o..o{ WEB_packs : "ID_PACK negoci no es PK"
    WEB_respGrups }o..o{ WEB_inscripcions : "IDPAG compartit candidat"
    WEB_inscripcions ||..o| WEB_course_enrollment_pricing_snapshot : "nomes prova comercial original"
```

- Es preserven ID, IDPAG, claus compostes, membres PACK/GRUP i camps històrics. No es
  fusionen alumnes per DNI/correu ni es renumeren inscripcions.
- `IDPAG` pot repetir-se legítimament. No és una PK d'inscripció, una factura ni una prova
  suficient de pagament, receptor fiscal o titular bancari.
- `curs.ID_CURS`, l'edició `cursos.(id_Curs,ANY,MES,CURS)` i els enllaços PACK són identitats
  diferents. Els orfes o claus ambigües es compten i es deixen en revisió.
- Les taules de snapshots temporal/cupó/afiliació/quote i els journals/outbox són proves
  d'operacions concretes. No s'omplen amb preus actuals ni amb flags històrics d'inscripció.
- `motiu_canvi` conserva els sis camps originals; els nous camps de destí/actor/esdeveniment
  continuen NULL quan la font no els acredita. No s'inventa un canvi de curs SIF.

## Factura original i projeccions GESTIO / WEB / SIF

```mermaid
erDiagram
    ORIGINAL_factures {
        legacy id PK
        legacy factura_relacionada
        legacy num
        legacy tipus
        legacy any
        legacy ordre
        legacy import
    }
    GESTIO_factures {
        legacy id PK
        legacy factura_relacionada
        legacy num
    }
    SIF_historical_invoice_legacy_coverage {
        bigint ID PK
        varchar SOURCE_TYPE
        bigint SOURCE_ID
        char UUID_FACTURA FK
        varchar IDEMPOTENCY_KEY
    }
    SIF_factura {
        char UUID_FACTURA UK
        varchar IDEMPOTENCY_KEY UK
        varchar NUM_VISIBLE UK
        decimal TOTAL
        varchar ESTAT_FACTURA
        varchar ESTAT_AEAT
    }
    SIF_factura_linia {
        bigint ID PK
        char UUID_FACTURA FK
        int ORDRE
        varchar SOURCE_TYPE
        bigint SOURCE_ID
    }
    SIF_factura_rectificacio {
        bigint ID PK
        char UUID_FACTURA_RECTIFICATIVA FK
        char UUID_FACTURA_RECTIFICADA FK
        varchar MODE_RECTIFICACIO
        varchar MOTIU
    }
    SIF_fact_rels {
        bigint ID PK
        char UUID_FACTURA FK
        int FACTURA_RELACIONADA
        varchar SOURCE_TYPE
        bigint SOURCE_ID
        int IDPAG
    }
    SIF_factura_documents {
        bigint ID PK
        char UUID_FACTURA FK
        varchar PATH_FITXER
        char HASH_FITXER
    }
    WEB_fact_rels {
        legacy FACTURA_RELACIONADA
        char SIF_UUID_FACTURA
        varchar SYNC_STATE
    }
    WEB_inscripcions {
        legacy ID PK
        legacy FACTURA_RELACIONADA
        legacy IDPAG
    }
    ORIGINAL_factures ||..o| GESTIO_factures : "preservar copia legacy existent"
    ORIGINAL_factures ||..o| SIF_historical_invoice_legacy_coverage : "HISTORIC_WEB_FACTURES i id original"
    SIF_factura ||--o| SIF_historical_invoice_legacy_coverage : "UUID i claim unic"
    SIF_factura ||--o{ SIF_factura_linia : "linies originals revisades"
    SIF_factura ||--o{ SIF_factura_rectificacio : "UUID_FACTURA_RECTIFICATIVA"
    SIF_factura ||--o{ SIF_factura_rectificacio : "UUID_FACTURA_RECTIFICADA"
    SIF_factura ||--o{ SIF_fact_rels : "origen i drets explicits"
    SIF_factura ||--o{ SIF_factura_documents : "document existent verificat"
    SIF_factura ||..o{ WEB_fact_rels : "pont grup-document ja existent"
    WEB_inscripcions ||..o{ SIF_fact_rels : "nomes SOURCE_TYPE INSCRIPCIO"
```

El claim UC011 té UNIQUE separats per `(SOURCE_TYPE,SOURCE_ID)`, UUID i idempotency key.
La migració inicial ja informada es comprova: no es torna a executar perquè aparegui una
fila a l'origen. `gestio.facts_rels`, `web.fact_rels` i `sif.fact_rels` **no són la mateixa taula**.

La descomposició de factura inclou capçalera, línies, relacions, claim i document opcional.
El codi existent `HistoricalInvoiceLegacyPayloadAdapter`, `HistoricalInvoiceMigrationService`
i el repositori UC011 ja governen aquesta operació: #1410 no crea un segon importador.
El pipeline prepara quatre CSV tècnics compatibles amb el constructor privat de #870.
No declara conciliació material completa a partir de número/sèrie/any/import iguals.

La continuació13 prepara també una projecció privada separada del lineage
existent, sense passar-la al descriptor126b. Les dues FK i la unicitat del
parell UUID de `factura_rectificacio` estan declarades al
[DDL canònic inicial](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql).
Una R pot tenir més d'una fila de relació amb originals diferents: el snapshot
aportat conté145 files per143 R. El dibuix descriu l'estructura i no acredita
l'estat actual de les FK al hosting, originals materials, ni autorització per
emetre/importar noves R amb múltiples originals.
[Contracte de la projecció sense escriptures](MIGRACIO-UC011-PROJECCIO-LINEAGE-EXISTENT-2026-10-29.md).

La còpia administrativa GESTIO es revisa pels24 camps originals. El diagnòstic
inicial de la continuació13 observa65 IDs absents i31 coincidències de PK amb
diferències literals; el diagrama no presenta aquella còpia com a completa ni
autoritza correccions o renumeracions.

Una coincidència de `FACTURA_RELACIONADA` tampoc permet atribuir totes les inscripcions del
grup a cada factura. Cal evidència per document i per inscripció. Les rectificatives
requereixen original i mode revisats; el seu bloqueig UC011 no s'elimina.

No es generen per aquesta importació `payment_transaction`, `payment_allocation`,
`credit_balance`, `redsys_notifications`, `factura_registres`, `fiscal_queue` ni cadena fiscal.
No es modifica ni es reemet una factura històrica; no es genera un hash fiscal nou.

## Separació d'ACL llegades en diverses taules

```mermaid
erDiagram
    INTRA_usuaris {
        int ID PK
        varchar ROLS
        varchar PASSWORD
    }
    INTRA_rols {
        int ID PK
    }
    INTRA_apartats {
        int ID PK
        varchar ROLS_VISUALITZAR
        varchar ROLS_EDITAR
        varchar ROLS_ENVIAR_MSG
    }
    INTRA_funcionalitats {
        int ID PK
        varchar ROLS
    }
    INTRA_intra_user_role {
        int USUARI_ID FK
        int ROL_ID FK
    }
    INTRA_intra_apartat_permission {
        int ROL_ID FK
        int APARTAT_ID FK
        varchar PERMISSION
    }
    INTRA_intra_role_permission {
        int ROL_ID FK
        int FUNCIONALITAT_ID FK
        varchar PERMISSION
    }
    INTRA_usuaris ||--o{ INTRA_intra_user_role : "ID preservat"
    INTRA_rols ||--o{ INTRA_intra_user_role : "token conegut"
    INTRA_apartats ||--o{ INTRA_intra_apartat_permission : "READ WRITE SEND_MESSAGE"
    INTRA_rols ||--o{ INTRA_intra_apartat_permission : "rol existent"
    INTRA_funcionalitats ||--o{ INTRA_intra_role_permission : "READ candidat revisable"
    INTRA_rols ||--o{ INTRA_intra_role_permission : "rol existent"
```

Aquí sí que hi ha una transformació 1:N implementada en scripts: un camp `ROLS` pot donar
lloc a diverses files, amb identitats originals i permisos explícits. Es reutilitza
`prepare_intra_rbac_backfill.py`; no s'inventa un altre autoritzador. Els rols desconeguts,
tokens buits i significat de READ pendent no s'aproven implícitament. El rol 0 és vàlid
si existeix al catàleg. La importació de dades base i la concessió/cutover de permisos són
fases separades.

[Contracte exhaustiu de 81 + 14 taules d'origen i descomposicions](../../scripts/migration/4bd-2026-10-29/data_transformations.json).
[Procediment executable, resultats nous i límits](MIGRACIO-PREPARACIO-EXECUTABLE-2026-10-29.md).
[Auditoria efectiva dels sis dumps i recomptes](MIGRACIO-AUDITORIA-SIS-DUMPS-2026-10-29.md).

## C31: registre nou buit de peticions WEB

El contracte `create:subscriptors` prepara aquesta estructura per al writer
WEB revisat. `mailing` conserva el mestre existent. El dump històric no
acredita peticions, dates de petició o consentiments per poblar el registre.
El model no declara PK, UNIQUE, índex, FK o relació històrica amb `mailing`.

```mermaid
erDiagram
    WEB_subscriptors {
        varchar CORREU "100 caràcters; NOT NULL"
        date DATA "NOT NULL; sense default"
    }
```

El mateix runner additiu selecciona l'únic CREATE pinat del candidat
existent; conserva la revisió DBA i el prerequisit físic `mailing.mail`.
No executa el wrapper dinàmic del candidat, altera el mestre o migra files
històriques. [Procediment vigent](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).
