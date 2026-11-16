# DEC-PAY-GRUP-CURS-DOUBLE-CLOSE-MAIN-2026-11-16-01 — Integració del fix 1501 GRUP a main

- **Data d'aprovació:** 16/11/2026.
- **Estat de decisió:** ACORDADA (integració del codi, no desplegament).
- **Origen i aprovació:** petició expressa de la responsable del projecte «integra amb el main», després del diagnòstic del 503 a PAY-DEV per la ruta `ajax/mostrar_pagina_pagament_grup_automatic.php`.
- **Abast:** UC-016 / lector GRUP de PAY, classe de metadades `Curs` que també és utilitzada pel checkout PACK; exclusivament PR #1813.
- **Traçabilitat:** [PR #1813](https://github.com/orgmeriemprismacat-del/verifactu/pull/1813) · [runbook PAY-DEV](../../documentacio/07-operacio-i-desplegaments/PAY-DEV-GRUP-CURS-DOUBLE-CLOSE-2026-11-15.md).

## Problema, evidència i límit de causalitat

La traça del 15/11/2026 de PAY-DEV identifica `PAY_GROUP_VIEW_1501`, `stage=ENROLLMENT_SCOPE`, `site=ConnexioBBDD_PreparedStatment.php`, `line=274`, `class=Error`. A `Curs::__construct()`, quan no hi ha edició principal ni alternativa elegible, el fallback ja tanca la sentència i l'`else` interior la tornava a tancar. Un segon `mysqli_stmt::close()` pot fallar. El registre de l'hosting no exposa la pila completa, per tant la causalitat exacta amb cada GET 503 encara requereix comprovació.

## Decisió i alternativa descartada

Integrar selectivament #1813 en `main`: retirar **només** el segon `$connexio->closeStmt()` d'aquell `else`, mantenint `$this->estat=0` quan no hi ha edició elegible. Preservar el tancament ja executat, el tancament de la branca exterior, les comprovacions i els errors de base de dades. Actualitzar la font `web/app/Curs.php`, el mirall privat `sif/private/checkout-release/Curs.php`, el SHA-256 de `Curs.php` en `release-manifest.json`, la prova `run-pay-curs-double-close-no-db.cjs` i el runbook.

**Descartat:** modificar globalment `ConnexioBBDDSTMT::closeStmt()` per silenciar errors, alterar les regles d'elegibilitat, crear edicions o modificar dades per forçar el pagament. No incorporar canvis aliens de PR obertes ni sobreescriure avenços recents de `main`.

## Límits, comprovacions i riscos

- **DOCUMENTAT:** PR, runbook i aquesta decisió.
- **IMPLEMENTAT:** fix preparat en #1813; integració a `main` subjecta a verificació de fusió efectiva.
- **PROVAT:** inspecció de fonts, comparació byte-a-byte WEB/PAY i manifest/contractes documentats a la PR; proves natives PHP/Node, MySQL8 i HTTP real no acreditades en aquest pas.
- **VERIFICAT AL HOSTING:** NO; la capçalera de traça de la petició nova s'ha de correlacionar al log per confirmar l'error concret.
- **DESPLEGAT:** NO; FTP a `SIF_PAY_WEB_ROOT` privat i WEB-DEV pendent, independent de `main`.
- **GO/NO-GO:** GO per a fusió de codi revisat a `main` per autorització expressa; NO-GO per afirmar que el 503 és resolt al hosting, fer reintents de cobrament, modificar tokens/cookies, imports/IDPAG, factures, AEAT o activar PRE/PROD.
- **Acceptació posterior:** `php -l` sobre els dos `Curs.php`, `node sif/tests/run-pay-curs-double-close-no-db.cjs`, prova del diagnòstic grup sense BD i GET del mateix enllaç original regenerant la vista (sense POST de pagament); comprovar el desplegament del mirall privat real.

## Resultat efectiu de la integració (16/11/2026)

- **PR #1813:** FUSIONADA i tancada a `main`.
- **Merge SHA:** `3a6790d01d197d792b93e9537013f5323c260f7a`.
- **Verificació de fonts a `main`:** `web/app/Curs.php` i `sif/private/checkout-release/Curs.php` tenen el mateix blob SHA, `2f98a65808f44af726f6f60f5500ce69a7308cb6`. El manifest conté exactament una entrada `Curs.php` amb SHA-256 `40f8efcc169e613379155d0c5ac22ef01d339bfd3d3f7e672aecccbdeeedfa45`. La prova source-only i el runbook hi són presents.
- **Estat real:** DOCUMENTAT sí; IMPLEMENTAT a main sí; contrast de fonts sí; proves natives PHP/Node, MySQL8 i HTTP host no executades en aquesta integració; verificació del 503 i FTP pendents. No desplegat ni autoritzat PRE/PROD.
