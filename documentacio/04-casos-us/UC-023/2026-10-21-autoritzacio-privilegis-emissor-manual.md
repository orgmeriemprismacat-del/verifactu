# UC-023 — Autorització explícita abans de la primera F1 manual (21/10/2026)

**Estat:** implementat en la PR propietària #929, **no integrat a main**, cap flag habilitat. Regla de seguretat tècnica complementària; **no aprova** cap canvi de fiscalitat, signer o font bancària. No fer merge, FTP, DDL/migració ni desplegament en aquest lot.

## Defecte comprovat

A `ManualFirstFractionEvidenceAuditRecorder::requireAuthorizedActor()` el contracte anterior verificava `authenticated_internal=true`, identitat, rol no buit, UUID de petició i entorn, però no contrastava `actor_role` amb cap rol habilitat per a l'emissió fiscal. Un actor intern de només lectura podia superar aquest filtre si el caller passava aquell booleà. El handoff l'invocava abans de la transacció, però la seva comprovació era insuficient.

**SUPERADA PER aquest increment** la consideració anterior que `authenticated_internal=true` i un rol no buit bastaven per a la primera F1 manual. El booleà continua sent únicament un camp del caller, **no** una autenticació criptogràfica; el futur endpoint haurà de derivar-lo de l'autenticador HMAC intern canònic, amb rols autoritatius, i no del navegador.

## Correcció publicada a #929

El mateix `ManualFirstFractionEvidenceAuditRecorder`, sense nou ACL paral·lel ni canvi de `sif/config/sif.php`, requereix ara una **intersecció explícita de permisos**: el rol seleccionat de l'actor ha d'estar inclòs alhora en les configuracions SIF preexistents `SIF_INVOICE_ISSUE_WRITE_ROLES` i `SIF_INSTALLMENT_PAYMENT_WRITE_ROLES`. Les dues són **deny-by-default** (llistes absents o buides ⇒ 403); la comparació és exacta sobre rol canònic en majúscules i les llistes configurades es normalitzen separant les comes i retallant espais. El payload intern **ha d'incloure** `actor.roles` com a llista autenticada i aquesta ha de contenir exactament el `actor_role` seleccionat; sense la llista, el procés també retorna 403. Cap privilegi es deriva del preu, del rebut, de la signatura de l'atestació ni d'un camp de la sessió WEB.

`ManualFirstFractionAtomicHandoff::execute` continua invocant `requireAuthorizedActor` **abans** de BEGIN, `ManualFirstFractionTrustedReceiptGate`, l'emissor fiscal, l'auditoria i el COMMIT. No s'han modificat `InternalApiAuthenticator`, `InvoiceService`, l'AJAX d'UC-002, el registre de fons ni els scripts d'entorn d'altres fronts.

## SHA i proves

- Base revalidada: `main@829ac867d93b27bafeba83ed4f626545774589dc`, amb la decisió UC-088 de receptor fiscal únic per pagament; el contracte UC-023 de **una F1 i un CHARGE per aquest primer rebut** no es reinterpreta com a multireceptor.
- `sif/src/Service/ManualFirstFractionEvidenceAuditRecorder.php` — blob de la correcció: `ec6441cc2e4a665353f7b1cd3ff865858074faa9`.
- `sif/tests/run-uc023-first-manual-evidence-audit-no-db.php` — blob: `8b7de4d3f339960d363f487ce54f50cc1e434f8b`. Afegeix deu casos sobre rols de consulta, configuració absent, intersecció parcial, rols de l'envelope i normalització; guarda i restaura els dos valors d'entorn només durant el runner.
- `sif/tests/run-uc023-first-manual-atomic-offline.sh`: inclou el recompte **144 esperat** (68 postcondicions + 31 auditoria + 30 handoff + 15 DB). És una expectativa de l'execució futura, **NO un PASS del nou HEAD**.

**Execució local real d'aquest increment:** PHP CLI 8.4.24, `php -l` del *probe aïllat* PASS i **12 proves de la mateixa regla d'intersecció de permisos i llista autenticada obligatòria, 12 PASS/0 FAIL**, amb un SifException de prova. El fragment de mètode és una reproducció exacta de la lògica nova però **no** el fitxer PHP complet de GitHub ni la suite canònica; no comptar aquests 12 com a 31 PASS. El runner `run-uc023-first-manual-evidence-audit-no-db.php` actualitzat i el runner agregat 144 **NO EXECUTATS** localment/CI en aquest tall. Els 133 PASS del lot anterior corresponen exclusivament als blobs anteriors (històric mantingut).

