# UC-019 · Secretaria, comunicació i accés segur implementats en branca

> **SUPERADA PARCIALMENT PER [la ratificació de denegació ordinària/AP](2026-10-16-denegacio-oferta-ordinaria-ap.md)** la descripció anterior de denegació sense repricing/oferta/enllaç. La regla ja existia al llegat; implementació, proves i dependència AP #996 consten al dossier vigent. Aquest document es conserva com a antecedent.

**Successora de consolidació de #987, 16/10/2026.** Base main `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; font de secretaria `b37654e74e39c82241c2c7223191110744a70ab9`. Cap merge a main, configuració real, migració, SMTP, FTP o desplegament. Les proves d'entorn continuen ajornades fins al final del desenvolupament.

## Abast i regla preservada

UC-019 valida/denega l'afiliació acreditada per FEUSOC per als dos models. `AFFILIATE_DISCOUNT`: tot el net a càrrec de l'alumne, sense deute d'USOC. `ENTITY_FINANCING`: tarifa de conveni i quote ja congelades, 10 EUR alumne i resta USOC. Es preserven DEC-USOC-JASOM-SALDOS i DEC-USOC-TARIFA-DESCOMPTES. No es creen preus, factures o cobraments en validar.

**La implementació de secretaria i la seva comunicació ja inclouen** cua de pendents, consulta, aprovació/denegació, journal/CAS, outbox, consumer QA DEV, accés xifrat al checkout i regeneració d'accés. Això no certifica el recorregut fiscal/econòmic sencer, un entorn desplegat ni cobertura dels pendents documentals UC-020/116.

## Recorregut executable

1. La ruta existent `intranet/alumnes-validar-descomptes.php` conserva l'adreça de l'apartat anterior i ofereix una cua paginada de 25 pendents i cerca per ID. Sessió vigent, rol explícit, CSRF i gate DEV abans de dades. No depèn del dispatcher ni de la classe Intranet buida. La instal·lació/enllaç real al menú del hosting s'ha de verificar al cutover; no s'ha promocionat el shell legacy en bloc.
2. Les accions mateix origen `list/preview/decide/payment-access` passen pel client HMAC a `/api/usoc/manage.php`. SIF revalida rol, entorn i bases físiques `sif_dev/web_dev`. Els nous IDs són enters canònics; la decisió exigeix UUIDv4 minúscula abans de qualsevol SQL. S'evita el defecte anterior d'acceptar un requestId lliure que pogués confirmar WEB i fallar després a l'outbox.
3. `UsocSecretaryLegacyWriter` només accepta CURS vigent 0/1/M, models explícits i finançament amb ENTITAT=USOC. InnoDB, lock i CAS protegeixen `VALID_DESC 0→1/2`. No modifica preus, TIPUS_DESC, quotes, factures ni pagaments. Dos operadors amb sentits diferents entren en conflicte; un resultat incert conserva el requestId i es concilia amb el journal abans de repetir.
4. `UsocSecretaryNotificationService` només encua després de COMMITTED i coincidència WEB. La clau per inscripció evita avisos duplicats; cap token/correu/URL a PAYLOAD_JSON. La pantalla diferencia encuat, en curs i enviat al transport. El controlador impedeix doble clic, canvi de sentit pendent i respostes de preview fora d'ordre.
5. `process-usoc-secretary-notifications.php` continua privat, DEV-only i dry-run per defecte. `--send` exigeix gate SMTP, credencials i destinatari QA. Aprovar carrega el mateix lector canònic de checkout: afiliació exigeix tarifa ordinària coherent; finançament exigeix quote vàlida/no revocada. `UsocSecretaryNoticeDeliverySource` torna a validar outbox/journal/WEB/destinatari **després del claim i abans d'SMTP**. Un conflicte previ a SMTP és FAILED/PRE_SEND_CONFLICT; acceptació incerta queda SENDING i no es reenvia automàticament.
6. L'aprovació inclou `https://pay-dev.prisma.cat/pagament/usoc2.<opac>` al cos SMTP, generat en memòria en preparar l'enviament. La denegació comunica la resolució i **no** crea un enllaç USOC. La sortida CLI, journal i outbox no inclouen bearer. SENT acredita el transport, no recepció humana ni pagament.
7. El front PAY existent intercanvia el bearer per cookie HttpOnly/no-referrer. El selector real `web/ajax/mostrar_pagina_pagament_automatic.php` verifica el token i torna a llegir identitat exacta, IDPAG únic en tots els estats, model, VALID_DESC, destinatari i CURS vigent. Després invoca `PagamentCursAutomatic` i el checkout existent. El token no aporta import, billing, pagador o autorització bancària; PAY/SIF continua reconstruint i comprovant preu/saldo abans de crear la intenció.
8. Secretaria pot regenerar un accés caducat/perdut per `payment-access`, després de nova sessió/rol/CSRF/HMAC, estat WEB i **última** decisió SIF COMMITTED/1. Aquesta comanda queda vinculada a l'actor pel journal de peticions de l'API interna. La URL només es mostra a secretaria; no envia correu, crea matrícula, intenció, factura ni cobrament. REQUESTED/REVIEW_REQUIRED/denegació, model ambigu o quote revocada ho bloquegen.

## Token i empaquetat

`UsocPaymentHandoffToken` usa AES-256-GCM amb nonce aleatori de 96 bits, tag 128 bits, context d'entorn/propòsit i clau separada `SIF_UC019_PAYMENT_HANDOFF_SECRET` de mínim 32 bytes. TTL 24 hores. Identitat, model, hash destinatari i requestId van xifrats; no hi ha DNI, correu en clar, import o IDPAG visible. Alteració, expiració, altre entorn/clau o desactivació fallen tancats.

