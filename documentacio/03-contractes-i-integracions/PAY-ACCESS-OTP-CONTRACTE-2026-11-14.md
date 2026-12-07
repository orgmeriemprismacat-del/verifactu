# Contracte d'integració · UC-1764: WEB → PAY/SIF → SMTP / Intranet

**Tall:** 14/11/2026, lectura de la branca `feat/payment-access-otp-uc1764-20261114`. **No s'ha acreditat fusió del runtime OTP a main ni funcionament HTTP real.** No confondre el contracte proposat amb un endpoint ja disponible al hosting.

## 1. Propietat i confiança de cada capa

| Sistema | Responsabilitat | Dades autoritatives |
| --- | --- | --- |
| WEB (acadèmic) | Informar sobre curs, edició, saldo i fraccions; emetre token de checkout signat | `WEB.inscripcions.ID`, `IDPAG`, `CORREU` (si no hi ha contacte alternatiu), import pendent |
| PAY (router públic SIF) | Control d'origen, cookie de sessió, verificació OTP i tancament de l'accés a dades fiscals | `PaymentAccessOtpService` + taules `payment_access_*` de SIF |
| INTRANET | Secretària amb permisos, CSRF, consulta i canvi autoritzat de contacte | Context de sessió intranet + crida interna autenticada |
| SIF (API interna) | Validar permisos HMAC de la crida d'Intranet, canviar contacte i auditar | Versions `payment_access_contact`, `payment_access_challenge`, `payment_access_audit` |
| SMTP | Enviar el codi **sota demanda** amb perfil WEB params | Estat d'acceptació SMTP, no prova de recepció |
| SIF econòmic / Redsys | Intenció, callback, liquidació, factura, notificacions postcommit | No depèn del codi com a prova del cobrament |

**Separació de dades:** les credencials SQL de WEB són lectura per a la consulta de matrícules. No se sol·licita modificar `web_dev` ni `intra_dev` per l'OTP. `ID_INSC` i `IDPAG` són vincles lògics inter-BD, **no** FKs de MySQL.

## 2. Endpoints públics PAY (quan la candidata estigui activada en DEV)

Servei de ruta: `sif/public/pay-web.php`. Les tres crides són **POST** `application/x-www-form-urlencoded` sota el host PAY configurat; validacions d'entrada: HTTPS/host esperat, `Origin: https://pay-dev.prisma.cat`, `X-Requested-With: XMLHttpRequest` i token de checkout signat `v1.idpag.id_insc.expiry.mac`. No exposar aquest token en logs ni fer-lo servir com a identitat fiscal.

| Endpoint | Dades del navegador | Efecte |
| --- | --- | --- |
| `POST /sollicitarCodiPagament/` | `checkout_token` | Validar context, triar contacte al servidor, crear challenge, enviar per SMTP; resposta `ok`, `already_verified` |
| `POST /verificarCodiPagament/` | `checkout_token`, `code` (sis dígits) | Verificar challenge amb transacció i bloqueig, contacte actual i sessió; resposta `ok`, `verified` |
| `POST /estatCodiPagament/` | `checkout_token` | Llegir si hi ha concessió de sessió vigent per a aquest context, sense retornar dades personals |

**Codi candidat:** `PaymentAccessOtpService::request/verify/status/verifiedPayer`; sessió `PRISMA_PAY_ACCESS` Secure/HttpOnly/SameSite=Strict, vinculada a l'inscrit, IDPAG, UUID del contacte i hash del correu, amb rotació d'ID de sessió al verificar. OTP 6 dígits/10 minuts, 5 fallades, 60 s entre sol·licituds, 4/h, grant fins a 30 min i limitat també per expiració del checkout token. `SIF_ENV=development` i `SIF_PAYMENT_ACCESS_OTP_ENABLED=1` són necessaris.

**Respostes:** la ruta retorna errors públics genèrics `ACCESS_DENIED`, `ACCESS_UNAVAILABLE` o `UNAVAILABLE`; codis d'estat possibles 403/404/409/422/429/503 segons el cas. No revelar si existeix matrícula, correu, nom, NIF, codi o detall intern del fracàs.

### Protecció de passos posteriors

Amb OTP actiu, el mateix router intercepta els POST de `pagina_confirmar_facturacio_automatic.php` i `pagina_efectuar_pagament_automatic.php`: exigeix `verifiedPayer(checkout_token)` **abans de carregar el formulari privat o crear una intenció Redsys**. El valor global de pagador verificat és un **context intern server-side**, no un camp del navegador. Sense grant retorna 403. La confirmació fiscal i l'import continuen amb les seves validacions, CSRF i revisió habituals.

**Important:** el botó per demanar codi existeix en la pàgina de pagament, no és un enviament automàtic en obrir la URL. En el primer HTML s'han de conservar curs i import/fracció, però s'han de retirar nom/DNI/correu acadèmic també dels inputs ocults. Amb OTP desactivat continua el circuit actual.

## 3. API interna SIF de contacte autoritzat

