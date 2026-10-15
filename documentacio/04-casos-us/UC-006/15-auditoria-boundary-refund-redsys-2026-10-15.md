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

## Fitxers d'entrada i procedència: contrast individual (main 15/10)

Cap dels paths de `codi-drive` d'aquesta taula no és una implementació executada dins `intranet/` pel simple fet de ser-hi; la categoria «pendent» expressa un treball d'adaptació i verificació, no que la versió canònica sigui incorrecta.

| Fitxer de font / equivalent | Blob font | Classificació i límit |
|---|---|---|
| `codi-drive/intranet-actual/ajax/alumnes/sifBaixa.php` | `1bcca5256482c501106c5d4cd7c158955a11ce40` | pendent de promoció/adaptació: POST/CSRF, sessió i SIF; endpoint no localitzat a `intranet/ajax/alumnes/` |
| `codi-drive/intranet-actual/ajax/alumnes/confirmacioBaixaSif_DonarBaixa.php` | `ac48cd23ed0a8f4ed95a74a064d4650c6c3abf9a` | pendent de determinar/adaptar: dependència de Moodle, classes legacy i finalització acadèmica; no copiar sense proves |
| `codi-drive/intranet-actual/ajax/alumnes/sifCanviCursPreview.php` | `00fffd9b116996d6e422c39e776d28e926a216fb` | pendent d'adaptació: POST i snapshot WEB; no equival a API SIF de preview |
| `codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php` | `9230ed71caee0e2a307fa32394cc0c250dede2c6` | pendent de promoció/adaptació: orquestració, locks/projecció WEB i Moodle, sense endpoint homònim a `intranet/ajax/alumnes/` |
| `codi-drive/intranet-actual/js/alumnes-baixa-sif.js` | `a5af63bcdb88b6258ba4155538b817dc8b30599a` | pendent de promoció condicionada per les dues rutes POST; JS absent a `intranet/js/` |
| `codi-drive/intranet-actual/js/alumnes-canvi-curs-sif.js` | `c3549ab4262395b801cc4c04f16023514c938b78` | pendent de promoció condicionada per preview/confirm i sessió; JS absent a `intranet/js/` |
| `intranet/SifInternalApiClient.php` vs `codi-drive/intranet-actual/SifInternalApiClient.php` | `fbca76559595e4649167b1caaa06c81fd45c4cb5` vs `3744c655b8c044c704655634f112035ce7dc177e` | ja adaptat a `intranet/`; el canònic conserva `manageEnrollmentCancellation`, `previewCourseChange`, `completeCourseChangeEconomic` i `reserveCourseChangeTarget`; **no** revertir al client font |
| `original/intranet/ajax/alumnes/confirmacioBaixa_DonarBaixa.php` | `d1d6e2c7dcb756f376599d837e2e9f2d79b33fb2` | substituït com a via operativa: antiga mutació `GET`; conservar històric |
| `original/intranet/ajax/alumnes/realitzarCanviCurs_CanviCurs.php` | `8c597b8472d55f4d365616691df91f634ce9447a` | substituït com a via operativa: `GET` amb imports del client; no restaurar |

**Dependències reals de `confirmacioBaixaSif_DonarBaixa.php` i canvi de curs:** els includes relatius `ConnexioMoodle.php`, `ConnexioMoodleAntic.php`, `Mail.php` i `LegacyUsocLifecycleGuard.php` **no apareixen al directori canònic `intranet/` de main**. `intranet/inc/comprovarSessio.php` existeix, però és un bootstrap preparat per un canal de lectura restringit, no prova d'una operació d'escriptura acadèmica autoritzada. `intranet/ConnexioWeb.php` ja és una adaptació de lectura; no pressuposar que les consultes/mutacions MySQLi de la font són compatibles. Requereix un lot específic de promoció amb adaptació d'autenticació, dependències, permisos, transaccions, recuperació i proves, separat dels fronts compartits. No s'ha restaurat cap writer legacy.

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
