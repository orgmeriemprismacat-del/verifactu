# Candidats de separació de la BD WEB

**Última decisió: 11/10/2026. Estat: DRAFT / NO-GO per importar a phpMyAdmin.**

A diferència del greenfield de 81 taules a `../schema-next/`, aquests candidats **DEV i PRE** contenen **66 taules**, i encara necessiten adaptar i provar els serveis PHP/JS reals:

- WEB conserva `mailing`, el formulari d'inscripció i altres dades de negoci.
- WEB incorpora una **nova** `fact_rels` com a vincle **FACTURA_RELACIONADA ↔ UUID de factura emesa SIF** (una fila per grup-document, no per inscripció). Conserva `TIPUS_DOCUMENT`, `FORMA_PAGAMENT` opcional, `SYNC_STATE` (`PENDING`/`VERIFIED`/`REVIEW_REQUIRED`), `IDEMPOTENCY_KEY`, `CREATED_AT` i `UPDATED_AT`; sense camps de correcció interna. La reparació manual necessita una auditoria immutable separada abans d'activar-se. **NO guarda `SOURCE_ID`, imports, signes ni estats fiscals o de cobrament**. Les relacions exactes de matrícula i línia són canòniques a `sif.fact_rels`. Per a una factura manual/abans de pagar, cal comprovar que el número relacionat existeixi, perquè el SIF pot emetre factures sense aquest identificador legacy.
- No crea les antigues `factures` ni `facts_rels` de `gestio` a WEB.
- No trasllada les 13 taules administratives acordades, inclosa `estat`; `calendari_moduls` ja estava exclosa. `model_calendaris` queda exclosa per no ús. `personal` i `honoraris` romanen temporalment a WEB perquè els consulten pàgines públiques de docents i cursos; cal adaptar l'escriptura de `gestio_dev.estat` que avui també consulta `personal` via un únic DSN.
- Els processos legacy que encara necessitin taules administratives es podran provar en una segona BD `gestio_dev`, **només si cal i amb proves/dades sintètiques**. La WEB nova no s'ha de connectar a `gestio` productiva per fer proves.
- Conservar `gestio` PROD; després de `web_pre` validada, l'estructura cap a futura `web` serà DDL-only i les dades reals provindran per ETL selectiva independent.

[Decisions, dependències i bloquejos](../../../documentacio/05-bases-de-dades/PROPOSTA-SEPARACIO-WEB-GESTIO-SIF-2026-10-11.md).

Verificació estàtica: `python3 scripts/check-web-domain-separated-schema.py`.
Postflight MySQL read-only **després d'una importació aprovada**:
`web/database/diagnostics/2026_10_11_web_domain_split_66_postflight_readonly.sql`.

**Aturada obligatòria:** no importar mentre no s'hagin validat la lectura de factures a INTRANET via SIF, el flux de correlació/consulta del grup `web.fact_rels` ↔ factura SIF, `IDPAG`, UTF8MB4 i les referències legacy.

[Contracte detallat i límits de consulta per inscripció](../../../documentacio/05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md).

**PENDENT d'una altra tasca:** reaprofitar la UC-011 SIF ja implementada (`HISTORICAL/NO_VERIFACTU`), correlacionar les factures de `gestio.factures` i relacions de `gestio.facts_rels` amb inscripcions i sincronitzar després `web.fact_rels`. **No** crear una columna `LEGACY_NO_VERIFACTU` nova. Revisar abans el flag `E_FACT`, l'estat llegat i numeració multientitat. [Pla](../../documentacio/05-bases-de-dades/PENDENT-MIGRACIO-FACTURES-HISTORIQUES-NO-VERIFACTU-2026-10-11.md).
