# WEB / INTRANET · Esquema nou, convivència amb legacy i transició a producció

> **AVÍS D'ACTUALITZACIÓ 11/10/2026:** els quatre exports físics mostren `web_dev` amb 67 taules, `gestio_dev` amb 13 (independent de WEB), `intra_dev` amb 17 (ja conté `notificacions` i `notificacions_usuaris`) i `sif_dev` amb 90. El model WEB de 81 taules que es descriu més avall era un objectiu anterior a aquesta segregació i a l'exclusió de `model_calendaris`. [Auditoria i diagrama transversal actuals](MAPA-RELACIONS-4-BD-DEV-2026-10-11.md).

**DECISIÓ POSTERIOR 11/10/2026:** `model_calendaris` s'exclou també de la INTRANET per confirmació explícita de no ús, i `motiu_canvi` **ES CONSERVA** per registrar el motiu administratiu dels canvis de curs, vinculat a `SIF_UUID_EVENT`. Disseny objectiu **15 INTRA = 11 legacy + 4 noves**, amb la resta de restriccions detallades a [auditoria actual](AUDITORIA-INTRA-DEV-CURS-TRACABILITAT-I-NORMALITZACIO-2026-10-11.md). Les referències inferiors a 16 són informació històrica que es corregeix amb aquest canvi.


**Ampliació model INTRA (10/10/2026):** 15 taules: 11 legacy i 4 noves, inclosa `intra_apartat_permission` per als ACL de pàgina. Consulta l'[auditoria funcional/índexs i gates d'instal·lació](AUDITORIA-INTRA-DEV-MOTIU-PERMISOS-INDEXOS-2026-10-10.md). `motiu_canvi` es conserva per traçabilitat administrativa, sense convertir-se en font de veritat de canvis/rectificacions SIF.


**Model depurat (correcció del 10/10/2026):** s'exclou `calendari_moduls` de WEB i `apartats_` + `calendari_moduls` d'INTRANET, segons la confirmació de no ús de la responsable. Els SQL corregits reparen també l'error MySQL `#1253` provocat per `utf8mb4`/`latin1_spanish_ci`. Recomptes objectiu: **81 taules WEB i 15 INTRA** en cada entorn. Cap eliminació a producció.


**Decisió (10/10/2026):** configurar les quatre BDs **buides** com a entorns de desenvolupament i preproducció del model nou, sense haver de perpetuar MyISAM i `latin1`. Els exports productius `gestio` i `intranet_prisma` són la base de noms, camps, índexs i fluxos legacy; no són autorització d'alterar producció. Cap SQL d'aquest lot s'ha executat al hosting.

## 1. Matriu de propietat

| Sistemes | DEV | TEST | PRE | PROD actual | Futur possible |
| --- | --- | --- | --- | --- | --- |
| WEB | `web_dev` | sense BD WEB TEST oficial | `web_pre` | `gestio` (intacta) | **decisió de nom** `web`, nova BD productiva futura |
| INTRANET | `intra_dev` | sense BD INTRA TEST oficial | `intra_pre` | `intranet_prisma` (intacta) | **proposta** `intranet_prisma_next`, si convé |
| PAY/SIF | `sif_dev` | `sif_test` | `sif_pre` | `factures` | sense canvi de propietat fiscal |

`web` (nova WEB PROD) i `intranet_prisma_next` (nom opcional de futur) **no s'han creat**. La responsable ha triat explícitament el nom `web` per a la futura base de dades WEB productiva; no és el nom de la taula WEB actual `gestio` ni la BD fiscal PAY `factures`. Caldrà validar la disponibilitat del nom i el DSN abans del cutover. **No existeix `RENAME DATABASE` a MySQL** com a substitució segura; un canvi de producció es fa per migració de dades, endpoints/configuració i tall de trànsit controlat.

## 2. Fonts i transformacions en els esquemes nous

- Baseline de producció: `gestio` amb **80** taules; `intranet_prisma` amb **14**, totes MyISAM als dumps del 10/10/2026 (MySQL 8.0.40).
- **InnoDB** a totes les taules dels esquemes nous. Això permet transaccions locals reals, locks i FK a les **taules noves**, però no garanteix atomicitat entre WEB/INTRANET i PAY/SIF.
- **utf8mb4** amb `utf8mb4_unicode_ci` per a cadenes i taules, mantenint `utf8mb4_bin` als camps que eren `latin1_bin`. La conversió modifica regles de comparació: verificar codis, cerca, permisos i joins abans de connectar-hi la web legacy.
- `gestio.factures.import` era `FLOAT(10,2)`; a **WEB DEV/PRE nou** s'ha definit com a `DECIMAL(12,2)`. Això NO trasllada l'autoritat fiscal de PAY/SIF, i en producció requerirà reconciliació i política d'arrodoniment dels registres preexistents.
- Els telèfons WEB representats com a `INT` es defineixen ara com a `VARCHAR(20)` per evitar pèrdua de zeros, prefixos i signes. El `contacte.CP` numèric es converteix a text. Els consumidors PHP/JS que els tractaven com a enters s'hauran de validar.
- El `festius_dates.DATAF` amb `DEFAULT '0000-00-00 00:00:00'` passa a `DEFAULT NULL` en el model nou; revisar comparacions amb dates zero en la web històrica.
- Índexs **no únics** a `inscripcions`, `factures`, `facts_rels`, `packs`, `regal`, `promocions`, `recent_titulat`, `descomptes`, `info_pack`, i en INTRA a `motiu_canvi`, `funcionalitats`, `entitats`, `apartats`. No s'han inventat UNIQUE ni FK entre taules històriques sense verificar cardinalitats i dades. **`facts_rels` continua sense PK declarada**, perquè no hi ha prova de la unicitat real d'ID en producció.
- La normalització general de nom de camp, dates, curs/edició, noms amb espais, identitat persona/alumne, etc. queda **pendent de contractes PHP/JS** i ETL versionat. No fer renoms massius abans de trobar els writers.

