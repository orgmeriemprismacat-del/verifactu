# UC-051 — Criteris d'acceptació, matriu de proves i registres d'evidència

**Tall de codi:** \`main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7\`; **data:** 29/10/2026. Document preparat a [PR #1421](https://github.com/orgmeriemprismacat-del/verifactu/pull/1421), **sense execució de proves en aquesta continuació**.

Enllaços: [especificació funcional i contracte HTTP](2026-10-29-especificacio-funcional-i-contracte-http.md), [UML vigent candidat](2026-10-29-uml-contrastat-post-uc086.md), [auditoria de traçabilitat](2026-10-29-auditoria-documental-traçabilitat-post-uc086.md), [seguiment QA #1085](https://github.com/orgmeriemprismacat-del/verifactu/issues/1085).

## 1. Contracte d'interpretació dels resultats

- **CODI INSPECCIONAT:** la ruta/mètode existeix i s'ha llegit a GitHub a l'SHA indicat. No es dedueix un PASS.
- **TEST PRESENT:** fitxer o mètode de test comprovat a l'arbre; no és prova d'execució.
- **PASS HISTÒRIC:** execució anterior amb runtime i blobs concrets, no extrapolable a un nou SHA de components modificats.
- **NO EXECUTAT / NO ACREDITAT:** manca evidència de l'execució actual del circuit. No equival a test fallat.
- **FAIL:** resultat efectivament executat amb fallada. No atribuir FAIL de GitHub Actions amb jobs sense passos a una fallada PHP.
- **NO APLICABLE:** comprovació que pertany a un productor/worker fiscal fora d'UC-051; s'enllaça a la UC propietària.

**Evidències conegudes de UC-051:**
- [17/10: 8 runners PHP 8.4.24, 120/120 PASS i 17/17 blobs](evidencia-php-8-runners-2026-10-17.json), sobre el codi d'aquell tall, **no** sobre tots els blobs del 29/10.
- [#1158](https://github.com/orgmeriemprismacat-del/verifactu/pull/1158): 25/25 PASS en 2 runners segons evidència declarada, **PR OPEN** i sobre un tall del 18/10; no confondre amb main.
- Els 4 grups de tests MySQL del llançador \`run-redsys-callback-review-tests.php\` **existeixen**; aquesta auditoria no els ha executat.
- \`run-uc051-offline.php\` avui llança **9 subprocessos**: vuit \`run-uc051-*.php\` i \`run-uc063-offline.php\`. Els 120 PASS històrics són de **8**, no de 9. Tampoc s'ha executat el llançador de nou subprocessos ara.
- \`run-uc051-release-manifest-contract.php\` és **read-only**, verifica quatre rutes obligatòries declarades al manifest i existents físicament; no construeix cap paquet.

## 2. Matriu principal: criteri → fitxer → prova → evidència → estat

L'etiqueta «PASS històric» fa referència exclusivament als artefactes d'octubre indicats, no a un test nou.

| ID | Criteri d'acceptació verificable | Implementació / font | Test concret existent o dissenyat | Evidència actual | Estat per tancar |
| --- | --- | --- | --- | --- | --- |
| CA-051-01 | HTTP diferent de POST no entra al servei i dona 405/Allow POST | \`public/api/redsys/callback.php\` | \`run-uc051-callback-boundary-no-db.php\` + HTTP real pendent | Offline històric | **NO ACREDITAT HTTP actual** |
| CA-051-02 | Rebut amb MAC V1/V2 vàlida i merchant correcte passa al receptor; MAC falsa no deixa evidència confiable | \`RedsysSignatureValidator\` | \`run-uc051-signature-offline.php\`, \`RedsysCallbackTest::testUnsignedCallbackIsRejectedBeforeRecording\` | PASS històric / test MySQL present | **PARCIAL** |
| CA-051-03 | Arrays en \`Ds_Signature\`/\`Ds_MerchantParameters\`, JSON intern no escalar i camps > límit són rebutjats sense warning | Endpoint + validator | \`run-uc051-signed-json-shapes-no-db.php\`, \`run-uc051-callback-boundary-no-db.php\` | PASS històric | **PARCIAL** |
| CA-051-04 | Una MAC antiga amb clau retirada és només \`REVIEW_REQUIRED\`, no \`VALIDATED\` ni job | Endpoint + \`archiveVerified\` | \`run-uc051-callback-recovery-no-db.php\` + HTTP/MySQL segregat | PASS històric; E2E absent | **PARCIAL** |
| CA-051-05 | Journal de sobre signat es confirma **abans** del processament; fallada posterior conserva rebut | \`RedsysSignedCallbackEvidenceRepository::archiveVerified\` | \`RedsysSignedCallbackReviewServiceTest::testIncidentRejectionCannotRollBackQuarantineAndRetryRepairsIt\` i test d'interrupció | Font de test present | **NO EXECUTAT SHA ACTUAL** |
| CA-051-06 | Duplicat exacte de DS_ORDER+hash no duplica custòdia; diferències de contingut no s'amaguen | Repo d'evidència | \`run-uc051-canonical-review-replay-no-db.php\` + MySQL col·lisió 1062 | PASS històric, MySQL pendent | **PARCIAL** |
| CA-051-07 | Primera autorització d'intenció PENDING vigent crea notificació VALIDATED i **un** job, sense factura immediata | \`RedsysCallbackService\`, repos de notificació i cua | \`RedsysCallbackTest::testAuthorizedCallbackCreatesOneJobWithoutIssuingInvoice\` | Test MySQL present | **NO EXECUTAT SHA ACTUAL** |
| CA-051-08 | Autorització amb intenció REVIEW/no PENDING o EXPIRES_AT caducat es conserva en REVIEW i no encola | \`RedsysCallbackService::intentExpired\` | \`testExistingReviewIntentFirstAuthorizationCannotQueueFiscalWork\`, \`testExpiredAuthorizationIsReviewAndReplayHasNoAutomaticEffects\` | Tests presents, evidència de proves anteriors | **NO EXECUTAT SHA ACTUAL** |
| CA-051-09 | NULL històric d'EXPIRES_AT no es confon amb expiració; valor no nul malformat no és elegible | \`RedsysCallbackService::intentExpired\` | Fixture parametritzada no PENDING/PENDING, NULL/futur/malformat | Test nou de combinatòries **pendent** | **PENDENT** |
| CA-051-10 | Denegació bancària es registra ERROR, sense job, CHARGE, factura ni revisió fiscal automàtica | \`RedsysCallbackService\` | \`testDeniedCallbackRecordsErrorWithoutFiscalOrPaymentEffects\`, \`testExpiredDeniedCallbackStaysError\` | Tests presents | **NO EXECUTAT SHA ACTUAL** |
| CA-051-11 | Replay equivalent VALIDATED reusa job original, encara que la intenció hagi expirat després | \`RedsysCallbackService\` + \`RedsysCallbackQueueRepository\` | \`testDuplicateAuthorizedCallbackKeepsOneJob\`, \`testProcessedDuplicateAfterExpiryKeepsSettlementAndCreatesNothing\`, \`testQueuedDuplicateAfterExpiryIsNotDowngradedToReview\` | Tests presents | **NO EXECUTAT SHA ACTUAL** |
| CA-051-12 | Replay coherent amb job desaparegut **no** crea job nou | \`findByNotificationId\`, no \`enqueue\` al duplicat | Prova de replay amb job absent a BD test | Evidència d'execució actual no localitzada | **PENDENT** |
| CA-051-13 | Replay d'autorització tardana retorna la mateixa incidència canònica; cap duplicat per diferència de clau d'idempotència | \`RedsysSignedCallbackReviewService\` | \`testCanonicalLateAuthorizedIncidentIsNotDuplicatedBySignedReplay\`, \`run-uc051-canonical-review-replay-no-db.php\` | PASS històric offline | **PARCIAL** |
| CA-051-14 | Quarantena primer confirma REVIEW_REQUIRED; fallada/replay de l'incident no revoca la barrera | \`quarantine\`, \`markReview\` | \`testIncidentRejectionCannotRollBackQuarantineAndRetryRepairsIt\` | Test present | **NO EXECUTAT SHA ACTUAL** |
| CA-051-15 | Contradicció mateix DS_ORDER no substitueix notificació i cap nou job/CHARGE; error HTTP diferenciat de quarantena | Endpoint + \`RedsysNotificationRepository\` | \`testContradictoryDuplicateCallbackConflictsAndKeepsOneJob\` + HTTP adapter real | Test present, HTTP pendent | **PARCIAL** |
| CA-051-16 | Intenció absent o import/divisa/terminal desajustat: sobre signat custodiat i quarantena tipificada, no cobrament | Endpoint mapa d'errors i \`assertMatchesIntent\` | \`testUnknownOrderIsRejectedBeforeNotificationAndJob\`, \`testMismatchedAmountRollsBackNotificationAndJob\` + HTTP real de REVIEW | Tests de **servei** presents; HTTP quarantena no reexecutat | **PARCIAL** |
| CA-051-17 | Dues DS_ORDER de la mateixa inscripció no creen cobertura/factura superior al deute, i fraccions legítimes passen | Guard econòmic de handler / UC-014, 015, 016, 021 | MySQL dos workers, 2 ordres i fraccionament 40/60 | No acreditat circuit conjunt | **DEPENDÈNCIA EXTERNA PENDENT** |
| CA-051-18 | Revocació després d'enqueue però abans de worker impedeix settlement; conserva rebut | \`RedsysSignedCallbackEvidenceRepository::assertWorkerMaySettle\` / UC-013 | Prova d'interleaving amb 2 sessions i worker, check d'intent revocat | No acreditada en UC-051 | **DEPENDÈNCIA UC-013** |
| CA-051-19 | REQUESTED + terminal UC-086, correlació i cap payload bancari sensible al changeset | \`PaymentAuditContextFactory\`, \`PaymentActionGateway\` | Proves UC-086 de gateway, ingress i errors HTTP; comprovar callback real | Evidència UC-086, no revalidada aquí | **PARCIAL** |
| CA-051-20 | Falla d'operació/auditoria/desbloqueig no emet un segon JSON d'èxit ni dona settlement fals | \`callback.php\`, lock, \`JsonResponse\` | \`run-uc051-callback-recovery-no-db.php\`, \`run-uc051-generic-error-boundary-no-db.php\`, HTTP real | PASS històric parcial | **PARCIAL** |
| CA-051-21 | Contracte PAY declara i inclou realment quatre fitxers obligats del receptor i guard | \`pay-domain-deployment.json\` | \`run-uc051-release-manifest-contract.php\` i build \`--require-complete\` | Test read-only present; build pendent | **NO EXECUTAT AL SHA** |
| CA-051-22 | Logs/incident no divulguen PAN, CVV, clau privada, MAC completa ni sobre signat | Endpoint, UC-086, custòdia | Prova de divulgació, permisos, logs, backups, inspector | Seguretat d'hosting pendent | **PENDENT** |
| CA-051-23 | Els registres fiscals, invoice, PDF/QR/AEAT no s'originen per cap cas REVIEW; el camí ordinari els genera només després de worker elegible | Receptor vs UC consumidores | E2E Redsys → worker → invoice/CHARGE → PDF/AEAT, plus REVIEW amb zero efectes | No E2E complet | **PENDENT D'ALTRES UC** |
| CA-051-24 | Producció/PRE amb configuració, certificats, roles i cron comprovats, sense secrets a Git | \`sif/config/ENVIRONMENTS.md\`, release PAY | Preflight entorn + Redsys sandbox + build | Issue #1085 oberta | **NO-GO OPERATIU** |

### Distinció important: proves de domini i resultat HTTP

\`RedsysCallbackTest::testUnknownOrderIsRejectedBeforeNotificationAndJob\` prova el **servei de domini**, que llança excepció per intenció absent; **no** prova que l'endpoint real retorni HTTP 422. L'adaptador captura alguns errors de domini amb un mapa de quarantena i pot publicar \`REVIEW\`. Cal provar totes dues fronteres separades; no traslladar sense contrast l'expectativa d'un unit test al transport extern.

## 3. Pla d'execució segur i reproductible

### Bloc A. Estàtic, no destructiu, checkout exacte de la PR

1. Fixar \`git rev-parse HEAD\`, blobs de callback, servei, journal, gateway, tests, manifest i \`php -v\`.
2. Execució individual: \`php sif/tests/run-uc051-signature-offline.php\`, \`run-uc051-signed-json-shapes-no-db.php\`, \`run-uc051-callback-boundary-no-db.php\`, \`run-uc051-canonical-review-replay-no-db.php\`, \`run-uc051-callback-recovery-no-db.php\`, \`run-uc051-generic-intent-source-no-db.php\`, \`run-uc051-generic-endpoint-no-db.php\`, \`run-uc051-generic-error-boundary-no-db.php\`.
3. Separat: \`php sif/tests/run-uc063-offline.php\` (dependència UC-063). Només després el launcher de 9 subprocessos \`php sif/tests/run-uc051-offline.php\`; reportar **9/9 runners** i les assercions sense sumar històrics duplicats.
4. \`php sif/tests/run-uc051-release-manifest-contract.php\`; aquesta prova no equival a \`build-pay-dev-overlay.cjs --require-complete\`.
5. Registrar resultats amb data/UTC, main SHA, branch SHA, \`git hash-object\` o blob Git de font, versions PHP, extensions, comanda literal, exit code, stdout/stderr sanejats, **PASS/FAIL/NOT_RUN** i incidents. Si l'extensió no existeix, registrar \`INFRASTRUCTURE_FAIL\`, no convertir-ho en fallada funcional del codi.

### Bloc B. MySQL amb BD temporal segregada i autorització

El runner \`php sif/tests/run-redsys-callback-review-tests.php\` carrega \`TestDatabase\` i les classes d'integració \`RedsysCallbackTest\`, \`RedsysSignedCallbackReviewServiceTest\`, \`RedsysPaymentIntentTest\`, \`RedsysCallbackWorkerTest\`. **Els tests poden recrear dades/taules de test; no executar-los contra sif_dev, sif_pre, ni cap BD amb dades operatives.** Comprovar \`TestDatabase::fresh\`, credencial i nom de BD temporal abans de córrer.

Escenaris obligatoris: idempotència DS_ORDER amb transaccions concorrents; \`FOR UPDATE\` i GET_LOCK amb dues connexions, 1062, reintents després de crash entre commits, notificació REVIEW amb incident absent i reparat, replay contradictory, doble job/worker i fiscal guard posterior. Documentar rollback esperat i rastrejar els mateixos UUID/DS_ORDER a BD temporal.

### Bloc C. Redsys sandbox / HTTP i procés complet (només entorn autoritzat)

No usar comprovants sintètics sense signatura real de la clau d'entorn com a prova del proveïdor. Confirmar host \`pay-dev\` vs \`web-dev\`, TLS i claus TEST, parells merchant/terminal, IPs només com a context, URL callback, anti-replay, logs privats, service user i workers/cron. Provar primer ingress sans efectes fiscals i REVIEW; després HAPPY PATH CURS/PACK/GRUP i fraccionament sota les seves UC, comprovant CHARGE, factura, hash fiscal, PDF/QR, AEAT i projecció WEB com a evidències separades. Cap autorització de desplegament implícita.

## 4. Registre d'evidències — plantilla (NO EXECUTADA)

| ID | Data UTC | Git SHA/blobs | Entorn | Comanda/cas | Esperat | Real | Resultat | Enllaç d'evidència |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| CA-051-01…24 | PENDENT | main@6a92f061 (codi revisat) | NO EXECUTAT | Segons matriu | Segons criteri | Sense execució nova | **NOT_RUN** | #1085 |

L'històric \`evidencia-php-8-runners-2026-10-17.json\` continua separat. No crear un JSON amb resultats **PASS** per tests que únicament s'han identificat o redactat.

## 5. Gates objectius de tancament

- **Documentació preparada**: especificació, UML i matriu coherents, enllaçats i integrats a la PR, sense actualitzar artificiosament el resultat de QA.
- **Documentació completa a main**: integrar de forma revisada, reconciliar PR #1158 i assegurar navegació des del README/índex del cas, contrast final de blobs nous i compartits.
- **Proves locals completes**: suites pertinents executades sobre SHA concret, fallades resoltes o reportades, dependències/ambient identificats.
- **Validació d'entorn**: exclusivament després de MySQL/HTTP/sandbox/operació autoritzada, sense canvis de rol, deploy, SMTP ni AEAT implícits.
- **Fiscalitat**: l'acceptació del callback no és una prova de compliment Veri*Factu. Documentació fiscal i declaració responsable són compartides del SIF global per versió.

**Veredicte:** matriu **REDACTADA EN BRANCA**, evidències històriques preservades i **NO-GO** de QA integral de la UC-051 fins a #1085 i comprovacions propietàries posteriors.
