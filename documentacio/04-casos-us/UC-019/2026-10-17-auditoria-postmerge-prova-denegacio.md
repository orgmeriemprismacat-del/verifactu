# UC-019 · Reauditoria postmerge i prova d'oferta denegada (17/10/2026)

**Tall del codi canònic:** `main@e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. **Branca d'aquest lot:** `audit/uc019-denied-offer-proof-20261017`, sense merge. Abast exclusiu: UC-019, afiliació ordinària, curs amb finançament USOC, denegació de secretaria i les fronteres de UC-020/UC-051 necessàries per al checkout.

## Fonts i decisions revalidades

- `AGENTS.md`, blob `8ece6077a291e927a528219a3fc70a4564fadaef`; `00-control/01-governanca/registre-decisions.md`, blob `37d3016ad662d1ebbb79e66857ebd37b4c17cfb6`; protocol DEC-GOV-2026-10-11-01 i decisions de fraccionament revisats. No es modifica `original/` ni `codi-drive/`.
- `DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01`, blob `f55682dec7f3e2e678aed9ba48261eacf91d9ae8`: `preu.IMPORT` és base; `descomptes.PREU` és net contractual. `ENTITY_FINANCING` implica alumne 10,00 € i entitat la resta després del descompte; `AFFILIATE_DISCOUNT` és íntegrament a càrrec de l'alumne.
- `DEC-UC019-DENEGACIO-TARIFA-2026-10-16-01`, blob `6bcee538dcc948ec8611dd94a0ed7a5467f751f3`: si secretaria denega USOC, oferir tarifa ordinària o Alumne PrisMa si escau; **no** canviar fraudulentament `VALID_DESC=2` a 1 per cobrar; **no** generar alta duplicada, deute USOC, cobrament ni factura pel sol fet de denegar.
- `documentacio/04-casos-us/UC-019/2026-10-17-integracio-codi-main.md`, blob `6a67651183911265138b93f020a0da02904c36e6`, i dossiers històrics del 16/10 revalidats contra el nou main. **SUPERADA PER les integracions de main** la part dels dossiers que qualificava com a «només en branca» els serveis de #1025/#991/#1033/#1036/#867/#1004/#1057. Els avisos NO-GO i els contractes funcionals continuen vigents.

## Integració real comprovada al main

| Integració | Merge confirmat | Estat de codi |
| --- | --- | --- |
| Lector d'afiliació, curs/edició, identitat i tests #1025 | `44a360f1af8f18d5d172bd16ed2f71b35241851b` | Integrat; manca congelació del preu ordinari d'alta |
| Snapshot de la intenció #991, termes exactes/factura alumne #1033 i imports/worker #1036 | `8825ebab843c7654ab0d828e71b6fa09087d6c74`, `d62aa464a578a53a29b91347f5f04a01dcc250b2`, `31f60eeddc10f329ec202f0b7886756b0f8bc14f` | Integrats, entorn pendent |
| Doble pota econòmica USOC #867 | `63fdb279998ba77472bb9bfb89163456830f4c7d` | Integrat, reconciliació real pendent |
| Secretaria, denegació congelada, journal, outbox, token #1004 | `252cb7514c709f800c64b14638e5df1cfabff8e3` | Integrat, DEV desactivat |
| Bypass font genèrica Redsys #1057 | `7c26dde0f0887350b9d6a53cdb06354c2c826316` | Integrat; resta de #968 correspon a UC-051 |
| Estat postmerge #1059 | `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda` | Documentat a main |

## Recorregut de punta a punta i recuperació

1. **WEB / alta ordinària:** `web/ajax/enviarInscripcio.php` desa `TIPUS_DESC=4`, `VALID_DESC=0`, `USOC_PAYMENT_MODEL=AFFILIATE_DISCOUNT`. `web/ajax/enviarInscripcioAfiliat.php`, amb `web/inc/UsocFinancingTariff.php`, prepara l'alta contractual `ENTITY_FINANCING` amb quote de conveni congelada en la mateixa transacció WEB. La tarifa USOC finançada és interna `descomptes.TIPUS=0`; no es substitueix per afiliació ordinària ni promo pública.
2. **Secretaria:** `intranet/alumnes-validar-descomptes.php` (pàgina dedicada + `js/uc019-secretaria.js`) i `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` (POST sessió/rol/CSRF, DEV gate OFF per defecte) criden `intranet/SifInternalUsocClient.php`. HMAC i rols al `sif/public/api/usoc/manage.php`. `UsocSecretaryValidationService` escriu REQUESTED al SIF, `UsocSecretaryLegacyWriter` fa CAS InnoDB WEB, registra COMMITTED i planifica outbox. Recuperació amb mateix requestId; REQUESTED/REVIEW_REQUIRED incoherents no es donen per èxit.
3. **Denegació:** `UsocSecretaryDenialOffer` emmagatzema `usoc_secretary_denial_offer` immutable: ID_INSC/IDPAG, curs, ID_PREU, requestId, base/descompte/net i target 0 (ordinària) o 1 (AP). La mateixa matrícula queda `VALID_DESC=2`, model USOC retirat i quota íntegrament de l'alumne. L'antiga quote USOC no s'edita. Si hi ha efectes econòmics/fiscals previs, queda en conciliació, no reescriptura antiga.
4. **Comunicació i enllaç:** `UsocSecretaryNotificationService` exigeix COMMITTED per fer outbox, `sif/scripts/process-usoc-secretary-notifications.php` és DEV/dry-run per defecte i SMTP QA requereix autorització i flags separats. Un SMTP SENDING ambigu no es reenvia automàticament. `UsocSecretaryPaymentAccessService` comprova WEB + darrera decisió COMMITTED i lliura token `usoc2` d'accés a matrícula; **no és una autorització de cobrament**.
5. **PAY / SIF:** `/api/redsys/course-intent.php` és l'entrada d'intenció CURS via canal autenticat; `RedsysCoursePaymentIntentService` rellegeix origen WEB, estat, saldo i panys, tria afiliació (només alumne) o entitat finançadora (alumne i USOC) i passa pel registre Redsys. El guard de `/api/redsys/intents/create.php` impedeix fer servir la ruta genèrica per crear una intenció USOC. El cobrament confirmat és diferent del registre de la factura de l'entitat; `UsocEntityInvoiceService` i `UsocEntityPaymentService` separen factura i ingrés real. Els errors de callback, quotes revocades, quantitats discordants, idempotència o factures ja emeses requereixen el circuit SIF de conciliació, mai un altre DS_ORDER inventat.
6. **Bloqueig postmerge:** la denegació AP és correcta en WEB, però `RedsysCoursePaymentIntentService.php` main rebutja `TIPUS_DESC=1/VALID_DESC=2` abans de cridar el resolver de preu que sí entén la quote immutable. Per a target 0 tampoc s'ha acreditat un checkout que utilitzi la prova congelada. **NO habilitar cap target 0/1 només perquè tingui un token d'accés.**

**Errors observables:** 401/403 per sessió/rol; 405 per mètode; 422 per dades/sol·licitud; 409 si estat/decisió/quote/import/snapshot no quadren; 503 si flag, entorn, dependència o base no són operatius. La pàgina i l'endpoint de secretaria continuen fail-closed, sense usar el mutador SMTP llegat.

## Defecte addicional reproduïble per lectura de regles: rellotge AP diferent

El codi actual també té una discrepància temporal, a més del guard explícit de `VALID_DESC`:

- **Productor** `sif/src/Service/UsocSecretaryDenialOffer.php::prepare` (blob `c43f802bcdf531b5dfb4db2966ceff61c3a2d3e4`) comprova elegibilitat Alumne PrisMa amb una altra inscripció del mateix DNI pagada/regalada/generada, excloent l'actual, **sense límit de `DATA_INSC`**. Fa una oferta congelada al temps de la denegació.
- **Consumidor** `sif/src/Service/PrismaStudentCourseCheckoutService.php::stageAndCreateIntent` (blob `435a51bc26d3b8bf9d77fd0d2856cf0c96cb1df3`) recalcula la condició AP amb `LegacyPrismaStudentHistoryRepository::findByDocument($db, $dni, $idInsc, $enrollment['DATA_INSC'])`, blob `8df99cead0deba4b0dfdcf2df09ffed7135d8792`, que afegeix `DATA_INSC <= ?`. Policy `PrismaStudentDiscountPolicy::evaluate`, blob `23919c1fef8d3241b7a12611864f878bbc67005c`.
- **Contraprova sintètica, NO E2E executat:** matrícula USOC del 01/01/2026, curs diferent pagat el 01/06/2026, denegació USOC el 17/10/2026. Productor: AP elegible; consumidor: història tallada al 01/01/2026, AP no elegible → 409, **fins i tot després d'arreglar el guard**. Cal resoldre de forma explícita la semàntica de la data d'elegibilitat a la denegació (i conservar-ne prova verificable) abans de cablejar el pagament. No eliminar la verificació d'elegibilitat genèricament.

**Propietat:** el consumidor AP pertany a UC-020 i el guard de dispatch a #996; no s'ha creat una implementació competidora. Aquest punt s'afegeix a la dependència #1058 i exigeix prova amb curs anterior, curs posterior, canvis d'estat i reintents. La nova classe `UsocDeniedOfferCheckoutProof` comprova journal i imports, **no substitueix** aquesta decisió d'elegibilitat.

## Comparació i procedència (no equivalència literal de fitxers)

| Fitxer / origen | Blob o estat contrastat | Classificació |
| --- | --- | --- |
| `original/intranet/Intranet.php` ↔ `codi-drive/intranet-actual/Intranet.php` | `80ad7ade3df319607e3ce2bcf5a12d9326b4db13` ↔ `1c264f683a9030c3e9954e0dd69dd6b42aeeef17`; oferta ordinària/AP ratificada | **Substituït selectivament** per writer/offer/journal modern; SMTP, SQL i tokens antics no es promouen |
| `original/intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` ↔ `codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | `69258e6048c7128a39120ce1519308b5595ae26a` ↔ `a8ff0df3782e5e2cf53400cc48f9c044804427af` | **Substituït** per `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` blob `dc336e976dd7391b85f88baaf2eb6c17d139d064`, amb sessió/CSRF/gate |
| `codi-drive/intranet-actual/alumnes-validar-descomptes.php` | `7921d95529e2bf1cd03368aeb8366b3abfc9e086` | **Adaptat** en pantalla canònica dedicada blob `aef76957b04543944c6664a55ddda16f4e265c81`; no restaurar pantalla genèrica |
| `codi-drive/web-actual/ajax/enviarInscripcioAfiliat.php` | `73ea0d64f81a03718d6f49a9b5b7feeac8361fc4` | **Adaptat i consolidat** `web/ajax/enviarInscripcioAfiliat.php` blob `29e34c923eeec9c5f327b017baaa703c1acf083d`, conserva quote WEB; no restaurar writer fiscal |
| `web/ajax/enviarInscripcio.php`, `sif/src/Repository/LegacyCourseSnapshotRepository.php` | `981782d947158257a7cc5eabaa5846b4dd2311a0`, `faaace012a7b89fd6a694b4f941f38a01ba13a09` | **Ja consolidats parcialment**; manca snapshot immutable de preu d'afiliació, fitxers compartits amb #978 |
| `sif/src/Repository/UsocAffiliateDiscountSnapshotReader.php` | `ff533d51b42e03d02fe49dbe7757116f666071b1` | **Pendent adaptació coordinada**: consulta `preu/descomptes` vigents; no donar per congelat l'import base d'alta |
| `sif/src/Service/RedsysCoursePaymentIntentService.php` | `120b9152edd9351a20370314e3f23589eb877171` | **Ja consolidat parcialment / defecte pendent #996**: guard AP nega `VALID_DESC=2`; no se'n fa una implementació competidora |
| `sif/src/Service/UsocSecretaryDenialOffer.php` i `LegacyPrismaStudentPriceSnapshotResolver.php` | `c43f802bcdf531b5dfb4db2966ceff61c3a2d3e4`, `3c2cd55b51ec10d9c0f28a24c8900071e4d6b561` | **Ja consolidats**: validador d'oferta immutable i resolver AP congelat després de denegar |
| `codi-drive/intranet-actual/LegacyDiscountValidationLookup.php`, PR #907; JS PR #906 | blob origen `d101b978d93a3ccccfdd64799635c8c51fbb5b37`; branques no fusionades | **Pendent de determinar / no promocionar mecànicament**: cal contrastar amb pantalla i client dedicats #1004; no duplicar via genèrica |
| `sif/src/Service/UsocDeniedOfferCheckoutProof.php` | Codi **nou d'aquest lot**, blob `d62f95fd49e67411306905146e6fc679b04d96e2` | **Implementat en branca / pendent de consum** pels guards #996 i la ruta ordinària; SELECT only, no fiscal writes |

