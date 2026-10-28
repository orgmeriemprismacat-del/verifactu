# UC-128 — Consentiment CURS i regressions de formularis al front #945

**Data:** 28/10/2026. **Font propietària:** #945, HEAD inicial `ce882f3f826b84686841c83fdaaac63c1d7ad331`. **Main de contrast:** `ebc252d5fbe687741405b14262c1feddb821b272`. Codi preparat i publicable en branca; proves natives **NO EXECUTADES / AJORNADES**.

## Defecte i correcció

La pàgina CURS de main (`dc2093759b5cfb30fa01f777df46d3b4535cd0af`) verificava `Uc019DeniedOfferConsentPolicy::assertConfirmed()` abans de `CourseBillingConfirmation::confirm()`. Una correcció del mateix scope i amb CSRF legítim que ometés l'acceptació UC019 fallava abans de revocar la confirmació fiscal anterior. El nonce antic continuava utilitzable segons la traça estàtica; no s'ha executat un cobrament ni una prova HTTP.

La identitat d'oferta es continua validant amb `identity($approved)` i vinculant a la sessió. L'acció fiscal i l'acceptació exacta `uc019_accept_offer === '1'`, quan és necessària, formen la condició `actionValid`. El confirmador autentica token, abast, sessió i CSRF, revoca el nonce anterior i després rebutja una acció no vàlida. Un CSRF fals no pot revocar consentiment legítim. Els cursos ordinaris continuen sense exigir acceptació d'una oferta que no tenen.

## Mateixa implementació, preservació de main

El `confirm()` de CURS a main ja porta el paràmetre `actionValid` i la revocació prèvia. Aquesta branca antiga #945 no el tenia: se'n recupera aquell mateix mètode i el tractament tipat de correccions a la pàgina, mantenint les altres parts de la branca. No s'importen dependències acadèmiques posteriors que la branca no porta.

A la candidata #1387, el port és únicament el canvi UC019 de la pàgina vigent. `CourseBillingConfirmation.php` de main queda intacte, així com el document acadèmic explícit, les millores de pagador i la resta del formulari actual. No es copia la classe antiga sobre el codi canònic ni es crea una altra política UC019.

## Proves propietàries adaptades

- `web/tests/uc128_billing_forms_csp_test.cjs`: conserva els contractes de fonts i els amplia a les cinc pàgines, inclosa la compartida per receptor; reemplaça l'expectativa antiga de rebuig anticipat del marcador PACK.
- `web/tests/uc128_form_recovery_test.py`: conserva plantilles, tokens, sessions i confirmadors reals; actualitza dependències, límits 120/121 del receptor i fixtures de main. Els adaptadors BD/lectors, el wrapper d'autorització CURS i el resolver d'URLs són dobles. No és una prova HTTP ni d'autorització BD real.
- Els casos nous primer creen i comproven un nonce A vàlid. Després comproven la revocació davant una correcció autenticada malformada i la preservació d'A davant CSRF fals; UC019 també comprova acceptació absent/array/0 i reconfirmació B correcta. Una sonda negativa només admet el codi exacte de nonce no confirmat, mai una excepció arbitrària.

Les proves adaptades requereixen la **candidata coherent #1387**, basada en main i amb els mateixos correctors GRUP/PACK dels propietaris #1370/#1006. No afirmen que l'arbre històric complet de #945 sigui una release ni en certifiquen la resta. No es copien dependències de main en bloc per aparentar un checkout complet d'aquesta branca.

## Evidència i límits

**EXECUTAT:** 7 comparacions estàtiques CURS; test CSP sobre les cinc fonts candidates, 5/5 contractes; anàlisi de sintaxi Python amb AST, sense invocar PHP; revisió independent de codi i fixtures. Els resultats corresponen a les fonts identificades al dossier conjunt i no als tests PHP.

**NO EXECUTAT / AJORNAT:** runner Python/PHP, lint PHP, suites natives, HTTP/navegador, MySQL, Redsys, AEAT, PDF/QR i SMTP, segons #1150. No s'han activat flags de l'entorn. Les variables sintètiques dels tests només s'aplicarien al procés de prova en una execució futura autoritzada.

S'actualitza també l'addenda de la decisió mínima amb les integracions PACK/UC088 comprovades i l'històric preservat. Aplicació de DEC-UC128-MINIM, DEC-UC087-DADES-FACTURACIO i DEC-GOV-UC-DEV; cap nova regla fiscal.

**SUPERADA PARCIALMENT PER aquesta correcció** l'afirmació que el guard general de CURS cobria també el rebuig previ de l'acceptació UC019. La implementació queda en branca i es consolida selectivament a [#1387](https://github.com/orgmeriemprismacat-del/verifactu/pull/1387), sense merge, desplegament, FTP, migració ni activació. La certificació de desenvolupament canònic requereix integració autoritzada a main.
