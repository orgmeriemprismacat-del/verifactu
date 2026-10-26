# UC-044 — Consolidació final de codi de la candidata (21/10/2026)

> **ESTAT D'AQUEST TALL:** implementació del manteniment documental WEB completada a nivell de codi dins la PR #930 per a l'abast expressament delimitat; **NO INTEGRADA A MAIN, NO VALIDADA A ENTORN, NO DESPLEGADA**. La completitud de la UC-044 global i les reparacions fiscals/orígens legacy continuen fora del GO. Aquesta és una vista tècnica de la candidata, no una decisió funcional o fiscal nova.

## 1. Fonts, SHA i governança

- Repositori `orgmeriemprismacat-del/verifactu`, PR propietària [#930](https://github.com/orgmeriemprismacat-del/verifactu/pull/930), branca `audit/uc044-fact-rels-readonly-20261015`.
- `main` contrastat en aquest lot: `829ac867d93b27bafeba83ed4f626545774589dc` i revalidació posterior `0b8688a0d2676ec9e7c5da1d824bb23f574ffb1d`. La comparació posterior aporta 109 commits i 108 rutes, cap UC-044 ni cap dependència directa del mantenidor modificada. La branca #930 encara tenia merge-base `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, **no és main**. No fer cherry-pick o sobreescriptura massiva de dependències antigues.
- `AGENTS.md` de main blob `8ece6077a291e927a528219a3fc70a4564fadaef`; registre de decisions `334080c60b6196afdd782317c412134e278f18b3`; protocol DEC-GOV-2026-10-11-01 `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`. Contracte de WEB `FACTURA_RELACIONADA ↔ SIF_UUID_FACTURA`: `documentacio/05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md` blob `70acd2c83f01c71502e7bf79c6e4b9082e73fef8`.
- **SUPERADA PER AQUESTA VISTA** només la fotografia de 18/10 del dossier 04 i els comptadors històrics de política V1 i UI 7 tests. Els dossiers 00–04 romanen conservats, amb tots els seus SHA i justificacions.
- #838 writer/outbox integrat. #946 (UC-047), #997 (recompte worker), #918/#992 (reconciliació) i #876 (lector UC-007) no s'assimilen mentre continuïn en branca. No duplicar els seus fitxers.

## 2. Recorregut implementat, alternatives i límits

`intranet/facturacio-relacions.php` (GET, sessió refrescada, ACL, rols independents UC-044, CSP contra emmarcat extern) → JS `intranet/js/facturacio-relacions.js` → proxy `intranet/ajax/sif/sifFactRelations.php` (POST, same origin, CSRF, actor/rols de servidor) → transport HMAC `SifInternalIncidentClient` → PAY `/api/fact-relations/manage.php` → `FactRelationMaintenanceService` → `FactRelationMaintenancePolicy` → `PdoFactRelationMaintenanceStore`.

- `view` / `history`: lectura de factura, origen SIF directe/resolt i relacions/grups WEB; historial paginat per factura i cursor. L'existència d'una pertinença de grup **no** concedeix accés individual a PDF.
- `preview` / `confirm`: `MARK_REVIEW`, `VERIFY_LINK` i `REPAIR_GROUP`. Només `WEB.fact_rels.FACTURA_RELACIONADA/SYNC_STATE` es poden modificar, amb revalidació SIF i ANY/ENTITAT, locks, CAS, historial immutable WEB i audit SIF. Factura, línies, `SIF.fact_rels`, numeració, imports, cadena, AEAT, pagaments, documents i permisos no es toquen.
- Confirmació: booleà estricte, motiu, actor/rol signats, fingerprint, correlació i clau idempotent. `PREPARED` durable al SIF, rebut `fact_relation_maintenance_event` i UPDATE dins la mateixa transacció WEB, posterior finalització SIF. **No hi ha transacció distribuïda.**
- Falla de WEB, commit ambigu o HTTP perdut: el mateix command es recupera abans de revalidar i de mutar una segona vegada. Tant el rebut WEB com el resultat SIF terminal es contrasten amb la comanda original; retorn històric no acredita l'estat actual.
- Errors de grup absent, SIF històric/inconsistent, rectificativa sense vincle fiscal explícit o origen ambigus: denegació/conservació REVIEW_REQUIRED, sense inventar relacions ni crear factura. `MARK_REVIEW` pot quarantenar un vincle existent amb orígens malformats, però no aprova reparació fiscal.

## 3. Canvis de codi propis de la consolidació actual

| Ruta / peça | Estat i acció |
|---|---|
| `intranet/js/facturacio-relacions.js` | **ADAPTAT EN BRANCA**: no emet `confirm` fins que `sessionStorage` conserva i retorna exactament el payload pendent. Si falla o descarta l'escriptura, cap ordre nova surt al servidor; la previsualització resta disponible. La recuperació idempotent anterior es preserva. |
| `intranet/facturacio-relacions.php` | **ADAPTAT EN BRANCA**: política `script-src 'self'`, `connect-src 'self'`, `frame-ancestors 'self'`, `X-Frame-Options: SAMEORIGIN`; protegeix de marcs externs sense impedir potencial integració intranet del mateix origen. |
| `sif/src/Repository/PdoFactRelationMaintenanceStore.php` | **ADAPTAT EN BRANCA**: recupera rebut només si `UUID_ITEM`, `UUID_RUN`, `UUID_FACTURA`, `INPUT_HASH`, `RESULT_JSON` i `BEFORE_JSON/AFTER_JSON` són coherents, incloent flags de no autorització fiscal/pagaments. Idempotència i auditoria original preservades. |
| `sif/src/Service/FactRelationMaintenancePolicy.php` | **ADAPTAT EN BRANCA**: política `UC044-WEB-MAPPING-V2`; fingerprint inclou snapshot i canvi `before/after`. Contracte funcional de mapatge WEB **no** canvia. |
| `sif/tests/Support/Uc044MemoryPdo.php` + `run-uc044-maintenance-no-db.php` | **TESTS EN BRANCA**: rebut amb `AFTER_JSON` incompatible; 43 casos de manteniment versionats al tall d'aquest lot. |
| `sif/tests/run-uc044-policy-smoke-no-db.php` | **TEST EN BRANCA**: 9 casos, inclou comprovació exacta del fingerprint V2 i rebuig de forma V1. |
| `intranet/tests/uc044-ui-state.test.cjs` | **TEST EN BRANCA**: 10 casos V8, incloses fallada/silent drop de `sessionStorage`, ruta same origin i protecció anti-clickjacking. |
| API PAY, contracte store, intranet access/proxy, SQL estructural WEB/SIF | **PENDENTS DE PROMOCIÓ, però implementats en #930**; no modificats funcionalment en aquesta continuació. SQLs no aplicats. |
| Repositoris/transport/autenticador/planner/worker compartits a main | **JA CONSOLIDATS O PROPIETAT ALTRES FRONTS**. No tocar ni restaurar codi històric. |
| `codi-drive/`, `original/`, fitxa/UML pendent de validar | **REFERÈNCIA HISTÒRICA INTACTA**. La pantalla legacy de factures no es restaura. |

**Proves històriques V1 i intents històrics:** la política V2 no pot revalidar com a actual una previsualització V1. Els flags són OFF i no hi ha DDL UC-044 aplicat acreditat; si algun entorn ha acumulat comandes V1 per activació manual prèvia, cal inventariar-les i acordar-ne drenatge/recuperació abans d'usar V2. No reinterpretar silenciosament `PREPARED` anteriors ni assumir que inexistència en aquesta revisió equival a prova física.

## 4. Proves i estats no confosos

| Evidència | Estat |
|---|---|
| Bug original de `sessionStorage` bloquejat, JS Git blob V1 | **REPRODUÏT amb V8**, enviava `confirm` sense desar |
| JS+tests+markup reals en la candidata | **10 PASS / 0 FAIL amb V8 i dobles DOM/fetch/require**, evidència [21/10](../../05-proves-i-evidencies/UC-044/2026-10-21-ui-v8-storage-csp.md) |
| Revisió estàtica de les noves condicions PHP i de la política | **REVISAT**, no equival a lint ni test PHP executat |
| Runner `run-uc044-maintenance-no-db.php` (43 casos) | **NO EXECUTAT en aquest lot**, codi i test nous versionats |
| Runner `run-uc044-policy-smoke-no-db.php` (9 casos, V2) | **NO EXECUTAT en aquest lot**; 8 PASS històrics corresponen a política anterior |
| PHP lint de fitxers canviats, transport signat i altres runners globals | **NO EXECUTAT** en aquest lot; executar sobre els blobs exactes |
| GitHub Actions | Històric **FAIL / 0 steps** per manca de runner; no adjudicar FAIL al PHP/JS sense passos |
| MySQL real, transaccions entre dos hosts, GRANTs, triggers, índexs, navegador/session/CSRF/HMAC, concurrència i hosting | **NO EXECUTAT**, proves d'entorn ajornades |
| AEAT, Redsys, SMTP, PDF, FTP, migracions, flags, PRE/PROD, dades reals | **NO EXECUTAT** per mandat |

Ordres natives pendents en un checkout del HEAD exacte de la PR:
```sh
php -l sif/src/Service/FactRelationMaintenancePolicy.php
php -l sif/src/Repository/PdoFactRelationMaintenanceStore.php
php -l intranet/facturacio-relacions.php
php sif/tests/run-uc044-policy-smoke-no-db.php
php sif/tests/run-uc044-maintenance-no-db.php
php sif/tests/run-uc044-fact-rels-no-db.php
php sif/tests/run-uc044-cli-no-db.php
php sif/tests/run-uc044-entry-gates-no-db.php
php intranet/tests/uc044-access.php
node intranet/tests/uc044-ui-state.test.cjs
php sif/tests/run-web-invoice-relation-writer-no-db.php
```

## 5. Separació implementació de validació posterior

**Codi de l'abast WEB de la candidata:** inclou consulta, confirmació, idempotència, actualització de mapping, historial, recuperació, errors, ACL, UI i proves versionades. No s'ha localitzat un altre fitxer executable pendent de promoció dins d'aquest abast que no sigui propietat d'un front aliè. Això **no equival a PASS tècnic global** perquè manca la suite PHP executada ni prova de MySQL/HTTP.

**Dependències externes de codi:** #946/UC-047 projecció de resum legacy, #997/worker, #918/#992/UC-053/082 conciliació i UC-011/074 per històric/reparació fiscal; es deixen al propietari. Ni un mapping WEB ni un grup acrediten fiscalment cada matrícula. Absència del vincle WEB → writer/outbox integrat #838; no crear una altra factura.

**Preparació d'entorn posterior:** dues migracions noves d'historial SIF i WEB a aplicar només amb GO exprés; privilegis SELECT/INSERT i UPDATE per columna al compte WEB i SIF, triggers administrats pel DBA, engines InnoDB, `EXPLAIN` per `LOWER(SIF_UUID_FACTURA)`, identificadors ANY/ENTITAT, URLs i HMAC per entorn, rols efectius i flags OFF fins a validació. El contracte inicial `web.fact_rels` s'havia comunicat migrat el 13/10, **no** es reexecuta com a part d'UC-044.

**Criteri:** aquesta PR resta **DRAFT, NO-GO d'activació i NO-GO de tancament de la UC global**. Quan s'autoritzi integrar codi, utilitzar una composició sobre `main` que preservi les seves millores i avaluar les PR dependents. Integrar codi i activar funcionalitat són aprovacions separades. Sense merge, desplegament, FTP, migracions, flags ni secrets en aquest lot.
