# UC-082 — Consum de UC-053/#918 i #1027 dins el lot UUID_RUN (18/10/2026)

**REGLA EXPRESSAMENT INDICADA PER LA RESPONSABLE:** la PR #992 ha de consumir les comprovacions econòmiques de la #918 i la cobertura de la #1027, i associar-ne el resultat al UUID_RUN correcte. No és una autorització de merge, de pagament, de canvi fiscal, de migració ni de desplegament.

**ESTAT:** IMPLEMENTAT en branca #992 / PROVAT amb dobles locals / VERIFICACIÓ D'ENTORN PENDENT / NO-GO UC-082 global.

## Fonts i propietats

- Main base consultat: 2d5d100555bb26e1e9e84a96ce5d5136bb31c919. #992 revisada inicialment a 9dc911ed87ff75d72165596f442a6e9c2bb04e56, amb RunRepository, BatchPlan, QueryService i CLI.
- #918 (OPEN/DRAFT): LegacySharedEnrollmentEconomicVerifier (blob b41029c92b9806b8e57e12a77fd2bd6124e4e99c) i PdoLegacySharedEnrollmentEconomicSource (blob f39b3c5aa608b54544cfd9df325d57e50e36de97). Comparades al head posterior 3cc5db9a261bd50de21d6a2da4a9cc72f4d12900: contractes preservats.
- #1027 (OPEN/DRAFT): LegacyReconciliationEconomicCoverageGate (blob ed46d320a1384f315f9345a9dac9034c94a3acd4), només comprovació de cobertura. La regla de repartiment per ID ASC i A_PAGAR per inscrit és la DEC-UC082-REPARTIMENT-PER-ID-2026-10-18-01, encara només documentada en #1027.
- El SIF és l'autoritat dels moviments confirmats. WEB.PAGAMENT només és una projecció històrica. No hi ha snapshot atòmic conjunt de SIF i WEB.

## Recorregut real del nou connector

1. La CLI privada de #992 admet economic-review UUID_RUN scope-families.json. Exigeix actor TECHNICAL_RECONCILER, entorn development/preproduction, parelles físiques SIF/WEB vàlides i el flag privat existent SIF_UC082_ENABLED. Entrada JSON estricta: scope_ids és la llista canònica ordenada; families és una llista de GRUP/PACK amb source_type, idpag, uuid_operation, required_uuid_payment. No s'accepten proves econòmiques, imports, diners ni rols proporcionats per l'usuari. Si les dependències #918/#1027 no estan instal·lades, falla tancat abans de PDO.
2. LegacyReconciliationEconomicRunService recupera el UUID_RUN real amb el QueryService de #992, valida COMPLETED, inventari UC082-IDENTITY-V2 FULL i coincidència de scope_hash de tots els inscrits, entorn i clau del lot.
3. El servidor invoca el lector PdoLegacySharedEnrollmentEconomicSource de #918 en READ ONLY per ambdues fonts i el seu LegacySharedEnrollmentEconomicVerifier, sense passar un preview lliurat des de navegador o fitxer extern.
4. El gate LegacyReconciliationEconomicCoverageGate de #1027 compara cobertura completa dels IDs, imports per inscripció i evidència posterior de les dues captures, incloent-hi absències i duplicats.
5. LegacyReconciliationEconomicEvidenceRepository reconsulta el lot de la BD SIF sota FOR UPDATE, compara STATUS, INPUT_HASH de la fila, plan_hash, scope_hash, SHA de les dues captures i la sentinella ECONOMIC_SCOPE_NOT_VERIFIED=PENDING. Només afegeix l'esdeveniment tècnic UC082_ECONOMIC_REVIEW a sif_audit_event, amb RESOURCE_TYPE=RECONCILIATION_RUN i RESOURCE_ID igual al UUID_RUN original.
6. L'esdeveniment manté hashes dels previews del servidor i els identificadors congelats de la captura, codi/resultat i comptadors. No desa les files WEB, DNIs, correus ni càrrecs detallats. El mateix hash de prova reutilitza l'UUID_EVENT original sota lock; una fallada fa rollback. Cap UPDATE de factura, pagaments, WEB, reconciliation_run/items o resolució UC-053.
7. LegacyReconciliationRunRepository afegeix a la consulta de status economic_reviews (darrers 20) i more_economic_reviews. El panell informa del nombre d'observacions econòmiques del UUID_RUN, mantenint el missatge de revisió pendent.

**Estats:** l'èxit només pot ser COVERAGE_PRESENT_FOR_SUPERVISED_REVIEW i mai financially_verified_globally, can_resolve_economic_sentinel o uc082_complete. En una discrepància, REVIEW_REQUIRED amb codi; el fet de registrar la comprovació no repara dades ni resol la incidència. proof_source_authenticated=false continua explícit; el preview s'origina en el procés privat però no és una prova d'atomicitat transhost ni de correcció històrica global.

## Contractes tècnics i recuperació

