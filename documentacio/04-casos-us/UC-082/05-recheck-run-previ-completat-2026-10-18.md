# UC-082 — Recheck exigeix lot anterior COMPLETED (18/10/2026)

**CORREGIT EN BRANCA #992, PROVAT LOCALMENT A NIVELL DE SERVEI, NO-GO GLOBAL.** Aquesta nota continua els dossiers 01–04, no els reemplaça. Main revisat abans d'aquesta continuació: `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`; reconsulta posterior: `59e0ef56ade92a3cc46469a287441e8de6736ce9`. No es pressuposa cap merge de #992, #918, #926 o #1027.

## Defecte de revalidació i correcció

**UC082-RECHECK-PREVIOUS-PARTIAL-01** s'havia detectat sobre #992@4b7e247e631d60553028d61a434d094bf7e798d8. `LegacyReconciliationBatchService::revalidate()` llegia el run anterior, validava scope/version/timestamps i creava un nou run; `LegacyReconciliationRunRepository::linkRevalidation()` exigia COMPLETED al run nou però no al precedent. Un run RUNNING podia haver materialitzat només 2/3 items; registrar-hi l'event UC082_RECHECK faria passar un inventari parcial per base de revalidació.

Aquesta correcció **es fa als fitxers propietaris de #992, no en una implementació competidora**:
- `sif/src/Service/LegacyReconciliationBatchService.php` blob `12cd4fdb297eb595ad9792a5aa441c20af46d3ac`: denega abans de preparar/capturar qualsevol nou run quan el precedent no és COMPLETED, codi `UC082_RECHECK_PREVIOUS_INCOMPLETE`.
- `sif/src/Repository/LegacyReconciliationRunRepository.php` blob `fe4f92dd5a41a0d4c86f55c54d92833a251d566f`: denega el mateix cas **sota locks** i dins de la transacció d'enllaç, fins i tot per invocació directa.
- `sif/tests/run-uc082-batch-no-db.php` blob `e107c33f53fee441eeb441c656356165f98785c7`: sis comprovacions noves sobre el runner amb PDO sintètic existent; **no executades en aquesta continuació**, mantenir-les com a pendents de prova, no atribuir PASS.
- `sif/tests/run-uc082-recheck-predecessor-pure.php` blob `3793302bb7c91d3ee7cabc80c73d05b2971eb47d`: suite focalitzada amb servei real i port/repo/planner sintètics; **2/2 PASS**. Amb run RUNNING, el planner no es crida i no s'obre ni s'enllaça cap altra execució; amb run COMPLETED, el recorregut de recheck continua i no hi ha reparació.

**Rutes i persistència:** la CLI `sif/scripts/reconcile-sif-legacy-batch.php recheck` continua essent privada i desactivada per defecte. La correcció s'aplica també a crides directes al repositori. Amb predecessor incomplet no hi ha noves files a reconciliation_run/item ni event `sif_audit_event.ACTION=UC082_RECHECK`. Els dos snapshots físics segueixen independents i les seves captures reals no s'han fet. No altera UC-053 RESOLVED, documents, operacions fiscals, notificacions, WEB ni taules.

## Regla econòmica i dependències revalidades

La decisió ratificada `DEC-UC082-REPARTIMENT-PER-ID-2026-10-18-01` és en la PR #1027 **encara no integrada a main**: `A_PAGAR` ja existeix per inscrit, `SUM(A_PAGAR)` per IDPAG és l'obligació comercial del PACK/GRUP i els cobraments confirmats es reparteixen en ordre ID ASC i amb fraccions cumulatives. Main ja conté el repartidor i els guards; no crear-ne un altre. La #918 té ara, **en branca**, un lector/verificador econòmic pur per una obligació compartida i una acció de preview read-only, amb 18+7 proves locals publicades als seus propis fitxers. Aquesta peça encara **no està connectada com a item de pla econòmic versionat dins #992**. No copiar el seu lector ni l'algoritme a #992; coordinar interfaces, completitud i tancament de sentinel a la PR propietària.

La conclusió del dossier 04 «recheck d'identitat amb evidència i UC-053 simple compatible» continua vigent per aquell head, mentre «manca l'algoritme de repartiment PACK/GRUP» queda **SUPERADA PER** el contracte original/canònic comprovat. No es declara financially_verified la família completa o la UC per tenir un EVIDENCE_CONSISTENT sobre un sol IDPAG.

## Proves i criteri de tancament

PHP 8.4.24 local: `php sif/tests/run-uc082-recheck-predecessor-pure.php` — **PASS 2/2, FAIL 0**, sobre la versió publicada exacta del servei, consulta i contracte real amb planner/store sintètics. `php -l` del test focalitzat: PASS. Evidència: [2026-10-18-recheck-predecessor-pure.txt](../../05-proves-i-evidencies/UC-082/2026-10-18-recheck-predecessor-pure.txt).

**Revisió estàtica, no prova:** codi de repositori SQL, 6 assercions noves del runner gran, PRs i dossier. **NO EXECUTAT:** runner batch gran, MySQL/InnoDB, concurrència entre dos processos, HMAC/sessió/CSRF, dues BDs DEV/PRE, CI/global/E2E i hosting. Les verificacions d'entorn expressament ajornades continuen ajornades.

**Pendents de codi:** integrar la lectura econòmica UC-053 amb el diagnòstic persistit UC-082, estat de revisió i histories especials sense reescriure V1/V2; avisos UC-081, dependències #918/#926/#903/#946; compatibilitat amb main mòbil i proves SQL. **Cap merge, desplegament, FTP, migració o flag realitzat**. UC-082 continua PARCIAL / NO-GO.
