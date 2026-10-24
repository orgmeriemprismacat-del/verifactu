# UC-090 — Elecció del client posterior al cobrament: prova pura

**Data:** 24/10/2026. **Main de base de la PR:** 62755589d449ea8ba2ce49a43f37bf2987e4bd74; comprovació main posterior: 0393b9b277791c08b3c16e25749151492b6e775a. **Entorn local:** PHP 8.4.24 CLI, sense MySQL.

- Codi: sif/src/Service/LateDiscountCustomerChoicePolicy.php, Git blob 294a38d03b63ce69877374e87eb8877b80f41a35, comprovat contra git hash-object.
- Prova: sif/tests/Unit/LateDiscountCustomerChoicePolicyPureTest.php, Git blob c23ea38d5c33235ce7dcb97c8e72313041e06470, comprovat contra git hash-object.
- php -l dels dos fitxers: PASS, sense errors de sintaxi.
- php sif/tests/Unit/LateDiscountCustomerChoicePolicyPureTest.php: **18 PASS / 0 FAIL**.

Comprovacions: cap superàvit; resposta pendent sense opció predeterminada; dues modalitats explícites; cap autorització de moviment per elecció; import enter de cèntims conservat; superàvit negatiu rebutjat; elecció sense superàvit rebutjada; consentiment sense modalitat rebutjat; resposta sense consentiment acreditat rebutjada; modalitat desconeguda o minúscula rebutjada.

**Límit:** la prova executa exclusivament una política pura. No verifica identitat real del pagador, reclamació de descompte, data, elegibilitat, relectura de SIF/WEB, assignació de pagaments, persistència de tria, idempotència duradora, cap factura, devolució, saldo, correu, AEAT, PDF, navegador, BD o entorn. **NO-GO UC-090 completa; proves d'entorn NO EXECUTADES**.
