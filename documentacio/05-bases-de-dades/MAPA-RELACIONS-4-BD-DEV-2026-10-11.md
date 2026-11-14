# Esquema relacional físic i lògic de les 4 BDs DEV · 11/10/2026

> **Annex de model posterior · 14/11/2026:** aquest inventari de **90 taules SIF i 187 totals** descriu exclusivament els exports de l'**11/10/2026** i no s'ha de modificar retrospectivament. La candidata UC-1764 incorpora tres taules de propietat **SIF**: `payment_access_contact` (contacte alternatiu), `payment_access_challenge` (codi + destinació SMTP prevista/efectiva) i `payment_access_audit` (esdeveniments). Es relacionen **lògicament** amb `WEB.inscripcions.ID/IDPAG`, sense FKs inter-BD; `challenge.UUID_AUTHORIZATION` és l'única FK del mòdul. La responsable afirma haver-les creat a la seva BD, però el recompte físic actual i `SMTP_DESTINATION_EMAIL` són **pendents de contrast SQL**, sense recalcular xifres del dump antic. [Diccionari additiu](PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md) · [ER UML](../04-casos-us/UC-014/21-uml-acces-codi-temporal-2026-11-14.md) · [runbook](../07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md).


> **Base empírica:** quatre exports phpMyAdmin adjuntats al xat el 11/10/2026 (MySQL 8.0.40): `sif_dev.sql`, `web_dev.sql`, `intra_dev (1).sql`, `gestio_dev.sql`. Aquest document **corregeix el mapa anterior de només 3 BDs**. És una auditoria de DDL exportat, no un accés directe a MySQL ni una prova E2E.

## 1. Dominis i volum REAL del DDL exportat

| BD | Taules | FK declarades | Domini |
|---|---:|---:|---|
| `sif_dev` | 90 | 132 | Nucli SIF: factures, AEAT, pagaments, rectificatives, operacions, canvis, incidències, auditoria |
| `web_dev` | 67 | 0 | Matrícula, cursos i oferta, descomptes, promocions, regals, sincronització amb SIF |
| `intra_dev` | 17 | 9 | Usuaris i rols, accions cap al SIF, motius de canvi i notificacions a empleats |
| `gestio_dev` | 13 | 0 | Gestió històrica/operativa separada: factures legacy, tutors, cobraments i informes |
| **TOTAL** | **187** | **141** | 4 BDs físiques diferents |

**Diferència amb el greenfield anterior:** el model WEB de 81 taules incloïa 13 noms que ara són a `gestio_dev`, el nom `facts_rels` (en comptes del real `fact_rels`) i `model_calendaris`, ja descartada. Després d'excloure-la i separar gestió: **67 WEB + 13 GESTIO**. El model INTRA inicial de 15 passa a **17** perquè `notificacions` i `notificacions_usuaris` **sí existeixen** al dump.

## 2. Esquema de context

Les línies `-.->` són **relacions lògiques entre sistemes**, no claus foranes MySQL. Les fletxes internes simplifiquen el model; consulteu les migracions per a les 132 FKs SIF.

