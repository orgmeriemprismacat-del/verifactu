# UC-014a — TALLER canònic WEB–PAY–SIF (14/10/2026)

**Estat:** IMPLEMENTACIÓ EN BRANCA · NO-GO per activar venda real fins a validar requisits i proves.  
**Referència:** #779. **Fitxa funcional històrica:** `documentacio-pendent-validacio/06-fitxes-funcionals/uc-014a.md` (conservada; aquesta especificació de connexió la complementa, no la substitueix).
**Branca:** `feat/uc014a-taller-canonical-20261014`.

## Abast aprovat i separació dels canals

TALLER és una inscripció individual `web.inscripcions.TIPUS_INSC='T'`, a una edició real identificada per `(CURS, ANY, MES)`. El producte prové de `web.informacio` (`TIPUS_CURS='T'`) i `web.info_taller`; l'import aprovat es deriva de `web.preu` vigent. No es tracta com una fila inventada de `web.curs`. L'IDPAG identifica el cobrament del deute de la inscripció; no és l'origen fiscal.

Variant de `RedsysPaymentIntent`: `SOURCE_TYPE=CURS` per reutilitzar `RedsysCoursePaymentIntentService`, `RedsysCourseSettlementHandler`, `RedsysCourseInvoiceService`, `PaymentService` i l'outbox existent. El snapshot de la intenció conté `product_variant=TALLER` immutable; el backend no confia en una variant escollida pel navegador. No s'exigeix un tipus TALLER nou a `fact_rels`: la relació fiscal és `INSCRIPCIO`.

## Recorregut executable proposat

1. **WEB inscripció** `web/ajax/enviarInscripcioTaller.php`: sota el flag, `TallerRegistrationPreflight` comprova edició activa, el preu vigent del servidor, la coincidència exacta de cèntims i duplicats de DNI/edició amb un `GET_LOCK` fins completar l'INSERT. L'alta ja empra POST amb CSRF d'un sol ús, comprovació de mateix origen, resposta sense cache i límit bàsic de 5 intents per sessió/10 min; l'escriptura i els correus segueixen sent legacy i manca outbox durable i limitació d'abús per IP/edge. La creació de l'IDPAG **no** acredita cap pagament.
2. **Accés PAY** `PagamentTallerAutomatic.php`: token HMAC breu `TallerCheckoutToken`, separat del de CURS, lligat a `IDPAG + ID_INSC`. `TallerCheckoutPostGuard` verifica token i dades contra WEB. `TallerCanonicalPaymentGate` rellegeix l'edició, `preu`, saldo i estat. L'import del navegador és una petició que ha de coincidir amb el deute autoritzat, no una font de tarifa.
3. **Confirmació fiscal PAY** `pagina_confirmar_facturacio_taller.php`: edició del destinatari de la factura (nom/NIF/adreça/correu), separat del pagador declarat, CSRF i nonce del servidor. Aquesta confirmació NO és un rebut. `TallerBillingConfirmation` és independent de les sessions de CURS.
4. **Intenció SIF** `/api/redsys/taller-intent.php`: autenticació de l'API interna i rol `PAYMENT_CHANNEL`, `product_variant=TALLER` imposat al servidor, context verificat una altra vegada i snapshot congelat. El servei de CURS comprova enllaços bloquejats/revocats, cobertura i saldo; crea/reusa `DS_ORDER` segons les regles canòniques i impedeix intencions duplicades o incompatibles.
5. **Redsys** `pagina_efectuar_pagament_taller_sif.php`: només V2 i HTTPS, merchant/terminal/amount signats, `DS_ORDER` i callback SIF genèric `/api/redsys/callback.php`. El return OK/KO de navegador és únicament informatiu.
6. **Callback i worker**: conservar la notificació signada a `redsys_notifications` i cua; worker habitual reclama el job, verifica `DS_ORDER`, signatura, terminal, moneda, import, intent immutable i no duplica `CHARGE`. Un callback tardà es concilia amb el `DS_ORDER` original encara que la sessió WEB hagi expirat; no crea una intenció nova. Si és incompatible, bloquejat o no verificable, custòdia/reconciliació amb estat explícit, mai marcat com venda.
7. **SIF fiscal/econòmic**: una factura F1 nova **només** per la cobertura realment descoberta; si existeix F1 vàlida abans de cobrar, assignar-hi el `CHARGE`, sense segona F1. Un `CHARGE` confirmat i les seves `payment_allocation` són els fets econòmics. Els reintents de `DS_ORDER` han de retornar UUID de factura/pagament ja confirmats.
8. **Projecció WEB després del commit SIF**: `CourseLegacyPaymentSyncService` pren mutex per inscripció i bloqueig de fila WEB, rellegeix el saldo confirmat SIF i actualitza `inscripcions.PAGAMENT`, `DATA PAG` i estat. `TallerWebFiscalProjectionService` valida F1/inscripció/CHARGE/assignació, fa l'enllaç directe WEB i, si és segur, el grup `web.fact_rels`, dins la mateixa transacció WEB. Si aquesta projecció falla, el worker conserva la recuperació/retry del rebut ja confirmat, sense nou CHARGE.
9. **Notificació**: reusa `CoursePaymentNotificationService` i `NotificationOutboxRepository`, clau per `DS_ORDER`. El payload inclou `product_variant=TALLER`, títol real, pagament i saldo projectat; només s'encua quan hi ha UUID de F1/CHARGE i projecció WEB completada. El correu d'inscripció legacy **no** substitueix el correu de cobrament; un missatge `SENDING` ambigu es reconcilia, no es reenvia cegament.

