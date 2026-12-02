# UC-017 · Confirmació fiscal REGAL — QA de la PR #2020 (28/11/2026)

## Conciliació
- Main de referència `7e574e5cd5864d76118d8fdc3a84b99ce0e0ba17`, 67 commits posteriors a la base inicial. Merge a la branca `922a0ac49bfb919c499d9acc293e9fdedd57ae14` amb els dos pares, sense force push. Els quatre PHP no havien canviat a main; es preserven tots els altres blobs del seu arbre, el registre i les 964 entrades del manifest.
- Es detecta una discrepància preexistent a main: els dos blobs WEB/PAY de `pay-billing-confirmation-shell.js` són iguals (`611f50c85931c1612599b4578c252049e778abcc`), però el manifest tenia `4e025ef542491c8720dbf1c2997c971e9003ddca8be7e1c76683a38ef8a9ee36`. Es corregeix només aquesta entrada a `1a6934d0687830504fdaf1b338fe38948c3f2e0dbb7186cbe945ed0c04c0c578` (commit `333a77c5aa4a8cd46ca9ae75df11b39f0bdef473`); no es modifica el JavaScript compartit.
- PR #2016, #2019 i #2026 comparteixen manifest/registre; #2018 no té solapament directe. No es fusiona cap altre front.

## Proves executades
- PHP 8.4.24 CLI: `php -l` del blob exacte de GiftBillingConfirmation.php (`e125475cd7d2b7d28d4e6862c38144015fb08528`, SHA-256 `dd10fffa8d7e3986ec82539dfef763cb664a4db6039ffc1094763f5c36c551f6`) PASS. Mirall idèntic. Lint de la projecció de tots 77 blocs PHP de la pàgina (10.033 bytes, SHA-256 `d48ee0c496c1e9426b449dfec38607bc50ebcbee95272f2e00bd55c19dc89eef`) PASS, no lint del fitxer HTML/PHP complet.
- 17/17 assercions de sessió PHP real, amb dobles de token i normalització: CSRF incorrecte/reutilitzat, error corregible, nonce incorrecte, àmbit diferent, reobertura, conservació pagador i expiració, nonce antic rebutjat, reconfirmació i caducitat. Script equivalent versionat `web/tests/uc017_gift_billing_edit_session_no_db.php`. No valida criptografia real, cookies HTTPS ni concurrència multiprocés.
- 47/47 assercions del contracte `sif/tests/uc017-gift-billing-ui-no-db.cjs` executades en V8 amb adaptadors en memòria de fs/path/assert/crypto i SHA-256 comprovat amb vector conegut. Primer execució detectà la discrepància del manifest; reexecució PASS després de corregir. No s'afirma execució nativa de Node.
- 9/9 escenaris, 14 assercions del JS real en V8 amb DOM simulat: Barcelona, actualització a Girona, edició, preservació manual, país estranger, província preexistent, CP desconegut, error i canvi de país. Test versionat `sif/tests/uc017-gift-billing-controls-model-no-db.cjs`. No acredita renderització ni focus real del navegador.
- Lectura SIF de l'intent en vol: `assertSameFrozen` sota bloqueig, reús de DS_ORDER només amb dades iguals, no caducat i sense evidència bancària. No s'ha executat MySQL ni TPV.

## Estat i bloqueig
Documentat, implementat i conciliat; proves parcials PASS. No hi ha CI al head inicial de la revisió. No s'ha pogut obtenir checkout natiu complet (resolució GitHub no disponible al contenidor) ni accedir a PAY-DEV, FTP, MySQL o Redsys. Resta lint de fitxer complet, Node natiu, comparació visual escriptori/mòbil amb CURS, validació HTTP sense/amb JS i comprovació amb intenció bancària real en proves. **NO-GO per fusió mentre els criteris de la PR no es compleixin; cap canvi de flags ni desplegament.** No es confon QA parcial amb acceptació E2E.



## 28/11/2026 — Autorització expressa d'integració de #2020 amb QA ajornada

La responsable indica: «ignora els github actions i integra. ja quan penji tots els ultims canvis revisarem els errors». Queda SUPERAT el NO-GO anterior de fusió de codi de #2020 exclusivament; es manté el NO-GO de validació d'entorn i activació. Es tria integrar els canvis conciliats i conservar els resultats parcials en lloc d'esperar CI/hosting. No es dona per superada cap prova no executada, no es modifica cap regla de protecció del repositori ni s'autoritza cap FTP, DDL, flag, SMTP o operació bancària. Els 17 workflows fallits, lint complet/Node natiu i E2E PAY-DEV/MySQL/Redsys/visual continuen pendents de revisió després de la pujada. Reconciliació sobre main af03f632d43d60707243e1a78e9a1f2e20043d68: 15 commits nous, només solapament al registre i manifest; es conserven les tres entrades de pagament recuperat de #2019 i les tres d'aquesta PR. La política SIF assertSameFrozen i la barrera de compra coberta es preserven. La fusió requereix confirmació merged=true de GitHub.
