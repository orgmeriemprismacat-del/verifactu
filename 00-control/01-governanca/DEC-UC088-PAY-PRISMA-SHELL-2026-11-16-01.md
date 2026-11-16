# DEC-UC088-PAY-PRISMA-SHELL-2026-11-16-01 — Continuïtat visual de la confirmació fiscal PACK i GRUP

**Data:** 16/11/2026.  
**Decisió:** acord de presentació explícit a partir de les dues captures de confirmació fiscal del curs i del pack: el pas de pack no ha de semblar una pàgina aliena a PrisMa.  
**Abast:** UC-088, UC-015 PACK, UC-016 GRUP, pàgina comuna de confirmació de receptor a PAY-DEV. No és una decisió fiscal ni un canvi de flux de cobrament.

## Problema i criteri

La ruta `/confirmarFacturacioPack/` amb `RecipientScopedCheckout::enabled()` renderitza `pagina_confirmar_facturacio_receptor.php`, amb body sense capçalera/peu, tipografia i formularis genèrics. El curs ja proporciona `pagina_confirmar_facturacio_automatic.php`, que mostra la capçalera i peu de pàgina de PrisMa, etapes, targeta d'informació, resum, seccions en quadrícula i botons corporatius.

**Regla de presentació:** reutilitzar les classes, fulls WEB, el shell segur `pay-billing-confirmation-shell.js` i el fallback local del curs en la pàgina de receptor de PACK/GRUP; presentar els títols de les inscripcions, dades fiscals i resum de pagament amb el mateix patró. El formulari inicial de selecció i edició també ha de quedar dins la mateixa estructura visual; errors HTTP i compra sense saldo han de mostrar el mateix shell, sense tocar la semàntica.

## Límits funcionals i de seguretat

- **Un únic destinatari fiscal per rebut** i selecció d'inscripcions, segons [DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01](DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md).
- Mantenir exactament el POST de confirmació (`recipient_confirm`, `billing_csrf`, selecció, import, pagador i dades fiscals), i el traspàs a `/pagamentReceptor/` (`source_type`, `idPag`, `checkout_token`, `recipient_billing_nonce`).
- Un rebut ja confirmat té una petició econòmica congelada. **No** introduir un botó «Modificar dades fiscals» que recreï o sobrescrigui silenciosament un rebut ja preparat. Qualsevol canvi en aquesta situació requereix el seu propi circuit segur i una decisió separada.
- Els CSS/assets només procedeixen del WEB corresponent a l'entorn. La càrrega sanitària de capçalera/peu és GET opcional de PAY; no envia tokens, cookies, dades fiscals ni preus a WEB. CSP conserva `form-action 'self'`, `noindex`, `no-store` i `Referrer-Policy`. Fallback autònom per a TEST/sense assets.
- No alterar SIF, saldos, fraccions, assignacions, Redsys, DS_ORDER, factures, AEAT, treballadors ni flags. No afegir scripts remots ni una ruta nova.

## Implementació, mirall i proves

- Font WEB: `web/public/pagina_confirmar_facturacio_receptor.php`.
- Còpia privada PAY: `sif/private/checkout-release/pagina_confirmar_facturacio_receptor.php`.
- Manifest: `sif/private/checkout-release/release-manifest.json`; test estàtic `web/tests/uc088_recipient_billing_prisma_shell_no_db.cjs`.
- **DOCUMENTAT:** aquesta decisió i registre canònic.
- **IMPLEMENTAT:** en branca d'integració de presentació, subjecte a revisió.
- **PROVAT:** contracte de paritat i verificació d'HTML/CSP/POST previstes; sense equivalència amb proves reals.
- **VERIFICAT/DESPLEGAT:** pendent de PHP CLI/MySQL8 i de la prova HTTP + captura escriptori/mòbil a PAY-DEV després de publicar tots dos fitxers; PRE/PROD no autoritzats.

**Alternativa descartada:** duplicar una web de pagament diferent o fer que la revisió fiscal salti la preparació segura del rebut.