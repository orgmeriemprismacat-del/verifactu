# DEC-UC116-MAIL-PAGAMENT-REUTILITZABLE-2026-11-16-01

**Data:** 2026-11-16  
**Estat funcional:** ACORDADA per incidència comunicada per la responsable (un enllaç de pagament enviat al correu ha de continuar sent utilitzable quan es consulta després; no pot caducar als 30 minuts).  
**Estat tècnic:** IMPLEMENTAT EN BRANCA; proves HTTP/SMTP/MySQL8, FTP i desplegament PENDENTS.  
**Abast:** UC-116 / UC-020b, correus de validació documental, PAY CURS / UC-014. No modifica el circuit USOC ni els imports ni la fiscalitat.

## Diagnòstic verificable
- A PAY-DEV, el 16/11/2026, l'AJAX `mostrar_pagina_pagament_automatic.php` va retornar 400 amb `COURSE_CHECKOUT_TOKEN_EXPIRED` des de `CourseCheckoutToken::verify()`. El token `v1` es genera amb 1800 s de vigència.
- El productor de correus documentals `DiscountEvidenceNoticeMessageFactory` utilitzava directament la URL `/pagament/#v1...` de `DiscountValidationPaymentAccess::createForNotice`; era útil només durant aquella finestra.
- El paràmetre intern `?view=<selector aleatori>` de la pàgina PAY és normal després de l'intercanvi privat del token; **no és** l'enllaç que s'ha d'enviar al correu ni una autorització de pagament.

## Criteri funcional i tècnic
1. El correu de **validació documental finalitzada** amb import pendent ha de contenir un enllaç reutilitzable de matrícula, amb el mateix format funcional de pagament de CURS i en un botó HTML; `text/plain` conserva l'enllaç complet.
2. Reutilitzar, sense crear una nova ruta ni emmagatzemar tokens en logs, el transport xifrat autenticat d'IDPAG que ja usa `CoursePaymentContinuationLink::url()` amb `keyEncriptar` WEB activa i `/pagament/#<base64 codificat>`. Aquest transport és accés a matrícula, **mai** autorització per cobrar.
3. La pàgina PAY autentica/descodifica l'entrada, revisa l'IDPAG i la matrícula, i emet un **nou token UC-014 de 1800 s** per al formulari i les passes de confirmació/TPV. No s'allarga el token efímer.
4. El productor documental continua exigint prova de validació i projecció finals, import pendent, sense validacions novelles pendents i documentació autoritzada; el checkout/facturació i les comprovacions SIF de revocació, deute, import i procedència continuen sent autoritatius.
5. `DiscountValidationPaymentAccess::create()` (accés manual Intranet) conserva l'enllaç directe `v1` i els 1800 s. Solament el correu documental usa la invitació reutilitzable, mitjançant opció explícita del factory. USOC manté el seu `usoc2` existent.
6. El correu rebut abans del canvi conté el `v1` antic i **no es repara** retroactivament: cal reexpedir l'avís/enllaç quan la funcionalitat estigui validada i desplegada.
7. Sense documentació aprovada, amb matrícula pagada, bloquejada, anul·lada, amb import ambigu o després de canvi de clau d'encriptació, no prometre reutilització automàtica. No tornar a emetre un token dins d'un bypass de SIF.

## Alternativa descartada
Allargar globalment `CourseCheckoutToken::TTL_SECONDS` a dies o fer-lo indefinit: trasllada l'expiració del formulari a tots els circuits, canvia la política de sessions i no resol la distinció entre invitació al correu i autorització efímera.

## Fitxers i validació
- `sif/src/Service/DiscountEvidenceNoticeMessageFactory.php`
- `sif/src/Service/DiscountValidationPaymentAccess.php`
- `sif/src/Service/CoursePaymentContinuationLink.php`
- `sif/src/Service/DiscountValidationEnrollmentMailComposer.php`
- Tests `sif/tests/run-documentary-payment-access-fakepdo.php`, `run-documentary-v1-compatibility-fakepdo.php` i `run-discount-validation-original-mail-pure.php`.
- Test de regressió manual obligatori en PAY-DEV: obrir la invitació del correu al cap de més de 30 min i verificar que PAY emet un token nou; confirmar que no hi ha cap pagament/factura previ i que els casos pendent, revocat, pagat i amb dades canviades continuen refusats.

**Traça:** incidència HTTP 400 de PAY-DEV comunicada el 16/11/2026, `PAY_CHECKOUT_1501 stage=TOKEN_AND_ENROLLMENT_ACCESS reason=COURSE_CHECKOUT_TOKEN_EXPIRED`.  
**No és una autorització de desplegament PRE/PROD ni de canviar el comportament de l'OTP o el TPV.**
