> **Continuació 20/10/2026 — SUPERADA PER acotada:** el gate ja no compara proofs amb l'inici de les captures d'identitat. Llegir [09 — posterioritat després de dues lectures finalitzades](09-posterioritat-economica-despres-captures-2026-10-20.md). La resta d'aquest dossier conserva el seu valor històric i les seves evidències originals.\n\n# UC-082 — cobertura econòmica per lots (18/10/2026)

**IMPLEMENTAT EN BRANCA #1027 / PROVAT SINTÈTICAMENT / NO-GO GLOBAL.** No es crea un segon repartidor, inspector UC-053, motor UC-082, reparador fiscal ni mutador WEB. Cap merge, desplegament, FTP, DDL o activació de flags.

## Fonts i SHA fixats

- Main reconsultat: f6bb6fc926494f4ce4bb77bff9c37a749f186116. La #1027 deriva de main anterior i encara no està reconciliada amb tota l'evolució de main.
- PR #992 (OPEN/DRAFT) head eee554dcd4680e009a7c9c343bed34aec9505451. LegacyReconciliationBatchService.php blob 12cd4fdb297eb595ad9792a5aa441c20af46d3ac i LegacyReconciliationRunRepository.php blob fe4f92dd5a41a0d4c86f55c54d92833a251d566f. Ja impedeixen revalidar si el run anterior està RUNNING. **SUPERADA PER aquest head** la detecció anterior UC082-RECHECK-PREVIOUS-PARTIAL-01.
- PR #918 (OPEN/DRAFT) head f0d4dbf7351f0854e134366e182b3b2e16de92db. LegacySharedEnrollmentEconomicVerifier.php blob b41029c92b9806b8e57e12a77fd2bd6124e4e99c i PdoLegacySharedEnrollmentEconomicSource.php blob f39b3c5aa608b54544cfd9df325d57e50e36de97. Verificador de només lectura PACK/GRUP, no integrat.
- A main: GroupPaymentAllocationPlanner.php blob f68b507afe64b0cf991944999ed808514d5600b1 i SharedReceiptLegacyLedgerPolicy.php blob 779eed96bd87e5df9c6475197eecce4a095f9652. El repartiment per ID ascendent ja està codificat: no duplicar.
- Decisions: AGENTS.md, registre-decisions, DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-01/02/03/05 i DEC-UC082-REPARTIMENT-PER-ID-2026-10-18-01 (documentada en #1027, no integrada a main).

## Increment nou i recorregut

La classe sif/src/Service/LegacyReconciliationEconomicCoverageGate.php és un **agregador pur de cobertura**, que rep tres dades: el resultat congelat de consulta del run UC-082 de #992, els IDs complets del seu scope i les respostes read-only del preview_shared_economic de #918.

1. Exigeix run COMPLETED, versió UC082-IDENTITY-V2, inventari FULL, resum IDENTITY_ONLY i sentinel ECONOMIC_SCOPE_NOT_VERIFIED=PENDING. No modifica snapshots ni hashes.
2. Recalcula la clau de scope de #992 a partir de la llista de IDs canònics ordenats i en compara el SHA-256. Fonts SIF/WEB amb descriptors i captures temporals vàlids.
3. Exigeix que les evidències read-only comencin després de les dues captures. Això no prova atomicitat entre hosts ni autenticitat criptogràfica.
4. Cada família PACK/GRUP i el seu IDPAG han de ser únics. Cada ID del run ha d'aparèixer exactament una vegada en una evidència consistent. No admet inscrits aliens, duplicats, ordre alterat o cap fila omesa.
5. Contrasta A_PAGAR, sif_paid, web_paid, pending i paid_total en cèntims exactes, sense aplicar novament pagaments ni inventar una distribució alternativa. Un REVIEW_REQUIRED individual impedeix acceptar el conjunt.

Si tot el scope té previsualitzacions consistents, retorna COVERAGE_PRESENT_FOR_SUPERVISED_REVIEW. Si no, REVIEW_REQUIRED tipificat. **En ambdós casos els camps uc082_complete, financially_verified_globally, can_resolve_economic_sentinel i proof_source_authenticated són FALSE**; writes_any_database és FALSE. El nivell de prova és UNATTESTED_ADVISORY_COMPARISON, mai una autorització econòmica o fiscal. El gate no crea cap event, worker, endpoint, rebut, factura, resolució, correu ni registre de BD.

## Proves executades

PHP 8.4.24, còpia dirigida amb els blobs exactes del verificador UC-053 de #918 i les polítiques reals de main; el run #992 és **sintètic amb la forma contractual real**, no una transacció SQL de #992.

- **22 PASS / 0 FAIL** al nou test sif/tests/run-uc082-economic-scope-coverage-no-db.php: 3 inscrits amb quotes diferents 80/70/50 i pagament 110, dues famílies, run RUNNING, V1, sentinel absent/resolt, hash/scope diferent, timestamps obsolets o impossibles, prova incompleta, IDPAG duplicat, ID estranger/omès, ordre incorrecte, un cèntim alterat, float no admès i desquadrament de totals.
- **2/2 php -l PASS** (classe i test nous).
- #918: verificador econòmic **18 PASS / 0 FAIL** i font PDO amb doubles **7 PASS / 0 FAIL** (codi exacte publicat a la seva PR).
- #1027, prova independent sif/tests/run-uc082-recheck-predecessor-pure.php contra el servei exacte de #992: regressió del predecessor **2 PASS / 0 FAIL** amb planner/store falsos (blob de la prova 3793302bb7c91d3ee7cabc80c73d05b2971eb47d).
- Blobs publicats i provats localment: gate ed46d320a1384f315f9345a9dac9034c94a3acd4; test 2e94da2885c5a7c9c743682fcbdea365231e8e18.

Reproducció sobre còpia amb dependències de #918 materialitzades:

    php sif/tests/run-uc082-economic-scope-coverage-no-db.php

Sense #918 la prova no ha de ser comptada PASS; no s'atribueix cap resultat a CI.

**NO EXECUTAT:** MySQL, dues fonts reals, cursors autenticats, concurrència, SQL real de #992 combinat amb #918, cap HTTP/HMAC/sessió/CSRF, navegador, SMTP, Redsys/AEAT/PDF, lifecycle complex, PRE/PROD, E2E ni hosting. Respectades les verificacions d'entorn ajornades.

## Propietat i pendents

La peça nova i el test són propietat de #1027; no es modifiquen els fitxers de #992 (lots, API, repositori) ni #918 (lector/verificador econòmic/CLI), ni els de #903 (projector monetari) o #946 (recuperació postcommit). Els scripts originals GRUP sense ORDER BY i PACK per A_PAGAR DESC es conserven com a històric substituït per la regla ID ASC.

Pendent UC-082: encaixar aquest contracte de lectura amb el resultat real del run, **autenticar i persistir durablement la procedència de les evidències**, tractar famílies compartides/transformades, canvis/baixes/devolucions i múltiples factures, decidir i auditar resolucions UC-053/UC-081, verificar configuració de BD, permisos, errors/recovery i entorns. El sentinel no es pot retirar només per les previsualitzacions. **UC-082 global PARCIAL / NO-GO**.


## CLI de diagnòstic offline independent (18/10, continuació)

Fitxer nou: sif/scripts/inspect-uc082-economic-coverage.php (blob Git fab22bc1e0e71ac05da9a94b649e48bb4b5d6083).

Rep per STDIN un únic objecte JSON de màxim 1 MB amb exactament aquests camps: run (projecció de consulta del lot UC-082), scope_ids (tots els IDs d'inscripció ordenats i canònics de la captura) i proofs (llista de resultats read-only de preview_shared_economic d'UC-053). No obre PDO, no llegeix configuració privada i no executa codi fiscal, worker, notificació o endpoint. No accepta --apply ni cap altre argument.

Invocació sobre un paquet **privat i sintetitzat o autoritzat** (mai pujar dades personals o secrets a Git):

    php sif/scripts/inspect-uc082-economic-coverage.php < paquet-privat.json

Codi de sortida **3 sempre** en un diagnòstic processat, inclòs COVERAGE_PRESENT_FOR_SUPERVISED_REVIEW; codi **2** quan els arguments o el JSON són invàlids o fora de límit. Cap codi 0/GO. Els errors no mostren ni el contingut del paquet ni dades de connexió. La resposta positiva és **un avís de cobertura consultiva**, mai una prova autenticada, persisted/RESOLVED o un tancament de l'incident.

Test nou sif/tests/Contract/uc082_economic_coverage_cli_test.py (blob Git ca3e44c19f5250fd86ff6d317cf5faf0a510232a): **11 PASS / 0 FAIL** amb PHP 8.4.24 i Python local, inclou entrada correcta sense GO, llista d'inscrits incompleta, hash alterat, preview obsolet, JSON invàlid o massa llarg, camps extra/absents, array root, input buit i rebuig de --apply. python -m py_compile PASS i php -l de la CLI PASS.

No s'ha executat una cadena real que obtingui els tres components de dues BD ni autenticació d'evidència. Això requereix decidir i integrar el consumidor al front propietari #992; la CLI no ho substitueix. Proves i sortides exactes a documentacio/05-proves-i-evidencies/UC-082/2026-10-18-economic-scope-gate-offline.txt.