## 3. Noves taules i límits per sistema

### WEB — 79 taules legacy conservades + 2 noves = 81 (exclosa `calendari_moduls`)

- `web_sif_integration_outbox`: intencions d'integració amb identificador/idempotència, `SOURCE_KIND`/`SOURCE_ID`, hash de snapshot, estat, reintents i ACK. **No** hi guardem un segon llibre de cobraments, ni documents fiscals ni payloads personals. El worker futur haurà de rellegir l'origen i **fallar tancat** si el snapshot canvia.
- `web_sif_resource_link`: relació de referències d'un objecte WEB amb un UUID SIF, per consultar cobertura i deduplicació. Sense FK creuada a PAY/SIF. **No és** la font fiscal de veritat ni confirma cobrament per si mateixa.

### INTRANET — 11 taules legacy conservades + 4 noves = 15 (excloses `apartats_`, `calendari_moduls` i `model_calendaris`)

- `intra_user_role`: relació normalitzada usuari-rol, FK només dins INTRANET.
- `intra_role_permission`: permisos tipificats per rol/funcionalitat, FK dins INTRANET.
- `intra_apartat_permission`: normalització de permisos de pàgina/apartat per rol, amb 2 FKs pròpies. L'aplicació encara llegeix els ACL CSV de `apartats`; crear la taula no autoritza el canvi immediat.
- `intra_sif_action_journal`: traça de sol·licituds administratives idempotents cap a SIF amb actor, referència, hash, ACK i estat, **sense** contingut personal ni factura completa.

Aquestes taules **estan preparades estructuralment però no tenen productors, readers ni workers activats**. Els camps legacy `usuaris.ROLS`, `apartats.ROLS_*`, `funcionalitats.ROLS` continuen existint. La migració a RBAC normalitzat requereix mapatge de valors reals, prova d'autoritzacions i retirada progressiva del control CSV; no canviar permisos d'usuaris existents pel fet de crear la taula. En el futur, la traça d'auditoria final (SIF) continua al SIF.

## 4. Escollir UN únic bootstrap per cada BD buida

| Destí | **Recomanat per al sistema nou** | Taules | Alternativa legacy sense transformar |
| --- | --- | ---: | --- |
| `web_dev` | [`web_dev_greenfield_2026-10-10.sql`](../../web/database/schema-next/web_dev_greenfield_2026-10-10.sql) | 81 | [bootstrap Web legacy](../../web/database/bootstrap/web_dev_2026-10-10.sql) (80) |
| `web_pre` | [`web_pre_greenfield_2026-10-10.sql`](../../web/database/schema-next/web_pre_greenfield_2026-10-10.sql) | 81 | [bootstrap Web legacy](../../web/database/bootstrap/web_pre_2026-10-10.sql) (80) |
| `intra_dev` | [`intra_dev_greenfield_2026-10-10.sql`](../../intranet/database/schema-next/intra_dev_greenfield_2026-10-10.sql) | 15 | [bootstrap INTRA legacy](../../intranet/database/bootstrap/intra_dev_2026-10-10.sql) (14) |
| `intra_pre` | [`intra_pre_greenfield_2026-10-10.sql`](../../intranet/database/schema-next/intra_pre_greenfield_2026-10-10.sql) | 15 | [bootstrap INTRA legacy](../../intranet/database/bootstrap/intra_pre_2026-10-10.sql) (14) |

**No s'han de concatenar ni executar consecutivament.** Tots utilitzen `USE` explícit, `CREATE TABLE` sense `IF NOT EXISTS`, no tenen `DROP`, `INSERT`, `UPDATE` ni `DELETE`; si la BD ja no és buida, **STOP** i revalorar una migració additiva en lloc del bootstrap.

## 5. Procediment phpMyAdmin, sense accés SSH

