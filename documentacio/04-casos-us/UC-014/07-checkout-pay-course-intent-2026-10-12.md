# UC-014 — checkout canònic PAY → intent SIF

**Decisió:** DEC-UC014-2026-10-12-01, encàrrec de Meriem del 12/10/2026:
«Connectar la pàgina canònica de PAY amb course-intent.php, reutilitzar l'intent
i DS_ORDER en reintents i configurar el callback SIF. Recuperar selectivament
#227/#221, preservant #655».

## Contracte implementat

La ruta PAY `efectPagAuto` continua resolent a
`web/pagina_efectuar_pagament_automatic.php`. En CUTOVER confirmat (`1/1`),
verifica `CourseCheckoutToken` i `CourseCheckoutPostGuard` abans d'obrir BD,
rellegeix inscripció/import/títol i envia un POST HMAC a
`/api/redsys/course-intent.php`. El formulari Redsys utilitza exclusivament
l'ordre i l'import retornats; comprova IDPAG, inscripció, moneda i terminal.
L'API no rep cap ordre creada pel navegador. L'absència o rebuig de l'API
retorna 503 abans d'emetre HTML del pagament; no deriva a legacy.

`DS_MERCHANT_MERCHANTURL` és `SIF_REDSYS_CALLBACK_URL`, HTTPS, mateix origen
PAY que `SIF_ENV`, path exacte `/api/redsys/callback.php`, sense query. Gateway
limitat als endpoints Redsys TEST/PROD coneguts. Els retorns continuen al PAY
del mateix entorn i no constitueixen confirmació del cobrament.

NORMAL (`0/0`) conserva el callback legacy sense crear intent SIF; DRAIN
(`1/0`) i la combinació invàlida (`0/1`) bloquegen abans de BD.
La implementació no canvia els flags privats ni acredita activació.

## Recuperació selectiva i preservació

| Font contrastada | Selecció / decisió |
|---|---|
| [#227](https://github.com/orgmeriemprismacat-del/verifactu/pull/227), `b7742a424aed4575cf73f9ccc9095a6324a66146` | Client HMAC de curs, token ja canònic, fases de tall, títol autoritatiu i serialització. Client traslladat a `web/inc/`, corregint regex sobreescapada i validant resposta/origen. Cap còpia massiva de `codi-drive/`, worker o callbacks. |
| [#221](https://github.com/orgmeriemprismacat-del/verifactu/pull/221), `798314a855620190fdf550be171ed96952548a0f` | Contracte de cobrament posterior sobre factura prèvia conservat mitjançant el settlement vigent de #655. No aplicar el seu emissor antic ni el claim observacional: substituirien la persistència atòmica més recent. |
| [#655](https://github.com/orgmeriemprismacat-del/verifactu/pull/655), baseline local `4a0e1db4b` | Conservar saldo SIF, staging comercial, imports parcials normal/AP, rebut mixt, atribució de fons i factura prèvia. Cap canvi a InvoiceService, settlement, workers, migracions ni regles fiscals. |

El curs normal ja recuperava l'intent a partir de l'esdeveniment comercial
`PAID_BEFORE`. Per AP, ara es recupera el mateix intent no notificat quan el
client omet DS_ORDER, amb validació de preu/identitat/estat/caducitat. Es
conserva EXPIRES_AT en el fingerprint i no es renova en el reintent. Un lock
MySQL per IDPAG serialitza la preparació; es deixa anar en `finally`.
Les fraccions AP només s'ofereixen amb cutover SIF; la restricció del canal
legacy i de transferència no s'amplia. Els intents nous creats per l'API tenen
30 minuts de vigència.

## Configuració necessària

Plantilles PAY-DEV/PRE: callback i `SIF_INTERNAL_API_BASE_URL` del mateix PAY.
Cal configurar al procés PHP `UC014_COURSE_CHECKOUT_HMAC_SECRET` (mínim 32
caràcters aleatoris), i conservar claus HMAC SIF i credencials Redsys de
l'entorn. El loader INI només importa `SIF_*`; `UC014_*` i `REDSYS_*` requereixen
variables del procés PHP. El client de curs requereix ext-curl amb TLS.
Els manifests inclouen client, token i guard per a la release privada.
No s'han escrit secrets ni modificat cap configuració efectiva del hosting.

## Proves i estat

- `web/tests/uc014_course_checkout_sif_test.cjs`: **12 escenaris PASS**, pàgina,
  client HMAC i signatura Redsys reals, BD i transport HTTPS sintètics.
  El reintent del formulari utilitza l'ordre retornada; això no és una prova
  de persistència/concurrència MySQL.
- Token: **8/8 PASS**; PostGuard: **9/9 PASS** sobre helper canònic.
- `run-reviewed-course-commercial-scope-pure.php`: **10 PASS**, contractes #655.
- Frontend WEB/PAY PASS; HTTP WEB/PAY: **39 renders PASS** DEV/PRE/PROD.
- MySQL 8.4.0 local aïllat, `127.0.0.1:33317`, BD sintètica
  `sif_test_uc014_checkout`, PHP 8.4.26: **37 PASS / 0 FAIL** a
  `RedsysCoursePaymentIntentServiceTest`, `RedsysCoursePaymentIntentPrismaStudentTest`
  i `RedsysCourseSettlementHandlerTest`. Inclou les noves regressions AP:
  reutilització sense ordre, canvi d'import i intent caducat; també reintent
  normal, fraccions USOC i cobrament sobre factura prèvia sense reemissió.
  [Log de la reexecució seqüencial](../../05-proves-i-evidencies/UC014-CHECKOUT-SIF-MYSQL-2026-10-12.txt).
- `run-reviewed-course-receipts-mysql.php`: **15 PASS / 0 FAIL** sobre #655,
  incloent rebuts mixtos, dues connexions concurrents, rollback i recuperació
  post-commit. La instància creada per aquesta tasca s'atura en acabar.
- `run-pay-domain-tests.php`: **45 PASS / 0 FAIL**. El test que exigia 410
  al checkout s'ha adaptat al cablejat SIF autoritzat.
- Build PAY: 1.359 fitxers, helpers presents i auditoria d'includes correcta.
  L'error preexistent a `web/ajax/mostrar_cercador_home.php` era el punt i coma
  absent a `$mostrar = ''`. Corregit per encàrrec exprés posterior de Meriem
  (DEC-WEB-2026-10-12-02), mantenint la resposta buida. Lint PHP PASS i
  `pay_domain_release_test.cjs` **PASS** després de la correcció: integritat,
  dependències completes i rebuig de runtime incomplet. No acredita desplegament.

**DOCUMENTAT / IMPLEMENTAT:** en aquesta branca. **PROVAT / VERIFICAT:** només
les comprovacions locals indicades. **DESPLEGAT:** no. Checkout concurrent
complet, callback real → worker → cobrament/factura, preproducció i validació fiscal
continuen separats. No es requalifica com a PASS l'evidència històrica de #655.

Els canvis previs de release/dependències presents al workspace s'han conservat;
només s'hi afegeixen els tres helpers necessaris. `original/` i `codi-drive/`
no s'han modificat.
