# INTRA-DEV · Justificants resolts i estats fora de «Aplicar i enviar»

**Data:** 16/11/2026 · **Decisió:** [DEC-INTRA-DESCOMPTES-JUSTIFICANTS-RESOLTS-FEEDBACK-2026-11-16-01](../../00-control/01-governanca/DEC-INTRA-DESCOMPTES-JUSTIFICANTS-RESOLTS-FEEDBACK-2026-11-16-01.md)  
**Abast:** només codi DEV d'INTRA i PAY/SIF. No hi ha migracions, canvis de rol, credencials, flags, descomptes comercials, factures o nous enviaments SMTP.

## Diagnòstic i contracte

La captura inicial mostrava `APLICAT` mentre la icona del justificant continuava sent clicable. La funció `openDocument()` feia una consulta `lookup`, `review-state`, `preview` i `download`; un expedient SIF ja resolt no admet una nova comprovació de revisió pendent i respon 409. Un únic text de «document no verificable» feia passar un estat resolt per una prova inexistent.

Després del canvi, el document només es consulta quan la fila continua `PENDING` i l'operació no s'ha confirmat. La icona d'una fila `APLICAT` o `VALIDATED/REJECTED` queda desactivada sense fer cap petició. Si el SIF resol el cas mentre la WEB encara presenta un pendent antic, la primera resposta segura `UC116_CASE_RESOLVED` bloqueja immediatament nous intents de lectura en aquesta fila, sense repetir la validació. Les decisions incertes continuen recuperables amb el requestId original.

La classificació HTTP 409 és: `UC116_CASE_RESOLVED` (cas resolt), `UC116_DOCUMENT_ABSENT` (sense prova disponible), `UC116_DOCUMENT_INTEGRITY` (hash/bytes inconsistents), `UC116_DOCUMENT_CONFLICT` (altres conflictes/versionat). SIF retorna només un codi de llista blanca després de l'autorització existent; el client signat PAY→INTRA valida el codi i INTRA el converteix en un missatge humà sense noms de fitxer, paths o dades fiscals. Si PAY encara té codi anterior, INTRA mostra conflicte genèric, no afirma que no hi ha prova.

La taula original conserva set columnes. A «Aplicar i enviar» només hi ha accions; els estats de consulta, reintents, pagament i notificacions d'ALUMNE/SECRETARIA apareixen en un petit apartat amb identificador d'inscripció **després de la taula**, amb ARIA live. L'URL de pagament és una acció diferent de la consulta del document, i el seu guard SIF roman obligatori. L'estat `RECORDED` del correu no acredita `SENT` ni cap recepció.

## Fitxers de publicació coordinada

- INTRA: `public/js/validar-descomptes-taules.js`, `public/css/validar-descomptes-taules.css`, `app/SifInternalDiscountEvidenceClient.php`, `app/IntranetDiscountDocumentFailureDiagnostic.php`, `app/ajax/uc116-justificants.php`, `app/ajax/alumnes/manageSensitiveDiscountEvidence.php`.
- PAY/SIF: `src/Service/DiscountEvidenceReviewGate.php`, `src/Http/Uc116EnrollmentFailureDiagnostic.php`, `public/api/discount-evidence/manage.php`.

**No publicar només el JS**: el bloqueig de `APLICAT` sí que funciona sense el nou backend, però la diferenciació precisa de 409 només existeix quan les dues parts comparteixen la nova taxonomia. El shell `IntranetDevAccess::discountAssets()` fa `?v=SHA` del JS/CSS instal·lats. Contrastar FTP, fitxers privats, OPcache i rutes públiques abans de concloure que una captura correspon al commit.

## Proves abans de fusionar o desplegar

Executar en un checkout complet amb PHP i Node/jsdom:

```bash
php -l intranet/app/SifInternalDiscountEvidenceClient.php
php -l intranet/app/IntranetDiscountDocumentFailureDiagnostic.php
php -l intranet/app/ajax/uc116-justificants.php
php -l intranet/app/ajax/alumnes/manageSensitiveDiscountEvidence.php
php -l sif/src/Service/DiscountEvidenceReviewGate.php
php -l sif/src/Http/Uc116EnrollmentFailureDiagnostic.php
php -l sif/public/api/discount-evidence/manage.php
php intranet/tests/test-discount-documentary-409-public-code.php
node --check intranet/public/js/validar-descomptes-taules.js
node intranet/tests/discount-validation-documentary-dom.test.cjs
node intranet/tests/discount-validation-tables-dom.test.cjs
node intranet/tests/discount-validation-dual-view-dom.test.cjs
node intranet/tests/discount-validation-refresh-recovery-dom.test.cjs
```

Validació HTTP a DEV amb comptes de prova i l'ACL real: (1) revisió pendent obre PDF/imatge privat després de hash; (2) en aplicar, la icona queda inerta i no hi ha nova consulta; (3) els dos avisos i l'estat de pagament es mostren sota la taula i no sota APLICAT; (4) read-only i revocació d'accés no faciliten cap document; (5) 409 a `review-state`/preview per cas resolt bloqueja futurs intents, els altres 409 no s'etiqueten com a resolució, i cap error repeteix una mutació; (6) el boto d'enllaç de pagament només mostra l'accés autoritzat, sense generar un cobrament; (7) reintents guardats mantenen requestId original.

Per a incidents sense dades personals als logs: inspeccionar `X-Prisma-Intra-Documentary-Reference` i el registre `INTRA_DOCUMENTARY_FAILURE` a INTRA, i `X-Prisma-UC116-Custody-Reference` / `UC116_CUSTODY_FAILURE` a PAY. No enviar tokens/UUIDs de document ni dades d'alumne en diagnòstics compartits.

## Estats

**DOCUMENTAT:** sí. **IMPLEMENTAT:** només en branca. **PROVAT:** sintaxi V8 del JS i dels tests; les suites natives PHP/Node/jsdom no s'han executat en aquest lliurament. **VERIFICAT:** pendent E2E HTTP/BDD/fitxers. **DESPLEGAT:** no. **NO-GO PRE/PROD i FTP** sense proves i autorització específica.
