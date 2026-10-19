# UC-112/63 · Reemissió verificada compartida CURS i USOC

> **Revalidació de fonts 19/10/2026 sobre candidat `5902b479a43e05a2eaa3b352b7a8a9ab0ef221f8`:** 17/17 controls de codi/guard/ledger PASS per inspecció de blobs; 11/11 PASS del gate pre-TPV, 52/52 PASS de contractes de fonts i 6/6 fixtures, aquests darrers tres en V8 amb sistema de fitxers virtual alimentat per blobs GitHub. **No són PASS del PHP executat al checkout** ni MySQL/Redsys. [Evidència JSON amb els SHAs i límits](../../05-proves-i-evidencies/UC-112/2026-10-19-shared-verified-retirement-cur-usoc-static.json).

**Data:** 19/10/2026 · **Branca candidata:** [PR #1181](https://github.com/orgmeriemprismacat-del/verifactu/pull/1181), no integrada a main. Ampliació del guard de retirada implementat al dossier [62](62-reemissio-usoc-retirada-verificada-i-callback-tarda-2026-10-19.md).

## Defecte CURS

Després de `VerifiedIntentRetirementService::retire()`, l'operació comercial CURS pot tornar de `INTENT_CREATED` a `READY_FOR_PAYMENT`, amb `UUID_INTENT=NULL`. `CoursePaymentCommercialStager::stage()` ja validava els termes comercials, però la via que crea una nova ordre no exigia tornar a consultar la traça de retirada ni detectar un callback/pagament tardà de les ordres bancàries anteriors. L'estat comercial no acredita per si sol que la retirada bancària segueixi impagada.

## Implementació

`RedsysCoursePaymentIntentService::createUsingTrustedContext()`, **després** del staging comercial transaccional i **abans** de decidir si es reutilitza `UUID_INTENT` o es crea una altra `DS_ORDER`, detecta l'operació existent `operation_created=false` i `uuid_intent=NULL`. Rellega l'operació comercial `FOR UPDATE`, exigeix `READY_FOR_PAYMENT`/sense intenció i invoca `assertVerifiedIndividualRetirementStillUnpaid(PDO, operation, idpag, inscriptionId, 'CURS')`.

El mateix mètode privat gestiona la via USOC amb `'USOC_ALUMNE'`, restringint explícitament els tipus acceptats. El `SOURCE_TYPE` del registre immutable es filtra amb un paràmetre SQL, no s'infereix del client. La comprovació llegeix **totes** les retirades d'aquella operació, contrasta `UUID_INTENT` i `DS_ORDER` amb l'intent original `CANCELLED`, el pagador, inscripció, integritat `SNAPSHOT_SHA256`, la referència, digest bancari, actor i data UTC, i consulta de nou les cinc fonts bancàries sota locks. Qualsevol prova tardana, prova incompleta o error SQL bloqueja una nova ordre.

- **Primer checkout CURS:** operació creada nova, no necessita registre de retirada.
- **Reús CURS d'intent pendent:** segueix el guard bancari PENDING ja implementat.
- **Reemissió CURS després de retirada:** exigeix prova de retirada encara vàlida de **totes** les ordres cancel·lades.
- **USOC:** conserva exactament la mateixa verificació de retirada i els seus guards de pagament/factura/estat.
- **DEC-UC112-RENEWAL:** no s'inventa un nou consentiment ni una verificació bancària; una reemissió només és legítima amb prova real i definitiva d'impagament.

## Regressions i estat

S'ha estès `run-uc112-specialized-bank-reuse-no-db.php` amb el filtre `SOURCE_TYPE` en el PDO sintètic i casos CURS: retirada correcta, callback signat tardà, cobrament tardà, absència de prova, digest del snapshot fals i restauració neta. El runner també comprova a nivell de font l'ordre de la crida entre `stage()` i `if ($staged['uuid_intent'] !== null)`.

**Revisió de codi:** dependències i punts de crida identificats i candidat publicat; el nou runner **no s'ha executat íntegrament** sobre un checkout PHP. MySQL8/concurrència, Redsys, worker, AEAT/PDF/SMTP, DEV/PRE i paquet físic no verificats. Això no invalida el desenvolupament de codi, però no permet declarar GO en entorn.

**Regles no modificades:** UC-115 PAUSADA, matrícula persistent UC-106, F-01/F-03 sense activació. Cap merge, DDL, flags, FTP, banc o desplegament.
