# UC-090 — Contracte de concessió comercial postcobrament

**Data:** 27/10/2026. **PR #1295 DRAFT / NO-GO.** El cas encara no està implementat de punta a punta.

## Increment de codi

- `LateDiscountPostpaymentCommercialDecisionPolicy`: verifica en cèntims exactes el preu original i el descomptat, regla autoritzada i versionada, vigència en el moment del cobrament, màxim de retroactivitat, acumulació compatible amb descomptes originals, evidència privada lligada al sol·licitant i permisos de l'actor. La funció no llegeix el navegador i retorna el contracte que consumeix `LateDiscountPostpaymentApprovalJournal`; no altera cap factura, registre AEAT, cobrament ni saldo.
- `LateDiscountPostpaymentVerifiedDecisionReader`: entrada del callback `readLockedApproval` de l'emissor comercial existent. Resol l'intake des del lector immutable, exigeix una autorització per expedient vigent i invoca els lectors de regla, quote i prova privada **del backend**. Rebutja fonts incompletes i no permet que un POST afirmi que la regla o el dret són vàlids.
- `LateDiscountPostpaymentApprovalJournal::recordFromIntakeWithCoverage()`: mètode afegit al lot anterior, consumeix aquest callback i persisteix aprovació comercial, cobertura SIF N:M i enllaç 1:1 en una transacció del caller.

## Evidència i limitacions

S'havia preparat en un workspace local un prototip amb el mateix contracte i s'hi han executat `LateDiscountPostpaymentCommercialDecisionPolicyPureTest.php` (**46 PASS**) i `LateDiscountPostpaymentVerifiedDecisionReaderPureTest.php` (**16 PASS**) en PHP CLI 8.4.24, a més de les 32 comprovacions del registre de peticions. **Els dos fitxers de producció publicats ara a GitHub estan reconstruïts amb el mateix comportament previst, però no tenen hashes idèntics als fitxers locals provats. Per tant, aquests 62 PASS NO són proves acreditades dels nous blobs GitHub.** Cal copiar els blobs finals i executar una regressió exacta abans de donar-los per PROVATS.

Cap prova de MySQL8 ni de l'endpoint HTTP real; no aplicació de migracions, no FTP, no credencials de producció, no emissió de documents, no devolució i no saldo.

## Pendent per tancar P0-A

Les closures del nou lector no són encara un productor complet. Cal implementar/identificar com a fonts autoritzades i actuals: un catàleg de regles comercials amb període de vigència i retroactivitat, el preu original i el preu autoritzat congelats sense ús de dades POST, la compatibilitat de descomptes i la custòdia/verificació privada de les evidències i del permís per expedient. És necessari llavors connectar el servei a una acció interna de Secretaria autentificada, amb `request_id` estable, auditoria, recuperació i proves de locks. **No reutilitzar la font de quote UC-020b de prepagament com si certifiqués una compra ja cobrada**.

Queden també pendents P0-B (guards dels canals), P0-C (lots liquidables per pagador), P0-D (UC-074/UC-005 per factura) i P0-E (elecció del pagador, executor, outbox i recuperació). Cap component de la UC-090 pot elevar una resposta de previsualització a autorització financera.
