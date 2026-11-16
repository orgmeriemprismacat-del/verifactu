# DEC-MAIL-PAGAMENT-CTA-TEXT-2026-11-16-01 — Bloc de pagament llegible i alternativa de text pla

**Data:** 2026-11-16  
**Estat funcional:** ACORDADA per la responsable («fem això i com que és una plantilla és fàcil oi?», després de revisar la proposta amb targeta i transferència).  
**Abast:** correus d'inscripció/validació de descomptes (inclòs USOC) de PAY/SIF i plantilles d'inscripció WEB per a CURS/PACK/GRUP quan utilitzen els dos fragments existents de pagament.  
**No és una autorització de desplegament, canvi de política fiscal ni modificació de pagaments.**

## Problema

Una URL de pagament llarga, que conté un token vàlid, apareixia com a text visible dins d'un llistat i perjudicava la lectura. Si l'HTML l'ocultava darrere d'un botó sense més canvis, la versió `text/plain` generada eliminant les etiquetes hauria perdut la URL de destinació.

## Regla aprovada

1. En l'HTML, mostrar **Opció 1. Pagament amb targeta** amb enllaç destacat «Pagar amb targeta» i **Opció 2. Transferència o ingrés bancari** amb els dos comptes actuals de CaixaBank i BBVA, els beneficiaris, el concepte dinàmic i l'avís bancari.
2. L'atribut `href` ha de mantenir literalment la URL de pagament preexistent (aplicant només l'escapat HTML propi del context), sense escurçament, regeneració de token, redireccions noves ni canvis de TTL.
3. El cos `text/plain` del mateix correu ha d'incloure **la URL completa i operativa**, no només el text «Pagar amb targeta». SIF la col·loca al costat de la instrucció de targeta; WEB l'afegeix a l'`AltBody` de PHPMailer.
4. La caiguda a text pla es produeix quan el client selecciona la part MIME de text pla; no es pot afirmar que qualsevol client amb HTML parcialment espatllat hi canviï automàticament.
5. Conservar dades del curs, import que determina el servidor, fraccionament, curs/mes/concepte, comptes, destinatari/còpies, motius de descompte, SMTP i tota la lògica de Redsys/SIF/AEAT.

**Alternativa descartada:** URL curta amb nova taula/redirector de tokens, perquè introdueix un altre mecanisme d'accés i caducitat sense necessitat per a aquesta millora visual.  
**Altres enviaments fora d'abast:** correus de cobrament confirmat, factures i formulari de Contacte, que tenen plantilles/transport propis.

## Implementació i dependències

- PAY/SIF: `sif/templates/mail/discount-validation/payment-instructions.php`; `sif/src/Service/DiscountValidationEnrollmentMailComposer.php`. El transport canònic `NotificationPhpMailerTransport` ja estableix `Body`, `AltBody` i `isHTML(true)`.
- WEB: `web/app/templates/dades/pagaments/missatgeTextManeresPagar.php` i `missatgeTextManeresPagar2.php`; `web/app/inc/PaymentMailAltBody.php`; `web/app/MailSMTPComvive.php` i `web/app/MailSMTP.php`.
- Proves: `sif/tests/run-discount-validation-original-mail-pure.php` i `web/tests/payment_mail_alt_body_no_db.php`.
- No s'ha canviat `web/app/Mail.php` perquè és l'emissor `mb_send_mail` del formulari de Contacte, fora d'aquest flux.

## QA i separació d'estats

**DOCUMENTAT:** aquesta decisió i entrada al registre.  
**IMPLEMENTAT:** codi en branca candidata, pendent de revisió i fusió.  
**PROVAT:** proves no-db afegides; l'execució completa contra els fitxers del repositori i la regressió SMTP/WEB estan pendents. La validació de sintaxi PHP del helper de text pla s'ha efectuat en una còpia local equivalent.  
**VERIFICAT:** pendent comprovar a WEB-DEV/PAY-DEV el MIME multipart (part HTML i part text), el clic al botó, el pagament amb token real, el concepte d'ingrés i el rendering en Gmail/Outlook/mòbil.  
**DESPLEGAT:** no; FTP selectiu sota els arbres WEB i PAY corresponents, només després d'integrar i aprovar.

Per a la QA, utilitzar matrícules de prova separades per verificar les dues vies d'accés. No repetir un cobrament sobre la mateixa matrícula ni enviar tokens reals als logs o captures sense redacció.

**Traça:** aprovació explícita al xat el 2026-11-16 → aquesta decisió → PR de plantilla/transport → comprovacions sense SMTP → validació DEV/FTP pendent.

## Auditoria posterior de tots els workers que envien avisos de pagament (16/11/2026)

La responsable demana expressament comprovar tots els correus que surten dels workers («revisa però tots els correus que s'envien des dels workers a veure si respecten això»). **Això amplia la verificació i la implementació de la mateixa decisió, no una autorització de fusió o desplegament.** La revisió de les rutes de codi mostra dos casos que no cobrien les plantilles d'inscripció de la primera candidata: correus de Redsys denegat CURS/PACK/GRUP (còpies privades PAY) i recordatori de continuació de CURS amb fraccions. S'estén el disseny en aquests dos punts i es conserva el URL exacte a HTML i text.

El conjunt de familiars sense ordre de pagament nova (PACK/GRUP confirmat, manual, devolució, AEAT, UC090, avís administratiu i fitxer PDF) no rep cap botó nou. No es toquen estat del pagament, dades fiscals ni destinataris.

[Matriu completa de workers, riscos, proves i paths de desplegament](../../documentacio/07-operacio-i-desplegaments/AUDITORIA-CORREUS-WORKERS-PAGAMENT-2026-11-16.md).  
**Estat:** codi i proves no-db preparats en la PR; miralls WEB↔PAY i hashes de les dues entrades del manifest comparats correctament; execució de PHP nativa completa, SMTP, Redsys, MySQL, HTTP i FTP no acreditats.
