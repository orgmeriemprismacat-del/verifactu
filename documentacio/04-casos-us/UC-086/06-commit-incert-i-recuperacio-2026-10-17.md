> **Vigència 17/10/2026:** [contracte de manifest PAY #976 i bloqueig de paquet](07-contracte-release-pay-2026-10-17.md). Codi #927 preparat però release NO-GO: manquen cinc fitxers UC-086 al manifest de main i de #976; una prova read-only ho valida. No es toca el fitxer propietat del front de release.

# UC-086 · Commit físicament incert i prohibició de reintent cec — 17/10/2026

**Estat:** ampliació de codi de la mateixa PR #927, EN BRANCA, sense merge ni accés a BD operativa. La UC continua PARCIAL fins als connectors dels altres fronts i les proves d'entorn. **SUPERADA PER aquest increment** l'afirmació que un COMMIT fallit pot certificar un FAILED econòmic; no queda demostrat un rollback físic per rebre false o una excepció després de cridar PDO::commit.

## Revalidació

- Main comprovat 907d07c1ca3dad0d71f5679bde8fe27ccdd70424; head #927 abans d'aquest increment a43a605e58de502b0d20b950a11f943753b649bd. Paquet base de la #927 inclou les correccions postcommit a run()/runService(), worker Redsys causal i SEARCH/VIEW_ALLOCATIONS del dossier 05.
- Cap decisió fiscal/comercial nova. Es preserven AGENTS, protocol, registre de decisions, idempotència, evidència de banc i immutabilitat; no s'inventen terminals ni es reprocessen diners.
- Contracte nou estrictament tècnic: CommitOutcomeUnknownException (RuntimeException) indica que es va intentar COMMIT però el client no pot acreditar-ne el resultat. El missatge no inclou dades bancàries. No certifica que el commit s'hagi produït ni que hagi fracassat.

## Codi

| Fitxer | Comportament executable |
| --- | --- |
| sif/src/Exception/CommitOutcomeUnknownException.php | Nova classe explícita que conserva l'excepció precedent del PDO sense certificar rollback. |
| sif/src/Database/TransactionRunner.php | Marca intent de COMMIT i confirmació per separat; false o excepció mentre s'intenta COMMIT esdevé CommitOutcomeUnknownException. Continua intentant rollback quan la connexió indica transacció oberta, sense utilitzar això com a prova de no-commit. Fallada en BEGIN/callback/hook precommit continua com a error normal; hook postcommit que falla després de confirmació conserva la seva excepció sense marcar el commit ambigu ni fer rollback d'una transacció independent iniciada després. |
| sif/src/Service/PaymentActionGateway.php | run i runService no afegeixen FAILED a un REQUESTED si el COMMIT és indeterminat. Si el terminal de la transacció va ser o no durable no es presumeix: diagnòstic causal read-only i comprovació de fets econòmics abans de qualsevol nou intent. Errors previs al COMMIT segueixen el flux FAILED. |
| sif/src/Service/RedsysCallbackWorker.php | CommitOutcomeUnknownException dins un processador força la via INCIDENT (fencing i registre existents), no RETRY. El trail UC-086 de l'intent retorna PARTIAL/INCIDENT, mai declara que els diners hagin estat revertits. |
| sif/tests/Unit/PaymentActionServiceAuditTest.php i sif/tests/Integration/RedsysCallbackWorkerTest.php | Tres regressions afegides: dos modes del gateway no emeten fals FAILED, worker marca INCIDENT. Es basen en el codi canònic i resten pendents d'execució íntegra/MySQL segons fixture. |

## Matriu d'errors i recuperació

| Situació | Resultat tècnic | Acció permesa |
| --- | --- | --- |
| BEGIN no inicia o falla preflight/precommit | Sense COMMIT intentat; excepció original, rollback quan és necessari | Revisar error i idempotència abans de reprendre sota regla existent |
| PDO::commit retorna true i el hook postcommit falla | Commit confirmat; terminal existent conservat, excepció posterior propagada | Reprendre només outbox/projecció postcommit pel seu journal, sense nou CHARGE |
| PDO::commit retorna false o llança | CommitOutcomeUnknownException; no FAILED de l'economia i cap reintent cec | Correlació d'UUID, audit trail REQUESTED/CAUSATION, transaccions/assignacions, cua/ACK i rebut Redsys; decidir recuperació després d'evidència |
| Worker rep CommitOutcomeUnknownException | INCIDENT més traça PARTIAL del worker (si auditable) | Revisió manual; no tornar a executar assentament només perquè el worker hagi fallat |
| Fallada també del writer d'auditoria | REQUESTED possiblement orfe, sense inventar terminal | Diagnòstic SQL read-only i conciliació; mai UPDATE de payment_action_event |

## Verificació

- **PASS executat en local:** PHP 8.4.24, 9 casos del nou runner run-uc086-uncertain-commit-no-db.php amb TransactionRunner i classe d'excepció exactes publicats, PDO sintètic. Inclou false abans/després de tancament, COMMIT que llança, rollback, hooks i error postcommit. 0 FAIL.
- **Lint PHP executat:** 3 PASS (TransactionRunner, excepció i runner). Hashes de blobs/sha256 al manifest d'evidència. Aquestes proves no simulen garanties físiques d'InnoDB.
- **NO EXECUTAT**: suite UC-086 de gateway amb els nous tests, test de worker amb MySQL, prova de crash entre COMMIT/ACK, HTTP/CSRF/HMAC, banca real, CI de l'últim commit, desplegament, AEAT i E2E. La CI del HEAD anterior apareix en failure; no s'utilitza com a prova funcional superada.

## Dependències encara obertes

Els connectors dels fronts #968 (receptor Redsys), #929 (causalitat de fraccions), #908 (baixes), #1004 (USOC) i #916 (TPV) no s'han duplicat. #994 és a main però no acredita per si mateixa el contracte UC-086 complet. La cobertura de portals, CLI alternatius, sincronització/migració i denegacions pre-auth requereix inventari i tests finals de les rutes activades. La documentació històrica 00–05 resta íntegra amb les notes de vigència.

**DOCUMENTAT i IMPLEMENTAT EN BRANCA / PROVAT només aïlladament / ENTORN NO VERIFICAT / DESPLEGAT NO. UC-086 NO ACABADA.**
