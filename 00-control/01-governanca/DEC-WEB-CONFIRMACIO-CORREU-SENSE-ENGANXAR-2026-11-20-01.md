# DEC-WEB-CONFIRMACIO-CORREU-SENSE-ENGANXAR-2026-11-20-01 — Reentrada de la confirmació del correu

> **PARCIALMENT SUPERADA (facturació; no inscripcions) PER [DEC-WEB-PAY-BILLING-PER-RECEIPT-2026-12-30-01](DEC-WEB-PAY-BILLING-PER-RECEIPT-2026-12-30-01.md), 30/12/2026.** El text següent es conserva com a antecedent. S'aplica la decisió nova a la facturació i als nous cobraments; no es canvia l'original d'una factura emesa.

- **Aprovació:** 20/11/2026, instrucció expressa de la responsable.
- **Estat:** ACORDADA; IMPLEMENTAT en branca. Prova de contracte incorporada; QA navegador/HTTP i desplegament pendents.
- **Àmbit:** exclusivament formularis públics WEB/PAY: inscripcions CURS, PACK i GRUP; facturació CURS, PACK i GRUP, també per receptor. **Intranet exclosa expressament**, inclosa la facturació manual gestionada des de la intranet.

## Regla
El camp de correu principal continua admetent copiar i enganxar. El camp de confirmació ha de ser reescrit: bloquejar els esdeveniments paste, drop i beforeinput d'enganxada només en aquest camp, sense impedir l'entrada manual. En GRUP no preomplir la confirmació amb el correu principal. Mantenir la validació existent de les inscripcions.

La facturació pública, que només tenia correu principal, incorpora una confirmació obligatòria i buida, visible també si el resum fiscal és plegat. Després de les comprovacions de sessió, CSRF i autorització, validar coincidència exacta al servidor abans de generar el nonce fiscal o l'intent de cobrament; no incloure la confirmació en el model fiscal ni en el SIF.

## Alternatives i límits
No prohibir copiar/enganxar en tot el formulari per motius d'usabilitat i accessibilitat. El bloqueig JS és una ajuda d'interfície, no una garantia davant clients manipulats; per això la facturació es valida al servidor. Cap canvi de cobrament, Redsys, imports, consentiments, AEAT o dades fiscals. **A la intranet es manté la possibilitat de copiar i enganxar, ara i quan s'habilitin nous formularis, també en la facturació manual.** No aplicar-hi aquest bloqueig ni planificar-lo com a tasca pendent.

## Traçabilitat
Codi a `web/public/js1619773569/prisma-email-reentry.js`, `web/app/DescompteGrup.php`, `web/app/inc/CourseBillingConfirmation.php`, pantalles `web/public/pagina_inscripcions.php`, `pagina_inscripcio_pack.php`, `pagina_descompte_grup.php` i `pagina_confirmar_facturacio_{automatic,pack,grup,receptor}.php`. Miralls a `sif/private/checkout-release/` i manifest SHA256. Proves de contracte a `web/tests/email-confirmation-reentry-no-db.cjs`; proves HTTP/FTP/manuals pendents.
