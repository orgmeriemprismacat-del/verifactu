# Mapa de les quatre bases de dades DEV — relacions físiques i integracions

**Tall de dades:** exports phpMyAdmin aportats l'11/10/2026. **Entorns:** `sif_dev`, `intra_dev`, `web_dev`, `gestio_dev`. **Naturalesa:** diagnòstic de *DDL exportat*, no d'execució de codi ni d'integritat de registres.

> Els diagrames diferencien **FK declarada** (relació garantida per MySQL dins una BD) i **enllaç lògic** (camp i interpretació de negoci, sense garantia física; cal API, validació o conciliació). Unir per un nom semblant no acredita la relació. No s'han creat ni eliminat taules.

## Inventari i estat de les taules que ens preocupaven

| BD | Taules | FK declarades | Taules de notificacions i logs |
|---|---:|---:|---|
| `sif_dev` | 90 | 132 | `academic_economic_state_event`, `commercial_entitlement_event`, `communication_consent_event`, `course_change_event`, `course_change_event_legacy_20260915`, `course_change_phase_event`, `edition_lifecycle_event`, `enrollment_cancellation_event`, `fact_rels`, `fact_rels_context`, `notification_delivery_attempt`, `notification_outbox`, `operational_event`, `payment_action_event`, `redsys_notifications`, `sif_audit_event` |
| `intra_dev` | 17 | 9 | `notificacions`, `notificacions_usuaris` |
| `web_dev` | 67 | 0 | `events`, `fact_rels` |
| `gestio_dev` | 13 | 0 | `factures` |

**Rectificació obligatòria de l'auditoria precedent:** `intra_dev.notificacions` i `intra_dev.notificacions_usuaris` **ja existeixen al dump real**; no cal recrear-les. El que resta per comprovar és la integració, l'autorització, la sincronització d'incidències, les pantalles i les proves E2E. `factura_log` NO apareix en cap dels quatre dumps, però sí en documentació d'una BD fiscal parcial anterior: aquest resultat no demostra si existeix en una cinquena BD/backup.

## 1. Relacions físiques de la INTRANET (`intra_dev`)

```mermaid
erDiagram
    apartats ||--o{ intra_apartat_permission : FK
    rols ||--o{ intra_apartat_permission : FK
    funcionalitats ||--o{ intra_role_permission : FK
    rols ||--o{ intra_role_permission : FK
    usuaris ||--o{ intra_sif_action_journal : FK
    rols ||--o{ intra_user_role : FK
    usuaris ||--o{ intra_user_role : FK
    notificacions ||--o{ notificacions_usuaris : FK
    usuaris ||--o{ notificacions_usuaris : FK
    usuaris {
        int ID
    }
    rols {
        int ID
    }
    intra_user_role {
        int USUARI_ID
    }
    apartats {
        int ID
    }
    funcionalitats {
        int ID
    }
    intra_apartat_permission {
        int ROL_ID
        int APARTAT_ID
    }
    intra_role_permission {
        int ROL_ID
        int FUNCIONALITAT_ID
    }
    notificacions {
        bigint ID
    }
    notificacions_usuaris {
        bigint NOTIFICACIO_ID
        int USUARI_ID
    }
    intra_sif_action_journal {
        bigint ID
        char REQUEST_UUID
        int USUARI_ID
        varchar SOURCE_ID
    }
```

La relació `notificacions.ID` → `notificacions_usuaris.NOTIFICACIO_ID` i `usuaris.ID` → `notificacions_usuaris.USUARI_ID` **té FK real**; també la vinculació entre usuaris i el registre d'accions SIF. `notificacions.UUID_INCIDENCIA_SIF` en canvi és només una referència al SIF i no pot donar-se per validada com a FK entre les aplicacions.

## 2. Nucli fiscal i econòmic (`sif_dev`)

