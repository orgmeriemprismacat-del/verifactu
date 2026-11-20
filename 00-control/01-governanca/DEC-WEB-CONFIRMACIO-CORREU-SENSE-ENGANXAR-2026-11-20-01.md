# DEC-WEB-CONFIRMACIO-CORREU-SENSE-ENGANXAR-2026-11-20-01 — Reentrada de la confirmació del correu

- **Aprovació:** 20/11/2026, instrucció expressa de la responsable.
- **Estat:** ACORDADA; IMPLEMENTAT en branca. Prova de contracte incorporada; QA navegador/HTTP i desplegament pendents.
- **Àmbit:** inscripcions CURS, PACK i GRUP; formularis fiscals públics CURS, PACK i GRUP, també per receptor.

## Regla
El camp de correu principal continua admetent copiar i enganxar. El camp de confirmació ha de ser reescrit: bloquejar els esdeveniments paste, drop i beforeinput d'enganxada només en aquest camp, sense impedir l'entrada manual. En GRUP no preomplir la confirmació amb el correu principal. Mantenir la validació existent de les inscripcions.

La facturació pública, que només tenia correu principal, incorpora una confirmació obligatòria i buida, visible també si el resum fiscal és plegat. Després de les comprovacions de sessió, CSRF i autorització, validar coincidència exacta al servidor abans de generar el nonce fiscal o l'intent de cobrament; no incloure la confirmació en el model fiscal ni en el SIF.

## Alternatives i límits
No prohibir copiar/enganxar en tot el formulari per motius d'usabilitat i accessibilitat. El bloqueig JS és una ajuda d'interfície, no una garantia davant clients manipulats; per això la facturació es valida al servidor. Cap canvi de cobrament, Redsys, imports, consentiments, AEAT, dades fiscals o circuits de factura manual d'intranet no habilitats (503).

## Traçabilitat
Codi a `web/public/js1619773569/prisma-email-reentry.js`, `web/app/DescompteGrup.php`, `web/app/inc/CourseBillingConfirmation.php`, pantalles `web/public/pagina_inscripcions.php`, `pagina_inscripcio_pack.php`, `pagina_descompte_grup.php` i `pagina_confirmar_facturacio_{automatic,pack,grup,receptor}.php`. Miralls a `sif/private/checkout-release/` i manifest SHA256. Proves de contracte a `web/tests/email-confirmation-reentry-no-db.cjs`; proves HTTP/FTP/manuals pendents.
