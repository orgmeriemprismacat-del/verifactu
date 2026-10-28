# Auditoria física de dumps actuals — WEB / GESTIO / SIF (28/10/2026)

**Estat:** COMPARAT AMB DUMPS PRIVATS / NO SQL APPLIED / PENDENT DE VALIDACIÓ
**Base de codi:** main `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`, SIF 145 migracions (119 anteriors + 26 de UC090) i 26 migracions WEB.
**Diferència important:** el CSV de model de la PR #1405 es va generar abans que UC090 entrés a main. No és un inventari actualitzat de les 145 migracions SIF.

## Fites provades dels exports originals

| Base exportada | Taules | Columnes | Fonts de dades |
| --- | ---: | ---: | --- |
| WEB_DEV | 68 | 686 | Dump SQL 28/10 |
| GESTIO_DEV | 14 | 119 | Dump SQL 28/10 |
| SIF_DEV | 95 | 1.391 | ZIP SQL 28/10 |
| gestio (original) | 81 | 794 | Dump SQL 28/10 |

Els recomptes són dels CREATE TABLE i columnes dels dumps, no prova d'execució de cap DDL de main. El motor/collation que no apareix al SQL exportat com `ENGINE=` consta com UNKNOWN i es comprovarà a information_schema real.

SHA256 dels dumps (bytes originals del SQL, el del SIF és el SQL descomprimit):
- WEB_DEV `a2eed15fd013794088d3e9ed2e48a5c954c445c6b4de94606876d5e55bd0f4f3`
- GESTIO_DEV `769770bbf5a847059de69ee47e1a4736539f785e37ee7fdbd4ae586abd413dc7`
- SIF_DEV `5545d753b09a17e9583bcef80772de80678bcb12e1975dc5681325f93fddf7a8`
- gestio origen `291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f`

## DDL pendent segons model de codi — no aplicar cegament

- WEB: **21 taules noves absents** i **9 camps absents** dins taules que existeixen. Falta: descomptes (USOC_APPROVAL_REF, USOC_APPROVED_BY, USOC_CONTRACT_REF, USOC_COURSE_YEAR, USOC_PAYMENT_MODEL); inscripcions (PAIS_EMISSOR_DOCUMENT, TIPUS_DOCUMENT, USOC_PAYMENT_MODEL); web_sif_integration_outbox (SOURCE_SNAPSHOT_JSON).
- GESTIO_DEV: falta la taula de staging `legacy_facts_rels_snapshot`; les 14 taules existents tenen el mateix conjunt de noms de columnes que el model legacy de 11/10.
- SIF: **44 taules absents** del model anterior de 119 migracions, més **30 taules UC090 noves** de les 26 migracions incorporades a main. Dins de taules actuals, falten 21 camps segons aquell model anterior: aeat_submission_attempt.RELEASE_ID; enrollment_fund_movement.SOURCE_UUID_FACTURA/DESTINATION_UUID_FACTURA; notification_outbox.CANCELLED_AT/CANCEL_REASON; usoc_lifecycle_execution.ACTIVE_COURSE_CHANGE_KEY; usoc_validation_decision.ACTIVE_ID_INSC; **14 camps de course_change_event**.
- `course_change_event` és un **bloqueig de versió**: els 14 camps absents no es poden afegir a cegues perquè la taula física té 18 camps alternatius (UUID_EVENT, PREVIEW_JSON, etc.) no reconeguts en el model inferit. Conservar el registre físic i auditar les migracions de canvi de curs, no reparar per intuïció.
- Taules físiques fora del model inferit: `web_dev.estat`, `sif_dev.sif_schema_migration`, `sif_dev.course_change_event_legacy_20260915`; no esborrrar-les ni interpretar-ne l'absència en un CSV com a DROP autoritzat.

## Delta de dades net calculat als dumps de 28/10

`gestio` original conserva un mínim net de **+294 registres WEB en 22 taules** i **+950 GESTIO_DEV en 6 taules** respecte dels exports corresponents. Els principals: WEB inscripcions +82; perfils +58; packs +30; GESTIO calendaris +871, factures +65 i cobraments +3. La comparació és de **comptatge de files INSERT d'export**, NO proves de PK absents o files idèntiques. Cap INSERT queda autoritzat fins a comprovar PK, collation, tipus, conflictes i hash de valors.

`gestio` original conté **81 taules**; les quatre que no tenen homònim en WEB_DEV ni GESTIO_DEV són:
- `facts_rels` (0 files): staging legacy diferenciat de la projecció `web.fact_rels`.
- `calendari_moduls` (21 files).
- `model_calendaris` (2.293 files).
- `xerrades` (7.343 files).

**AVÍS de contracte:** el manifest de 11/10 pressuposa erroneament que `web_sif_integration_outbox` i `web_sif_resource_link` pertanyen a les 81 taules de font. NO estan al dump original `gestio`; són taules operatives WEB creades després. Les 3 taules de font `calendari_moduls`, `model_calendaris` i `xerrades` no es poden descartar en silenci. La mapping actual s'ha de substituir per una mapping física revisada abans de generar deltes executables.

### SIF: dades existents que s'han de preservar

Al dump SIF hi ha 63.977 factures, 63.977 línies, 12.056 transaccions de pagament, 58 entrades al ledger de migracions, 118.484 matrícules importades; `factura_documents` i `fiscal_queue` són buides en aquest dump. **Això no autoritza fabricar documents, pagaments, cues ni registres fiscals.** El fet que 145 migracions existeixin al repositori i el dump tingui 58 files al ledger tampoc demostra que exactament 87 DDLs estiguin físicament absents; cal comparar SHA i efectes.

## Dictamen i procediment següent

**Recomanat:** migració correctiva/incremental sobre WEB_DEV, GESTIO_DEV i SIF_DEV poblades, NO restart/destrucció. Les dades originals són més recents que DEV i el SIF conté registres econòmics i fiscals irreproduïbles només amb la BD comercial.

1. Fixar baseline del main, catàleg complet de 145 SIF i de 26 WEB, ledger SHA real, columnes, índexs, FK, engines i triggers físics.
2. Planificar DDL ADDITIVE pendent, separant CREATE de taules noves, ALTER de camps existents i incompatibilitats que requereixen resolució humana. No canviar scripts SIF antics aplicats.
3. Aprovar propietat de calendari_moduls/model_calendaris/xerrades i staging facts_rels, revisar migració d'imports float→decimal i altres canvis de tipus.
4. Generar còpia diferencial GESTIO original→WEB_DEV/GESTIO_DEV sota transacció/gates per taula, comparar tota PK existent amb hash valors i NO sobrescriure el destí silenciosament.
5. Reconciliar SIF / UC011 / REGISTRES / documents / Redsys per UUID i prova externa, sense inventar fluxos fiscals.
6. Provar en MySQL8 descartable (inclosa reexecució sense canvis) abans d'autoritzar cap operació a DEV.

**No s'ha executat cap SQL a les bases reals, no s'ha pujat cap dump/PII al repositori i no s'ha fusionat la PR.** Aquest document només compromet els fets dels exports de 28/10.