```mermaid
erDiagram
    credit_balance ||--o{ enrollment_fund_movement : FK
    factura ||--o{ enrollment_fund_movement : FK
    factura_linia ||--o{ enrollment_fund_movement : FK
    payment_transaction ||--o{ enrollment_fund_movement : FK
    enrollment_fund_movement ||--o{ enrollment_fund_movement : FK
    enrollment_fund_movement ||--o{ enrollment_fund_movement_provenance : FK
    factura ||--o{ factura_documents : FK
    factura ||--o{ factura_linia : FK
    factura ||--o{ factura_rectificacio : FK
    factura ||--o{ factura_registres : FK
    factura_registres ||--o{ factura_registre_control : FK
    factura ||--o{ fact_rels : FK
    factura_linia ||--o{ fact_rels : FK
    fact_rels ||--o{ fact_rels_context : FK
    factura ||--o{ fiscal_queue : FK
    payment_transaction ||--o{ payment_action_event : FK
    factura ||--o{ payment_allocation : FK
    payment_transaction ||--o{ payment_allocation : FK
    factura {
        bigint ID
        char UUID_FACTURA
    }
    factura_linia {
        bigint ID
        char UUID_FACTURA
        bigint SOURCE_ID
    }
    factura_rectificacio {
        bigint ID
        char UUID_FACTURA_RECTIFICATIVA
        char UUID_FACTURA_RECTIFICADA
    }
    factura_registres {
        bigint ID
        char UUID_FACTURA
    }
    factura_registre_control {
        bigint ID
        bigint FACTURA_REGISTRE_ID
    }
    factura_documents {
        bigint ID
        char UUID_FACTURA
    }
    fact_rels {
        bigint ID
        char UUID_FACTURA
        int FACTURA_RELACIONADA
        bigint SOURCE_ID
        bigint ID_FACTURA_LINIA
    }
    fact_rels_context {
        bigint ID
        char UUID_OPERATIONAL_EVENT
    }
    payment_transaction {
        bigint ID
        char UUID_PAYMENT
    }
    payment_allocation {
        bigint ID
        char UUID_PAYMENT
        char UUID_FACTURA
    }
    payment_action_event {
        bigint ID
        char UUID_EVENT
        char UUID_PAYMENT
    }
    enrollment_fund_movement {
        bigint ID
        char UUID_MOVEMENT
        char UUID_PAYMENT
        char UUID_CREDIT
        char UUID_FACTURA
        bigint ID_FACTURA_LINIA
        char UUID_OPERATION
    }
    enrollment_fund_movement_provenance {
        bigint ID
        char UUID_MOVEMENT
    }
    credit_balance {
        bigint ID
        char UUID_CREDIT
        bigint SOURCE_ID
        char UUID_FACTURA_RECTIFICATIVA
    }
    fiscal_queue {
        bigint ID
        char UUID_FACTURA
    }
```

**Interpretació:** les rectificatives són factures (`factura`) relacionades a través de `factura_rectificacio`; els moviments econòmics i les assignacions són registres diferents. `fact_rels` és un vincle d'orígens: no substituir-lo per un `JOIN` intern al web sense condició sobre `SOURCE_TYPE`. La traçabilitat del nou SIF és distribuïda per responsabilitats (`sif_audit_event`, `operational_event`, `factura_registres`, `payment_action_event`); no existeix físicament `factura_log` en aquests exports.

## 3. Avisos, auditoria i incidències (`sif_dev`)

```mermaid
erDiagram
    notification_outbox ||--o{ notification_delivery_attempt : FK
    factura ||--o{ notification_outbox : FK
    payment_transaction ||--o{ notification_outbox : FK
    factura ||--o{ operational_event : FK
    payment_transaction ||--o{ operational_event : FK
    errors_verifactu ||--o{ sif_incident_action : FK
    errors_verifactu {
        bigint ID
        char UUID_INCIDENT
        char UUID_FACTURA
        char UUID_PAYMENT
        varchar SOURCE_ID
    }
    sif_incident_action {
        bigint ID
        char UUID_ACTION
    }
    notification_outbox {
        bigint ID
        char UUID_NOTIFICATION
        char UUID_FACTURA
        char UUID_PAYMENT
    }
    notification_delivery_attempt {
        bigint ID
        char UUID_DELIVERY_ATTEMPT
        char UUID_NOTIFICATION
    }
    sif_audit_event {
        bigint ID
        char UUID_EVENT
    }
    operational_event {
        bigint ID
        char UUID_OPERATIONAL_EVENT
        varchar SOURCE_ID
        char UUID_FACTURA
        char UUID_PAYMENT
    }
    factura {
        bigint ID
        char UUID_FACTURA
    }
    payment_transaction {
        bigint ID
        char UUID_PAYMENT
    }
```

