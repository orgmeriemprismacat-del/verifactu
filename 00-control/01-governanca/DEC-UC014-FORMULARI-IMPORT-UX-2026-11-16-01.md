# DEC-UC014-FORMULARI-IMPORT-UX-2026-11-16-01 — Formulari fraccionat centrat i imports ràpids

**Data:** 2026-11-16  
**Estat de decisió:** ACORDADA (petició expressa de la responsable del projecte).  
**Origen:** captura de PAY-DEV del 16/11/2026 i petició d'adaptar el formulari a l'estil PrisMa, corregir l'etiqueta d'error, unificar l'alineació i oferir 10 €, 20 €, 40 € i total.  
**Àmbit:** UC-014 CURS fraccionat, WEB-DEV i PAY-DEV (checkout privat), CSS/JS, accessibilitat. No s'estén a PACK/GRUP ni al pagament íntegre.

## Regla funcional i estètica

1. El bloc amb l'etiqueta «Quantitat que vull pagar ara», el camp editable, l'ajuda i els imports ràpids comparteix una **columna centrada de fins a 720 px** amb la verificació per codi (OTP). La introducció «Pagament amb targeta» i el text introductori s'alineen a la mateixa columna. Els dos blocs fan servir la paleta, les vores, el radi i els espais de PrisMa. Al mòbil els botons es distribueixen sense desbordar.
2. L'error **«Camp obligatori»** i els altres errors de l'import han d'aparèixer **sota el camp**, amb text llegible, mai sobreposats en una bafarada vermella. El camp exposa `aria-invalid` quan hi ha error i torna a l'estat normal quan es corregeix.
3. Els imports ràpids són **10 €, 20 €, 40 € i tot el pendent**. Només s'ofereixen els fixos que siguin estrictament inferiors al pendent autoritzat. «Tot el pendent» apareix una sola vegada. Per exemple: pendent 7 € → «Tot 7 €»; 25 € → 10 €, 20 €, Tot 25 €; 40 € → 10 €, 20 €, Tot 40 €; 80 € → 10 €, 20 €, 40 €, Tot 80 €.
4. La quantitat continua **editable**. Els botons només introdueixen un valor en el mateix `#importPagare` i disparen la validació existent. No són accions de pagament ni poden saltar l'OTP, el límit del pendent o les validacions backend de PAY/SIF/Redsys.
5. Conservem el marcador de versió AJAX/HTML per diagnosticar còpies FTP desfasades, actualitzat a `uc014-20261116c`; els recursos tenen una versió CSS/JS actualitzada a les pàgines WEB/PAY.

## Decisions anteriors i alternatives

**Refina parcialment** [DEC-UC014-PAGAMENT-RESUM-VISUAL-2026-11-15-01](DEC-UC014-PAGAMENT-RESUM-VISUAL-2026-11-15-01.md): se supera únicament el conjunt inicial d'accessos ràpids (10 €, 20 €, tot) per afegir 40 €. El resum superior de preu/pagat/pendent, la barra de progrés i el tractament del pagament complet romanen intactes.

Es descarta mantenir la bafarada `.erroni` absoluta i compensar-la amb marges: l'error ha de formar part del flux del formulari per evitar solapaments a escriptori i al mòbil. No es canvien els components globals de formularis de PACK/GRUP.

## Fitxers i garanties

- Font: `web/app/PagamentCursAutomatic.php`, `web/public/js1619773569/mostrarPagamentAutomatic.min.js`, `web/public/css1619773569/pagamentInscripcio.min.css`, plantilla de la vista i pàgina d'entrada, AJAX de diagnòstic.
- PAY privat: les còpies corresponents de `sif/private/checkout-release/` i els seus SHA-256 al `release-manifest.json`.
- Proves: `web/tests/uc014_payment_summary_ui_no_db.cjs` (paritat WEB/PAY, opcions ràpides, CSS, error, versions, claus del manifest). Paquet selectiu: `sif/scripts/build-uc014-payment-ui-dual-ftp.cjs`.
- **DOCUMENTAT:** aquest acord i registre canònic. **IMPLEMENTAT:** integrat a `main` via [PR #1839](https://github.com/orgmeriemprismacat-del/verifactu/pull/1839), merge `a6e59242a34906ab0a61ae4123c9f86c9fb81e70`. **PROVAT:** comprovacions estructurals/sintaxi segons evidències concretes de la PR. **VERIFICAT:** pendent de comprovació real al navegador i amb OTP. **DESPLEGAT:** pendent de FTP WEB/PAY. No alterar BD, secrets, facturació ni cobrament per un canvi visual.
