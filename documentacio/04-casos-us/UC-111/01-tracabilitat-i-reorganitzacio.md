# UC-111 — Matriu executable, versions, fitxers i reorganització

**Base objectiva:** `main@3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078`, 09/10/2026. **PROD NO VERIFICAT.** Els noms i mètodes indicats com a revisats provenen de fitxers llegits; els serveis addicionals només inventariats no es consideren auditats íntegrament.

## Registre de fonts verificades (SHA de blob de Git)

| Funcionalitat | Fitxer en repo | Mètode / línies | SHA abreujat |
| --- | --- | --- | --- |
| Alta JASOM | `sif/src/Service/NovicePromotionEnrollmentStager.php` | `stage` 28–198 | `e922a0f4` |
| Dret idempotent | `sif/src/Service/NovicePromotionGrantService.php` | `issueForOperation` 30–200+ | `370dc6fc` |
| Comprovació de pagament | ídem | `issueForOperation` 153–200+ (factures/relacions) | `370dc6fc` |
| Custòdia documental SIF | `sif/src/Service/NovicePromotionEvidenceService.php` | `store` 28–146 | `47544cff` |
| Aprovar / rebutjar | `sif/src/Service/NovicePromotionSecretaryDecisionProjector.php` | `projectDecision` 31–200+ | `4d560e66` |
| Recuperar projeccions | `sif/src/Service/NovicePromotionDecisionReconciler.php` | `run` 23–137 | `b71841b3` |
| Codi després de cobrar | `sif/src/Service/NovicePromotionCodePreparationService.php` | `prepare` 26–170+ | `80158d8d` |
| Llegir dret i historial | `sif/src/Service/NovicePromotionStudentSummaryService.php` | `byIdentity` 17–129 | `51cbb473` |
| API signada SIF | `sif/public/api/novice-promotion/manage.php` | POST 17–94; rol 97–112 | `285c42cf` |
| Secretaria AJAX | `codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatProfessorNovell.php` | handler 21–142 | `98c90c8f` |
| Pantalla AJAX de lectura | `codi-drive/intranet-actual/ajax/alumnes/mostrarPromocioDocentNovell.php` | handler 13–80 | `4651709d` |
| Botó secretaria | `codi-drive/intranet-actual/js/alumnes-validar-descomptes.js` | click `validatResguard` 109–125 | `dce06c04` |
| Render read-only | `codi-drive/intranet-actual/js/alumnes-mostrar-alumne-uc111.js` | `renderRight` 68–109, `loadPromotion` 114–159 | `787605d9` |
| Upload original | `original/web/ajax/enviarImatgeSocRecentTitulat.php` | fitxer 15–38 | `5719ff2b` |
| Upload còpia contrast | `codi-drive/web-actual/ajax/enviarImatgeSocRecentTitulat.php` | fitxer 15–38 | `5719ff2b` |
| Secretaria original | `original/intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` | handler, crida legacy línia 22 | `6a1697ea` |
| Proves dedicades | `sif/tests/run-uc111-tests.php` | runner 1–79 | `d3d7863e` |
| CLI reconciliació | `sif/scripts/reconcile-novice-decisions.php` | guarda 19, 37–38 | `ac1f37d8` |
| Preflight read-only | `sif/scripts/preflight-novice-promotion.php` | config/taules 22–158 | `458019bc` |

**Fonts històriques (no vigents sense contrast):** [A111-01…12](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-111-accions.md) i [48 esquemes anteriors](../../../documentacio-pendent-validacio/07-uml-integrat/uc-111-diagrames-per-accio.md).

## Matriu UC → acció → superfície → codi → dades → UML → test → estat