## Origen i claus del pont

| Persistència | Origen clau | Significat |
|---|---|---|
| `sif.redsys_payment_intent` | `SOURCE_TYPE=CURS`, `SOURCE_ID=inscripcions.ID`, `IDPAG`, `DS_ORDER`, snapshot `product_variant=TALLER` | Contracte d'intenció i conciliació Redsys, **no** factura |
| `sif.fact_rels` | `SOURCE_TYPE='INSCRIPCIO'`, `SOURCE_ID=inscripcions.ID`, `RELATION_TYPE='ORIGIN'`, `UUID_FACTURA` | Origen fiscal autoritatiu de la factura |
| `sif.payment_transaction` i `sif.payment_allocation` | `UUID_PAYMENT`, `DS_ORDER`, `IDPAG`, `UUID_FACTURA` | Un cobrament i la seva cobertura fiscal |
| `web.web_sif_resource_link` | `INSCRIPCIO`, `ID`, `FACTURA`, `UUID_FACTURA`, `ORIGIN` | Enllaç directe individual sense inventar un grup |
| `web.fact_rels` | `FACTURA_RELACIONADA` de la inscripció, `SIF_UUID_FACTURA`, `TIPUS_DOCUMENT=INVOICE` | Projecció de **grup de negoci**, només si no és ambigu; no atorga accés fiscal a tots els membres |
| `sif.notification_outbox` | `NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:<DS_ORDER>`, payload variant TALLER | Correu econòmic idempotent després d'haver acreditat la venda |

**No crear** `web.fact_rels` amb grup sintètic si `FACTURA_RELACIONADA` és NULL: retornar `NO_BUSINESS_GROUP` i mantenir el vincle directe. Si el grup té diversos participants, conservar el vincle directe i derivar el grup a revisió; no atorgar accés individual a factures d'altres participants.

## Recuperació / fallades

| Escenari | Resultat obligatori |
|---|---|
| Import de navegador diferent o més de 2 decimals | Rebuig abans d'intenció; dades server i cèntims exactes |
| Edició cancel·lada/passada, preu canviat o inscripció amb estat incompatible | Nova intenció NO; no alterar cobrament existent |
| Doble alta del mateix DNI/edició | Una sola inscripció; mutex WEB i revisió de constraints abans de GO |
| Dos POST idèntics / replay Redsys V2 | Reutilitzar `DS_ORDER` / `UUID_PAYMENT`, mai dos CHARGE |
| Callback signat tardà després de caducar el token PAY | Conciliar intent original i rebut signat; mai tornar a facturar pel navegador |
| Callback signat d'operació V1 prèvia al tall | Preservar a REVIEW privat i conciliar contra llibre real; no autoconvertir REVIEW en PAID |
| F1 + CHARGE SIF confirmats, WEB DB cau abans del commit | Reintentar **només** projecció WEB i després notificació; no recrear pagament ni F1 |
| WEB actualitzat però notificació SMTP falla o queda ambigua | Outbox idempotent + revisió de `SENDING`; mai crear cobrament de nou |
| Inscripció amb factura anterior pendent | Cobrar i assignar a la F1 existent si el contracte de cobertura valida; cap nova F1 per la part coberta |
| `web.fact_rels` absent/esquema diferent o àmbit compartit | Fail-closed per esquema absent; àmbit compartit requereix revisió i no concedeix titularitat |

## NO-GO / decisions i verificacions pendents (no simulades)

