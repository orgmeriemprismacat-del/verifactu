# UC-019 · Auditoria independent i consolidació d'identitat — 16/10/2026

**Tall immutable de main: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. UC PARCIAL / NO-GO operatiu.**
Abast: validar/denegar afiliació USOC i les fronteres necessàries d'alta WEB, preu, pagament i doble finançament. No és una auditoria global del SIF ni una certificació del hosting.

## Regla revalidada

Llegits AGENTS, README arrel/documentació/WEB/INTRA/SIF, registre i protocol de decisions, fitxa i UML històrics UC-019, dossiers actuals, issue #708 i PR relacionades. L'evidència adjunta fixa fonts, blobs i resultats d'aquest tall; els PASS anteriors no s'hereten.

- [DEC-USOC-JASOM-SALDOS-2026-10-15-01](../../../00-control/01-governanca/DEC-USOC-JASOM-SALDOS-2026-10-15-01.md): afiliació ordinària `AFFILIATE_DISCOUNT` i curs finançat `ENTITY_FINANCING` són diferents. En el primer l'alumne paga tot el preu reduït i no neix deute USOC.
- [DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01](../../../00-control/01-governanca/DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01.md): tarifa contractual final a `descomptes`, preu original a `preu`; descompte real = original − contractual; contractual = 10 EUR alumne + resta USOC. Tarifa interna TIPUS=0 diferenciada de l'afiliació TIPUS=4 i de promocions.
- Es conserva el procediment FEUSOC → comprovació d'afiliació per secretaria → `VALID_DESC`. **No falta acordar una aprovació administrativa individual nova.** La decisió anterior de demanar-la queda SUPERADA PER la decisió de tarifa. La qualificació fiscal/documental continua PENDENT VALIDACIÓ FISCAL quan pertoqui.
- Aquest canvi aplica la identitat exacta ja exigida pels snapshots; no crea una regla comercial, un límit de BD ni una nova política d'afiliació. Rebutja representacions que PHP convertia amb pèrdua.

## Integrat, en branca i absent

| Peça | Estat al tall | SHA revisat |
| --- | --- | --- |
| #900, classificació i client USOC | MERGED, components presents a main | `d8762642ca9a90bca0c7585c498009262a25bc6e` |
| #938, lector compartit, quotes i descompte real | MERGED | `099305954ab35dc9e659a0cb73fe16c02863f9d7`; merge `f3fb5bfca3583fc6964a29643a91b7830b34b5c3` |
| #985, tarifa a descomptes i alta/quote atòmiques | MERGED | `57cffa9efc81b16ed0cd1692914e053b00aad322`; merge `b33d94f703ebfa86b2d2e3a61f114433cc859b9c` |
| #987, secretaria i notificacions USOC | OPEN/DRAFT, conflictes amb main; no integrada | `b37654e74e39c82241c2c7223191110744a70ab9` |
| #906, reintents del JS històric | OPEN/DRAFT | `7dc2e281f34fa69df6eca12eb577f3dc7e3d455c` |
| #907, lector WEB de validació històrica | OPEN/DRAFT | `f48183b7f8bde6d1bb8be59fe2f95c347ec0aa18` |
| #867, precisió i recuperació econòmica d'entitat | OPEN/DRAFT | `2021e1031c1e86dfd1d1babcef700ec31dec5a67` |
| #963, fallback de descompte després de denegació | OPEN/DRAFT | `ca179c0d8b96e835677a244196a9e8fadee17728` |
| #968, frontera d'intencions genèriques | OPEN/DRAFT | `7deb46b6aa2fad0207d41b60f05c914b98fa2f86` |
| #902, notificacions PACK/REGAL | OPEN/DRAFT, responsabilitat diferent | `7bd5c3344b1dd2eb8cb10776cbb77b44ed3b34e1` |

La pàgina canònica de secretaria no existeix a main al tall; l'endpoint existent retorna 503 abans d'includes/sessió. El productor de l'enllaç segur postdecisió no està implementat per #987: retorna `payment_link_created=false` i `PENDING_SECURE_HANDOFF`. Són pendents de codi, no només proves. #708 continua oberta; no s'afirma haver reconciliat tot el manifest històric #143.

## Recorregut comprovat i recuperació

