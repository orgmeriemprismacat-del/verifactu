# DEC-UC019-SECRETARIA-DEV-2026-10-16-01 · Circuit canònic segur de secretaria

> **Àmbit PRE (17/11/2026): SUPERADA PARCIALMENT PER** [DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01](DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01.md) només l’exclusió de PRE i la seva redirecció QA. PRE conserva identitat i BDs pròpies, amb destinataris originals. Es mantenen els permisos, la idempotència, els requisits particulars i els pendents de validació funcional/fiscal o de contingut sensible. No acredita desplegament.

> **SUPERADA PARCIALMENT PER [DEC-UC019-DENEGACIO-TARIFA-2026-10-16-01](DEC-UC019-DENEGACIO-TARIFA-2026-10-16-01.md)** la limitació històrica de denegació a VALID_DESC, sense preu/oferta/enllaç. És una regla original ratificada, no una decisió nova pendent. La resta de gates/traça/NO-GO continua vigent.

**Data:** 16/10/2026  
**Origen:** petició expressa de completar el recorregut de secretaria UC-019 en aquesta conversa.  
**Estat:** IMPLEMENTACIÓ TÈCNICA EN BRANCA, **PENDENT VALIDACIÓ DE CUTOVER** i permisos/infraestructura. No hi ha autorització de desplegament ni de retirar restriccions a PRE/PROD.

## Regles preservades de negoci

- USOC comunica i acredita l'afiliació. Secretaria pot aprovar/denegar l'afiliació **després de comprovar-ne la confirmació**, en ambdós models comercials.
- `AFFILIATE_DISCOUNT`: alumne paga la tarifa reduïda sencera. **Cap deute USOC**.
- `ENTITY_FINANCING`: curs presentat per a USOC, tarifa contractual i descompte independents, 10 € alumne + resta entitat segons cotització congelada; la validació no autoritza per si sola el cobrament.
- El sentit de la resolució només canvia `WEB.inscripcions.VALID_DESC: 0 → 1/2`, no reclassifica `TIPUS_DESC` ni altera el preu, el pagador, quotes congelades, factures o inscripcions. **No aplica fallback d'Alumne PrisMa sense el front funcional corresponent.**
- Aquest lot no envia correus ni enllaços de pagament. El client mostra expressament l'estat de notificació pendent. **No equival al recorregut complet de notificacions/alta**.

## Disseny proposat (no autoritza producció)

1. Pantalla canònica `intranet/alumnes-validar-descomptes.php` que reautentica sessió contra WEB/INTRANET mitjançant `inc/comprovarSessio.php`, exigeix rols `SIF_USOC_MANAGE_ROLES`, genera CSRF i mostra només una inscripció USOC buscada per ID.
2. AJAX mateix origen `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php`: només accions `preview/decide`, rol, sessió, CSRF i identificadors estrictes; no fa `unserialize` general de l'antiga classe `Intranet` (buit al `main` revisat).
3. `SifInternalUsocClient`: HMAC amb actor i rols de sessió, sense acceptar identitat del navegador. SIF `/api/usoc/manage.php` comprova els rols habituals, `SIF_ENV=development`, bandera explícita `SIF_UC019_SECRETARIA_DEV_ENABLED=1` i aparellament físic `sif_dev/web_dev`. **Flag absent/0, TEST sense WEB propi, PRE i PROD → HTTP 503**.
4. El servei SIF utilitza `SIF_LEGACY_DB` exclusivament per llegir i requereix una **connexió WEB DEV dedicada d'escriptura** (`SIF_UC019_WEB_WRITE_DSN/USER/PASSWORD`) amb permisos `SELECT` de camps específics i `UPDATE(VALID_DESC)` només sobre `inscripcions`. Sense aquesta credencial, falla tancat. Crea journal `REQUESTED` lligat a requestId/actor/inscripció/sentit, verifica InnoDB abans de tocar WEB, després escriu una única transició WEB amb `FOR UPDATE` i `UPDATE ... WHERE VALID_DESC=0`; tot seguit passa a `COMMITTED` al SIF. Un error després del commit WEB es recupera reintentant **el mateix requestId**, sense una segona mutació ni reenviament SMTP.
5. El navegador conserva el requestId per actor+inscripció en sessionStorage, sense nova decisió si hi ha una petició incerta. JS dedicat a UC019 i no depenent de `mostrarMain.php` (que ara només serveix UC001). Altres descomptes i UC111 no s'activen.

## Alternatives descartades i qüestions encara obertes

- Retirar el 503 antic mantenint el cos legacy o reutilitzar `Intranet::sendMsgValidatCurosDescomptes` és insegur i no és possible perquè la classe canònica és buida.
- Fer `UPDATE` WEB des de l'AJAX sense journal SIF o deixar el frontend generar import financer també és insegur.
- **Pendents de validació:** permisos d'escriptura de la credencial WEB del PAY-DEV, esquema de serialització SIF, migracions ja preparades, dades de prova amb models USOC classificats, pantalla/menu real en hosting, estratègia de correus/enllaços postdecisió i gestió de denegació/fallback per altres UC. Cap activació automàtica.
- La revalidació de l'afiliació per secretaria **no és una nova aprovació individual de finançament**. Manté les decisions DEC-USOC-JASOM-SALDOS i DEC-USOC-TARIFA-DESCOMPTES, sense alterar la forma fiscal (PENDENT VALIDACIÓ FISCAL quan pertoqui).
- #906 conserva l'experiència de reintents de la pantalla antiga; el JS nou adopta el criteri amb idempotència i persistència de pàgina per aquest tall, sense editar el fitxer de #906. #907 conserva el lector WEB de la ruta legacy, mentre que el tall nou consulta WEB directament a SIF amb identitat autenticada; decidir administrativament el tancament de #907 quan hi hagi proves.
- SMTP/outbox de notificació postdecisió no s'implementa en aquesta PR. Mai declarar COMUNICACIÓ ENVIADA pel sol fet de COMMITTED.