- Comandament preparat: php sif/scripts/reconcile-sif-legacy-batch.php economic-review UUID_RUN scope-families.json
- Només CLI privat; no s'afegeix cap POST públic que executi la revisió. Exit 3 de diagnòstic, mai GO; arguments/config/rol/entorn/dependència incorrectes denegats abans de moviments econòmics.
- Si la BD WEB no està disponible, no es registra una prova inventada. Si un resultat és parcial, pot registrar-se una observació REVIEW_REQUIRED sense reparar ni tancar la sentinella.
- Si una prova de lectura canvia abans de la persistència, els locks validen la identitat i estat del lot; no certifiquen cap punt temporal únic de dues BDs.
- Si falla l'event d'auditoria, l'operació falla amb rollback. Un replay idèntic és idempotent; un nou instant de lectura pot tenir un hash d'evidència diferent i generar un nou event legítim.
- El resultat no és una signatura fiscal ni una prova E2E d'execució de cobrament. No es crida a cap servei mutador de #903/#946.

## Matriu de fitxers

| Ruta #992 | Acció | Naturalesa |
| --- | --- | --- |
| sif/src/Service/LegacyReconciliationEconomicRunService.php | NOVA | Orquestració controlada, UUID_RUN congelat |
| sif/src/Repository/LegacyReconciliationEconomicEvidenceRepository.php | NOVA | Append-only sif_audit_event, idempotència, verificació sota lock |
| sif/scripts/reconcile-sif-legacy-batch.php | ADAPTADA | Comandament privat economic-review |
| sif/src/Repository/LegacyReconciliationRunRepository.php | ADAPTADA | Lectura de l'historial per mateix UUID_RUN |
| sif/public/sif/reconciliacio/app.js | ADAPTADA | Informació segura i NO-GO al panell |
| sif/tests/run-uc082-batch-no-db.php | ADAPTADA | Separa fake UC082_RECHECK i events econòmics |
| sif/tests/run-uc082-economic-link-no-db.php | NOVA | 10 casos d'orquestració amb dobles externs |
| sif/tests/run-uc082-economic-evidence-pdo-doubles.php | NOVA | 7 casos de repositori amb PDO simulat |

Les implementacions reals de #918/#1027 no s'han copiat ni modificat en aquesta PR. original i codi-drive són comparació històrica intacta.

## Proves i límits

PHP 8.4.24 local amb classes del connector real: servei + dobles externs **10 PASS / 0 FAIL**, repositori + PDO simulat **7 PASS / 0 FAIL**, sintaxi dels dos serveis nous **2 PASS / 0 FAIL**. Les suites prèvies de #918 i #1027 ja tenen evidències en els seus fronts; no comptar-les com a verificació SQL real d'aquesta integració.

**PENDENT DE VERIFICAR:** MySQL/InnoDB, concurrència i locks amb dues sessions, parell DEV/PRE real, composició dels tres caps #992/#918/#1027, ACL efectiva i secrets de l'entorn, HMAC/sessió/CSRF de consulta, navegador Chromium, CI global i E2E amb fonts sintètiques autoritzades. Els casos amb refunds, traspassos, rectificatives, múltiples factures i famílies transformades continuen REVIEW_REQUIRED, a l'espera de les seves comprovacions i decisions fiscals.

**Cap merge a main, cap DDL aplicat, cap FTP, desplegament, flags o pagaments. UC-082 global: PARCIAL / NO-GO.**

## Continuació 18/10 — protecció de replay i integritat de l'històric

**IMPLEMENTAT EN BRANCA #992 / NO EXECUTAT SOBRE MYSQL.** El repositori d'auditoria econòmica reutilitzava un esdeveniment quan el UUID_RUN i l'AFTER_HASH eren iguals, sense revalidar-ne completament el CHANGESET_JSON i el BEFORE_HASH. Això podia acceptar un esdeveniment previ alterat. L'històric de consulta tampoc comparava tots els camps amb el resum congelat del lot.

**Corregit en codi:** la reutilització comprova UUID_RUN, plan_hash, scope_hash, input_hash, els SHA-256 de SIF i WEB, nombre de previews, estat/codi i flags de NO-GO; si el registre no concorda, UC082_ECONOMIC_EXISTING_EVIDENCE_CONFLICT amb rollback. La consulta d'històric compara els mateixos camps, el BEFORE_HASH, REASON_CODE i RESULT amb SUMMARY_JSON del mateix lot; en cas de corrupció, UC082_ECONOMIC_HISTORY_CORRUPTED, mai una conciliació satisfactòria. La persistència també valida format de versió, imports de prova no inclosos, identificadors de famílies, UUIDs i longitud del codi. Només es grava auditoria tècnica, mai pagaments, factures o resolucions.

**Proves escrites:** set casos negatius afegits a sif/tests/run-uc082-economic-evidence-pdo-doubles.php (paquets falsificats, replays amb scope/input hash canviats, històric amb pla, BEFORE_HASH i codi alterats). Les proves noves estan VERSIONADES però **NO EXECUTADES encara** en aquesta continuació. No s'atribueix PASS al head nou pel resultat previ de 7/7.

**CI nova:** .github/workflows/uc082-economic-review-offline.yml (lint PHP i dues suites sintètiques). GitHub run 39148883169: completed/failure, job 117738261950 amb steps=[] (cap pas PHP executat). No indica cap regressió reproduïda ni cap PASS; queda com **NO EXECUTAT FUNCIONALMENT**.

Segueixen pendents la composició real dels tres fronts #992/#918/#1027, proves MySQL amb dos processos i locks, verificació efectiva d'ACL/HMAC/CSRF/HTTP i dades sintètiques d'entorn. L'esdeveniment no és signatura d'integritat global, no resol la sentinella i no tanca UC-081. Cap merge, DDL, FTP, desplegament ni flags activats.