1. En cada host, executar [preflight read-only](diagnostics/preflight-bootstrap-web-intranet-2026-10-10.sql) i confirmar nom físic, **0 taules** i permisos; desar l'evidència. Els quatre esquemes poden no ser visibles des del mateix host.
2. Importar **només** el SQL greenfield del destí aïllat: començar `web_dev` i `intra_dev`, revisar i després `web_pre` i `intra_pre`. No executar res a `gestio`, `intranet_prisma` ni `factures`.
3. Executar [postflight read-only](diagnostics/postflight-greenfield-web-intranet-2026-10-10.sql): WEB 81 taules, INTRA 15, InnoDB a totes, UTF8MB4, tipus monetaris, índexs i FK noves. Conservar commit Git, import aplicat i còpia/restauració.
4. Si falla a mig SQL, **no reimportar cegament**: DDL MySQL té commits implícits; capturar error, inventariar l'estat i, **únicament en una BD descartable confirmada**, reconstruir després de revisió. No fer un `DROP` automatitzat a cap esquema.
5. Fins que no hi hagi seeds sintètics de rols i catàlegs, l'absència de dades impedeix usar correctament tots els formularis, filtres, packs i permisos. Els SQL d'aquest lot són **sense dades**.

## 6. Pla per portar el model nou a producció sense trencar l'actual

**Fase A — DEV**: aplicar greenfield després de preflight; adaptar drivers SQL i charset a UTF8MB4; revisar PHP/JS de tots els UC; fixtures sintètiques; proves de pagaments/canvis/baixes i seguretat.

**Fase B — PRE**: restaurar dades de prova o un extracte anonimitzat **amb mapatge controlat**; validar la integritat de relacions (ID inscripció, IDPAG, FACTURA_RELACIONADA, packs/regals, rols/permisos), replays, índexs i latència. Les taules de WEB/INTRA no registren com a autoritat diners o factures emeses.

**Fase C — Nova BD productiva**: després de validar físicament `web_pre`, exportar-ne i versionar-ne **només l'estructura real confirmada** (sense registres de prova). Crear **`web` buida** (nom triat per la responsable), amb permisos i secrets propis, i aplicar-hi un script específic per a `web` derivat del DDL confirmat de PRE. **Només després** traspassar-hi les dades necessàries de `gestio`, amb inventari, mapatge per taula/camp i conciliació. Mai convertir `gestio` directament per provar-ho. Fer ETL per lots idempotents, mapatge de tipus/charsets, resolució de duplicats, seqüències i registres històrics, conciliació contra SIF; no copiar dades personals a entorns de proves.

**Fase D — Convivència i cutover**: adaptar web via configuració DSN (no renombrar DB); aturar temporalment writers o usar outbox/CDC fiable, congelar estat, reconciliar deltes i tallar trànsit al nou DSN. Guardar `gestio` inalterada com a font històrica de consulta mentre es valida, no una còpia nova sense auditoria. Una tornada enrere exigeix també reconciliar escriptures produïdes després del cutover, no només restaurar un DSN anterior.

**Fase E — Retirada**: només amb GO/NO-GO, permisos, traçabilitat, backups comprovats i criteri fiscal; l'històric WEB i les dades fiscals de PAY/SIF segueixen amb propietats separades.

### Seqüència comunicada i còpia de preproducció

**Aclariment confirmat de la responsable (10/10/2026):** es copiarà **únicament l'estructura validada de `web_pre` a la futura BD productiva `web`**. No es copien dades ni fixtures de PRE. La promoció DDL-only es farà quan `web_pre` hagi superat comprovacions de MySQL i aplicació, i **abans** d'importar les dades productives seleccionades de `gestio`. `web` encara no s'ha creat i cap estructura de PRE no ha estat validada físicament en aquesta conversa.

**Invariants de seguretat:** la direcció i l'abast ja estan decidits: `web_pre` → `web`, **només DDL**. Exportar de PRE sense dades, verificar versions/collations, adaptar explícitament el nom de destí a `web` i importar només a una BD buida. Mai restaurar íntegrament PRE damunt de `web` després que tingui dades productives; les dades necessàries arribaran **separadament** de `gestio`, amb ETL i comprovacions. Conservar `gestio` intacta fins al cutover. Consultar el [runbook de transició `gestio` → `web`](TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).

## 7. Riscos pendents que **no són prova PASS**

- **No s'han executat aquests DDL sobre MySQL 8 real**, ni proves E2E amb el PHP històric. Les comprovacions estan limitades a anàlisi estàtica i integració a Git.
- La conversió general de collations pot canviar igualtat de claus/codis; revisar dades reals de producció i totes les consultes.
- Falta mapar els camps econòmics legacy contra `payment_transaction`, `payment_allocation`, rectificatives i saldos SIF; la creació de `web_sif_integration_outbox` **no** substitueix el registre comptable.
- Es requereix inventari de permisos MySQL i connections per rol d'intranet. Cap `GRANT` ni usuari s'inventa en aquest SQL.
- La suite automàtica del SIF i el seu migrador són independents; cap dels nous esquemes porta `sif_schema_migration`.

**Estat actual: proposta executable per a BDs buides, pendent de desplegament i de validació amb codi i dades. Producció intacta.**
