# UC-011 · Dossier 49 — Hash de projecció no és validació de privacitat interna

**Data:** 30/10/2026 · **Owner funcional:** PR #870 · **Consumidor staged:** PR #1440 (base #1432) · **Transport C26:** PR #1410 · **Estat:** NO-GO; sense dades reals modificades.

## Troballa

`HistoricalStudentPrivateBatchPairPublisher::assertRecords()` ja exigia `contract`, `read_only=true`, `fully_reconciled=false`, saldo autoritatiu `null`, col·leccions de les formes principals i un `projection_sha256` coherent. Però `enrollments`, `totals`, `events`, `events.reference` i `issues` no estaven subjectes a una llista de camps interns admesos. Un productor erroni o manipulat podia afegir-hi un camp personal, recalcular el hash i superar el validador. Un digest SHA-256 sense autenticació externa **no certifica la semàntica ni la confidencialitat del contingut**.

Aquesta és una vulnerabilitat potencial del **read-model privat**, no prova que ja existeixin lots exposats ni que s'hagin atribuït malament pagaments.

## Canvi implementat al propietari #870

El mateix publicador, sense crear-ne una segona versió, crida ara `assertProjectionChildren()` abans d'acceptar el hash de projecció. Es verifiquen allowlists i tipus dels camps interns d'inscripcions, imports, llistes d'UUID, esdeveniments, referències i incidències; es rebutgen camps no aprovats, inclosos DNI, correu o nom dins objectes interns.

- Publicador owner actual: Git blob `9ee246b45c9692d484b02efa7879f087195d0b6c` (anterior `d4e1fbff151e0eda90a9d065d894b173bf2a2e6d`).
- Suite owner: `sif/tests/run-uc011-private-batch-pair-no-db.php`, Git blob `d9795bc55a6d507f9b10fdfaa60ad1af5afa7f34`; **44 casos definits** (37 anteriors + sis regressions negatives amb hashes recalculats + una projecció completa vàlida).
- **PENDENT:** execució efectiva de les 44 proves PHP i validació del motor real. No qualificar aquest increment com a PASS ni autoritzar publicació.

La suite existent conserva el cas de projecció mínima històrica, i el cas positiu nou comprova un registre complet sense camps personals arbitraris. Cal verificar-lo al checkout exacte abans d'acceptar el canvi.

## Contractes congelats, pins i bloqueig de promoció

El contracte `UC011-HISTORY-EXPORTS-V1` de C26 fixa `owner_ref=a44e77e602fb504f48c7b53840cecdf40a099a18`, amb `git_blob=d4e1fbff151e0eda90a9d065d894b173bf2a2e6d` i SHA-256 raw `67111f01674429e04b8c7e51e860c2de5d987e79a5f237b15cd815a74b4014de` per al publicador. **Aquest contracte continua vàlid i immutable respecte del ref que documenta**.

El HEAD actual del propietari #870 conté en canvi el blob nou `9ee246b45c9692d484b02efa7879f087195d0b6c`, amb SHA-256 raw `983b006b2fedca37321320e69c3537bf642a634db210f322f03de5a00c74a7ad`. El digest nou s'ha calculat des dels bytes del connector GitHub amb un algoritme SHA-256 contrastat prèviament contra el digest original conegut.

**La PR #1440 NO incorpora encara aquest canvi.** L'intent de sincronització ha estat bloquejat per un control de l'eina. No s'ha insistit en una via alternativa, no s'ha avançat el ref de #1440 i no s'ha sobreescrit el manifest C26. Els seus set runners continuen referits a les fonts antigues, i el runner agregat encara fixa el blob original de publicador. **No fusionar #1440 ni autoritzar lot privat** fins a promoció autoritzada, test de compatibilitat i revisió explícita de pins.

## Criteris de sortida

1. Conservar C26 històric, i aprovar una versió diferenciada del contracte de runtime si es promociona el nou publicador.
2. Incorporar a #1440 exactament el blob del propietari, amb el test de 44 casos i el runner agregat/pins actualitzats, després de resoldre l'accés de l'eina.
3. Executar el test oficial de 44 casos i les altres quatre suites de read-model; confirmar que una projecció real de `HistoricalStudentEconomicReconstructor` supera l'esquema tancat.
4. Validar directoris privats, read-model, origen consistent i publicació/replay, i després MySQL8 sobre còpia descartable.
5. Completar revisions documentals fiscals i personals de 293 R, 81 A no-SL, 49 cobraments, cinc dates i 81 files d'identitat no qualificada; les 121 A-SL continuen excloses.

**Cap DDL/DML real, cap factura, CHARGE, modificació d'identitat, ledger, AEAT, FTP, desplegament ni merge a main.**
