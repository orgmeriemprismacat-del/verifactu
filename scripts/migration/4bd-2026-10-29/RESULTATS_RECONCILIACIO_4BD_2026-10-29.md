# Resultats de conciliació física i dels deltes — 29/10/2026

**Base:** `main` SHA `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. PR #1410 DRAFT. Exports WEB/GESTIO/SIF del 28/10 i `intranet_prisma (3).sql` del 29/10. **Cap MySQL/FTP desplegat ni cap merge.**

## WEB_DEV: estructura i dades

L'export tenia 68 taules. Les quatre SQL additives de la PR preparen **21 taules i nou columnes noves**, inclosa la classificació USOC, el tipus de document acadèmic i el snapshot outbox. No reinstal·lar el greenfield ni posar les taules noves en competència amb la seva UC propietària.

Deltes de GESTIO origen cap a WEB: **287 PK absents** en 21 fitxers SQL privats, **7 files `reptes_enquestes`** separades perquè la clau ID no està declarada PK a l'origen. Els imports i les matrícules es preserven; els PK existents no se sobreescriuen. **118.621 inscripcions compartides presenten divergència a `TELEFON`**, de manera que les 120.060 files compartides classificades `changed_existing` NO són candidates d'UPDATE massiu (possible anonimització/tractament previ en DEV). Resoldre autoritat per columna abans de qualsevol UPDATE.

**Relació WEB/SIF ja coberta:** 63.977 enllaços existents a `web_dev.fact_rels`; les 63.977 factures del SIF tenen una sola agrupació al `sif.fact_rels` i **zero pares (FACTURA_RELACIONADA, UUID_FACTURA) absents** a WEB. No fabricar altres relacions ni reemetre factures; validar permisos i projeccions noves després.

## GESTIO_DEV: estructura i dades

14 taules presents. `legacy_facts_rels_snapshot` és taula tècnica opcional, i la font `gestio.facts_rels` aporta zero files al dump. Cinc SQL privats de deltes contenen **945 PK absents** i cinc registres `informe_tutor` són REVIEW_ONLY per falta de PK declarada. Cap DELETE, REPLACE ni UPDATE automàtic.

## SIF_DEV: esquema, dades i veritat fiscal

95 taules físiques al dump i **58 registres `sif_schema_migration`** davant 145 fitxers canònics a main: 87 noms pendents de conciliar. No executar ni marcar-los com aplicats a cegues; el `MigrationRunner` comprova SHA256 i inclou guards de UC010/UC011. Les cinc migracions canòniques (sense duplicar DDL) cobreixen set camps físicament absents: `aeat_submission_attempt.RELEASE_ID`, `notification_outbox.CANCELLED_AT/CANCEL_REASON`, `usoc_validation_decision.ACTIVE_ID_INSC`, `usoc_lifecycle_execution.ACTIVE_COURSE_CHANGE_KEY`, `enrollment_fund_movement.SOURCE_UUID_FACTURA/DESTINATION_UUID_FACTURA`. Algunes afegeixen UNIQUE, FK o CHECK i requereixen revisar les dades prèviament.

**Falsa alarma resolta:** `course_change_event` ja té UUID_EVENT, SOURCE_ENROLLMENT_ID, STATUS i la resta de l'esquema de `CourseChangeRepository`; `course_change_event_legacy_20260915` preserva el model UUID_CHANGE antic. No afegir 14 camps del model antic al canònic.

**Dades fiscals:** 63.977 factures al SIF, totes `HISTORICAL/NO_VERIFACTU`, amb 63.977 línies i 77.390 relacions. GESTIO antiga té 64.472 files de factura i 64.458 claus documentals úniques. La conciliació per sèrie/any/ordre obté 63.959 claus coincidents, 499 claus només GESTIO (293 R i 206 A), 18 només SIF, 11 grups coincidents amb col·lisions i dos imports diferents. No són 499 INSERT autoritzats; el paquet privat genera CSV de revisió UC011 per document, sense reemissió fiscal, ni modificar factura, hash, fiscal_queue o fiscal_chain_state.

## INTRA_DEV: importació i RBAC normalitzat

17 taules existents (11 històriques + sis noves). L'export original amb dades aporta 1.896 files: **1.825 en vuit taules administratives**, **32 usuaris** i **39 params**; `motiu_canvi` té 0. Les tres taules descartades per acord són `apartats_`, `calendari_moduls`, `model_calendaris` (no importar).

El paquet privat implementa usuaris DEV amb `PASSWORD=''` (no copia contrasenyes reals), original de params separat i REVIEW_ONLY, i **737 relacions candidates de RBAC per rols verificats**: 54 usuaris, 596 apartats i 87 funcions de READ. S'han detectat nou camps d'ACL amb errors/rols desconeguts 10,11,12,72; el selector partial-known recupera 30 relacions segures addicionals respecte del primer candidat de 707, però **mai concedeix un rol inexistent**, ni activa el nou autoritzador. Les 87 relacions de funcionalitats continuen dependents de validar què significa READ. Ni el journal SIF ni les dues taules de notificacions poden omplir-se des d'aquest export sense dades d'esdeveniments autoritzats. Cinc CHECK candidats pendents de comprovació física.

## Lliuraments / condicions d'acceptació

- SQL d'esquema WEB a PR #1410. SQL canònics SIF sota `sif/database/migrations/`, no una còpia desordenada de 87 scripts.
- ZIP privat (fora de GitHub) amb 61+ fitxers de SQL/deltes, manifests, preflight/postflight i scripts de reconstrucció/auditoria. No publicar dades reals ni credencials a GitHub.
- **Pendent d'entorn:** MySQL 8 descartable + hashes del ledger + constraint/index preflight, proves de tipus, claus de les taules sense PK, prova E2E WEB → Redsys → SIF → factura/hash/PDF/QR/projecció, restriccions d'SMTP/AEAT i autorització de desplegament.
- **Pendent de decisió/comprovació individual:** 499 factures UC011, rols desconeguts, semantics de `funcionalitats.ROLS`, camps compartits divergents de WEB, historial sanititzat de `params`.