| Acció | Pantalla/àmbit | Codi identificat | Dades principals | UML vigent | Prova localitzada | Veredicte 09/10 |
| --- | --- | --- | --- | --- | --- | --- |
| A111-01 Alta JASOM | Web matrícula | `enviarInscripcio.php`; `NovicePromotionEnrollmentStager::stage` | `inscripcions`, `recent_titulat`, `commercial_operation`, `discount_validation` | [seq alta](02-uml-contrastats.md#uml-2-seqüència-alta-i-aprovació) | `NovicePromotionEnrollmentStagerTest` | IMPLEMENTAT a SIF; connexió web→SIF **NO VERIFICADA** |
| A111-02 Pujar titulació | Web upload | `enviarImatgeSocRecentTitulat.php` i `NovicePromotionEvidenceService::store` **no connectats** | `discount_evidence`, private storage | [seq upload](02-uml-contrastats.md#uml-4-upload-original-versus-final) | `NovicePromotionEvidenceServiceTest` en paquet de proves (referència històrica) | BLOQUEJANT; no copiar original |
| A111-03 Decisió secretaria | Intranet validar descomptes | JS + POST + `SifInternalNovicePromotionClient` + `Projector`/`Reconciler` | `recent_titulat`, `discount_validation` | [seq decisió](02-uml-contrastats.md#uml-2-seqüència-alta-i-aprovació) | `NovicePromotionSecretaryDecisionProjectorTest`, `NovicePromotionDecisionReconcilerTest`, `NovicePromotionIntranetBoundaryTest` | IMPLEMENTAT en còpia/SIF; QA navegador i desplegament pendents |
| A111-04 Conciliar cobrament i concedir dret | SIF postpagament | `NovicePromotionGrantService::issueForOperation`, `NovicePromotionInvoiceLinkService` | `factura`, `fact_rels`, `payment_*`, `novice_promotion_grant` | [seq pagament](02-uml-contrastats.md#uml-3-seqüència-de-concessió) | `NovicePromotionPostPaymentFlowTest`, `NovicePromotionGrantServiceTest` | IMPLEMENTAT; proves **històriques**; CI actual falla |
| A111-05 Preparar i lliurar codi | SIF / outbox / correu | `NovicePromotionCodePreparationService::prepare`, `NovicePromotionPrivateMailWorker` | `novice_promotion_code_outbox`, `novice_promotion_delivery_attempt` | [classes](02-uml-contrastats.md#uml-1-components-i-classes-verificats) | proves parcials historials, transport real no acreditat | DESENVOLUPAT; lliurament extern NO VERIFICAT |
| A111-06 Reserva/aplicació saldo arrel | Destí ecommerce / SIF | `NovicePromotionRedemptionService` (inventariat) | `novice_promotion_application`, `commercial_entitlement_event` | [estats](02-uml-contrastats.md#uml-6-estats-del-dret-i-dels-consums) | Cobertura històrica, execució de tall actual no acreditada | DESENVOLUPAT; integració real pendent |
| A111-07 Traspassar curs | Intranet canvi de curs | `NovicePromotionCourseTransferReviewService` i variants successives (inventariats) | `novice_promotion_application_transfer`, `factura` | [estats](02-uml-contrastats.md#uml-6-estats-del-dret-i-dels-consums) | No reexecutada | PENDENT validar connectors/revisions |
| A111-08 Baixa i saldo derivat | Intranet baixa | `NovicePromotionDerivedBalanceActivationService` i reviews (inventariats) | `novice_promotion_derived_balance` | [estats](02-uml-contrastats.md#uml-6-estats-del-dret-i-dels-consums) | No reexecutada | PENDENT fiscal/aprovació |
| A111-09 Consum saldo derivat | Destí posterior | `NovicePromotionDerivedBalanceRedemptionService` (inventariat) | `novice_promotion_derived_application` | [estats](02-uml-contrastats.md#uml-6-estats-del-dret-i-dels-consums) | No reexecutada | PENDENT E2E |
| A111-10 Procedència | SIF lectura / auditoria | `NovicePromotionLineageSnapshotService`, polítiques (inventariades) | aplicacions, transfers, balance, events | [classes](02-uml-contrastats.md#uml-1-components-i-classes-verificats) | No reexecutada | PENDENT contrast exhaustiu |
| A111-11 Review refund origen | SIF i operació | `NovicePromotionRootRefundReviewService` (inventariat) | `novice_promotion_root_refund_review` | [estats](02-uml-contrastats.md#uml-6-estats-del-dret-i-dels-consums) | No reexecutada | PENDENT decisió fiscal, evidència externa |
| A111-12 Execució refund/recovery | SIF i operació | `NovicePromotionRootRefundExecutionService` i recovery services (inventariats) | `novice_promotion_root_refund_recovery` | [estats](02-uml-contrastats.md#uml-6-estats-del-dret-i-dels-consums) | No reexecutada | PENDENT E2E i aprovació |

**Llenguatge d'estats:** DOCUMENTAT = contingut nou contrastat; IMPLEMENTAT = codi identificat; PROVAT = execució acreditada amb log i SHA; VERIFICAT = evidència satisfactòria i correlacionable; DESPLEGAT = hash real d'entorn. No inferir un nivell superior d'un nivell inferior. La col·lació de classes no implica que totes les branques de negoci estiguin revisades.

## Inventari d'incorporació per carpeta

| Destinació | Decisió executiva en aquest avenç | Motiu / dependències |
| --- | --- | --- |
| `original/` | **NO TOCAR** | Històric immutable, no base de desplegament |
| `sif/` | **CONSERVAR IN SITU** | Serveis, API, migracions, tests i scripts UC-111 ja integrats a main; cap còpia nova |
| `codi-drive/` | **CONSERVAR CÒPIES**, no reubicar en massa | Comparar contra `original/`, incloses diferències de `enviarInscripcio.php`, handlers, dependències de classes i plantilles |
| `web/` | **NO INCORPORAR encara** `enviarImatgeSocRecentTitulat.php`; candidat només després d'upload segur i pipeline de proves | La còpia és idèntica a original i no fa custòdia privada; canviar-la sense context d'identitat i accés és insegur |
| `intranet/` | **CANDIDATS**: JS/handler validació; read model; clients SIF i polítiques compartides, **sense trasllat encara** | Dependències `LegacyNovicePromotionContext`, `SifAuthenticatedActor`, `LegacyInvoiceMutationAuthorization`, `SifInternalNovicePromotionClient`, autoload, sessions i `SIF_APP_ROOT`; revisar consumidors d'altres UC |
| `intranet-alumne/`, `intranet-tutor/` | **CAP TRASLLAT** justificat per aquesta auditoria | La consulta observada és intranet secretaria, no portal de l'alumne ni del tutor |
| `documentacio-pendent-validacio/` | **CONSERVAR** sense edició | 48 UML i fitxes històriques serveixen de procedència |
| `documentacio/04-casos-us/UC-111/` | **CREAR només fitxa, matriu, UML parcials i QA recontrastats** | Aquesta PR, sense fer passar històrics per vigents |
| `00-control/` | Registrar riscos després d'acceptar matriu de cobertura | Evitar duplicar el control transversal d'altres UC |

## Comparacions SHA que ja resolen decisions

- `original/web/ajax/enviarImatgeSocRecentTitulat.php` = `codi-drive/web-actual/ajax/enviarImatgeSocRecentTitulat.php`: **mateix blob `5719ff2b...`**. No és un candidat de codi nou.
- `original/web/ajax/enviarInscripcio.php` (`f68126df...`) **≠** `codi-drive/web-actual/ajax/enviarInscripcio.php` (`8bbb14c7...`): existeixen canvis reals; cal diff en context abans de copiar.
- `original/intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` (`6a1697ea...`) **≠** còpia desenvolupada (`98c90c8f...`): sí hi ha hardening additiu, però cal mapa de dependències i QA abans del trasllat.
- `original/intranet/js/alumnes-mostrar-alumne.js` (`4f1a8d0b...`) **≠** `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js` (`e2c11a4d...`). El mòdul UC-111 `alumnes-mostrar-alumne-uc111.js` és un fitxer separat, no substitució automàtica del JS compartit.

## Relació amb PR integrades

`#14` grant/codi; `#40` policy/storage; `#56` secretaria/bridge; `#64` evidència; `#125` UI; `#126` proves storage; `#130` reconciliació/CI; `#155` projecció mínima; `#159` configuració; `#162` preflight. **No reintroduir** les variants supersedides `#11/#13/#32/#94/#124`. No s'ha trobat una modificació executable independent per fusionar sense revisió.

## Actualització contrastada 16/10/2026 — SUPERADA PER un lot selectiu

Les classificacions i SHAs d'aquesta matriu són la fotografia de 09/10/2026, no de main actual. Per a la consulta de la promoció a Consulta/Modifica alumne, **SUPERADA PER** [la consolidació selectiva del 16/10](2026-10-16-consolidacio-lectura-intranet-main.md): endpoint de lectura adaptat i JS promogut sense incloure'l a la pantalla; el context antic queda substituït pel LegacyInvoiceReadContext canònic. **NO-GO**: falta la pantalla/consumer efectiu, SIF_APP_ROOT d'entorn i tests MySQL/HTTP/UI. Per a secretaria i custòdia, els fronts oberts #878/#900/#915/#965 tenen la propietat de les correccions; el 503 del handler continua deliberat en main.
 
**Correcció de procedència:** el SHA real d'original/web/ajax/enviarImatgeSocRecentTitulat.php és 7be648bf2cf8b8b8375e782c6eaaf5d731f1e3b1, mentre que codi-drive i main tenen 5719ff2b7d198f2a19ba8634141ebd9f2d1df476. La frase antiga que els igualava és **SUPERADA PER** aquests blobs comprovats. No s'esborra la fotografia original.
