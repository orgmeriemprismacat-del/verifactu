# UC-006 — Consolidació limitada: REFUND Redsys de baixa sense evidència de proveïdor (15/10/2026)

**Estat:** correcció de codi proposada en PR DRAFT, no és tancament de la UC ni GO d'entorn. **Tall immutable:** `main@d2ce24affc851bea13b449323e6aaa77aab842ba`; `EnrollmentCancellationExecutionService.php` blob `f70d431148f03aec5ea97231431de3e955e8bb34`; runner original blob `e30efa4ce17d370c5740bb6cb7c5821f04033a29`. No s'ha fet cap merge, desplegament, migració, FTP o activació de flag.

## Regla vigent i defecte contrastat

DEC-FRAC-2026-10-11-05 exigeix procedència i assignacions de pagaments/devolucions, sense confondre devolució econòmica amb rectificativa fiscal. T006-06 del dossier `03-proves-evidencies-i-gates.md` exigeix **no registrar** una devolució Redsys sense evidència autoritativa del proveïdor. El canvi de curs ja rebutja explícitament la mera confirmació d'operador a `CourseChangeEconomicExecutionService::executeRefund`.

En el tall revisat, `EnrollmentCancellationDecisionValidator::validate` accepta formalment `refund_confirmed=true`, mètode `REDSYS`, referència i data; la seva prova `testConfirmedRedsysReturnCanBeRegistered` només valida la **forma**. Abans de la correcció, `EnrollmentCancellationExecutionService::execute` podia fer `ManualRefundService::registerByUuid` basant-se exclusivament en aquests camps declaratius. No hi ha en aquesta crida cap prova de resultat de proveïdor signada o verificada.

**Correcció proposada:** `CancellationRedsysRefundEvidenceGuard::assertExecutable` s'invoca després de validar la decisió i abans de verificar evidència fiscal, reconciliar fonts, iniciar l'efecte econòmic o registrar `REFUND`. Amb `return_amount>0` i `refund_method=REDSYS`, l'execució falla tancada amb **409**. La decisió `PENDING` i els canals manual/transferència conserven el seu contracte preexistent. No s'afegeix una prova fictícia de proveïdor ni un bypass via checkbox. Futura connexió amb proveïdor exigeix disseny, evidència custodiada i prova específica abans d'autoritzar Redsys.

## Recorregut, rutes i recuperació

**Baixa:** `codi-drive/intranet-actual/js/alumnes-baixa-sif.js` → `codi-drive/intranet-actual/ajax/alumnes/sifBaixa.php` (preview/execute) → adaptador intern autenticat → `sif/public/api/enrollment-cancellations/manage.php` (preview/status/execute/academic/communicate) → `EnrollmentCancellationPreviewService`, `EnrollmentCancellationExecutionService`, ledger `EnrollmentFundMovementRepository`/pagaments/crèdits i, en fase separada, `EnrollmentCancellationFinalizeService` (estat acadèmic, comunicació i outbox). Un 409 de Redsys no ha d'escriure cap REFUND ni avançar acadèmicament; l'operador ha de deixar-ho en PENDING/revisió, obtenir evidència externa i utilitzar un circuit validat. Reintent del mateix `request_id` ha de respectar l'estat i la identitat de l'actor. Una fallada de Moodle després de diners confirmats és recuperació acadèmica, no nova devolució.

**Canvi de curs:** `sif/public/api/course-changes/preview.php`, `manage.php` (confirm, fiscal_complete, economic_complete, academic_complete, status) → `CourseChangeCommandService` → `CourseChangeEconomicExecutionService` → projecció legacy/Moodle. Executor i `ECONOMIC_PENDING` existeixen a main; la verificació d'entrada HTTP completa d'Intranet i l'E2E encara resten oberts. El refund Redsys del canvi ja falla tancat per manca d'evidència.

**Fitxers de canal:** els scripts `sifBaixa.php`, `confirmacioBaixaSif_DonarBaixa.php`, `sifCanviCursPreview.php`, `realitzarCanviCurs_CanviCurs.php`, `alumnes-baixa-sif.js` i `alumnes-canvi-curs-sif.js` són **font de contrast pendent de promoció/adaptació**, no rutes canòniques `intranet/` comprovades. Depenen de sessió, CSRF, permisos, `SifInternalApiClient`, connexions WEB, legacy, Moodle i comunicacions. `original/intranet/ajax/alumnes/confirmacioBaixa_DonarBaixa.php` i `realitzarCanviCurs_CanviCurs.php` són vies antigues GET **substituïdes com a contracte**, no restaurar. `sif/` és el boundary econòmic/fiscal; no autoritzar writers fiscals legacy.

