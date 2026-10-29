# UC-019 · Consolidació de la denegació i oferta ordinària/Alumne PrisMa

**Tall revisat:** main `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; continuació de #1004 sobre `964b6ed3d56873d1fc829d28116d7c37d17aa736`, no integrada. #987 es conserva tancada sense merge; #991 continua independent. [Regla ratificada i procedència](../../../00-control/01-governanca/DEC-UC019-DENEGACIO-TARIFA-2026-10-16-01.md).

## Recorregut i recuperació

1. Cua/consulta de secretaria → sessió/rol/CSRF → HMAC → API SIF DEV amb parell físic sif_dev/web_dev. La responsable comprova la resposta FEUSOC. No s'accepten imports, elegibilitat AP, pagador o destinatari des del navegador.
2. Sobre denegació pendent, consulta SIF sense escriptura per descartar intencions Redsys de la IDPAG, casos de finançament, operacions CURS/INSCRIPCIO/USOC i línies fiscals. Efectes previs o errors tècnics bloquegen el canvi; no es concilien automàticament. La protecció de productors pendents i la concurrència multi-BD requereixen integrar #996 i les proves finals: aquestes lectures no són una transacció distribuïda.
3. Journal SIF REQUESTED amb UUID/actor/sentit → WEB `FOR UPDATE`. Exigeix InnoDB en inscripcions i la taula nova, matrícula activa no TALLER, IDPAG positiu, VALID_DESC=0, model explícit, cap cobrament/factura/generació WEB. Consulta curs/tarifa ordinària i historial AP autoritatius; si és AP exigeix una única tarifa AP vigent aplicable a curs/hores/edició. Preu en cèntims exactes. Sense tarifa AP coherent, falla; no descarta el dret per oferir una tarifa diferent silenciosament.
4. Una sola transacció WEB insereix oferta amb requestId/model/import anterior/edició/tarifa/base/descompte/net i aplica CAS sobre la mateixa inscripció: TIPUS_DESC=0 ordinari o 1 AP, VALID_DESC=2, A_PAGAR=net complet, USOC_PAYMENT_MODEL/ENTITAT=NULL. Conserva la quote original i tots els documents. L'oferta és insert-only; no s'actualitza en reintents.
5. SIF complete ja admetia una denegació reclassificada 0/1. Verifica COMMITTED i encua una notificació única. Timeout abans de WEB → mateix requestId; després del commit WEB → mateix requestId reconcilia i recupera l'outbox; pèrdua després de COMMITTED → recupera encuament. Un altre requestId, canvi de sentit, preu/model/destinatari discordant → conflicte. Oferta absent en un antic VALID_DESC=2 → revisió, sense reconstrucció silenciosa.
6. Preview i resultat mostren ordinària/AP i import íntegre alumne, USOC 0.00. L'outbox inclou l'oferta verificada, identitats i hash; cap nom, DNI, email, token o URL. El worker privat revalida font/recipient/oferta abans i després del claim; avís denegat informa l'import i ofereix accés segur de 24 h. SMTP incert deixa SENDING, sense reenviament automàtic. Dry-run i destinatari QA per defecte/autorització DEV preservats.
7. Secretaria pot regenerar l'accés després de l'últim COMMITTED/2 concordant amb el requestId de l'oferta. Token `DENIED_USOC_ORDINARY`/`DENIED_USOC_PRISMA`, diferent dels dos models aprovats. PAY verifica destinatari, matrícula única, TIPUS_DESC=0/1, VALID_DESC=2, model USOC NULL i entitat buida. No admet un token d'aprovació sobre la nova oferta ni el token d'oferta sobre un USOC vigent. El selector real obre PagamentCursAutomatic; checkout/billing/confirmació i validació d'import continuen obligatoris.
8. El resolver AP llegeix la prova congelada d'aquesta denegació: no intenta recuperar la nova tarifa amb DATA_INSC de l'antiga alta USOC. Ordinary continua CURS; AP conserva el seu staging i descompte. **L'accés AP encara topa amb el guard compartit de #996 indicat sota.**

## Proves i límits

**FAIL reproduït al HEAD anterior #1004:** el writer exacte denegava finançament i deixava TIPUS_DESC=4 quan s'esperava 0/1. Execució amb PDO simulat: `FAIL original rule: expected TIPUS_DESC=0; actual TIPUS_DESC=4`.

**PASS executat ara:** 35 execucions (29 runners/contractes, sis gates OFF); 33 lints PHP/JS; YAML parse PASS. PHP 8.3.6 / Node v24.19.0, arbre local parcial amb autoloader real i adaptadors explícits. Nova suite: 91 comprovacions de preu/ambdós models, AP/ordinària, efectes previs, missing/ambiguous/error, rollback, pèrdua de resposta postcommit, reintent congelat, notificació, regeneració i resolver. CAS anterior ampliat 42; selector PHP real amb DB/renderers aïllats 15; controlador JS real amb DOM/fetch 17. Altres regressions preexistents conservades i executades. [Sortides, manifest i hashes](../../05-proves-i-evidencies/UC-019/2026-10-16-denegacio-oferta-ordinaria-ap.json).

**Revisió estàtica:** taula InnoDB i CAS, filiació de quotes conservada, només escriptures acadèmiques pròpies, fonts original/codi-drive immutables, files de PR solapades excloses. No equival a proves MySQL de locks ni al checkout fiscal complet.

**NO EXECUTAT:** DDL/MySQL/dues sessions, grants, HTTP/HMAC/sessió reals, menú/hosting/runtime, SMTP QA/proveïdor, Redsys/callback tardà, acceptació real, factura AP/ordinària, dues potes USOC, PDF/QR/AEAT i E2E. Verificacions d'entorn ajornades expressament al final del desenvolupament. Cap activació o desplegament.

## Dependència de codi comprovada, sense implementació competidora

**#996 @ `6d3940b0d21d2483691e1afb1ff51d27ab3b29cd`:** `sif/src/Service/RedsysCoursePaymentIntentService.php`, branca AP, encara rebutja qualsevol VALID_DESC diferent d'1. La mateixa condició existeix a main. S'ha executat aïlladament el fragment exacte amb TIPUS_DESC=1/VALID_DESC=2: `Alumne PrisMa discount is not in a payable state.` (FAIL funcional reproduït del guard, no execució de tot el servei). No es modifica aquí aquell fitxer ni `web/inc/JasomNovicePaymentGate.php`, també propietat de #996.

**Contracte requerit al front propietari:** mantenir rebuig documental pendent/denegat general; exceptuar únicament AP reclassificat per denegació USOC amb `UsocSecretaryDenialOffer::validate()` concordant, no acceptar VALID_DESC=2 sense prova, conservar journal/snapshot i consentiment existent. El resolver AP preparat en aquesta PR retorna `UC019_DENIED_AP_FROZEN_V1`; no substituir-lo per una aprovació inventada. Coordinar la dependència abans d'integrar/activar la ruta. #963 no cobreix USOC. #867 i #991 segueixen els seus fronts econòmic i identitats, sense duplicació.

## Configuració i dades posteriors

Migració WEB additiva `web/database/migrations/2026_10_16_usoc_secretary_denial_offer.sql` **preparada, NO executada**. Revisar esquema real abans d'aplicar-la amb autorització; la taula nova i inscripcions han de ser InnoDB. Compte WEB writer: SELECT de matrícula/curs/preu/descomptes/historial i SELECT,INSERT d'oferta; UPDATE restringit a VALID_DESC,TIPUS_DESC,A_PAGAR,USOC_PAYMENT_MODEL,ENTITAT. Cap UPDATE/DELETE d'oferta/quote/fiscalitat. Compte lector PAY/SIF: SELECT d'oferta. Plantilla inactiva actualitzada; cap credencial o grant real.

Dades sintètiques finals: cada model × AP/no-AP, tarifa única/missing/ambiguous, membresia confirmada/denegada, sense/amb efectes, tall abans/després de cada commit, dos operadors, oferta caducada/regenerada i callback antic. No backfill dels denegats històrics: revisió expressa de procedència i efectes abans de qualsevol canvi.

**Estat:** regla preexistent ratificada; oferta/notificació/accés consolidats i provats localment EN BRANCA. Dependència AP a #996 PENDENT DE CODI. Proves finals NO EXECUTADES. UC-019 global PARCIAL, no acabada, no desplegada.

## Classificació de fitxers del candidat

L'annex cobreix tots els paths de #1004; «pendent de promoció» vol dir preparat en branca però absent d'aquesta forma a main. «Adaptat» inclou la procedència de #987 o la regla original, sense considerar incorrecta qualsevol diferència amb l'origen. Dependències canòniques de main no modificades: journal/repository, lectors CURS/quotes, outbox i checkout; no són implementacions absents. Original/Intranet i codi-drive/Intranet són **substituïts en el circuit canònic**, conservats intactes com a fonts; no es promocionen els documents antics sense aquesta revalidació.

| Fitxer | Classificació vigent |
| --- | --- |
| `.github/workflows/uc019-secretaria-offline.yml` | adaptat; en branca, no main |
| `00-control/01-governanca/DEC-UC019-DENEGACIO-TARIFA-2026-10-16-01.md` | adaptat; en branca, no main |
| `00-control/01-governanca/DEC-UC019-SECRETARIA-DEV-2026-10-16-01.md` | pendent de promoció (preservat del candidat anterior); en branca, no main |
| `00-control/01-governanca/registre-decisions.md` | adaptat; en branca, no main |
| `documentacio/04-casos-us/UC-019/2026-10-16-denegacio-oferta-ordinaria-ap.md` | adaptat; en branca, no main |
| `documentacio/04-casos-us/UC-019/2026-10-16-secretaria-dev-segura.md` | adaptat; en branca, no main |
| `documentacio/04-casos-us/UC-019/2026-10-16-secretaria-implementacio-comunicacio.md` | adaptat; en branca, no main |
| `documentacio/04-casos-us/UC-019/README.md` | adaptat; en branca, no main |
| `documentacio/05-proves-i-evidencies/UC-019/2026-10-16-denegacio-oferta-ordinaria-ap.json` | adaptat; en branca, no main |
| `documentacio/05-proves-i-evidencies/UC-019/2026-10-16-secretaria-implementacio-comunicacio.json` | adaptat; en branca, no main |
| `documentacio/05-proves-i-evidencies/UC-019/2026-10-16-secretaria-notificacions-evidencia.json` | adaptat; en branca, no main |
| `documentacio/05-proves-i-evidencies/UC-019/2026-10-16-secretaria-static-boundary.json` | adaptat; en branca, no main |
| `intranet/SifInternalUsocClient.php` | pendent de promoció (preservat del candidat anterior); en branca, no main |
| `intranet/UC019SecretaryAccess.php` | adaptat; en branca, no main |
| `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | adaptat; en branca, no main |
| `intranet/alumnes-validar-descomptes.php` | pendent de promoció (preservat del candidat anterior); en branca, no main |
| `intranet/js/uc019-secretaria.js` | adaptat; en branca, no main |
| `intranet/tests/uc019-secretaria-boundary.test.cjs` | adaptat; en branca, no main |
| `intranet/tests/uc019-secretaria-runtime.test.cjs` | adaptat; en branca, no main |
| `sif/config/sif.php` | pendent de promoció (preservat del candidat anterior); en branca, no main |
| `sif/config/uc019-secretaria.runtime-secrets.example.ini` | adaptat; en branca, no main |
| `sif/public/api/usoc/manage.php` | pendent de promoció (preservat del candidat anterior); en branca, no main |
| `sif/scripts/process-usoc-secretary-notifications.php` | pendent de promoció (preservat del candidat anterior); en branca, no main |
| `sif/src/Database/ConnectionFactory.php` | pendent de promoció (preservat del candidat anterior); en branca, no main |
| `sif/src/Service/LegacyPrismaStudentPriceSnapshotResolver.php` | adaptat; en branca, no main |
| `sif/src/Service/UsocSecretaryDenialOffer.php` | adaptat; en branca, no main |
| `sif/src/Service/UsocSecretaryLegacyWriter.php` | adaptat; en branca, no main |
| `sif/src/Service/UsocSecretaryNoticeDeliverySource.php` | adaptat; en branca, no main |
| `sif/src/Service/UsocSecretaryNotificationPlan.php` | adaptat; en branca, no main |
| `sif/src/Service/UsocSecretaryNotificationService.php` | adaptat; en branca, no main |
| `sif/src/Service/UsocSecretaryPaymentAccessService.php` | adaptat; en branca, no main |
| `sif/src/Service/UsocSecretaryValidationService.php` | adaptat; en branca, no main |
| `sif/tests/Support/Uc019DeliveryFixture.php` | pendent de promoció (preservat del candidat anterior); en branca, no main |
| `sif/tests/run-uc019-secretaria-delivery-source-no-db.php` | adaptat; en branca, no main |
| `sif/tests/run-uc019-secretaria-denial-offer-no-db.php` | adaptat; en branca, no main |
| `sif/tests/run-uc019-secretaria-notification-plan-pure.php` | adaptat; en branca, no main |
| `sif/tests/run-uc019-secretaria-outbox-no-db.php` | adaptat; en branca, no main |
| `sif/tests/run-uc019-secretaria-payment-access-no-db.php` | adaptat; en branca, no main |
| `sif/tests/run-uc019-secretaria-pending-queue-no-db.php` | adaptat; en branca, no main |
| `sif/tests/run-uc019-secretaria-request-boundary-no-db.php` | adaptat; en branca, no main |
| `sif/tests/run-uc019-secretaria-web-cas-no-db.php` | adaptat; en branca, no main |
| `web/ajax/mostrar_pagina_pagament_automatic.php` | pendent de promoció (preservat del candidat anterior); en branca, no main |
| `web/database/migrations/2026_10_16_usoc_secretary_denial_offer.sql` | pendent de promoció (preservat del candidat anterior); en branca, no main |
| `web/inc/LegacyPaymentToken.php` | adaptat; en branca, no main |
| `web/tests/uc019_payment_handoff_selector_test.php` | adaptat; en branca, no main |
| `web/tests/uc019_payment_handoff_token_test.php` | pendent de promoció (preservat del candidat anterior); en branca, no main |

## Contribució concurrent preservada

Durant la publicació, #1004 avançava a `bdcac772516511504e5c25a7f61389cf8b4d2011`: consumidor portal UC-106 al selector PAY i dos fitxers nous. Aquest commit es conserva com a parent directe, amb els tres continguts byte a byte. Reexecutats selector UC106 18 PASS i USOC ampliat 15 PASS sobre el selector conjunt. No es reverteix ni es reimplementa el front UC106. El candidat complet té 48 paths respecte de main.

| Fitxer concurrent | Classificació |
| --- | --- |
| `web/tests/uc106_portal_payment_selector_test.php` | ja consolidat al candidat concurrent, preservat íntegre, no main |
| `documentacio/04-casos-us/UC-106/06-consumidor-pay-portal-secretaria-2026-10-16.md` | ja consolidat al candidat concurrent, preservat íntegre com a antecedent revalidat |