```mermaid
flowchart LR
    subgraph WEB["WEB · web_dev (67)"]
      INS["inscripcions"]
      WREL["fact_rels"]
      WOUT["web_sif_integration_outbox"]
      WLINK["web_sif_resource_link"]
      INS --> WREL
      INS --> WOUT
      WOUT --> WLINK
    end
    subgraph GEST["GESTIO · gestio_dev (13)"]
      GF["factures legacy"]
      GT["cobraments tutors"]
      GIN["intranet legacy"]
    end
    subgraph INTRA["INTRANET · intra_dev (17)"]
      MOT["motiu_canvi"]
      IA["intra_sif_action_journal"]
      NOT["notificacions"]
      NOTU["notificacions_usuaris"]
      NOT --> NOTU
    end
    subgraph SIF["SIF · sif_dev (90)"]
      F["factura"]
      FR["fact_rels"]
      PAY["payment_transaction + payment_allocation"]
      CH["course_change_event"]
      ERR["errors_verifactu"]
      AUD["sif_audit_event + operational_event"]
      Q["notification_outbox + notification_delivery_attempt"]
      FR --> F
      PAY --> F
      CH --> F
      ERR --> AUD
    end
    WREL -. "SIF_UUID_FACTURA = UUID_FACTURA" .-> F
    INS -. "SOURCE_TYPE + ID inscripció" .-> FR
    WOUT -. "API/UUID/idempotència" .-> F
    WLINK -. "SIF_RESOURCE_KIND + UUID" .-> F
    INS -. "ID_INSC" .-> MOT
    MOT -. "SIF_UUID_EVENT" .-> CH
    IA -. "API SIF" .-> CH
    ERR -. "UUID_INCIDENT" .-> NOT
    GF -. "factura_relacionada: hipòtesi a validar" .-> WREL
```

## 3. Enllaços transversals: contracte explícit de noms

| Origen | Referència | Destí i condició | Certesa |
|---|---|---|---|
| `web_dev.inscripcions.ID` | identificador d'inscripció | `sif_dev.fact_rels.SOURCE_ID` **quan** `SOURCE_TYPE='INSCRIPCIO'` | Lògic condicionat; no FK |
| `web_dev.inscripcions.FACTURA_RELACIONADA` | número de grup/relació, no únic | `web_dev.fact_rels.FACTURA_RELACIONADA` | Lògic; pot agrupar diverses inscripcions |
| `web_dev.fact_rels.SIF_UUID_FACTURA` | UUID fiscal | `sif_dev.factura.UUID_FACTURA` | Identificador coincident; no FK |
| `web_dev.inscripcions.ID` | inscripció | `sif_dev.enrollment_fund_movement.ID_INSC_ORIGEN/DESTI` | Lògic; distingir procedència i destí |
| `web_dev.inscripcions.ID` | inscripció | `intra_dev.motiu_canvi.ID_INSC` i `ID_INSC_DESTI` | Lògic; sense FK |
| `intra_dev.motiu_canvi.SIF_UUID_EVENT` | UUID de canvi | `sif_dev.course_change_event.UUID_EVENT` | UUID referenciat; sense FK |
| `intra_dev.notificacions.UUID_INCIDENCIA_SIF` | UUID d'incidència | `sif_dev.errors_verifactu.UUID_INCIDENT` | UUID referenciat; sense FK |
| `intra_dev.notificacions_usuaris.NOTIFICACIO_ID` | id d'avís | `intra_dev.notificacions.ID` | **FK real** |
| `intra_dev.notificacions_usuaris.USUARI_ID` | usuari receptor | `intra_dev.usuaris.ID` | **FK real** |
| `web_dev.web_sif_resource_link.SIF_RESOURCE_UUID` | UUID de recurs | SIF segons `SIF_RESOURCE_KIND`, no sempre factura | Polimòrfic; validar tipus |
| `web_dev.inscripcions.IDPAG` | marcador legacy de pagament | `sif_dev.payment_transaction.IDPAG` / Redsys | Nom coincident, **no única correspondència** |
| `gestio_dev.factures.factura_relacionada` | número legacy | WEB `FACTURA_RELACIONADA` | **Hipòtesi sense dades verificades**, no autoritzat mapping automàtic |

No crear FK inter-DB ni `INSERT...SELECT *` entre `web.fact_rels` i `sif.fact_rels`: les dues taules tenen contractes diferents. Per factures històriques cal reconciliar UUID, sèrie, origen, estat AEAT i múltiples inscripcions.

## 4. Notificacions: decisió actualitzada

`intra_dev.notificacions` i `intra_dev.notificacions_usuaris` **ja estan creades en l'export aportat**, en contra de l'estat deduït només a partir de `intra_dev_greenfield_2026-10-10.sql`. Consten:

- Índex únic `(ORIGEN_SISTEMA, ID_EVENT_ORIGEN)`: prevenció de la mateixa projecció d'avís repetida.
- Relació lògica `UUID_INCIDENCIA_SIF` cap a `sif_dev.errors_verifactu.UUID_INCIDENT`.
- Clau primària `(NOTIFICACIO_ID, USUARI_ID)` i 2 FKs locals reals; `VISTA_AT`, `LLEGIDA_AT`, `DESCARTADA_AT`, `CONFIRMADA_AT` per usuari.
- `notification_outbox` i `notification_delivery_attempt` de SIF són **lliurament** de missatges; `notificacions` de INTRANET és una **safata interna**. No fusionar-les.

**Queda pendent:** contrastar repositoris PHP, endpoint segur de projecció SIF→INTRANET, assignació per rols, permisos i lectura, panell SIF i proves d'incidències, reintents, deduplicació i resolució. Existència al DDL ≠ funcionament de l'aplicació.

### Migració de reconstrucció, no d'aplicació sobre la BD actual

S'ha versionat [`2026_10_11_000003_add_notifications_greenfield.sql`](../../intranet/database/migrations/2026_10_11_000003_add_notifications_greenfield.sql) a partir dels tipus, índexs i FKs de l'export real. **Només és per a esquemes INTRA nous** que encara no tinguin les dues taules; **no executar a `intra_dev` actual**. Abans de validar aquest SQL cal una prova MySQL aïllada; `IF NOT EXISTS` no detecta deriva d'esquemes ja existents.

## 5. `factura_log`: no recrear-la per inèrcia

Cap dels quatre dumps crea `factura_log`, `session_log` o `reg_pagament`. El model actual té `sif_audit_event`, `operational_event`, `factura_registres`, `factura_registre_control` i altres registres especialitzats. Encara cal recuperar l'esquema **i el contingut històric** de la BD fiscal parcial original, si estan disponibles, per decidir la migració, retenció o consulta en mode read-only. L'absència en DEV no prova que aquests registres hagin estat recuperats.

## 6. Incidència de control de migracions i governança de versions (UC-010)

L'export SIF inclou **58 entrades** a `sif_schema_migration`. Respecte a les 60 migracions del tall GitHub utilitzat per al bootstrap, **no hi ha assentament** de:

- `2026_10_04_000001_harden_uc010_version_governance.sql`
- `2026_10_04_000002_harden_uc010_singleton_state.sql`

El camp generat `sif_version.ACTIVE_UNIQUE_GUARD` i el seu índex únic **sí que apareixen** al dump malgrat que el ledger no indiqui la migració; les restriccions CHECK de les dues migracions no consten a l'export. Tampoc s'hi exporten triggers, però això no acredita la seva absència física. Aquest estat és potencialment **parcialment aplicat o no registrat**.

**NO aplicar les dues migracions a cegues, ni registrar-les manualment**. Primer comprovar `information_schema.COLUMNS`, `STATISTICS`, `TABLE_CONSTRAINTS`, `TRIGGERS` i comparar hashes i versions del codi. No tocar `main`, PRE ni PROD.

## 7. Manteniment i taules de suport

- El [diccionari de les 89 entitats del bootstrap de SIF](DICCIONARI-FUNCIONAL-SIF-DEV-2026-10-11.md) i aquest informe tenen abasts diferents: **DDL versionat** vs **90 taules observades físicament**, inclosa `course_change_event_legacy_20260915`.
- [Model de BD SIF](../../documentacio-pendent-validacio/04-estat-final/05-model-bd-sif.md) i [Estat final i relacions](../../documentacio-pendent-validacio/04-estat-final/17-estat-final-bd-relacions.md) han de referenciar aquest mapa.
- Canvis futurs: a cada PR de migració, actualitzar **diagrama**, **diccionari**, **matriu d'enllaços**, **casos d'ús**, proves de migració, i registrar què és físic, lògic, pendent i verificat.

**Totes les xifres es refereixen exclusivament als quatre exports del 11/10/2026.**