1. **Alta WEB.** `web/ajax/enviarInscripcio.php` persisteix `AFFILIATE_DISCOUNT` quan correspon. `enviarInscripcioAfiliat.php` usa `UsocFinancingTariff`, comprova InnoDB i tarifa exacta abans de reservar IDPAG; insereix `ENTITY_FINANCING`, `ENTITAT=USOC`, `VALID_DESC=0`, `A_PAGAR=10.00` i quote immutable dins la mateixa transacció. Un error de quote reverteix l'alta. IDPAG independent pot deixar un buit; no es reutilitza. Correus postcommit: una fallada SMTP no equival a alta desfeta ni autoritza repetir l'alta a cegues. No s'ha provat HTTP/SMTP real ni eliminat el token de pagament legacy que encara prepara aquest writer; no copiar-lo al nou handoff.
2. **Validació a main.** `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` retorna 503 incondicional, comprovat en CLI amb GET/POST/PUT sense obrir sessió. El cos posterior és inaccessible; no retirar la barrera per fer-lo executable. El JS històric ja usa mateix origen/JSON però genera un ID nou per clic: #906 és propietària del seu reintent.
3. **Journal SIF existent.** `/api/usoc/manage.php` autentica HMAC/actor/rol; les accions `begin_validation_decision` i `complete_validation_decision` usen `UsocValidationDecisionService` i `usoc_validation_decision`. REQUESTED es serialitza per inscripció amb esquema físic verificat. Reintents van vinculats a requestId/actor/inscripció/sentit; COMMITTED amb deriva incompatible retorna conflicte; denegació ja reclassificada només es concilia en el cas explícit previst. Aquest journal no comprova una afiliació externa ni escriu tot sol WEB.
4. **Secretaria en #987.** Pàgina pròpia → sessió/rol/CSRF → client HMAC → `UsocSecretaryValidationService`: REQUESTED durable → `UsocSecretaryLegacyWriter` amb lock InnoDB i CAS `VALID_DESC 0→1/2` → COMMITTED → outbox. Mateix requestId recupera una caiguda entre WEB i SIF o entre COMMITTED i outbox; resposta incerta conserva l'ID. Tests amb dobles PDO passen; la transacció distribuïda i dues connexions reals no estan acreditades.
5. **Avisos en #987.** `UsocSecretaryNotificationService/Plan` vinculen journal COMMITTED, identitat/model/estat WEB i hash del correu. Idempotència per inscripció, payload sense correu ni bearer. Consumer CLI privat només DEV, dry-run, guard SMTP/QA; SENDING ambigu no s'envia novament a cegues. Outbox PENDING no és correu rebut. El lliurament segur de l'enllaç continua absent.
6. **PAY després d'aprovació.** `/api/redsys/course-intent.php` → `RedsysCoursePaymentIntentService` → `LegacyCourseSnapshotRepository`. IDPAG únic transversal, exclusió TALLER i DecimalAmount preservats. Afiliació usa el descompte ordinari i CURS; finançament exigeix quote autoritativa, congela original/descompte/net/10/resta i stageja USOC_ALUMNE. La nova comprovació d'identitat opera abans de continuar amb un snapshot inconsistent.
7. **Cobrament/factures dependents.** Intenció i DS_ORDER → callback/queue/worker → `RedsysUsocInvoiceService`/InvoiceService, enllaç amb factura alumne i cas financer. `UsocEntityInvoiceService` exigeix factura alumne coincident, quote i billing explícit per a la factura d'entitat; `UsocEntityPaymentService` registra el cobrament d'entitat. No inferir deute cobrat, PDF/QR verificat o AEAT acceptat de l'aprovació o d'una classe existent. Aquest lot no executa aquestes operacions.
8. **Denegació i recuperació pendent.** #987 només canvia VALID_DESC; no fa repricing ni reclassificació. `UsocCheckoutModelPolicy::resolve` exigeix VALID_DESC=1 mentre TIPUS_DESC=4. Una denegació 2 no ofereix per si sola una nova oferta pagable. Coordinar #987/#963 abans del cutover i distingir afiliació ordinària de curs finançat; cap nou preu inventat, cap mutació d'una factura anterior. Quote expirada/revocada després de primer cobrament exigeix conciliació històrica; el lector actual torna a validar vigència i pot bloquejar la pota entitat. No recrear factura/cobrament alumne.

## Consolidació selectiva i procedència

