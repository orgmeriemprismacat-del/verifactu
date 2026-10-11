# Candidats de separació de la BD WEB

**Última decisió: 11/10/2026. Estat: DRAFT / NO-GO per importar a phpMyAdmin.**

A diferència del greenfield de 81 taules a `../schema-next/`, aquests candidats **DEV i PRE** contenen **66 taules**, i encara necessiten adaptar i provar els serveis PHP/JS reals:

- WEB conserva `mailing`, el formulari d'inscripció i altres dades de negoci.
- WEB incorpora una **nova** `fact_rels` (sense «s» després de «fact») com a projecció operativa per **inscripció × factura**, amb `FACTURA_RELACIONADA` repetible, `TIPUS_DOCUMENT` (`INVOICE`/`RECTIFICATIVA`), `ESTAT_FACTURA_SIF`, `ESTAT_COBRAMENT_SIF`, `ESTAT_AEAT_SIF`, `FORMA_PAGAMENT`, `SIGNE_EFECTE` i `IMPORT_EFECTE_NET` signat atribuït a la matrícula. **Rectificativa ≠ negativa per definició**, i una rectificativa per substitució no té per import net automàtic el seu total fiscal. `SIF_UUID_FACTURA` i `SIF_RELATION_ID` són de confirmació; `SYNC_STATE`, `IDEMPOTENCY_KEY`, `SUPERSEDES_ID`, `CORRECTION_REASON` i `ACTOR_ID` permetran reparació traçable **encara no implementada**. La relació fiscal definitiva segueix a `sif.fact_rels`.
- No crea les antigues `factures` ni `facts_rels` de `gestio` a WEB.
- No trasllada les 13 taules administratives acordades, inclosa `estat`; `calendari_moduls` ja estava exclosa. `model_calendaris` queda exclosa per no ús. `personal` i `honoraris` romanen temporalment a WEB perquè els consulten pàgines públiques de docents i cursos; cal adaptar l'escriptura de `gestio_dev.estat` que avui també consulta `personal` via un únic DSN.
- Els processos legacy que encara necessitin taules administratives es podran provar en una segona BD `gestio_dev`, **només si cal i amb proves/dades sintètiques**. La WEB nova no s'ha de connectar a `gestio` productiva per fer proves.
- Conservar `gestio` PROD; després de `web_pre` validada, l'estructura cap a futura `web` serà DDL-only i les dades reals provindran per ETL selectiva independent.

[Decisions, dependències i bloquejos](../../../documentacio/05-bases-de-dades/PROPOSTA-SEPARACIO-WEB-GESTIO-SIF-2026-10-11.md).

Verificació estàtica: `python3 scripts/check-web-domain-separated-schema.py`.
Postflight MySQL read-only **després d'una importació aprovada**:
`web/database/diagnostics/2026_10_11_web_domain_split_66_postflight_readonly.sql`.

**Aturada obligatòria:** no importar mentre no s'hagin validat la lectura de factures a INTRANET via SIF, el flux de correcció/consulta `web.fact_rels` ↔ `sif.fact_rels`, `IDPAG`, UTF8MB4 i les referències legacy.