**Distinció crítica:** `notification_outbox` gestiona l'ordre de missatgeria; `notification_delivery_attempt` el lliurament. Cap d'aquestes dues taules equival a la safata de lectura `intra_dev.notificacions`/`notificacions_usuaris`. Els avisos en panell SIF i intranet han de compartir una referència d'origen, no duplicar l'estat canònic de la incidència.

## 4. WEB (`web_dev`) i gestió històrica (`gestio_dev`)

```mermaid
erDiagram
    inscripcions {
        int ID
        int FACTURA_RELACIONADA
    }
    fact_rels {
        bigint ID
        int FACTURA_RELACIONADA
        char SIF_UUID_FACTURA
    }
    curs {
        varchar ID_CURS
        int ANY
    }
    cursos {
        varchar id_Curs
        int ANY
    }
    packs {
        int ID
    }
    info_pack {
        int ID
    }
    promocions {
        int ID
    }
    regal {
        int ID
    }
```

```mermaid
erDiagram
    factures {
        int id
        int factura_relacionada
    }
    intranet {
        int id
        text Nom
    }
    cobraments {
        int ID
    }
    bestretes {
        int ID
    }
```

Aquests dibuixos no indiquen FK perquè als dos exports **no consta cap FK declarada**. Això no vol dir que les relacions no s'usin al PHP. En particular, `web_dev.fact_rels` no és la mateixa estructura que `sif_dev.fact_rels`; i `gestio_dev.factures` conté numeració/factura històrica independent de `sif_dev.factura`.

## 5. Mapa funcional **entre** les quatre bases de dades (relacions lògiques, NO FK)

```mermaid
flowchart LR
 subgraph WEB["WEB · web_dev"]
  I["inscripcions.ID"]
  FRW["fact_rels: FACTURA_RELACIONADA / SIF_UUID_FACTURA"]
 end
 subgraph INTRA["INTRANET · intra_dev"]
  M["motiu_canvi: ID_INSC / SIF_UUID_EVENT"]
  J["intra_sif_action_journal"]
  N["notificacions: UUID_INCIDENCIA_SIF"]
  NU["notificacions_usuaris"]
 end
 subgraph SIF["SIF · sif_dev"]
  FS["fact_rels: SOURCE_TYPE + SOURCE_ID"]
  F["factura.UUID_FACTURA"]
  C["course_change_event.UUID_EVENT"]
  E["errors_verifactu.UUID_INCIDENT"]
  O["commercial_operation.UUID_OPERATION"]
 end
 subgraph GESTIO["Gestió llegat · gestio_dev"]
  G["factures.factura_relacionada"]
 end
 I -.->|"correlació origen"| FS
 I -.->|"factor d'agrupació a verificar"| FRW
 FRW -.->|"SIF_UUID_FACTURA"| F
 FS -->|"FK real dins SIF"| F
 M -.->|"ID_INSC"| I
 M -.->|"SIF_UUID_EVENT"| C
 J -.->|"SIF_OPERATION_UUID segons acció"| O
 E -.->|"UUID_INCIDENCIA_SIF"| N
 N -->|"FK real dins INTRA"| NU
 G -.->|"factura_relacionada: mapping a validar"| FRW
```

**Línies discontínues = relacions transversals inferides dels camps, no garantides**. Les línies contínues són FK dins la BD corresponent. No s'ha verificat cap contracte complet d'API ni la cardinalitat amb dades reals.

## 6. Matriu de correspondència transversal, pendent de validar amb dades i codi