Endpoint `POST /api/payment-access/contact.php`, **exclusivament servidor a servidor** i autenticat mitjançant `InternalApiAuthenticator` (signatura, rellotge, actor). El rol signat ha d'incloure `INTRANET_PAYMENT_LINK_REVOCATION_GRANTED` i **no** `PAYMENT_CHANNEL`. El navegador no ha de poder invocar-lo per gestionar contactes.

Cos JSON contractat:

| Camp | Accions | Tipus i regla |
| --- | --- | --- |
| `action` | Totes | `READ`, `SET`, `REVOKE` |
| `id_insc` | Totes | Enter positiu; es resol a WEB i exigeix inscripció CURS única i `IDPAG` no compartit |
| `payer_name` / `payer_email` | `SET` | Nom 2–150 caràcters; correu vàlid fins a 254 caràcters |
| `reason` | `SET`, `REVOKE` | Motiu no buit, màxim 255 caràcters |

**Resposta interna:** `{ok:true, result:{id_insc, idpag, history, deliveries, changed}}`. `history` conté versions de contacte inclosos correus, nom, operador, motiu, estat i revocació; `deliveries` conté els últims challenges, destinació prevista, `SMTP_DESTINATION_EMAIL`, marques SMTP, estat i verificació. **Aquestes dades són confidencials d'Intranet**, mai resposta de l'API pública OTP.

**Semàntica de `SET`:** amb lock per matrícula, revoca contacte actiu, invalida challenges vius i crea una nova versió amb `UUID_AUTHORIZATION`, motiu i operador; `REVOKE` conserva historial sense nova versió activa. Les dues accions escriuen una traça a `payment_access_audit`. `READ` no modifica dades.

## 4. Adaptador Intranet

Pàgina candidata `intranet/app/pages/alumnes-autoritzar-pagador.php` i `intranet/public/alumnes-autoritzar-pagador.php`, JS `intranet/public/js/uc1764-payer-contact.js`, client `SifInternalApiClient::managePaymentAccessContact`; es vincula a la fitxa `alumnes-mostrar-alumne`.

La sessió d'Intranet + autorització de gestió de pagaments + CSRF protegeixen `GET` i `POST`; el servidor signa `READ/SET/REVOKE`. La pantalla ofereix **Guardar persona pagadora**, **Consultar historial**, **Retornar a l'alumne** i **Historial de codis i destinataris**. No modificar l'adreça acadèmica ni dades fiscals per aquest camí. L'usuari de Secretaria ha de diferenciar `SENT` (SMTP acceptat), `VERIFIED` (codi introduït) i cobrament real (estat del SIF econòmic).

## 5. Política SMTP i bústies

El servei reutilitza `CoursePaymentLegacySmtpProfile` contra `WEB.params/autentificacioPagament` i `NotificationPhpMailerTransport`. **DEV redirigeix al destinatari QA `SIF_DEV_SMTP_TEST_RECIPIENT`**, independentment de la destinació prevista: `RECIPIENT_EMAIL_SNAPSHOT` acredita a qui s'hauria d'enviar; `SMTP_DESTINATION_EMAIL` acredita la bústia efectiva de l'intent en DEV.

A diferència del correu postpagament, **el codi no va a `resguard.gestio@formacio.prisma.cat` i no usa `notification_outbox` ni els workers de confirmació/justificant**. Quan Redsys confirma un cobrament, la seva notificació i còpia de resguard mantenen el contracte existent, sense que OTP en creï un segon.

## 6. Limitacions, dependències i incompatibilitats

- DDL de les tres taules **només** a SIF; `SOURCE_TYPE='CURS'`, `IDPAG` únic. PACK/GRUP amb `IDPAG` compartit es bloquegen, no són extensió automàtica.
- El codi no fa validació censal AEAT ni consulta Moodle. La confirmació fiscal continua sent el pas que el comprador ha de revisar.
- El backend consulta `payment_link_source_block` **quan** `SIF_PAYMENT_LINK_REVOCATION_ENABLED=1`. No declarar revocació total si el flag està inactiu.
- La sessió OTP `PRISMA_PAY_ACCESS` i les cookies **per vista** `pay_access_<endpoint_hash>_<view>` són mecanismes diferents. La PR #1765 **no va crear** `PRISMA_PAY_BROWSER_ACCESS` ni va canviar URL: expira la cookie per vista en consumir-la el primer AJAX; si no es consumeix, caduca en 15 minuts. Cal provar-les conjuntament en diverses pestanyes i amb cookies antigues. Vegeu [runbook cookies 431](../07-operacio-i-desplegaments/PAY-COOKIE-431-2026-11-14.md).
- `payment_access_audit` **no** registra encara tots els codis incorrectes, rate limits i errors d'enviament en el codi inspeccionat. S'ha de completar abans de presentar-la com a auditoria exhaustiva.
- No hi ha acreditació de desplegament, de MySQL 8 real, SMTP, browser ni E2E Redsys per a la branca funcional.

**Fonts:** [UC-1764 funcional](../04-casos-us/UC-1764/README.md) · [Diccionari SQL](../05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md) · [UML](../04-casos-us/UC-014/21-uml-acces-codi-temporal-2026-11-14.md) · [Runbook](../07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md).
