# UC-082 — porta estàtica del candidat i dependències concurrents (16/10/2026)

**Continuació 18/10/2026 — regla comercial ratificada.** [DEC-UC082-REPARTIMENT-PER-ID-2026-10-18-01](../../../00-control/01-governanca/DEC-UC082-REPARTIMENT-PER-ID-2026-10-18-01.md) corregeix una lectura incompleta de la dependència econòmica: **no manca l'algoritme de repartiment de PACK/GRUP**. A `main` ja existeixen planners/guards que imputen cèntims en ordre d'`inscripcions.ID ASC`; el pendent propi d'UC-082 és obtenir, correlacionar i confrontar **en mode només lectura** les dades econòmiques autoritatives de SIF amb `A_PAGAR`, `PAGAMENT` i estat WEB, més les resolucions d'UC-053 i els històrics transformats. La fotografia d'aquest dossier del 16/10 es preserva, però qualsevol inferència anterior «cal construir un repartidor» queda **SUPERADA PER** la decisió ratificada.

**Fonts originals inspeccionades:** `original/web/DescompteGrup.php` fixa el preu per inscrit des dels trams de `descomptes_grup` i el registra a `A_PAGAR` amb `IDPAG` compartit; `PagamentGrupAutomatic.php` suma les quotes per `IDPAG`; `realitzaPagamentGrupAutomatic.php` fa emplenament seqüencial però sense `ORDER BY`; `realitzaPagamentPackAutomatic.php` reparteix per `A_PAGAR DESC`. La instrucció actual estableix ordre numèric `ID ASC` per a tots dos. Les dues branques parcials antigues poden oblidar el pagament previ en una assignació, per la qual cosa **no s'han de restaurar**. Blobs i línies exactes a la decisió.

**PARCIAL · NO-GO.** Increment independent sobre main d86dbe48e24dc3156296b071f99cc0354ad4f418. No integra PR alienes, no executa batches ni reparacions i no autoritza merge, DDL, FTP, desplegament, secrets o flags. La presència de fitxers mai prova el recorregut ni la seva idoneïtat econòmica.

## Fonts i decisions revalidades

- Llegits AGENTS.md (blob c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3), README arrel, documentacio/README.md, sif/README.md, sif/config/ENVIRONMENTS.md i plantilla de PR.
- Consultats 00-control/01-governanca/registre-decisions.md, PROTOCOL-DECISIONS-2026-10-11.md (DEC-GOV-2026-10-11-01), DECISIONS-FRACCIONAMENT-2026-10-11.md (DEC-FRAC-2026-10-11-01/02/05). No equivaler IDPAG compartit amb pagament individual ni inventar reparació fiscal automàtica.
- Fitxa històrica documentacio-pendent-validacio/06-fitxes-funcionals/uc-082.md, blob 1e103f7142d8e88eac9642c1ce682ac68de1c4e0; UML 07-uml-integrat/uc-082-reconciliar-sif-bd-llegada.md, blob a071a07de458833fff8cafb03738a4b54d8fc964. Disseny contrastat, sense promoció literal.
- PR #992, head 4b7e247e631d60553028d61a434d094bf7e798d8: motor de lots, captura, consulta, recheck, API/panell i dossiers 01–04. PR #926, head c6ebaaa49a3158c29a49a6f3156fe6d5890ec281: identitat temporal i offline. PR #918, head 83c09190fd998131f7d7dea368efbc1c64392b7c: diagnòstic i resolució individual UC-053. Totes obertes i DRAFT en aquest tall; #946, #903, #920, #980, #916 i #997 tenen altres propietaris.

## Recorregut real, errors i recuperació

A main hi ha LegacySyncService i LegacySyncRepository per a la projecció operativa posterior al commit SIF, WebInvoiceRelationWriter i el seu outbox, el reconciliador TPV separat, el model versionat de reconciliation_run/item i sif_audit_event. **No** hi ha implementació integrada del motor de reconciliació global UC-082.

La candidata #992 proposa captures acotades sif_dev/web_dev o sif_pre/web_pre, RunIdentity #926, inspector #918, run/items persistents i incidència UC-081 amb journal, represa sense duplicacions ni pèrdua de RESOLVED, consulta autoritzada i recheck amb dues captures posteriors. Un run COMPLETED només vol dir que s'ha registrat l'inventari, no que estigui conciliat; ECONOMIC_SCOPE_NOT_VERIFIED continua vigent. El camí UC-053 pot recuperar un resum simple a través de #946 amb precondicions. No crea CHARGE, REFUND, factura, PDF/XML o registre AEAT, ni envia correus.

Un error després del commit WEB exigeix recuperació de la projecció existent; una fallada entre items del lot exigeix reprendre el mateix run sota lock i comparar-ne els hashes. Un error entre un recheck nou COMPLETED i l'enllaç d'auditoria ha de permetre registrar posteriorment l'enllaç sense tornar a capturar ni reparar el lot anterior. Els dos hosts no comparteixen una transacció.

## Matriu de procedència i classificació

