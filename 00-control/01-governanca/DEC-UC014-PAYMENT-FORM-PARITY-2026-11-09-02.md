# DEC-UC014-PAYMENT-FORM-PARITY-2026-11-09-02 — Coherència de les dues vistes de pagament CURS

**Data:** 2026-11-09.  
**Estat:** ACORDADA per la responsable en comparar les captures del formulari de pagament i el de confirmació.  
**Àmbit:** UC-014, pagament complet i fraccionat del CURS, WEB i còpia privada PAY. Sense modificació de facturació, Redsys ni normativa.

## Problema detectat
Les dues vistes mostraven el mateix selector de document acadèmic amb fulls d'estil diferents: `pagamentInscripcio.min.css` tenia una compensació de 25 px i `confirmacioInscripcio.min.css` no aplicava les correccions del desplegable. La selecció de tipus no disposava d'etiqueta separada i quedava desalineada del camp DNI/NIE. El pagament ordinari mostrava l'import en un paràgraf o l'ocultava, mentre que el fraccionat disposava d'un camp d'import.

## Decisió aprovada
- Etiqueta pròpia «Tipus de document» sobre el desplegable, al mateix nivell que «DNI/NIE de l'alumne inscrit».
- Selector i camp identificatiu amb alçada de 44 px, mateixa alineació a les dues pantalles; desplegable sempre per sota de la caixa. Conservació de `doc`, `input_doc`, `dni`, valors NIF/NIE i passaport, i validació acadèmica original.
- Camp **Import a pagar ara** visible i de només lectura quan la matrícula és de pagament complet (**SUPERAT: el pagament ordinari torna a mostrar el preu en text, segons l'aclariment posterior**). `id/name=importPagare` envia exactament l'import pendent recalculat com abans. El fraccionat manté `[INPUT_FRACC]` editable i `frac=1`; el pagament complet conserva `frac=0` i no habilita noves fraccions.
- Mateixes regles CSS afegides als dos fitxers de WEB i a les seves còpies PAY. Versions `?ver` incrementades als quatre entrypoints sense sincronitzar a cegues els JS diferents segons el canal.
- En mòbil, els camps de document continuen apilats.

**Alternatives descartades:** fer editable l'import en tots els casos (canvi de regla econòmica no aprovat), conservar la compensació visual de 25px o corregir únicament un dels CSS.

**Controls intactes:** dades de la matrícula UC-087, comprovació de nom/doc, HMAC, `CourseCheckoutPostGuard`, sessió i confirmació fiscal, autorització de l'import al servidor, Redsys/SIF, política de fraccionament DEC-FRAC-2026-10-11-01..06. La discrepància semàntica de `declared_payer` segueix pendent (#1629).

**Traçabilitat:** `web/app/templates/vistes/paginaPagaments/html/inputDNI.php`, `web/app/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php`, miralls `sif/private/checkout-release/templates/`; `web/public/css1619773569/{pagamentInscripcio,confirmacioInscripcio}.min.css` i miralls; pàgines de càrrega WEB/PAY i tests `web/tests/uc014_payment_form_parity_contract_test.cjs` i `web/tests/uc014_student_identity_label_contract_test.cjs`.

**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT a `main`. Proves estàtiques escrites i verificació estructural per lectura; Node/PHP locals complets, navegador, hosting PAY-DEV/WEB-DEV, FTP, MySQL, Redsys i E2E pendents. No significa GO de cobrament.

## Aclariment posterior: import ordinari com a text (09/11/2026)

**ACORDADA expressament per la responsable:** el pagament de curs **sense fraccionament** recupera la frase original «L'import a pagar és de [PAY_FALTA] euros.» en lloc del camp de només lectura, perquè és més clar que el valor és fix. **SUPERADA PARCIALMENT** l'obligació anterior de mostrar un camp no editable. El mateix import es conserva en un `input hidden id/name=importPagare` per compatibilitat del POST, i el servidor continua revalidant-lo. Només el fraccionat manté `[INPUT_FRACC]` editable. Es conserven les banderes `frac=0/1`, proteccions, facturació i Redsys/SIF.

**Ajust de presentació addicional:** el selector `doc` incorpora `margin-top:0!important` en la plantilla, a més de la correcció CSS, per evitar que una versió antiga d'estils reintrodueixi el desplaçament de 25 px si el servidor no actualitza simultàniament els fitxers.

**Traçabilitat:** `web/app/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php`, `web/app/templates/vistes/paginaPagaments/html/inputDNI.php` i còpies PAY; contracte estàtic `web/tests/uc014_payment_form_parity_contract_test.cjs`. IMPLEMENTAT a `main`; execució local, prova visual, desplegament i hosting encara pendents.

## Correcció de paritat visual a la URL directa de pagament (10/11/2026)

**Aclariment d'implementació de la mateixa decisió, sense regla funcional nova.** La ruta PAY `/pagament/G/...` carrega `pagina_pagament_automatic.php`, `pagamentInscripcio.min.css` des de WEB i `mostrarPagamentAutomatic.min.js` des de PAY. La PR #1667 només havia corregit els assets de `/confirmacio/HASH`: el pagament mantenia el canvi de classes d'una icona `<i>` que Font Awesome converteix a SVG, una etiqueta DNI dinàmica diferent i URLs amb caché anterior.

S'hi aplica el contracte visual aprovat: fletxa SVG o `<i>` visible, estat `aria-expanded` i selecció per teclat, etiqueta vinculada a `dni`, camps alineats i versions noves de CSS/JS/footer. Es mantenen els textos contextuals «Vull pagar ara» i «Efectua el pagament», el preu ordinari en text amb import ocult, l'import fraccionat editable i els POST actuals. WEB i PAY conserven les còpies byte a byte; prova de regressió estàtica estesa.

**Estat:** DOCUMENTAT i IMPLEMENTAT en branca; comprovació estructural de fitxers i del contracte de codi feta. Node/PHP al repositori, navegador PAY-DEV, FTP, Redsys, MySQL i E2E pendents. La integració de codi no autoritza desplegament ni GO econòmic.
