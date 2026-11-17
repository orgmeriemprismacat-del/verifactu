# DEC-PAY-RETORNS-PACK-GRUP-CORREU-5MIN-2026-11-17-01 — Confirmació tranquil·litzadora al retorn PACK i GRUP

**Data:** 17/11/2026  
**Decisió:** ACORDADA expressament per la responsable, en demanar «això ho podem arreglar també en les confirmacions dels pagaments de pack i grup?», en continuïtat amb l'aprovació del missatge de correu en uns 5 minuts i la retirada d'avisos tècnics del retorn del receptor fiscal.  
**Abast:** pantalles de retorn de PACK i GRUP de PAY/WEB, exclusivament text i presentació.  
**Lliurament:** DOCUMENTAT i IMPLEMENTAT en branca; QA HTTP/navegador, SMTP/FTP i desplegament pendents.

## Regla de comunicació

Només quan el resultat consultat de manera autoritzada al SIF és `CONFIRMED`, mostrar:

1. «El pagament s’ha registrat correctament».
2. «Hem rebut correctament el teu pagament.»
3. «Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.»

És una estimació orientativa, **no** un termini màxim garantit ni prova de lliurament SMTP. Un rebut confirmat no acredita per si sol que tot el pack o grup estigui liquidat, ni que el PDF estigui disponible. Aquests matisos tècnics no s'han de presentar en una pantalla d'èxit, però continuen vigents dins dels controls operatius.

Els estats `PENDING`, `PROCESSING`, `REJECTED`, `REVIEW`, `CANCELLED` i els errors de consulta **no mostren** l'avís de correu. Fins que arriba el resultat, el text només indica que el sistema està comprovant el pagament i que no cal repetir-lo.

## Implementació

- PACK: `web/public/respostaPagamentPack.php` i `web/public/js1619773569/pay-pack-return.js`.
- GRUP: `web/public/respostaOkPagamentAutomatic.php` (només rama `groupview`) i `web/public/js1619773569/pay-group-return.js`. No es modifica el JavaScript del retorn CURS, que comparteix la vista.
- Còpies byte a byte a `sif/private/checkout-release/`; actualització del `release-manifest.json` amb els SHA-256 i versions d'asset a `ver=2`.
- Regressions PACK i GRUP: `web/tests/uc015_pack_return_browser_test.cjs` i `web/tests/uc016_group_return_browser_test.cjs`. Comprovar també `web/tests/pay_course_return_frontend_test.cjs` per paritat del mirall de la vista compartida.
- Complementa `DEC-PAY-RETORN-RECEPTOR-CORREU-5MIN-2026-11-17-01`; no la substitueix.

## Decisions descartades i límits

- Descartat: mantenir missatges tècnics sobre el SIF o disponibilitat del PDF dins la pantalla d'èxit.
- Descartat: prometre que el correu arribarà «en un màxim de cinc minuts» o mostrar-lo abans de confirmació del cobrament.
- **Sense canvis** a Redsys, callbacks, SIF/AEAT, numeració fiscal, saldo, contingut/emissió de factures, SMTP, worker, cua de correus, selectors `view/groupview`, autenticació, idempotència, reintents de cobrament o resultats bancaris.
- Integració a `main` no equival a desplegament PAY-DEV ni verificació del correu real.
