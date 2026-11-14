# DEC-REDSYS-TERMINAL-IDENTITAT-2026-11-14-01 — Zeros inicials al terminal de notificació

**Data:** 14/11/2026  
**Estat de decisió:** PENDENT DE DECISIÓ (proposta tècnica basada en diagnòstic de DEV; no hi ha una aprovació explícita de fusió o desplegament).  
**Àmbit:** SIF PAY, UC-003 / UC-014 / UC-063 / UC-086; ingrés de callbacks Redsys autenticats.  
**Efecte fiscal/comercial:** cap regla nova; cap factura ni cobrament creat per aquesta proposta.

## Evidència d'incidència

En DEV, els intents `529646574140` i `980363738478` conserven `TERMINAL='24'`, mentre la notificació signada de Redsys informa `terminal='024'`. Import, moneda i `DS_ORDER` coincideixen. Ambdós tenen resposta `9754` (autenticació no autoritzada), evidència `REVIEW_REQUIRED` i incidència `SIGNED_INTENT_MISMATCH`; no hi ha notificació canònica ni cua de cobrament per aquests intents. Els intents correctes de terminal `001` usaven `HMAC_SHA512_V2`.

## Regla tècnica proposada

- Només en la comparació d'identitat de terminal de `RedsysCallbackService::assertMatchesIntent`, acceptar la mateixa identitat numèrica amb zeros inicials de presentació (`24` = `024`, `1` = `001`).
- Exigir exclusivament 1 a 3 dígits decimals i valor positiu abans de normalitzar. `24` != `025`; rebutjar `0024`, `024 `, `24x`, `000`, valors buits, negatius o no numèrics. No fer cap cast lax.
- Conservar el `DS_ORDER` exacte (case-sensitive), l'import en cèntims, la moneda i la validació criptogràfica de la signatura. La normalització de terminal no ha d'aplicar-se a dades signades persistides ni a l'intent immutable.
- `9754` ha de continuar sent `ERROR`, sense `redsys_callback_queue`, `payment_transaction` ni `factura`. La correcció d'identitat **no** resol l'autenticació EMV3DS2 a Redsys.
- Les evidències preexistents en `REVIEW_REQUIRED` continuen immobilitzades. Cap replay, canvi d'estat, regeneració de notificacions, factura, modificació SQL o creació d'ordres sense conciliació bancària i aprovació operativa separada.

## Alternatives descartades per a la candidata

- `CAST` SQL, cast PHP permissiu o acceptar terminal diferent: compromet la identitat bancària.
- Sobreescriure el terminal històric a la base de dades, signatura, evidència o snapshot: destrueix procedència.
- Promoure `REVIEW_REQUIRED` a cobrament automàtic o reexecutar dos `DS_ORDER` amb `9754`: risc de doble efecte econòmic i manca d'autorització bancària.
- Canviar claus SHA-512/SHA-256, terminal al runtime o configuració 3DS per resoldre només la desigualtat textual: no correspon a la causa de `SIGNED_INTENT_MISMATCH`.

## Traçabilitat i límits de proves

- Codi: `sif/src/Service/RedsysCallbackService.php`.
- Regressió unitària: `sif/tests/Unit/RedsysCallbackIntentIdentityUnitTest.php` (casos positius, negatius i resposta `9754`).
- **DOCUMENTAT:** proposta en aquesta branca.
- **IMPLEMENTAT:** candidata en branca; no fusionada.
- **PROVAT:** verificació conceptual local del comparador de decimals; l'execució de la suite completa/CI sobre els blobs de la PR resta pendent.
- **VERIFICAT A HOSTING:** no. **DESPLEGAT:** no.
- **GO/NO-GO:** mantenir DRAFT/NO-GO fins a aprovació, tests PHP/MySQL8 amb entorn sintètic, revisió de fronteres de signatura/incident i prova real DEV de rebutjos i autoritzacions. No s'ha de reproduir cap pagament real per validar el comparador.