## Traçabilitat de lliurament

**DOCUMENTAT:** fitxa i decisió a PR nova. **IMPLEMENTAT:** prototip segur en branca, no en `main`. **PROVAT:** tests purs/estructurals quan estiguin executats. **VERIFICAT E2E:** no. **DESPLEGAT:** no. Gate de GO: codi revisat + MySQL WEB/SIF DEV + HMAC/rol/CSRF + dues sessions + reintents + missatges/enllaç correctes + validació fiscal/documental quan pertoqui.

## Addenda · notificacions després de COMMITTED, sense segona mutació (16/10/2026)

**Implementació en branca del pas següent, no autorització d'enviament real:** `UsocSecretaryNotificationPlan` i `UsocSecretaryNotificationService` tenen com a origen només `usoc_validation_decision.STATE=COMMITTED` concordant amb `WEB.inscripcions.VALID_DESC` i actor/requestId. La transacció SIF crea **una** fila `notification_outbox` per inscripció, protegida per la clau `NOTIFY|UC019|VALIDATION|ID_INSC:...`; un timeout després de COMMITTED recupera l'encuament amb el mateix requestId. Un altre requestId que altera destinatari/estat produeix 409, mai un correu duplicat. La càrrega no emmagatzema adreces, noms ni tokens, únicament hash del destinatari i referències autoritatives.

**Únic consumidor:** `sif/scripts/process-usoc-secretary-notifications.php` (CLI privat), `--dry-run` per defecte, sense correnus bancaris ni PDF ni factures. Revalida journal, WEB i hash abans del claim. Per enviar realment **només a bústia QA de DEV** requereix `--send`, `SIF_ENV=development`, `SIF_UC019_SECRETARIA_DEV_ENABLED=1`, `SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED=1`, `SIF_DEV_SMTP_TEST_RECIPIENT` i SMTP SIF complet. Un resultat SMTP ambigu conserva `SENDING` per a conciliació humana: cap reintent automàtic. PRE/PROD i destinataris reals no estan autoritzats. Aquest consumidor és **diferent** de `COURSE_PAYMENT_CONFIRMED` i del PACK/REGAL de #902.

**Enllaç de pagament:** es conserva `payment_link_status=PENDING_SECURE_HANDOFF` en aprovacions. **No s'ha emès ni enviat cap URL de pagament.** `CourseCheckoutToken` és temporal (30 min) per navegació autenticada i `PaymentLinkService::issue()` només és lícit quan hi ha una `commercial_operation` BILLABLE/READY_FOR_PAYMENT, ja originada pel checkout i vinculada a l'import restant SIF. Crear o enviar un bearer sense aquesta prova podria facilitar cobraments indeguts. Cal connectar el productor d'enllaços de WEB/PAY a un handoff autoritzat, sense reparar-ho copiant el token AES-CBC/IV del legacy. El correu de decisió ho informa expressament, i no afirma que hi hagi enllaç ni pagament ja disponible.

**Estats separats:** DECISIÓ COMMITTED → NOTIFICACIÓ PENDING/SENDING/SENT/FAILED → ENLLAÇ SEGUR PENDENT → COBRAMENT/FISCALITAT independents. El SIF de secretaria no factura, no paga, no reclassifica descomptes i no envia correus dins la transacció WEB. Les proves d'email i PAY amb MySQL/HTTP/SMTP queden PENDENTS. **No-GO d'activació**.

## Continuació tècnica — accés temporal a matrícula (mateixa #987)

Petició expressa de la responsable: «continuem fins a accabar d'implementar el cas d'ús», 16/10/2026. S'implementen cua de pendents i comunicació/accés en la mateixa branca. **Proposta tècnica implementada; no autoritza cutover ni canvia preus o criteris fiscals.**

**SUPERADA PER aquesta continuació** la manca d'un productor/receptor d'accés segur: token `usoc2` xifrat AES-256-GCM, nonce aleatori, clau separada, 24 hores, identitat/model/hash destinatari/requestId, emissió només amb decisió COMMITTED i context WEB actual. S'envia en memòria pel worker QA, després de revalidar de nou la font postclaim. El selector PAY existent el verifica i rellegeix WEB abans de mostrar el checkout. Regeneració manual amb sessió/rol/CSRF/HMAC i última decisió confirmada, sense enviar correu ni crear diners.

És un **accés a matrícula pendent de revisió i confirmació**, no un PaymentLink comercial ni autorització d'import. Per això no es crea una operació BILLABLE fictícia per emetre'l; les regles de PaymentLinkService i del checkout continuen intactes. La vigència es comprova a cada obertura i els canvis WEB/clau el bloquegen. Regenerar no revoca individualment tokens previs encara vigents; no es declara disponible un registre de revocació individual. Aquesta política tècnica resta sotmesa a revisió de cutover.

El mètode legacy del decoder es preserva sense canvis i no emet tokens nous; UsocPaymentHandoffToken viu al mateix fitxer ja empaquetat per no competir amb el manifest de #954. El nou circuit segueix DEV-only/QA-only amb els gates desactivats. Denegació sense accés USOC; oferta alternativa UC-020/116 i fiscalitat UC-013/019a/b no es consideren resoltes per aquest accés.

Font i prova: [continuació del dossier](../../documentacio/04-casos-us/UC-019/2026-10-16-secretaria-implementacio-comunicacio.md) i evidència versionada al mateix lot. Proves d'entorn/MySQL/SMTP/Redsys ajornades; sense desplegament, DDL o flags reals.