| Fitxer necessari | Classificació revalidada | Tractament |
| --- | --- | --- |
| `intranet/SifInternalUsocClient.php` | JA CONSOLIDAT, blob `ffa8f1a6` idèntic a codi-drive | #987 hi afegeix només dues accions de secretaria; preserva el client actual |
| `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | ADAPTAT, staging 503 vs codi-drive `a8ff0df3` i original `69258e60` | #987 propietària; no promoure ni activar el cos legacy |
| `intranet/js/alumnes-validar-descomptes.js` | ADAPTAT vs codi-drive `dce06c04` | #906 propietària; no duplicar reintents |
| `intranet/DiscountValidationRequestMemo.php` | JA CONSOLIDAT per al replay actor/requestId | 17 proves existents reexecutades |
| `intranet/LegacyDiscountValidationLookup.php` | PENDENT DE PROMOCIÓ/ADAPTACIÓ, codi-drive `d101b978` usa connexió incorrecta | #907 propietària del lector WEB; no copiar literalment |
| `intranet/alumnes-validar-descomptes.php` | PENDENT DE PROMOCIÓ/ADAPTACIÓ; origen `7921d955`, original `07cabc76` | #987 substitueix dispatcher/URLs productives per pantalla pròpia; no copiar recursos en bloc |
| `intranet/UC019SecretaryAccess.php`, `intranet/js/uc019-secretaria.js` | NOUS EN BRANCA #987 | Sessió, rol, gate DEV, CSRF i recuperació; no integrats |
| `web/ajax/enviarInscripcio.php`, `web/ajax/enviarInscripcioAfiliat.php` | ADAPTATS vs codi-drive `8bbb14c7`/`73ea0d64`; afiliat original `8e01366e` | Preservats model, tarifa, quote atòmica, IDPAG i correus postcommit |
| `web/inc/UsocFinancingTariff.php` i les tres migracions USOC 15/16-10 | JA CONSOLIDATS a main | Revalidats; DDL i tarifes reals no comprovats ni executats |
| `LegacyCourseSnapshotRepository`, `LegacyUsocSnapshotRepository`, lectors classification/affiliate/quote i resolver de preu | JA CONSOLIDATS/ADAPTATS al contracte actual | No substituir el lector compartit ni recuperar pricing antic |
| `UsocValidationDecisionService/Repository`, inspector d'esquema | JA CONSOLIDATS, domini i persistència nous | No equivalen a pantalla o acreditació externa completa |
| `UsocFundedCourseAmounts`, `UsocCommercialStager`, builder de payload | JA CONSOLIDATS al contracte de finançament | Tests purs reexecutats; fiscal/E2E no acreditats |
| `UsocIntentSnapshotValidator.php` | ADAPTAT en aquest canvi, origen main `0e59ccd4` | Rang decimal comprovat abans de cast; tipus int/string; import i classificació intactes |
| `UsocEntityInvoiceService.php` / precisió del cas financer | ADAPTAT, correcció addicional pendent | #867 propietària; no tocar ni restaurar float antic |
| Writer/notificació/consumer de secretaria #987 | NOUS EN BRANCA | Provats parcialment com a candidats, no promocionats per una segona implementació |
| Escriptures fiscals i enviaments GET/SMTP antics | SUBSTITUÏTS/BLOQUEJATS en la frontera canònica revisada | No restaurats; fonts immutables |
| Cron, fitxers instal·lats, grants, configuració i dades del hosting | PENDENT DE DETERMINAR | Verificació operativa posterior, sense inferir absència ni desplegament |

Fitxa i UML històrics **no promocionats**: contenen components de disseny i postcondicions fiscals genèriques que no són efectes de validar afiliació. **SUPERADA PER aquest tall** la descripció de #900/#938/#985 i del writer/quotes com a absents o només en branca. Es conserven els documents previs amb els seus SHA i resultats.

## Defecte corregit i prova

`UsocIntentSnapshotValidator::positiveInt` convertia cadenes digitals abans de comprovar-ne el rang. Amb una cadena superior a PHP_INT_MAX, PHP satura el valor: un ID diferent podia coincidir amb sourceId/IDPAG/preu igual al màxim natiu. Reproducció sobre bytes exactes de main: el runner nou falla amb «different enrollment collapsed to native maximum: invalid identity was accepted». Això és una col·lisió de validació reproduïda; **no és evidència d'un cobrament fraudulent o d'explotació anònima**.

La correcció admet enters/cadenes exactes, comprova longitud i ordre decimal abans del cast i retorna 422 per overflow o tipus amb pèrdua. Conserva espais/zeros inicials ja compatibles i el màxim representable. Prova pública de cinc identitats, entrada d'emissió, límit de mateixa longitud, valors invàlids i casos vàlids: **21 PASS / 0 FAIL**. No imposa PHP_INT_MAX com a límit físic nou de MySQL: reflecteix el tipus int que aquest servei ja retorna.

Revisats els deltes oberts #987/#906/#907/#867/#963/#968/#856/#852 i cerca de PR obertes per la classe: cap correcció competidora d'aquest fitxer identificada. Els pendents següents resten als fronts existents.

## Proves executades i proves finals

| Execució local real | Resultat |
| --- | --- |
| Deu runners UC-019 existents (affiliate, quote, stager, financing, entity, hasher, amounts, intent snapshot, serialization, model reader) | **PASS**, respectivament 14/31/20/23/16/5/12/6/14/17; PDO simulats i proves pures |
| Runner nou d'identitat | **FAIL reproduït a main; PASS 21/21 amb la correcció** |
| Memo INTRA existent / tarifa WEB existent | **PASS 17/17 i 31/31**; tarifa amb `php -n`, BD simulada |
| Node WEB model, wiring tarifa i lector compartit | **3 PASS** estructurals |
| Endpoint canònic CLI GET/POST/PUT | **3 PASS**, 503 abans de sessió; no és prova Apache |
| #987: plan/outbox/CAS PHP existents | **PASS 24/24, 16/16, 35/35**, autoloader real de la branca i dobles PDO; cap stub de classe de domini |
| #987: contracte Node / sintaxi JS | **PASS 18/18** estructurals / `node --check` PASS |
| Lint de 72 PHP canònics/candidats locals | **PASS 72/72**; cap lint d'original/codi-drive atribuït al runtime |
| MySQL, dues sessions, HTTP/HMAC/rol/CSRF reals, SMTP, Redsys, PDF/QR/AEAT i E2E | **NO EXECUTAT / DIFERIT AL FINAL DEL DESENVOLUPAMENT** |
| CI, hosting i configuració efectiva | **NO ACREDITAT** per aquestes execucions locals |

PHP 8.3.6, Node v24.19.0; sense mysqli/pdo_mysql. Fonts extretes via connector GitHub en arbre local parcial amb blobs contrastats, no checkout complet ni instal·lació del hosting. [Evidència reproduïble i manifest](../../05-proves-i-evidencies/UC-019/2026-10-16-auditoria-identitat-i-estat-actual.json).

## Pendents de sortida, propietat i ordre

1. **Codi #987:** reconciliar-la amb main preservant #985 i el lector compartit; completar handoff segur i accés des de secretaria. No reutilitzar token AES-CBC/IDPAG com a nou bearer. Les proves candidates executades aquí no són integració.
2. **Codi #987 + #963:** denegació → nova oferta coherent quan pertoqui, sense factura/deute d'entitat per afiliació ordinària, conciliant intents previs. Reproducció exigida: decidir 2 i tornar al checkout; no s'ha de presentar com a compra preparada només per haver notificat. Mantenir les dues variants diferenciades. No s'implementa un segon repricer.
3. **Codi #867 / dependència UC-013:** imports exactes a l'entrada d'entitat, recuperació entre emissió i vinculació de cas; no s'ha corregit dins aquest lot. #968 conserva la frontera genèrica; #902 no és notificació d'afiliació.
4. **Recuperació:** quote expirada/revocada després de cobrament alumne → revisió històrica amb dades congelades i cap nou càrrec. Journal REQUESTED, resultat incert, SENDING SMTP i deriva de destinatari requereixen conciliació explícita. #708 conserva els deltes històrics no certificats.
5. **Configuració/dades, després d'autorització:** comparar migracions amb BD existent; verificar InnoDB/índex únic/grants mínims, entorns DEV/WEB/PAY concordants, tarifa real i referències, classificacions històriques i fixtures. No donar per pendent tota la migració històrica a partir de notes antigues; aquest tall no ha llegit les BDs.
6. **Proves finals ajornades:** dues secretaries concurrents; caigudes abans/després del commit WEB/SIF/outbox; recàrrega amb requestId; acceptació i denegació d'ambdós models; oferta posterior; callback antic/tardà; dues potes amb imports exactes; quotes canviades/expirades; outbox/QA sense doble enviament; factures/assignacions/documents/cua AEAT. Validació fiscal separada i verificació de configuració instal·lada.

**Lliurament:** correcció executable independent, regressió reproduïda i documentació revalidada en el mateix canvi. DOCUMENTAT i IMPLEMENTAT en branca; PROVAT localment en l'abast declarat; hosting NO VERIFICAT; DESPLEGAT NO. **UC-019 no acabada.** Cap merge, FTP, desplegament, migració, dada real, SMTP ni activació de flags.
