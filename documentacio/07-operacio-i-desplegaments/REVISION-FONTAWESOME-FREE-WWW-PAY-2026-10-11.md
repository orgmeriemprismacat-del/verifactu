# Revisió de Font Awesome Free 7.3.1 — WEB/PAY (11/10/2026)

**Branca:** `fix/fontawesome-free-svg-main-2026-10-11` (PR #612), basada en `main`.
**Estat:** canvis versionats, inspecció estàtica correcta; CI en fallada sense passos/logs accessibles i **NO-GO** per a desplegament.
No s'ha accedit al panell SaaS de Font Awesome ni als servidors WEB-DEV/PAY-DEV, i no hi ha PASS de navegador/E2E.

## Configuració de Kit seleccionada
- Kit SIF: `https://kit.fontawesome.com/4243633f4a.js`.
- Versió objectiu: **7.3.1**, tecnologia **SVG + JavaScript**, Free Full Library.
- Activar compatibilitat d'icones v4/v5; mantenir `observeMutations` per al contingut injectat via AJAX.
- *No* activar CSS-only ni fer dependre la migració de By Icon/By Style Pro.
- La URL de l'script no demostra la versió, tecnologia, llicència, opcions ni dominis del Kit remot: verificar-ho al panell.
- Exactament un script Kit amb `defer` i `crossorigin="anonymous"` per pàgina.

## Inventari i canvis
| Superfície | Evidència de codi | Estat |
| --- | --- | --- |
| `web/pagina_*.php` (21) i retorns Redsys (4) | 25/25 amb un Kit correcte; jQuery 3.5.1 i Bootstrap 4.5.0 intactes | Revisat estàticament |
| `web/js1619773569/*.js` (25) | 0 referències a `font-awesome-prisma.min.css` després de retirar 19 injeccions | Revisat estàticament |
| Càrregues JS HTML | 25/25 amb `?ver=pay-3` (invalida l'antiga caché `pay-2`) | Revisat estàticament |
| Footer mòbil | Fletxes CSS natives en `web/ajax/mostrar_footer_2.php`; evita pseudo-elements de font FA5 | Implementat; falta render |
| Proves | `web/tests/fontawesome_svg_kit_contract_test.cjs`, frontend + workflow PAY | Versionat, sense PASS CI |

El fitxer `codi-drive/web-actual/css1619773569/footer.min.css` encara declara
`Font Awesome 5 Free` per a `\\f078` i `\\f077`. No es canvia
`codi-drive/`: és la còpia històrica, no la font canònica.
L'override CSS natiu del fragment AJAX s'ha de comprovar en mòbil i desktop.
Altres pàgines antigues de WWW fora de `web/` no queden migrades per aquesta PR.

## Punt de seguretat pendent abans de la separació de dominis
Una inspecció literal del codi de les 25 pàgines detecta
`googletagmanager.com` en **24/25**, incloses **17/18 pàgines
transaccionals PAY**. No és evidència que els recursos arribin a executar-se en
el servidor real, però impedeix donar per resolta l'exposició potencial de
tokens de ruta o query a JavaScript extern. El Kit Font Awesome també és un
script tercer i pot veure `location.href` malgrat `Referrer-Policy`.
La revisió d'analítica/consentiment i els tokens del checkout són **treball de
seguretat pendent**, a coordinar amb la separació WEB/PAY. No retirar el
seguiment WEB indiscriminadament ni donar GO pel sol fet de passar el test
estàtic.

## Validació DEV/PRE necessària
1. Configurar i observar la versió 7.3.1 i SVG + JS del Kit, els dominis
   admesos, la compatibilitat anterior i el registre de peticions de xarxa.
2. Comprovar icones `fa`/`fas`/`far`/`fab` en header/footer AJAX, formularis,
   regals, tastets i retorns de Redsys; cap icona buida ni Kit duplicat.
3. Provar fletxes mòbils obertes/tancades i absència de webfonts antigues
   en el checkout canònic; no confondre CSS de contingut amb CSS-only del Kit.
4. Comparar abans/després nombre de requests, JS transferit, LCP, CLS, INP
   i temps d'aparició d'icones; revisar CSP i els navegadors mòbils.
5. Revisar el tractament de tokens d'URL davant scripts tercers, callbacks,
   idempotència, permisos i la política d'analítica PAY. Conservar router
   PAY i cutover desactivats fins a autorització explícita.
6. Reexecutar CI i proves PHP/Node/Apache/MySQL: els darrers workflows
   associats a PR #612 han retornat `failure` sense passos/logs útils;
   no consta PASS E2E nou.

**Relació amb PR #578:** la seva còpia `sif/checkout-legacy/` continua en
esborrany i es va construir sobre un `main` anterior. No fusionar-la en bloc
ni recuperar el Kit antic; integrar les correccions segures sobre l'arbre
canònic actual per fitxer i verificació.