- **Disponibilitat de places:** `info_taller` modela edició activa i data, però l'esquema revisat **no conté capacitat ni reserves**. El preflight verifica publicació i data, **no aforament**. Cal acord comercial explícit d'inscripció il·limitada o implementar inventari/cupo atòmic abans de dir que la disponibilitat està garantida. No inventar cap decisió aprovada.
- **Inscripció pública:** `ajax/enviarInscripcioTaller.php` i el JS es comuniquen ja via POST amb token CSRF WEB d'un sol ús; GET retorna 405 i el fragment no és cachejable. Queden pendents l'outbox de confirmació d'inscripció, les garanties de lliurament/reintent i el rate limit per IP/edge; el límit per sessió no resol l'abús distribuït. L'email existent es pot enviar sense garantia transaccional; tampoc acredita la venda.
- **Fiscalitat:** el builder de CURS hereta `EXEMPT/E1`. Cal confirmar expressament que cada TALLER comercialitzat compleix aquesta classificació i revisar el snapshot/IVA; no s'aprova E1 per analogia.
- **Bases de dades:** inspeccionar **esquemes desplegats**, no només les candidates `web/database/schema-candidates`: `WEB.inscripcions`, `WEB.preu` (DATAI/DATAF són TIMESTAMP), `WEB.fact_rels`, `WEB.web_sif_resource_link`, `SIF.fact_rels`, cobertura fiscal i outbox. Verificar dades reals, incloses antigues duplicades i grups buits, sense reparar-les per conjectura.
- **Migració / drenatge V1:** auditar signatures antigues i rebuts efectivament cobrats a Redsys; conservar-ne evidència, conciliar abans de canviar els flags. REVIEW / sandbox no equivalen a assentament.
- **Proves pendents:** executar `php web/tests/uc014a_taller_registration_csrf_test.php` i `node web/tests/uc014a_taller_canonical_wiring_test.cjs`, validar PHP lint, tests purs i d'esquema, MySQL real, callback incorrecte/alterat/tardà/replay/concurrent, fraccions bloquejades, F1 existent, fallada post-commit, outbox, navegador WEB→PAY i reintents. Verificar PDF/QR/custòdia i autorització de descàrrega abans d'habilitar usuaris.
- **Activació controlada:** `SIF_REDSYS_TALLER_CUTOVER_ENABLED` i `SIF_REDSYS_TALLER_LEGACY_DRAIN_CONFIRMED` per defecte OFF; secret HMAC privat `UC014A_TALLER_CHECKOUT_HMAC_SECRET` compartit WEB/PAY; API signada i ruta pública segons DEPLOY config; no publicar secrets ni activar sense evidències.

**Criteri de venda completada:** callback V2 verificat + intenció immutable congruent + `CHARGE` confirmat + `payment_allocation` + factura F1 (nova només per descoberta, o existent correcta) + projecció WEB confirmada + notificació encuada. Només un conjunt coherent d'aquests fets pot donar èxit comercial. Una resposta 200, un return OK de Redsys, l'acceptació de sandbox i un registre REVIEW no el donen.

## Addenda F-02 — alta WEB POST i CSRF (14/10/2026)

- `InscripcioTaller::mostrar()` emet nonce d'alta WEB separat de la confirmació fiscal PAY.
- El JS `mostrarInscripcioTaller.min.js` envia POST a `ajax/enviarInscripcioTaller.php` i inclou `registration_csrf`; la ruta GET retorna 405 sense PII a la URL.
- `TallerRegistrationCsrf` exigeix una sessió WEB Secure/HttpOnly/SameSite=Lax, comprova origin/fetch-site, consumeix el token abans de consultar la BD i limita a cinc intents per sessió/10 minuts. Això no substitueix un control d'abús per IP/edge.
- El fragment que conté el nonce es marca `no-store`, l'asset JS incrementa versió i `inc/TallerRegistrationCsrf.php` es desplega via manifest WEB. Els fitxers PHP i JS s'han de publicar conjuntament.
- Contractes de prova afegits (no executats): `web/tests/uc014a_taller_registration_csrf_test.php` i wiring estàtic. L'outbox d'alta, aforament, fiscalitat EXEMPT/E1, dades, conciliació V1 i proves E2E segueixen pendents.

**F-02 no permet** aplicar un callback V1 com a cobrament nou, ni crear intencions SIF sense confirmació fiscal immutable.

## Retirada de noves intencions V1 de TALLER (F-02)