| Origen | Destí | Camp(s) | Estat |
|---|---|---|---|
| `web_dev.inscripcions.FACTURA_RELACIONADA` | `web_dev.fact_rels.FACTURA_RELACIONADA` | `FACTURA_RELACIONADA` → `FACTURA_RELACIONADA` | possible grup lògic, NO FK ni mapping de fila |
| `web_dev.fact_rels.SIF_UUID_FACTURA` | `sif_dev.factura.UUID_FACTURA` | `SIF_UUID_FACTURA` → `UUID_FACTURA` | pont UUID declaratiu, NO FK inter-BD |
| `web_dev.fact_rels.FACTURA_RELACIONADA` | `sif_dev.fact_rels.FACTURA_RELACIONADA` | `FACTURA_RELACIONADA` → `FACTURA_RELACIONADA` | clau de correlació, cardinalitat per validar |
| `sif_dev.fact_rels.SOURCE_ID` | `web_dev.inscripcions.ID` | `SOURCE_ID` → `ID` | només si SOURCE_TYPE = INSCRIPCIO, NO FK |
| `sif_dev.invoice_before_payment_coverage.SOURCE_ID` | `web_dev.inscripcions.ID` | `SOURCE_ID` → `ID` | només si SOURCE_TYPE = INSCRIPCIO, NO FK |
| `intra_dev.motiu_canvi.ID_INSC` | `web_dev.inscripcions.ID` | `ID_INSC` → `ID` | referència lògica, NO FK |
| `intra_dev.motiu_canvi.ID_INSC_DESTI` | `web_dev.inscripcions.ID` | `ID_INSC_DESTI` → `ID` | referència lògica, NO FK |
| `intra_dev.motiu_canvi.SIF_UUID_EVENT` | `sif_dev.course_change_event.UUID_EVENT` | `SIF_UUID_EVENT` → `UUID_EVENT` | referència lògica, verificar semàntica i cobertura |
| `intra_dev.intra_sif_action_journal.SIF_OPERATION_UUID` | `sif_dev.commercial_operation.UUID_OPERATION` | `SIF_OPERATION_UUID` → `UUID_OPERATION` | possible relació per operació, segons ACTION_CODE |
| `intra_dev.notificacions.UUID_INCIDENCIA_SIF` | `sif_dev.errors_verifactu.UUID_INCIDENT` | `UUID_INCIDENCIA_SIF` → `UUID_INCIDENT` | referència lògica, NO FK |
| `intra_dev.notificacions.ID_EVENT_ORIGEN` | `sif_dev.sif_audit_event.UUID_EVENT` | `ID_EVENT_ORIGEN` → `UUID_EVENT` | només si ORIGEN_SISTEMA/format aplicable |
| `gestio_dev.factures.factura_relacionada` | `web_dev.fact_rels.FACTURA_RELACIONADA` | `factura_relacionada` → `FACTURA_RELACIONADA` | potencial històric, validar origen i cardinalitat |

## 7. Decisions a executar, per ordre de risc

1. **No crear `notificacions` ni `notificacions_usuaris` de nou**. Auditar els seus índexs, FK, únics, rols i flux productora-consumidora en `intra_dev` i el PHP de les intranets.
2. **Canal SIF → INTRANET**: servei signat o consumidor autenticat, idempotència `(ORIGEN_SISTEMA, ID_EVENT_ORIGEN)`, correlació d'incidents, reintents, estat visible actualitzat i control d'accés. El panell SIF consulta la incidència original; la intranet mostra la projecció.
3. **`factura_log`**: comparar l'esquema/dades del fiscal antic, si n'hi ha, amb `sif_audit_event`, `operational_event`, `factura_registres`, `factura_registre_control`; definir mapping i retenció. Prohibir eliminar/transformar un log històric sense evidència.
4. **Ponts WEB ↔ SIF i GESTIO ↔ WEB**: definir invariants de `FACTURA_RELACIONADA`, `UUID_FACTURA`, `SOURCE_TYPE`, `SOURCE_ID`, cardinalitats, estats de sincronització, importació històrica i conciliació. El `FACTURA_RELACIONADA` de WEB no és una FK declarada a la factura fiscal SIF.
5. **Auditoria d'integritat**: executar consultes de només lectura sobre dades DEV (els dumps aportats són d'estructura). Detectar orfes, col·lisions i enllaços que no coincideixen abans d'afegir FK o índex únic.
6. **Documentació viva**: regenerar inventari de taules i FK de cada dump abans d'alterar esquemes, mantenir `diagrama físic` separat del `mapa d'integracions`, amb la font de veritat i l'estat del cas d'ús.

### Fitxers d'inventari adjunts

- `historic/inventari_taules_4bd_dev.source597.txt`: totes les taules i les columnes detectades, amb recomptes de FK.
- `historic/inventari_relacions_4bd_dev.source597.txt`: totes les FK declarades més els ponts lògics amb estat i advertiments.

**Límit de l'auditoria:** no s'ha comprovat l'existència de registres, validesa d'UUID, desplegament, lògica PHP, que els canvis de Git siguin a `main`, ni que les possibles relacions lògiques siguin operatives.