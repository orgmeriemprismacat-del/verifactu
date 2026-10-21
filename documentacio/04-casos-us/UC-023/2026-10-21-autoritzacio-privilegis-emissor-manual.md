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
