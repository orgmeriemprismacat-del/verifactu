# UC-001 — Lot segur de reorganització: autorització de mutacions llegades

**Data:** 09/10/2026
**Base:** `main@97076640729ccac541ee4ce9727c39ede35535f8`
**Abast:** només helper pur de permisos/origen i prova CLI sense base de dades. **No es traslladen** els endpoints de mutació ni els clients SIF. No s'autoritza cap desplegament ni es declara UC-001 acabada.

## Procedència i canvi justificat

- ORIGINAL: `original/intranet/` **no conté** `LegacyInvoiceMutationAuthorization.php` en la mateixa ruta de la còpia desenvolupada; no se'n pot suposar una implementació equivalent en producció.
- Desenvolupat existent: `codi-drive/intranet-actual/LegacyInvoiceMutationAuthorization.php` (blob SHA Git `ecaa201f0c55ee776ac048afac13f330ea6d3799`). Conté `assertCanEdit` i `assertSameOrigin`; el codi acceptava `X-Requested-With: XMLHttpRequest` quan **tant `Origin` com `Referer` faltaven**, fet que no acredita el mateix origen.
- Nou candidat reorganitzat i endurit: `intranet/LegacyInvoiceMutationAuthorization.php` (blob SHA previst `214e56495463059d426261cc20d1877fa2601944`). Manté el contracte `assertCanEdit`, **rebutja la manca simultània de `Origin` i `Referer`** i valida també el `Referer` quan es proporciona junt amb `Origin`. Cap connexió de BD, include ni accés HTTP és executat pel helper.
- Prova: `intranet/tests/test-uc001-legacy-invoice-authorization.php` (blob SHA previst `cd528e7dceeee86c22ac0ee6f2ef616026619d26`) amb 13 casos de permís i d'origen.

## Consumidors reals coneguts

A la còpia desenvolupada, `codi-drive/intranet-actual/ajax/alumnes/guardarDadesFactura_Factures.php` i `anularFactura_Factures.php` criden `LegacyInvoiceMutationAuthorization::assertSameOrigin()` i `assertCanEdit()`; depenen també de `inc/comprovarSessio.php`, `SifInternalApiClient.php`, `SifLegacyInvoiceMutationGuard.php`, `SifAuthenticatedActor.php`, `Intranet.php`, `ConnexioWeb.php` i configuració de sessió/rol. Els fitxers NO han estat traslladats aquí.

`codi-drive/intranet-actual/js/alumnes-factura.js` empra `sifFactures.php` (cerca i vista), `sifRectificarFactura.php` i manté una crida a `anularFactura_Factures.php`. El mateix JS elimina el botó `.anula-factura` dels resultats llegats i controls d'edició del modal. La presència de la crida al codi JS **no és evidència que sigui accessible des de la UI**. `alumnes-mostrar-alumne.js` també consulta `sifFactures.php` (diversos apartats). Cal auditar els consumidors d'altres pàgines.

## Evidència local específica

**Ordres reproduïbles en una còpia Git completa (PHP CLI 8.x):**

```bash
php -l intranet/LegacyInvoiceMutationAuthorization.php
php -l intranet/tests/test-uc001-legacy-invoice-authorization.php
php intranet/tests/test-uc001-legacy-invoice-authorization.php
```

S'ha executat aquest test en PHP CLI 8.4.24 contra **els mateixos bytes** que s'han pujat a GitHub, comparant els SHA Git dels dos fitxers. Resultat local: **13 pass / 0 fail**; el lint no detecta errors. No s'ha executat GitHub Actions ni proves sobre MySQL, navegador o preproducció. La prova valida l'helper pur, no el flux AJAX complet.

## Frontera de seguretat pendent

`Origin`/`Referer`/`X-Requested-With` són controls **complementaris**, no una substitució d'un token CSRF de sessió, del control de rol, de l'autenticació ni de `SifLegacyInvoiceMutationGuard`. Una petició amb ambdós headers d'origen absents ara rep HTTP 403 en el helper nou. Aquest canvi pot afectar clients de navegador amb política de privadesa que ometin ambdues capçaleres; s'haurà de provar abans del cutover.

**NO PROMOCIONAR els endpoints fins verificar:**
1. Inventari de tots els consumidors amb els seus mètodes HTTP i capçaleres.
2. Dependències comunes a `intranet/` disponibles sense duplicar classes d'altres UC.
3. Token CSRF/session-bound per POST mutadors, rols, identitat d'actor i errors segurs.
4. Guard SIF actiu, 409 per factura governada i 503 fail-closed quan la consulta SIF no està disponible.
5. Proves HTTP reals, MySQL/rollback i regressió de factura llegada legítima.
6. Contracte i acceptació de UC-005/007 i constància del desplegament.

## Decisió

Aquest lot és **APTE PER FUSIÓ DE CODI NO CONSUMIT** si el diff és exclusivament helper, prova i documentació i les proves indicades passen. No habilita cap ruta de mutació; estat de UC-001 continua **PARCIALMENT VALIDADA / PROD NO-GO**.
