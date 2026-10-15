# UC-012 — Matriu de proves i evidència

**Data de revisió:** 08/10/2026  
**Branca:** `fix/uc-012-entrega-2026-10-08`

## Llegenda

- **ESCRIT:** existeix prova automatitzada al repositori.
- **REVISAT:** verificació estàtica de codi/contracte.
- **PENDENT EXECUCIÓ:** la prova existeix però no hi ha resultat executat conservat sobre el commit.
- **PENDENT E2E:** requereix MySQL/legacy/SMTP o entorn integrat.

## Matriu

| ID | Escenari | Prova/fitxer | Estat |
| --- | --- | --- | --- |
| UC12-POL-01 | FIRST massa aviat | `DebtClaimPolicyTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-POL-02 | FIRST amb pagament parcial | `DebtClaimPolicyTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-POL-03 | FIRST ja reclamat | `DebtClaimPolicyTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-POL-04 | COURSE_END abans/després de finestra | `DebtClaimPolicyTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-POL-05 | COURSE_END duplicat | `DebtClaimPolicyTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-POL-06 | FINAL abans/després de +7 dies | `DebtClaimPolicyTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-POL-07 | DEFAULTER <30 dies | `DebtClaimPolicyTest`, lifecycle test | ESCRIT · PENDENT EXECUCIÓ |
| UC12-POL-08 | DEFAULTER sense reclamació anterior | `DebtClaimPolicyTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-POL-09 | branca certificat/entitat incoherent | `DebtClaimPolicyTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-IDP-01 | mateix request/payload | `DebtClaimLifecycleServiceTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-IDP-02 | mateixa clau, payload diferent | `DebtClaimLifecycleServiceTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-IDP-03 | request nou mentre hi ha event en vol | `DebtClaimLifecycleServiceTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-IDP-04 | fase ja aplicada | `DebtClaimLifecycleServiceTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-OUT-01 | enqueue idempotent | `DebtClaimLifecycleServiceTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-OUT-02 | segon claim mentre SENDING | `DebtClaimLifecycleServiceTest`, `NotificationOutboxDeliveryServiceTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-OUT-03 | claim després de SENT | mateixos tests | ESCRIT · PENDENT EXECUCIÓ |
| UC12-OUT-04 | cancel·lació PENDING | `NotificationOutboxDeliveryServiceTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-OUT-05 | pagament total abans SMTP | `DebtClaimLifecycleServiceTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-OUT-06 | timeout real després possible SMTP | entorn SMTP | PENDENT E2E |
| UC12-PAY-01 | sobrecobrament | `ClaimPaymentBalanceGuardTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-PAY-02 | factura sense saldo | `ClaimPaymentBalanceGuardTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-PAY-03 | rebut extern equivalent | `ClaimPaymentReceiptResolverTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-PAY-04 | rebut extern conflictiu | `ClaimPaymentReceiptResolverTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-PAY-05 | cobrament parcial manté case | `DebtClaimLifecycleServiceTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-PAY-06 | cobrament total tanca case | `DebtClaimLifecycleServiceTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-PAY-07 | replay UUID_PAYMENT tancat | `DebtClaimLifecycleServiceTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-PAY-08 | `claim_case_id` d'una altra inscripció | `claimPaymentCaseReference()` + `ClaimPaymentInternalApiContractTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-SYNC-01 | baseline legacy divergent | `ClaimPaymentLegacySyncServiceTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-SYNC-02 | sync falla després commit | contracte/API + proves ClaimPayment | ESCRIT PARCIAL · PENDENT EXECUCIÓ |
| UC12-SEC-01 | POST/same-origin/CSRF/permisos | `ClaimPaymentLegacyBoundaryTest`, `ClaimPaymentIntranetBoundaryTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-SEC-02 | API HMAC/rol/replay | `DebtClaimInternalApiContractTest`, auth tests | ESCRIT · PENDENT EXECUCIÓ |
| UC12-ACA-01 | FINAL no crida Moodle | `ClaimPaymentLegacyBoundaryTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-ACA-02 | FINAL no actualitza baixa/morositat acadèmica | `ClaimPaymentLegacyBoundaryTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-ACA-03 | template FINAL no afirma baixa/suspensió | `ClaimPaymentLegacyBoundaryTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-CFG-01 | lifecycle desactivat bloqueja API | `DebtClaimInternalApiContractTest` | ESCRIT · PENDENT EXECUCIÓ |
| UC12-CFG-02 | guard pròrroga no resolt bloqueja prepare | contracte/preflight | REVISAT · PENDENT EXECUCIÓ |
| UC12-CFG-03 | migracions/columnes cancel·lació | `DebtClaimSchemaTest` + preflight | ESCRIT/PREFLIGHT · PENDENT EXECUCIÓ |

## Evidència de preproducció a conservar

Per cada execució E2E conservar:

1. commit SHA;
2. entorn i timestamp Europe/Madrid;
3. configuració no secreta de flags/rols;
4. input funcional anonimitzat;
5. UUID_CASE, UUID_EVENT i UUID_NOTIFICATION;
6. estat de `notification_delivery_attempt`;
7. abans/després del saldo i UUID_PAYMENT quan correspongui;
8. read-back legacy dels camps afectats;
9. prova que no hi ha segon correu/CHARGE;
10. per FINAL, read-back de Moodle/estat/certificat demostrant absència de mutació;
11. captura/log del resultat del preflight;
12. resultat de la suite MySQL.

## Escenaris E2E mínims abans de VERIFIED

| E2E | Preparació | Acció | Evidència exigida |
| --- | --- | --- | --- |
| E2E-12-01 | FIRST elegible | doble clic/retry | 1 event, 1 outbox, màxim 1 intent SMTP |
| E2E-12-02 | event PENDING | retry abans claim | reutilitza event/outbox |
| E2E-12-03 | outbox SENDING | retry | bloqueig ambigu, cap segon SMTP |
| E2E-12-04 | avís PENDING | registrar pagament total | case CLOSED, outbox CANCELLED, 0 intents |
| E2E-12-05 | deute 100 | cobrar 40 | saldo 60, case OPEN |
| E2E-12-06 | deute restant 60 | cobrar 60 | saldo 0, case CLOSED |
| E2E-12-07 | cobrament persistent | provocar fallada sync legacy | mateix UUID_PAYMENT, requires_reconciliation |
| E2E-12-08 | FINAL elegible | executar writer segur | canvia traça reclamació; Moodle/baixa/certificat invariants |
| E2E-12-09 | DEFAULTER última reclamació <30 dies | intentar enviar | policy block, 0 outbox nou |
| E2E-12-10 | COURSE_END ja reclamat | intentar enviar | duplicate/policy block |
| E2E-12-11 | lifecycle off | cridar API | bloqueig fail-closed |
| E2E-12-12 | extension guard BLOCK | prepare notice | bloqueig abans de writer |

## Criteri de resultat

**PASS tècnic** exigeix totes les proves automatitzades aplicables en verd.  
**PASS d'entrega** exigeix, a més, E2E-12-01..12 amb evidència conservada.  
Fins llavors l'estat correcte és **IMPLEMENTAT_NO_VERIFICAT**.