## Canvi nou delimitat, proves i propietat

El servei `UsocDeniedOfferCheckoutProof::load($sif,$web,$trustedContext,$requiredTargetType)` rellegeix una matrícula única per ID_INSC+IDPAG, la darrera decisió SIF COMMITTED i l'oferta WEB congelada amb requestId exacte mitjançant el **validador canònic ja existent**. `assertMatches` confronta curs/edició/instant d'alta, tipus 0/1, model USOC nul, actor, ID_PREU, imports en cèntims, quota íntegra d'alumne i quota zero d'entitat. Cap SELECT no altera WEB/SIF; els errors fallen tancat. El retorn és una **prova per al futur consumidor**, no permís per crear intenció o factura.

- **PASS executable del candidat exacte:** `php -l` als dos PHP nous; `php sif/tests/run-uc019-denied-offer-checkout-proof-no-db.php` → **53 PASS / 0 FAIL** en PHP 8.4.24 sobre SHA `d62f95fd...` + `f9f245f9...`. El runner usa policy real i PDO simulat; substitueix deliberadament el validador antic amb spy. No equival a executar el validador antic o MySQL real.
- **PASS de revisió estàtica:** blobs de tots dos fitxers nous confirmats idèntics als executats. Manifest `sif/config/pay-domain-deployment.json` passa de 900 a **901** entrades `sifFiles`, amb només el servei nou afegit; prova d'inventari/build complet **NO EXECUTADA**. El PASS estàtic històric 18/18 del dossier #1059 és evidència anterior, no repetida aquí.
- **NO EXECUTAT:** test PHP de tot el checkout, #996 en combinació, #978 en combinació, CI del HEAD d'aquest lot, MySQL real (dues sessions/locks/DDL/grants), HTTP WEB/INTRA/PAY amb sessió/rol/CSRF/HMAC, SMTP, Redsys sandbox i callback, factura/PDF/QR/AEAT, E2E DEV/PRE/PROD. No es diu PASS ni FAIL si no s'ha executat.
- **Dependències exclusives de fronts veïns:** #996 ha d'enllaçar la prova a l'entrada AP **sense** obrir tots els `VALID_DESC=2` i reconciliar la branca de documents 5–8; la ruta ordinària target 0 també l'ha d'exigir si es vol activar després de denegar. #978 ha de congelar base/descompte/net de l'afiliació en transacció WEB i canviar el lector/consumer corresponents. #963 conserva la propietat CJ/novell; #968 conserva la resta de callback UC-051. Issue de seguiment: #1058.
- **Entorn/configuració posterior:** només amb autorització separada revisar engines, índexs i grants WEB/SIF, ordre de migracions `usoc_secretary_denial_offer` i quote USOC, secrets HMAC/SMTP/portals, root privat PAY, flags DEV, dades de conveni reals i límits entre bases `web_dev/sif_dev`, revisar entrega i idempotència Redsys i signar E2E. **Cap DDL/migració, flag, FTP, desplegament, SMTP, cobrament o merge executat.**

**Veredicte:** lot nou implementat i testat en branca; el checkout postdenegació i la fixació del preu afiliat **NO ESTAN COMPLETATS**. Aquesta nota actualitza l'estat tècnic després de #1059, no substitueix els contractes fiscals ni autoritza GO.