- `pagina_efectuar_pagament_taller_automatic.php` ha quedat com a únic pont d'entrada al `pagina_efectuar_pagament_taller_sif.php`: POST obligatori i `SIF_REDSYS_TALLER_CUTOVER_ENABLED=1` **i** `SIF_REDSYS_TALLER_LEGACY_DRAIN_CONFIRMED=1` abans d'entrar al servei. Sense aquests dos flags retorna 503; **ja no crea operacions V1 ni en sandbox**.
- `PagamentTallerAutomatic::__mostrarPagamentTargeta()` no mostra el formulari de targeta mentre el tall no és vàlid; amb els dos flags només ofereix la confirmació fiscal PAY. Els enllaços històrics es poden consultar sense executar nous cobraments.
- `realitzaPagamentTallerAutomatic.php` es manté intacte com a callback V1 **només per revisar** notificacions signades anteriors, preservant les garanties de #797. No es pot reintentar com a checkout nou ni convertir REVIEW en factura.
- Test de regressió legacy actualitzat i prova dels early exits PHP afegida a `web/tests/uc014a_taller_entry_gate_test.cjs` (pendent d'execució). La retirada de V1 no és prova que la transacció V2 i l'outbox siguin complets.

## Control addicional de relacions WEB/SIF — F-02

- La projecció de TALLER només afirma el vincle directe `INSCRIPCIO → UUID_FACTURA` si el SIF verifica una F1 emesa i una assignació real de CHARGE confirmat. Un origen SIF compartit amb altres inscripcions/entitats impedeix marcar automàticament com a `VERIFIED` la relació WEB de grup; es retorna `SHARED_FISCAL_ORIGIN_REVIEW` i es conserva el vincle individual.
- Abans d'inserir `web.fact_rels`, es comproven **totes** les files WEB amb el mateix `SIF_UUID_FACTURA` sota bloqueig. El mateix grup+document ja existent, encara que provingui d'una clau d'idempotència històrica, es reutilitza sense una segona fila; els estats `PENDING` o `REVIEW_REQUIRED` **no** es promocionen silenciosament.
- Dos vincles WEB per al mateix UUID, un altre agrupador o tipus documental incompatible bloquegen la projecció i exigeixen conciliació; no impliquen tornar a emetre factura ni duplicar cobrament. Una fila sense agrupador comercial continua tenint només l'enllaç directe.
- Aquesta comprovació és una garantia de codi estàtic, no evidència que el dump ja poblat de WEB tingui totes les claus/índexs requerits. Cal verificar les dades i l'esquema desplegat en TEST/PRE i simular un reintent després del commit SIF.

## Preflight de dades històriques / TEST-PRE

Abans d'activar el tall, executar manualment `18-taller-web-preflight-readonly-2026-10-14.sql` a cada BD **WEB** de l'entorn correcte. Començar per l'inventari de taules i columnes, aturar-se si falta cap taula o les claus no concorden. Els SELECT detecten edicions duplicades, IDPAG ambigües, inscripcions TALLER repetides, pagaments legacy excepcionals, duplicacions a `fact_rels` i vincles directes WEB inconsistents. Conservar el resultat amb data, entorn, responsable i resolució; no fer un `UPDATE VERIFIED` massiu.

No es disposa en aquesta revisió d'accés MySQL/FTP ni d'un resultat de l'inspector sobre el dump ja poblat. La prova de concurrència i recuperació necessita WEB InnoDB real, worker SIF i callback Redsys TEST; els indicadors del dump històric no poden ser substituïts per exemples d'esquema.

## Durada del lock d'alta (F-02)

`TallerRegistrationPreflight::assertEligible()` ara retorna el nom del `GET_LOCK` conservat per la connexió WEB. `ajax/enviarInscripcioTaller.php` manté aquest lock durant el preflight de duplicats i l'`INSERT` de `inscripcions`; el deixa anar explícitament després de capturar `lastInsertId()`, abans de qualsevol correu SMTP. L'`INSERT` legacy s'executa amb l'autocommit MySQL existent; la reserva d'`IDPAG` continua amb el seu altre lock. En error abans de l'alta, el lock de sessió es descarta quan es tanca la connexió.

Aquesta millora redueix esperes artificials per SMTP, però no aporta outbox: un correu fallit o un tall de connexió després de l'INSERT continua requerint recuperació fiable de la inscripció original, **mai una segona alta o un altre cobrament**. Cal provar dues altes concurrents del mateix DNI/edició i la simulació de falla SMTP en MySQL 8.

## Correcció d'ordre d'enviament SMTP (F-02)

El constructor real de `MailSMTPComvive` crida `PHPMailer::send()` immediatament. S'han identificat **3 construccions SMTP abans de l'INSERT** de `web.inscripcions`: còpia d'inscripcions i dues comunicacions de secretaria. Ara es fan només **després** que el SQL retorni execució correcta, que hi hagi `lastInsertId() > 0` i que s'alliberi el lock de duplicat. Els altres enviaments legacy ja eren posteriors a l'alta. Aquesta correcció no introdueix cap segon IDPAG.

Continua havent-hi un risc recuperable: els enviaments continuen sent síncrons i no hi ha evidència durable de cadascuna de les notificacions d'alta abans de sortir del request. `MailSMTPComvive::enviat()` existeix però la via legacy no implementa encara una cua de reintents/idempotència per destinatari. No classificar aquesta part com a resolta ni confondre correus d'alta amb el correu econòmic de `CoursePaymentNotificationService`, que requereix F1/CHARGE confirmat.
