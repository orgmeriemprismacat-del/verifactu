# Panell i dashboard SIF — persistència i integració

**Data:** 2026-10-11. **Àmbit:** SIF / pay.prisma.cat, desenvolupament `sif_dev`. **Estat:** model i SQL versionats; encara **no aplicat ni validat físicament** en un servidor MySQL. Que hi hagi taules definides no implica que el dashboard sigui funcional.

## Inventari comprovat a `main`

Ja hi ha superfícies parcials de panell:

- `sif/public/sif/incidencies/index.php`: incidències, filtres, assignacions, evidències, resolució i historial.
- `sif/public/sif/versions/index.php`: governança de versió, declaració, preflight, historial d'activació.
- `sif/src/Service/PanelLaunchAuthenticator.php`: llançament autenticat HMAC, comprovació temporal i protecció de reproducció amb `internal_api_request`.
- `sif/src/Repository/FiscalQueueMetricsRepository.php`: KPI directes de `fiscal_queue` i locks antics.

Taules d'origen existents al model del repositori:

| Àmbit | Font canònica |
| --- | --- |
| Factures, rectificatives i estat fiscal | `factura`, `factura_rectificacio`, `factura_registres` |
| Cobraments, devolucions, saldo i assignacions | `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `credit_balance` |
| AEAT | `fiscal_queue`, `aeat_submission_attempt`, `aeat_worker_state` |
| Redsys | `redsys_payment_intent`, `redsys_callback_queue`, `redsys_notifications` |
| Incidències i seguiment | `errors_verifactu`, `sif_incident_action` |
| Conciliació | `reconciliation_run`, `reconciliation_item` |
| Comunicacions sortints | `notification_outbox`, `notification_delivery_attempt` |
| Auditoria / versions | `sif_audit_event`, `operational_event`, `sif_version`, `sif_version_state`, `sif_version_activation` |

Les taules `notification_outbox` són per a l'enviament i els reintents, **no** per a estats de lectura del panell.

## Noves taules

| Taula | Propòsit | Fase |
| --- | --- | --- |
| `sif_panel_notification` | Projecció d'una alerta amb `EVENT_KEY` idempotent, estat, severitat i recurs | 1 |
| `sif_panel_notification_target` | Visibilitat per canal `SIF_PANEL` / `INTRANET` i destinació `USER` / `ROLE` / `ALL` | 1 |
| `sif_panel_notification_user_state` | Lectura, reconeixement i descart per usuari | 1 |
| `sif_dashboard_user_preference` | Filtres, distribució de widgets i interval per usuari | 2 (opcional) |
| `sif_dashboard_alert_rule` | Regles de llindars i cooldown (inactives per defecte) | 2 (opcional) |

No afegim una taula `dashboard_factures` ni `dashboard_pagaments` amb imports duplicats. Els totals s'han de calcular des de la font fiscal/econòmica amb les distincions de **rectificació fiscal vs. devolució real de diners**, i cal evitar doble recompte en assignacions i reintents.

## Fitxers SQL del repositori

- **Migració canònica:** [`sif/database/migrations/2026_10_11_000001_add_sif_panel_dashboard.sql`](../../sif/database/migrations/2026_10_11_000001_add_sif_panel_dashboard.sql). No conté `USE`; el runner l'executa sobre l'esquema SIF seleccionat i en registra el hash.
- **SQL autònom per a phpMyAdmin DEV:** [`sif_dev_panell_dashboard_additiu_2026-10-11.sql`](sif_dev_panell_dashboard_additiu_2026-10-11.sql), amb `USE sif_dev` explícit i comprovació final.

**No executar totes dues vies** en el mateix entorn. Executar el SQL autònom fora del runner faria que la taula `sif_schema_migration` no registrés la migració, i caldria reconciliar aquesta situació abans de permetre una migració automatitzada.

## Contractes d'integració

1. `errors_verifactu` continua essent l'expedient/estat canònic de la incidència; els avisos visuals són una projecció idempotent. `sif_incident_action` conserva les decisions.
2. La publicació de cada esdeveniment crea o actualitza `sif_panel_notification` mitjançant `EVENT_KEY` i n'assigna destinacions sense duplicats.
3. La lectura del feed resol identitat i rols **al servidor**, amb una query filtrada per `CHANNEL`, `TARGET_TYPE`, `TARGET_KEY` i visibilitat real del recurs. Un avís visible no autoritza per si sol a veure la factura o l'expedient.
4. Un usuari només pot actualitzar **el seu propi** estat de lectura; el canvi de les regles d'alertes i les accions sensibles s'auditen a `sif_audit_event`.
5. Quan es resol l'origen, es marca com a resolta la projecció; no es modifica cap assentament fiscal immutable.
6. La intranet pot consumir una API autenticada del SIF i, si cal projecció local, sincronitzar l'avís a `intra_dev.notificacions` i `intra_dev.notificacions_usuaris` amb una clau d'origen única. **No s'ha verificat el DDL real d'aquestes dues taules**: no inventar camps ni FK entre hosts. Cal dissenyar la projecció abans de crear migracions d'intranet.
7. `ROUTE_CODE` es resol mitjançant una allowlist; mai una URL arbitrària ni un enllaç directe construït des de l'entrada.
8. Els rols i identitats provenen de l'autenticació d'intranet/SIF; no confiar en `actor_id`, `channel` ni `roles` rebuts del navegador.
9. Restringir el feed per entorn i fer paginació. No exposar secrets, dades fiscals personals, HMAC ni `PAYLOAD_JSON` de cues/AEAT.

## Consultes del dashboard, sense nova persistència

- Factures: totals per estat/tipus/període, rectificatives i pendents de document.
- Diners: cobrat, pendent, retornat, compensat, saldo i incidències de conciliació, separant flux real i efecte fiscal.
- AEAT: pendents, retry, review, dead letter, locks antics i últim intent.
- Redsys: callbacks fallits, intents pendents i divergències.
- Incidències: obertes/crítiques, assignades, antiguitat i treball pendent.
- Versions i preflight: versió activa, evidència, bloquejos.
- Notificacions: actives, no llegides, reconegudes, expirades i resoltes.

Abans de considerar una taula agregada o una cache persistent, mesurar rendiment i índexs reals sobre `sif_dev`.

## Desplegament i proves pendents

- Confirmar `SELECT DATABASE()`, versió MySQL (mínim 8.0.16) i l'inventari físic; un `CREATE TABLE IF NOT EXISTS` **no comprova** que una taula existent tingui l'estructura esperada.
- Validar les cinc estructures, índexs, checks i FKs, i comprovar que `MigrationRunner::expectedSchema()` incorpora les taules de la migració.
- Implementar `NotificationFeedService`, repositoris, API autenticada, permisos i vista general; per tant, **el panell general encara no està implementat** per aquest lliurament.
- Proves E2E d'idempotència, lectura individual, visibilitat per rol, sessió expirada, CSRF, intercanvi d'actor, concurrència, filtració entre entorns i projecció d'intranet.
- Reconciliar el ledger i proves ja conegudes de migracions antigues abans de cap desplegament a `sif_pre` o `factures`. No modificar migracions antigues registrades.

**Estats separats:** documentat i SQL versionat = sí; proves MySQL = no; aplicat a `sif_dev` = no; backend/dashboard complet = no; producció = no.


## Incidència phpMyAdmin / CHECK (2026-10-11)

El parser de phpMyAdmin ha mostrat errors d'**anàlisi estàtica** davant `CHECK (... IN (...))`. Aquest avís no és prova que MySQL hagi rebutjat el DDL. Executar `SELECT VERSION(), DATABASE()` per confirmar motor i destí.

Per a instal·lació **manual i exclusivament DEV** disposem del SQL autònom sense `CHECK`, que manté PK, UNIQUE, índexs i FK. Els valors `SEVERITY`, `STATUS`, `CHANNEL`, `TARGET_TYPE`, `COMPARISON_OPERATOR` s'han de validar des de PHP amb llistes tancades. No es considera substitut de constraints de BD quan el motor els suporta.

**Important:** la migració canònica `2026_10_11_000001_add_sif_panel_dashboard.sql` no es reescriu: el `MigrationRunner` exigeix hashes inalterables. Si el servidor no accepta `CHECK` realment, cal acordar estratègia de migració/compatibilitat, no modificar fitxers ja aplicats ni marcar-los falsament al ledger. Si s'executa el SQL manual, registrar/reconciliar l'estat al ledger abans de córrer el runner.
