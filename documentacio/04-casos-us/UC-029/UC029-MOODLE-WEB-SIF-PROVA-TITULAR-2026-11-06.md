# UC-029 — Primer tall funcional: prova de titularitat Moodle → WEB → SIF

**Data:** 2026-11-06
**Estat:** PR DRAFT / OFF; sense autorització de lectura ni consum de saldo.
**Referències:** issue #1494, PR #1488 (modes WEB), PR #1497 (contracte), UC-106 (sessió Moodle), UC-014 (checkout).

## Implementació de la prova d'identitat (no crea sessió WEB)

1. **Portal Moodle:** POST same-origin a intranet-alumne/ajax/cursos/uc029CreditIdentityProof.php amb sessió real CampusPaymentSession::principal() i confirm_sesskey() verificat al servidor. Només accepta course_code com a context no autoritzatiu, mai el subjecte del client. La manca de sessió/guest/suspensió és denegada.
2. **Portal → WEB:** Uc029CreditIdentityHandoff emet una afirmació HMAC amb versió, finalitat, origen, entorn, audiència, ID Moodle, username Moodle autentificat, curs, marca temporal i nonce de 128 bits. TTL **90 s**. HTTPS amb TLS verificat i sense redireccions; no es passen identificadors personals en URL ni resposta al navegador.
3. **WEB backend:** web/public/ajax/uc029CreditIdentityPortalInternal.php valida MAC, host, entorn i TTL; consumeix un cop el nonce amb uc029_credit_identity_nonce (InnoDB, PK SHA-256(nonce)) en autocommit abans de contactar SIF. WEB no guarda cap NIF ni saldo ni UUID de crèdit. Només retorna confirmació booleana al servidor portal.
4. **WEB → SIF:** Uc029CreditIdentitySifClient signa una petició interna separada com a actor WEB_UC029, rol exacte WEB_CREDIT_IDENTITY_PROOF i nonce request UUID v4. El verificador SIF utilitza InternalApiAuthenticator + internal_api_request per evitar replay. La seva clau és diferent de la clau global privilegiada.
5. **SIF:** sif/public/api/credits/verify-holder-identity.php consulta la taula privada credit_holder_identity_binding i exigeix correspondència exacta de l'entorn, origen, Moodle ID i MAC del username amb pepper secret exclusiu SIF, STATE VERIFIED, referència de prova prèvia, verificació no revocada. La fila conté HOLDER_NIF_CIF **només a SIF**. Cap alta automàtica a partir de document, nom d'usuari o correu. Resultat únic i mínim: booleà verified. Sense fila o revocada: denegació.

El tall confirma **només de servidor a servidor** que el principal Moodle coincideix amb una vinculació de titular acreditada a SIF. **No crea una sessió autenticada al navegador WEB i no atorga consulta de saldo.** No es pot interpretar l'ACK com a login, per evitar login-CSRF.

## Migracions pendents de revisió i aprovació

- WEB: web/database/migrations/2026_11_06_uc029_credit_identity_nonce.sql per web_dev. InnoDB i grants limitats a SELECT/INSERT per al journal.
- SIF: sif/database/migrations/2026_11_06_000001_uc029_verified_credit_holder_binding.sql per sif_dev. L'usuari SIF runtime necessita SELECT, i la gestió de vincle verificat/revocació serà un altre flux de secretaria amb evidència i permisos independents; WEB mai pot escriure vinculacions.
- **Cap INSERT de titular fictici**, cap migració aplicada per aquesta PR, cap canvi a les bases del hosting.

## Configuració proposada (tots els flags OFF)

**Portal Moodle privat:** UC029_IDENTITY_PORTAL_ENABLED (valor per defecte OFF), UC029_PORTAL_WEB_HMAC_SECRET, PRISMA_COURSE_ACCESS_CODE_ROOT, PRISMA_CAMPUS_EXPECTED_ORIGIN, PRISMA_CAMPUS_CONFIG_FILE, SIF_ENV=development.

