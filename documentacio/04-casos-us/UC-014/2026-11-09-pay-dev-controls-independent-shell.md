# UC-014 · Controls fiscals independents del shell compartit (09/11/2026)

**Observació de la responsable:** després d'actualitzar PAY-DEV, la pàgina no reflectia diversos canvis visuals de la PR #1632. No s'ha demostrat que faltés pujar cap fitxer; no deduir un desplegament incomplet només pel que es veu a pantalla.

## Defecte comprovat al codi de main

El fitxer `web/public/js1619773569/pay-billing-confirmation-shell.js` executava una sortida primerenca:

```js
if (!header || !footer || document.body.dataset.prismaShell !== 'enabled') return;
```

**Abans** d'inicialitzar `#billing-initial-summary`, `#billing-edit-toggle`, l'editor fiscal, el retorn per historial i el guard de doble clic de la revisió. Com que el PHP genera el resum amb `hidden` i el formulari amb camps normals com a fallback, qualsevol condició d'aquest `return` impedia veure la revisió inicial com a dades de consulta, fins i tot si la pàgina fiscal tenia tots els fitxers correctament desplegats.

Això és un defecte estructural independent del CDN, del router, del CSS i del `409`. **No acredita que fos el motiu concret de PAY-DEV**, perquè no hem pogut consultar el DOM/Network actual del servidor des de l'agent.

## Correcció

- `initializeFiscalControls()` s'invoca **abans** de comprovar si es poden carregar la capçalera i el footer genèrics. Aquesta condició ara només impedeix les peticions AJAX de chrome, no la revisió fiscal.
- `data-billing-ui-ready="1"` a `#billing-edit-form` és un marcador visible no sensible per diagnosticar que el JavaScript efectivament s'ha inicialitzat. No identifica l'usuari ni transmet dades.
- La versió de l'asset a `pagina_confirmar_facturacio_automatic.php` passa a `?ver=uc014-independent-shell-20261109` per evitar reutilitzar el JavaScript antic.
- Fonts canòniques WEB i mirall versionat `sif/private/checkout-release/` idèntics: només el JS de shell i la pàgina que el referencia.

## Contracte i controls conservats

- Amb JS desactivat, els camps natius es mantenen editables i el servidor continua validant-los.
- No canvia el DOM de les dades fiscals, el format dels formularis `POST`, `checkout_token`, HMAC, CSRF, nonce, `CourseBillingConfirmation`, SIF ni Redsys.
- `loadHeader()` i `loadFooter()` continuen fent només GET same-origin sense credencials i amb sanitització, o es queden en el fallback.
- `data-billing-ui-ready` no és una autorització d'accés, ni prova que el pagament estigui disponible.
- Si la petició `POST /confirmarFacturacioAuto/` retorna `409`, **no es genera l'HTML de la pàgina**: cal recuperar `X-Prisma-Billing-Trace` i la línia `UC014_BILLING_409` (PR #1634). Un JS millor no resol errors de backend.

## Evidència i prova

- Execució controlada amb DOM mínim, en V8: 4 casos **PASS** (shell `enabled`/`fallback`, cadascun amb formulari inicial o amb error de validació). S'han comprovat `summary.hidden`, `fields.hidden`, `toggle.hidden` i el marcador de preparació.
- Regressió versionada: `web/tests/uc014_billing_controls_without_shell_test.cjs`.
- **PENDENT:** executar Node natiu amb el repositori, navegador real desktop/mòbil, HTTP PAY-DEV, PHP/MySQL/Redsys, i comprovar que les versions de PHP i JS publicades concorden.

## Prova manual al servidor

1. Després de comparar els fitxers actuals al servidor amb `main`, publicar únicament els dos fitxers runtime del PAY: `htdocs/private/checkout-release/pagina_confirmar_facturacio_automatic.php` i `htdocs/private/checkout-release/js1619773569/pay-billing-confirmation-shell.js`.
2. Reobrir un checkout nou amb token vigent. Si la resposta és `200`, en DevTools Console: `document.querySelector('#billing-edit-form')?.dataset.billingUiReady` ha de retornar `"1"`, i `document.querySelector('#billing-initial-summary')?.hidden` ha de ser `false` si no hi ha error.
3. Si no hi ha `200`, no depurar el DOM: usar la traça del `409` o la resposta real del router.
4. No declarar GO fins a verificació funcional del checkout, banc i emissors.

**Governança:** correcció tècnica del contracte aprovat DEC-UC014-REVIEW-2026-11-09-01 i DEC-UC014-FISCAL-UI-QUALITY-2026-11-09-01. No introdueix una regla comercial, fiscal o d'identitat nova.
