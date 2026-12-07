# UC-090 — barreres sobre intents Redsys i enllaços de pagament genèrics

**27/10/2026 · PR #1295 / desenvolupament parcial / sense merge o desplegament.**

## Problema resolt amb codi

Les entrades especialitzades `RedsysCoursePaymentIntentService`, `RedsysPackPaymentIntentService` i `RedsysGroupPaymentIntentService` ja aplicaven el guard `LateDiscountPendingReviewFence` sobre l'operació o els participants congelats. Tanmateix, `RedsysPaymentIntentService::create()` encara admetia invocacions internes directes `CURS`/`USOC_ALUMNE` **sense cap gate UC090**. També `PaymentLinkService::issue()/resolve()` comprova només l'operació del token, no una revisió anterior d'una altra operació de la mateixa inscripció.

El nou `LateDiscountCourseIntentReviewBoundary` serialitza **FLOW → comprovació UC090 → emissió/replay DS_ORDER**. No autoritza `PENDING` si hi ha descompte pendent, ni en un reintent sobre el mateix `DS_ORDER`. És propietari de la transacció només quan el caller no en té cap; un commit incert no es tracta com a ACK d'una autorització bancària. La invocació està integrada al final de `RedsysPaymentIntentService::create()` després de validar signatura de l'ordre, dades, origen i snapshot, i abans de buscar o persistir l'intent. Aplica estrictament a `CURS` i `USOC_ALUMNE`; els altres canals conserven els seus processos congelats propis i no es tracta el seu IDPAG com a matrícula.

El nou `LateDiscountPaymentLinkReviewBoundary` obté primer la matrícula de `commercial_operation` **sense prendre un row lock**, pren el mutex FLOW si l'origen és `INSCRIPCIO`/`CURS`/`USOC_ALUMNE`/`UC116_DOC` o `CURS_PAYMENT`, rellegeix la mateixa operació amb FOR UPDATE i exigeix identitat `UUID_OPERATION+SOURCE_TYPE+SOURCE_ID` invariable. Comprova revisió de l'operació **i de qualsevol font UC116/INSCRIPCIO associada a la mateixa matrícula**. Aquest ordre s'aplica a `PaymentLinkService::issue()` i `resolve()`. Per resoldre un token ja emès, llegeix el link primer sense lock, després **FLOW → OPERATION → REVIEW → LINK FOR UPDATE**, i rebutja el token si ha canviat la vinculació o estat abans de marcar-lo accedit. Això evita que un enllaç existent passi a usable mentre la matrícula està pendent, sense invertir locks davant l'emissor.

Els contractes `CURS_PAYMENT` es validen per `ID_INSC:<id>|IDPAG:<id>|PAID_BEFORE:<cèntims>` en lloc d'inferir la matrícula d'una font PACK/GRUP. Els casos compartits continuen sota els guards específics, sense cap atribució fictícia de titular o factura.

## Proves

Proves locals PHP 8.4 amb dobles de matrícula/BD:

- `LateDiscountCourseIntentReviewBoundaryContractTest.php`: **19 PASS / 0 FAIL**; transacció pròpia/preexistent, lock, descompte pendent, reintent bancari, ACK de COMMIT incert, ROLLBACK incert.
- `LateDiscountPaymentLinkReviewBoundaryContractTest.php`: **22 PASS / 0 FAIL**; fonts directes i fraccionades, reconfirmació d'origen, revisió anterior, ordre de locks i exclusió de falses matrícules PACK/GRUP.
- `LateDiscountPaymentLinkServiceIngressFakePdoTest.php`: **versionat però NO executat**, ja que el runner requereix el servei genèric complet amb dependències de test. No usar aquest runner per certificar el nou productor fins executar-lo.
- Els fitxers PHP dels dos boundaries i els dos runners executats han passat `php -l`, i els hashes locals coincideixen amb blobs GitHub. Les proves funcionals amb MySQL8, token HTTP i concurrència física estan ajornades.

## Mancances que no resol aquest lot

Aquests guards de **prepagament** no són un nou classificador fiscal, ni actualitzen el preu quan un descompte és aprovat/rebutjat. Continua essent responsabilitat de les UC 020/116, de la font de preu i de l'acceptació expressa de l'oferta que es reprèn. Els productors WEB estan en dos dominis/BD i requereixen contrast final amb `main`; els nous guards sobre SIF no acrediten tots els camins antics de WEB.

El circuit posterior UC090 encara té restricció F1 del preu complet amb un pagador directe. Multifactura/multireceptor, col·lector bancari independent, classificació humana UC074/UC005 i integració completa continuen pendents. `main` ha avançat mentre la PR era DRAFT; no sobreescriure `SensitiveDiscountPaymentFence` canònic ni altres correccions de main en un merge massiu. Cap activació, DDL, Redsys, transferència o correu SMTP per aquest lot.
