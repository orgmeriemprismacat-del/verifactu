# UC-002 — Estat canònic de consolidació de codi

**Tall revisat:** 23/10/2026 · **main:** `4104f0480819e621af3b5a2cb554dc2b4c4c154b`.  
**Estat:** COBRAMENT ORDINARI SOBRE F1/A EXISTENT **INTEGRAT COM A CODI AMB PILOT OFF**; **NO VALIDAT**, **NO ACTIVAT**, **NO DESPLEGAT**. La UC-002 global continua **PARCIAL / NO-GO**.

## Codi integrat a main

| PR | Abast |
|---|---|
| [#1231](https://github.com/orgmeriemprismacat-del/verifactu/pull/1231) | Consulta alumne mínima (protecció GET 410, lector read-only amb 503) |
| [#1240](https://github.com/orgmeriemprismacat-del/verifactu/pull/1240) | 57 paths selectius: notes, guards, repositori WEB, projector i DDL només versionat |
| [#1241](https://github.com/orgmeriemprismacat-del/verifactu/pull/1241) | 14 paths d'intranet tancats amb 503 i regressions de UI |
| [#1242](https://github.com/orgmeriemprismacat-del/verifactu/pull/1242) | Guards del replay extern a `PaymentService` i helper de cobertura neta |
| [#1244](https://github.com/orgmeriemprismacat-del/verifactu/pull/1244) | Política pura de pilot, 17 proves PHP natives i manifest PAY 965→981 |
| [#1245](https://github.com/orgmeriemprismacat-del/verifactu/pull/1245) | `register.php`, assignació de fons i coexistència amb projecció llegat sota pilot OFF; manifest PAY 981→982 |

L'endpoint SIF ja és el registre canònic existent, **no hi ha nou money writer**. `Uc002OrdinaryPilotPolicy` exigeix `SIF_UC002_ORDINARY_CORE_ENABLED=1`, entorn no productiu, `INTRANET`, `MANUAL/TRANSFERENCIA`, `CHARGE` i `INTRANET|PAGAMENT|COMMAND:<UUIDv4>`. Fora del pilot no s'usa la nova derivació d'assignacions ni el nou projector; un client no autoritzat no pot activar la ruta via un camp de formulari. El segon flag `SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED` també està OFF.

## Mantenir els bloquejos de publicació

- `intranet/alumnes-pagaments.php` i POST `intranet/ajax/alumnes/efectuarPagament.php`: **503 predispatch**, mai registrar CHARGE des del navegador abans de l'acceptació.
- GET monetaris antics de Consulta alumne: **410**. Lector del modal SIF i POST de notes: **503**. `SAVE_SEND`: **403**; outbox de notes `HOLD_POLICY`, sense SMTP.
- Les dues DEC de `SAVE_SEND` **ACORDADES**: alumne de la matrícula **i** Secretaria amb ambdós correus obligatoris. La consulta de Secretaria des de BD amb `getauthSecretaria()`, la UI, la plantilla, la confirmació i els reintents continuen en el front d'intranet [#1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237), no en un segon lector SIF.
- Cap DDL aplicat, cap flag activat, cap FTP/AEAT/SMTP/entorn desplegat per aquests merges.

## Branca i fronts pendents

- [#1243](https://github.com/orgmeriemprismacat-del/verifactu/pull/1243) **DRAFT**, reconciliada amb `main` a `7ef17b93be06df6683684f1a60d294aa0843c164`: només cinc fitxers encara diferents, principalment `SifPaymentWorkspace`, `SifInternalApiClient` i el consumidor de fraccionament d'intranet. No introduir-los en bloc sense contrastar els consumidors; alguns pertanyen al front de pantalla o UC-023.
- [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218) **DRAFT**, reconciliada a `e2d647f2a87397f27610381f2fbd9ac74e6fb1cc`, 0 commits per darrere de main. Manté 273 paths encara no integrats; conserva **literalment els quatre blobs protegits actuals de main**: `register.php`, `PaymentEnrollmentFundAllocationService.php`, `CourseLegacyPaymentSyncService.php` i `pay-domain-deployment.json`. No fusionar-la sencera.
- UC-023 primera F1/transferència excepcional, UC-047 resum llegat i UC-058 notificacions de rebut conserven fronts i propietaris independents.

## Evidències i fase posterior

- **17/17 PASS PHP 8.4.24 reals** només per la política pura del pilot, amb hash de dos fitxers coincident entre execució local i GitHub.
- **18/18 comprovacions estructurals** de la composició SIF prèvia a #1245, **NO** equivalen a `php -l` del nou endpoint ni a prova funcional/BD.
- [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239) conserva ajornades **24 suites conjuntes (13 PHP + 11 Node)**, `php -l` de les peces compartides, MySQL8/InnoDB i concurrència, HMAC/ACL/CSRF/HTTP, navegador, recuperació d'ACK i postcommit, sense activar cap endpoint.
- **DOCUMENTAT / IMPLEMENTAT (codi main amb pilot OFF):** sí pel subflux ordinari sobre F1/A existent. **PROVAT E2E / VERIFICAT EN ENTORN / DESPLEGAT:** no. **GO fiscal/operatiu:** no.

Seguiment i decisió: [DECISIONS-FRACCIONAMENT-2026-10-11](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), i dossier de [nucli selectiu](2026-10-23-sif-core-selective-pilot-off.md).