## Classificació de promoció (perímetre revisat)

| Element | Classificació | Justificació |
|---|---|---|
| `sif/public/api/enrollment-cancellations/manage.php`, `EnrollmentCancellationPreviewService`, `EnrollmentCancellationFinalizeService` | ja consolidat com a codi | API/serveis presents; integració d'entorn pendent |
| `EnrollmentCancellationExecutionService.php` | adaptat | guard fail-closed abans d'efectes |
| `CancellationRedsysRefundEvidenceGuard.php` + test i runner | adaptat/nou | regressió acotada, sense alterar la política fiscal |
| `CourseChangeCommandService.php`, `CourseChangeEconomicExecutionService.php` | ja consolidat com a codi | executor, estat i guard Redsys presents |
| sis fitxers Intranet esmentats a `codi-drive` | pendent de promoció/adaptació i dependències | manca de wiring verificat a `intranet/`; no copiar sense revisar |
| dos endpoints GET `original/intranet/ajax/alumnes` | substituït | no reactivar operacions antigues |
| `GroupSchoolDebtReadModel`, `GroupSchoolDebtReadService`, policy/guard escolar | ja consolidat només com a lectura/infraestructura | NO executable com a assumpció escolar |
| commit/guards/API/DDL escolar de #852 | implementat només en branca | DRAFT/NO-GO; **no duplicar**; `SIF_GROUP_SCHOOL_ADMIN_ENABLED=0`, `SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=0` |

## Dependències i altres fronts

- #673 (assignació exacta de cobraments compartits), #681 (lock bilateral UC-021/Redsys) i #747 (revocació PAY després baixa) consten integrades a main, però no equivalen a GO d'entorn.
- #852 és el front per l'assumpció escolar atòmica; #882 porta l'outbox de rebut GRUP i comparteix fitxers amb #852. No se'n modifica cap fitxer en aquest lot. Exigeixen reconciliació de concurrència/claims i decisió fiscal de pagador/receptor.
- UC-005/UC-074: classificació, rectificatives i evidència fiscal verificable continuen com a dependències, sense autoaprovar cap rectificativa.
- UC-013 USOC i UC-016 GRUP ordinari no es declaren cobertes per aquesta correcció.

## Proves i portes

- **Revisió estàtica:** ruta i ordre de `assertExecutable` comprovats contra `main@d2ce24affc851bea13b449323e6aaa77aab842ba`; criteri derivat del boundary del canvi de curs.
- **Prova local aïllada:** PHP 8.4.24; lint i quatre casos purs del guard PASS en harness mínim, amb `SifException`/`Assert` reduïts i stub estructural d'executor. **No** afirmar que s'ha executat la suite real de la branca.
- **NO EXECUTAT:** `php sif/tests/run-uc006-refund-money-no-db.php` integrat; `php sif/tests/run-uc006-tests.php`, MySQL 8, dues sessions, HTTP/CSRF/HMAC, notificacions, Redsys sandbox, AEAT TEST, navegador, Moodle i PRE. L'entorn local de l'auditoria no disposa de `pdo_mysql` ni `mbstring` ni checkout privat complet.
- **Gate bloquejant:** prova transaccional que un RETURN Redsys només declarat provoca HTTP 409 i **0** `payment_transaction`, `payment_allocation`, `enrollment_fund_movement` nous; `request_id` recuperable a PENDING; provar el mateix amb PARTIAL.
- Verificar configuració, migracions necessàries i dades de prova a `sif_test`/DEV/PRE amb autorització separada. Cap flag activat ni servei real notificat.

Aquest document no substitueix l'històric del 09/10 ni revoca decisions aprovades: els judicis antics «executor absent de main» estan **SUPERATS PER** `07-revalidacio-baseline-main-2026-10-11.md` i el present contrast del 15/10. La UC-006 continua parcial, i aquest lot només cobreix un defecte reproduïble per lectura de l'execució.