La classe s'afegeix a `web/inc/LegacyPaymentToken.php` **després del cos original intacte**. És un fitxer ja inclòs en el manifest PAY; no es modifica `pay-web-dependencies.json`, propietat concurrent de #954. No es torna a emetre AES-CBC legacy. Els dos decodificadors són camins separats: un usoc2 invàlid no recau al decoder antic. `SIF_PAY_WEB_ROOT` ha d'apuntar al runtime WEB privat, fora de public; el worker i l'acció de regeneració carreguen aquest mateix fitxer.

El token concedeix accés temporal a una matrícula, **no és un `PaymentLinkService::issue()` ni stageja una operació BILLABLE fictícia**. La condició comercial continua al checkout. Regenerar no invalida per si sol un accés encara vàlid: tots caduquen en 24 h i es revaliden contra WEB a cada obertura. Canvi d'afiliació/model/destinatari/estat o rotació de clau els bloqueja; no es declara implementat un registre individual de revocació d'aquests accessos.

## Proves executades, amb límits

PHP 8.3.6 / Node v24.19.0. Fonts locals parcials amb autoloader real, PDO/DOM/SMTP substituïts només on la prova ho indica. Cap connexió real a MySQL/SMTP o banc.

| Prova | PASS |
| --- | --- |
| Pla de notificació / outbox idempotent | 24 / 16 |
| Writer CAS/rollback, inactius i TALLER | 40 |
| Revalidació de font abans/després del claim | 27 |
| Regeneració d'accés, estat darrera decisió i quote | 21 |
| Cua paginada i dades mínimes | 9 |
| UUID journal/outbox abans de SQL | 6 |
| Token real: xifrat, alteració, termini, claus i WEB | 48 |
| Selector PHP real executat amb adaptadors aïllats | 7 (inclou compatibilitat legacy i els dos models) |
| JS estructural / controlador real amb DOM+fetch simulats | 18 / 14 |
| Deu runners purs UC-019 de main | 158 comprovacions/mètodes |
| Memo INTRA / tarifa WEB existents | 17 / 31 |
| Quatre regressions estructurals Node WEB/lector/UC-106 | 4 execucions PASS |
| Gates OFF de pàgina/AJAX GET/POST/PUT | 6 execucions PASS, 503 abans de sessió |

[Manifest i sortides exactes](../../05-proves-i-evidencies/UC-019/2026-10-16-secretaria-implementacio-comunicacio.json). Les proves no representen concurrència MySQL, un servidor HTTP, SMTP, Redsys o fiscalitat real. La successora preserva els 24 paths de #987 (adaptats explícitament quan pertoqui) sobre una base neta de main; la branca font es conserva. Workflow offline ampliat; CI només es qualifica amb el resultat observable del SHA publicat.

## Configuració, dependències i acceptació posterior

- Plantilla sense secrets ni activació: `sif/config/uc019-secretaria.runtime-secrets.example.ini`. No importar-la sobre la configuració real. Requereix gates OFF fins a autorització, rols explícits, runtime privat, clau separada, SMTP QA i compte WEB d'escriptura restringit. Les lectures del writer inclouen ara `INSC CURS` i TIPUS_INSC; revisar SELECT mínims a més d'UPDATE(VALID_DESC). Cap grant s'ha aplicat.
- Comparar les migracions USOC i l'índex de serialització amb la BD existent; verificar InnoDB, permisos, classificacions/quotes i dades sintètiques. No s'infereix que els històrics siguin buits ni que totes les migracions estiguin pendents.
- **Pendent funcional compartit UC-020:** #963 documenta la regla AP després de denegació, però el seu codi només cobreix CJ/jornada i deixa 4–8 fora. No presentar #963 com una implementació de repricing USOC. Aquesta branca comunica la denegació i manté bloquejat el checkout USOC; l'oferta alternativa documental i la seva confirmació s'han de reconciliar amb UC-020/116. No s'ha aprovat una exclusió comercial nova ni s'ha alterat un conveni d'entitat o una factura per inferència.
- **Dependències econòmiques UC-019a/b/013:** #867 conserva precisió/recuperació d'entitat; quote revocada després de primer cobrament requereix conciliació històrica, sense repetir la factura/càrrec de l'alumne. #991 corregeix identitats del snapshot en una PR independent i no es duplica aquí. #906/#907 segueixen la ruta històrica; no són prerequisit tècnic d'aquesta pantalla pròpia. #902 és un consumer PACK/REGAL diferent; no afegir-hi un segon sender USOC.
- Verificacions finals ajornades: MySQL 8 i dues sessions simultànies, permís d'escriptura mínim, HMAC/rol/CSRF/sessió reals, pèrdua de resposta després de WEB/SIF/outbox, recàrrega, SMTP QA i acceptació incerta, expiració/regeneració/estat WEB canviat, checkout i callback tardà, dues potes fiscals, PDF/QR/AEAT i instal·lació del menú/runtime. Fiscalitat subjecta a validació externa quan pertoqui.

**Estats:** secretaria/comunicació/accés IMPLEMENTATS EN BRANCA i PROVATS LOCALMENT en l'abast anterior; main NO MODIFICAT; hosting NO VERIFICAT; DESPLEGAT NO. **El recorregut global UC-019 amb oferta alternativa/fiscalitat no es declara complet.** No convertir proves ajornades ni dependències de codi obertes en PASS.
