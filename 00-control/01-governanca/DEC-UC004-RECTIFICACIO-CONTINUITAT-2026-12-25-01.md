# DEC-UC004-RECTIFICACIO-CONTINUITAT-2026-12-25-01

**Acord exprés:** Meriem, 25/12/2026, demana completar rectificatives agrupades i integrar-les a main en mode transitori, sense activar cap flag. Continuïtat de [DEC-UC004-RECTIFICACIO-MEMBRES](DEC-UC004-RECTIFICACIO-MEMBRES-2026-12-25-01.md), sense superar-ne el criteri fiscal.

- Original i línia fiscal immutables; la capacitat vigent es redueix únicament amb prova ALTA i confirmació UC005. En substitució, document fiscal vigent R, amb origen econòmic UUID F1. No generar un nou deute.
- Cobraments nous: CHARGE amb membre/s explícit/s, net per matrícula i els lots originals verificats després del callback; rebut històric només reutilitzable si coincideix amb l'atribució. L'excés d'un membre no compensa altres.
- Baixes: comprovar tots els efectes rectificatius que modifiquen la matrícula, amb darrer document i aprovació explícita; devolució UC028 només amb l'origen econòmic i el moviment real.
- Workspace: selector de membres i imports finals, mode i classificació fiscal expressa, motiu documentat. SIF deriva l'import, previsualitza, i només amb gates ja habilitats grava proposta, aprova i emet. No automatitzar classificació fiscal ni devolució. Substitució després de diferències prèvies, increments, rectificatives antigues sense prova individual i casos especialistes continuen en revisió.
- Alternatives descartades: carregar el total F1 original com a deute vigent, moure els lots a la nova R, imputar saldo per FIFO a una matrícula no seleccionada o inferir l'abast d'una rectificativa per l'import.
- Pendent implementació: productor de proposta de rectificació integrat directament a Baixes; el flux de Baixes consumeix la prova de la rectificativa emesa però no crea automàticament la proposta. Validació fiscal de classificacions i representació documental, QA real de concurrència MySQL, HTTP, DEV/PRE/PROD, desplegament i proves d'integració pendents. No es declara tancament operatiu.
- Evidència: suite uc004-grouped-lifecycle-no-db.php (38 PASS), sintaxi PHP WASM i Node. Sense canvi d'ACL, flags, migracions, crons ni execució de cobrament/retorn.

**Actualització 2026-12-26:** la proposta directa des de Baixes i el cas S després d'I confirmades es desenvolupen a [DEC-UC004-RECTIFICACIO-BAIXES-S-2026-12-26-01](DEC-UC004-RECTIFICACIO-BAIXES-S-2026-12-26-01.md). Els bloquejos de l'apartat corresponent se substitueixen per aquesta decisió acotada; l'acceptació fiscal i operativa i els gates continuen pendents.
