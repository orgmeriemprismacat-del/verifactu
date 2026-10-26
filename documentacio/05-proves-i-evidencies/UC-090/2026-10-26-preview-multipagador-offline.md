# UC-090 — Evidència local del preview N:M / multipagador

**Data:** 26/10/2026. **PR:** #1295 (DRAFT / NO-GO). **Entorn local:** PHP 8.4.24 CLI, sense MySQL/HTTP, sense desplaçar diners.

## Execució real

Es va executar el runner de la nova peça PHP i la delegació del planificador en una estructura local idèntica a \`sif/src/Service/\` i \`sif/tests/Unit/\`. Les rutes dels \`require_once\` apunten als fitxers reals de \`src/Service\`, no a classes duplicades sota tests.

~~~bash
php -l sif/src/Service/LateDiscountMultiPayerSettlementPreview.php
php -l sif/src/Service/LateDiscountUseCasePlanner.php
php -l sif/tests/Unit/LateDiscountMultiPayerSettlementPreviewPureTest.php
php sif/tests/Unit/LateDiscountMultiPayerSettlementPreviewPureTest.php
~~~

**Resultat observat:** tres lints PHP sense errors; runner **34 PASS / 0 FAIL**. No és un resultat de GitHub Actions ni d'una suite global.

## Casos inclosos

- 100 € abans / 80 € després / 100 € pagats → superàvit **candidat** 20 €; cap autorització de diners.
- 50 € pagats → deute 30 € i zero superàvit; mai devolució fictícia.
- Dues fraccions de 60 € i 40 € del mateix pagador → candidata 20 € i dos UUID_PAYMENT preservats.
- Mateixes fraccions amb pagadors diferents sobre la mateixa línia → import NO atribuït, \`SHARED_LINE_PAYER_ALLOCATION_REVIEW\`.
- Devolució prèvia, saldo ja creat o reversió → no comptar dues vegades els cèntims; reversal i REFUND del mateix lot sense classificació separada → rebuig.
- Dues factures amb deute i possible superàvit → **no** compensar silenciosament.
- Rebuig de moviment duplicat, pagament amb pagadors incompatibles, línia aliena, import aprovat inconsistent, pagament superior a preu original, floats, identificadors invàlids i fonts buides.
- Estabilitat de \`preview_input_fingerprint\` davant inversió de l'ordre dels lots, i crida efectiva des del planificador.

## Integritat exacta de les fonts provades

\`git hash-object\` dels fitxers locals revisats va retornar:

- \`397c6d5a28a7d7569861ad19ccca0768c34d1a4d\` — classe nova.
- \`7dddee46a4604cff8c20ee0d0673d7492457295a\` — planificador.
- \`3507b280917567af40b22c09853c891ae9e58d7d\` — runner final amb ruta real.

Els SHA de blob del GitHub corresponents s'han contrastat. Aquesta és evidència **local i de codi exacte**, no una certificació de la integritat de l'extracció de totes les dades reals que, en una futura integració, proveirà les línies i els lots.

## No cobert

Cap font de dades real SIF/WEB, MySQL 8, classificació fiscal UC-074, autenticació Intranet, consentiment del pagador, liquidació, idempotència concurrent, outbox, HTTP, CI, Redsys, AEAT ni banca. No s'ha aplicat SQL, enviat cap correu ni executat una transferència/saldo. La previsualització **mai** retorna \`financial_effect_authorized=true\`.