## Dependències que no resol aquest canvi

El futur issuer del nucli fiscal no està implementat ni integrat amb el mateix PDO del handoff, i no hi ha font bancària/comptable signada ni esquema autoritzat real. El marc comercial DEC-FRAC-2026-10-11-01..06 i la validació fiscal pendent segueixen vigents. #903 és propietària del consumidor i dels 503, #1083/#1067 dels escriptors fiscals compartits i #702 del lifecycle. Les proves amb MySQL8/InnoDB, dos processos, HTTP HMAC, AEAT, documents i PRE/PROD continuen **NO EXECUTADES**.

**Codi de control de privilegi de #929: desenvolupat, només verificat en fragment aïllat. UC-023 global: PARCIAL/NO-GO.**

## Conciliació dirigida de dependències amb main (21/10)

Arbres Git complets comprovats: `main@0b8688a0d2676ec9e7c5da1d824bb23f574ffb1d` (tree `b4db214a1d02e62d11007fe11d6b1952275374e0`) i PR #929 a `71eb03971511d9277ebb8a085f19f480ee961c23` abans d'afegir aquesta nota (tree `81dae50712116ee2e9d82bca8363366e394689fa`); **21.101 i 21.061 entrades respectivament, sense truncament**. S'han contrastat els blobs de les dependències fiscals/econòmiques principals, sense atribuir els fitxers externs a aquesta PR.

| Peça | Classificació | Evidència |
| --- | --- | --- |
| `PaymentRepository.php` | **Adaptat per #929**, main intacte | main/base `4071b452`; branca `7a8b7511` |
| `InternalInstallmentPaymentGateway.php` | **Adaptat per #929**, main intacte | main/base `1e641253`; branca `a2c681ce` |
| `InvoicePayloadValidator.php` | **No tocat per #929; main és més recent** | main `2cc48237`, branca/base `c49d1636`. Main afegeix `FiscalSnapshotFactory::assertCanonicalRecipientForDocument` i `assertCompleteRecipientBeforeRegistration`. No promocionar una tercera còpia a #929; provar l'assembler E1 contra el validador integrat en combinar les branques |
| `InvoiceService.php`, `InvoiceRepository.php`, `PaymentService.php`, `PaymentPayloadValidator.php` | **Idèntics a main** | blobs `a00aad30`, `00638065`, `7688c469`, `b27292b1` |
| `CommercialCourseInvoiceCoverageRepository.php`, `CourseCommercialReceiptScope.php`, `ConfirmedReceiptInvoiceRoutingPolicy.php` | **Idèntics a main** | `751c07e0`, `a7d75f50`, `71525c2c` |
| `EnrollmentFundMovementRepository.php`, `InstallmentEnrollmentFundAllocationService.php`, `InvoiceDiscountLineSplitter.php`, `SifAuditEventRepository.php` | **Idèntics a main** | `d8a271cc`, `5d20a1d5`, `9390cc01`, `413ec87f` |
| `SifException.php`, `sif/src/autoload.php` | **Idèntics a main** | `666b776e`, `90a70691` |
| Noves peces `ManualFirstFraction*`, `InstallmentInvoiceEligibilityPolicy.php` | **Noves/adaptades únicament en #929** | no hi ha substitut a main; depenen del futur emissor fiscal canònic sense importar-ne un clon |

La nova decisió de receptor únic per pagament (UC-088 integrada a main) **no transforma una primera F1 d'UC-023 en una operació multireceptor**: el contracte vigent de #929 exigeix **un CHARGE, una única assignació i un únic origen de matrícula**. L'emissor fiscal MANUAL real segueix absent i el circuit d'USOC/PACK/GRUP no es reactiva amb aquest control.

**Resultat de consolidació:** cap dependència integrada a main necessita ser copiada sobre la branca #929 en aquest lot. El validador fiscal més recent s'ha de preservar en la futura integració i passar les proves de recipient/F1 abans d'activar el canal. Tot aquest apartat és **revisió estàtica de blobs, no una prova funcional conjunta**. El punt pendent no es resol amb més guards: requereix una font de cobrament real i el writer fiscal propietari.