| Família o ruta | Classificació | Evidència i límit |
| --- | --- | --- |
| sif/src/Service/LegacySyncService.php i sif/src/Repository/LegacySyncRepository.php | Ja consolidats parcialment | Main blobs 3e01a8825cdf8a112e970a2f8e08b65e86dfcd07 i 050ebcdca74bce47325087e8c79c947176bea3ed; #946 propietari de correccions postcommit |
| sif/src/Service/WebInvoiceRelationWriter.php, outbox i bridge | Ja consolidats | Writer a4ab7ac4f00ad2caf1fa4a15f59306298d207fbf, outbox bd1889f6c2ac80f22ec59b5099a2f256e1af6f08; no prova atribució per inscrit |
| GroupPaymentAllocationPlanner, GroupConfirmedReceiptFundAttributionService i SharedEnrollmentOrderedNetSharePlanner/guards | **Ja consolidats a main** com a regles de repartiment | ID_INSC ascendent, imports en cèntims, delta abans/després i invariants per cobertura SIF; **no** són per si mateixos un exportador read-only per UC-082 |
| sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql | Consolidat com a DDL, estat físic pendent | Blob 7853919c63bbe39d712ffb715c89f1283badbdd9; cap migració aplicada per aquest lot |
| sif/tools/uc082/RunIdentity.php i dossier README | Pendent de promoció, propietari #926 | Més de 6 decimals rebutjats al head revisat; no duplicar |
| LegacyDivergenceSnapshotInspector, SifLegacyReconciliationService i PdoLegacyDivergenceStore | Pendent de promoció, propietari #918 | Comparació individual i retorn acotat, no conciliació universal de famílies compartides |
| LegacyReconciliationBatchPlan/BatchService/RunRepository/SnapshotCapture/QueryService, CLI i /api/reconciliation/legacy-batch.php, /sif/reconciliacio/ | Pendent de promoció, propietari #992 | Cap fitxer propietari editat en aquest increment |
| codi-drive/intranet-actual/facturacio-comprovar-idpags.php i JS; original/intranet | Substituït per la frontera nova per a UC-082 | PHP amb blob igual 9a0a9f18b64cb6b74755f69ece102f19aa5a06a9; JS igual ba39e4dedfed02de02c245ab5e6d0f73b72dead5; carcassa de navegació i rutes PROD, no motor SIF–WEB |
| sif/src/Service/Uc082CandidateInventoryGate.php | Nou i independent | Inventari de 20 rutes fixes agrupades per PR, SHA-256, rebutja fitxers buits i symlinks, sense executar-los |
| sif/scripts/inspect-uc082-candidate.php | Nou i independent | CLI offline, mai carrega PDO/config, exit 3 permanent NO-GO |
| sif/tests/run-uc082-inventory-gate-no-db.php | Nou i independent | Fixtures efímeres, verificació de casos negatius, presència, hashes i no-GO |

No editar original ni codi-drive; una diferència no implica un error de promoció. Les fotografies dels dossiers previs es conserven: SUPERADA PER únicament quan s'indica explícitament que la branca candidata ha avançat, mai com a integració a main.

## Defecte a #992, propietari notificat (NO duplicar)

**UC082-RECHECK-PREVIOUS-PARTIAL-01. Revisió estàtica; test executable NO EXECUTAT.** LegacyReconciliationBatchService::revalidate llegeix l'antic run i comprova abast, versió i dates sense exigir que tingui STATUS=COMPLETED. LegacyReconciliationRunRepository::linkRevalidation exigeix COMPLETED per al nou run, però no per a l'anterior. Pot deixar un event UC082_RECHECK referenciat a un inventari antic RUNNING i parcial.

**Prova exigida a #992:** crear l'antic run RUNNING després de 2/3 items, un de nou COMPLETED amb dues captures posteriors; tant el servei com l'enllaç directe han de rebutjar-ho i no generar cap UC082_RECHECK. Completar l'antic, revalidar i repetir han de produir un únic event idempotent. Correcció reservada als fitxers i tests de #992; no s'obre un segon motor.

## Proves i límits exactes

Executades localment amb PHP 8.4.24 sobre els tres fitxers nous d'aquest lot:
- PASS: 3/3 comprovacions php -l.
- PASS: 11 assercions sintètiques (mancança, NO-GO, evidència SHA, complet però no funcional, buit, symlink final/intermedi, root incorrecta).
- PASS per comportament de seguretat esperat: el CLI retorna exit 3, go=false i uc082_complete=false; en l'arbre aïllat de prova informa 20 dependències absents, **no és un recompte verificat d'un checkout integrat**.
- Revisió estàtica: main, PR i blobs esmentats, no prova funcional.

NO EXECUTAT en aquesta passada: suites actuals de #992/#918/#926, MySQL/InnoDB, concurrència real, sessions/HMAC/CSRF positius, dues BDs, HTTP, navegador Chromium, SMTP/avisos, Redsys/AEAT/PDF, CI o E2E DEV/PRE/PROD. Els PASS que consten als altres dossiers són evidències dels seus heads i entorns, no noves execucions nostres.

**Pendent real de codi i decisions:** integrar en el diagnòstic UC-082 una lectura de verificació econòmica per inscrit basant-se en el **repartiment per ID ja implementat a main**, comprovant quotes comercials A_PAGAR, imports SIF confirmats, historial de fons, canvis/baixes, múltiples factures i relacions compartides/transformades; derivar i registrar conflictes via UC-053/UC-081, #903/#946 i avisos. No duplicar el repartidor ni convertir el pagament projectat de WEB en ingrés verificat. **Pendent d'entorn:** credencials per BD diferents, esquemes físics i permisos, InnoDB i locks, timestamps de dues fonts, flags/rols privats, proves de fallada i recuperació. No convertir una porta estàtica en qualificació global ni en autorització de desplegament.
