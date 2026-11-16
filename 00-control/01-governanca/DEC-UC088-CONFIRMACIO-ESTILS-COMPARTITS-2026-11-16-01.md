# DEC-UC088-CONFIRMACIO-ESTILS-COMPARTITS-2026-11-16-01 — Una sola font d'estils per a la confirmació fiscal

**Data d'aprovació:** 16/11/2026. **Acord explícit:** «vale fem», com a resposta a la proposta de consolidar les pàgines de confirmació de PACK, GRUP i CURS.

**Estat:** ACORDADA. Implementada en branca candidata; proves PHP natives i verificació HTTP/FTP pendents.

## Motiu, abast i límits

- `pagina_confirmar_facturacio_pack.php` i `pagina_confirmar_facturacio_grup.php` continuen com a punts d'entrada. Amb UC-088 activada exclusivament a DEV/TEST, ambdues deleguen a `pagina_confirmar_facturacio_receptor.php` com a únic formulari de selecció/confirmació fiscal per receptor.
- Es centralitzen les classes CSS que **ja eren iguals** entre CURS i receptor en una font PHP privada literal (`web/app/inc/PrismaBillingSharedStyles.php`), amb mirall de PAY i inventari de release. La pantalla de receptor conserva només les regles pròpies de selecció i import.
- No es canvien identitats, tokens, inscripcions, import, destinatari fiscal únic, CSRF, nonce, petició congelada, pagaments Redsys, facturació SIF, SMTP, errors ni polítiques CSP. El CSS s'inclou dins del mateix `<style>` segur; no es crea cap URL d'assets nova ni s'envia informació fiscal a WEB.
- **No retirar encara les branques antigues de PACK/GRUP:** continuen necessàries amb el flag OFF a PRE/PROD. La seva eliminació posterior requereix proves reals DEV/TEST, revisió de casos antics, GO exprés i desplegament coordinat. No s'activa el flag ni es donen per completes proves d'entorn.
- L'operació també repara el SHA-256 preexistent incorrecte de `pagina_confirmar_facturacio_automatic.php` al manifest PAY; les còpies WEB/PAY ja coincidien en bytes abans de modificar-les.

## Decisions vinculades

Amplia la decisió d'estètica [DEC-UC088-PAY-PRISMA-SHELL-2026-11-16-01](DEC-UC088-PAY-PRISMA-SHELL-2026-11-16-01.md), respecta [DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01](DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md) i el contracte d'activació [UC-088/21](../../../documentacio/04-casos-us/UC-088/21-completitud-implementacio-2026-10-27.md). No supera cap decisió funcional/fiscal anterior.

## QA i desplegament

Proves de contracte proposades: `web/tests/uc088_billing_single_style_owner_no_db.cjs`, `web/tests/uc088_recipient_billing_prisma_shell_no_db.cjs`, `web/tests/uc014_prisma_billing_shell_test.cjs`. S'ha de verificar també la sintaxi PHP nativa, el manifest SHA-256, DEV/TEST amb CURS/PACK/GRUP, errors de confirmació, import parcial, estètica mòbil/escriptori, retorn de TPV i desplegament FTP.

**DOCUMENTAT:** sí. **IMPLEMENTAT:** en branca. **PROVAT (natiu):** pendent. **VERIFICAT/DESPLEGAT:** no. **PENDENT VALIDACIÓ FISCAL:** cap regla fiscal nova, les pendents d'UC-088 no canvien.