**WEB privat:** UC029_IDENTITY_WEB_ENABLED (OFF), mateixa UC029_PORTAL_WEB_HMAC_SECRET, UC029_SIF_INTERNAL_BASE_URL=https://pay-dev.prisma.cat, UC029_SIF_WEB_KEY_ID, UC029_SIF_WEB_HMAC_SECRET (una altra clau), SIF_ENV=development, WEB_DB_NAME=web_dev, PRISMA_CAMPUS_EXPECTED_ORIGIN.

**SIF privat:** SIF_UC029_IDENTITY_VERIFY_ENABLED (OFF), SIF_UC029_WEB_KEY_ID i SIF_UC029_WEB_HMAC_SECRET iguals als del client WEB, SIF_UC029_BINDING_PEPPER independent, SIF_UC029_EXPECTED_CAMPUS_ORIGIN i SIF_ENV=development.

Els secrets s'han de carregar en runtime privat; mai en Git ni en document root. Cal host Moodle DEV real diferent del de producció, configuració TLS real i revisió de grants/DDL abans de qualsevol activació. El codi està intencionadament limitat a development.

## Proves i límits

Ordres proposades:

    php -n web/tests/uc029_credit_identity_bridge_test.php
    php -n intranet-alumne/tests/uc029_credit_portal_boundary_contract_test.php

Proves PHP sintètiques: principal vàlid, sense sessió, caducat/futur, curs alterat, HMAC incorrecte, host/entorn equivocat, nonce repetit, altres identitats, fila revocada/inexistent/ambigua, referència de verificació absent i signatura WEB→SIF. Contractes estàtics: CSRF real Moodle, flags OFF, cap sessió WEB ni lector de saldo. **Pendents:** execució de les suites amb PHP 8.4, DB InnoDB MySQL 8 real, sessió Moodle DEV, hosting HTTPS/HTTP, concurrència, permisos, logging i acceptació funcional.

## Què falta per consultar i mostrar saldo real a WEB-DEV

1. **Governança i dades:** procediment auditat de provisionament/revocació de la vinculació SIF, font verificable i casos de canvi de document, subjecte i reassignació. Revisió de DDL, grants, secret rotation i preflight a web_dev/sif_dev.
2. **Sessió WEB vinculada al mateix navegador:** iniciar al WEB un state aleatori anti-login-CSRF, exigir autenticació Moodle, lligar proof/ticket de retorn al mateix state, navegador, curs i entorn, consum únic, regeneració de sessió, Secure+HttpOnly+SameSite compatible, CSRF/no-store. Ni NIF, username, token de consulta ni UUID de crèdit a URL, JS o HTML públic.
3. **Lector SIF separat per al titular verificat:** cada lectura ha de revalidar binding, rol, curs, edició, titular, estat ACTIVE, REVIEW_AFTER, caducitat, reserves, font, moneda i condicions del dret. No reutilitzar StudentBalanceSummaryService::byIdentity ni /api/students/economics.php com a autorització pública.
4. **Separar imports:** resposta mínima amb monetary_available_cents i promotional_available_cents com a enters independents i filtrats; mai barrejar monetari, promocional, reservat, pendent revisió o caducat. El saldo promo no implica dret general sobre altres cursos.
5. **WEB UI:** només amb WEB_CREDIT_BALANCE_MODE=real i sessió verificada. Mostrar imports elegibles positius separats; 0, error, timeout, identitat no verificada o resposta incompleta oculten targeta. No reutilitzar els 35 € de simulation.
6. **Acceptació:** proves negatives d'un altre titular, NIF/correu fals declarat, doble navegador, revocació, curs diferent, nonce/replay concurrent, política de cookies, habilitació de l'entorn, evidències d'HTTP, MySQL8, Moodle i FTP. PRE i PROD NO-GO fins a aprovació separada.

## Frontera fiscal inalterada

El POST enviarInscripcio.php i CourseRegistrationPriceGuard.php segueixen rebutjant qualsevol saldo aportat pel navegador (COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE). No hi ha reserva, aplicació, compensació, factura, Redsys ni AEAT en aquest tall. El consum futur exigiria una PR fiscal independent amb revalidació del titular i saldo dins d'una única transacció SIF, bloquejos i idempotència per factura/inscripció/pagador.
