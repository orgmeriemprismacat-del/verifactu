# UC-029 / UC-014 — Lectura real del saldo WEB per titular verificat

**Data:** 2026-11-03  
**Estat:** DISSENY I CONTRACTE DE REGRESSIÓ; NO-GO operatiu.  
**Issue:** [#1494](https://github.com/orgmeriemprismacat-del/verifactu/issues/1494)  
**Dependència:** [PR #1488](https://github.com/orgmeriemprismacat-del/verifactu/pull/1488), integrada a `main`.  
**Abast:** consulta autoritzada WEB→PAY/SIF, no integració de cobrament.

## Fonts de veritat auditades

- `web/public/ajax/mostrar_inscripcio.php`: HTML del formulari públic, sense prova de titular autenticat.
- `web/app/InscripcioCurs.php`: mostra saldo exclusivament a través de `CourseRegistrationDevActivation::previewFromEnvironment()`; la targeta és fictícia.
- `web/public/ajax/enviarInscripcio.php` i `web/app/inc/CourseRegistrationPriceGuard.php`: deneguen qualsevol intent d'enviar saldo al checkout. No canviar-ho per una lectura.
- `sif/src/Service/StudentBalanceSummaryService.php`: servei de lectura per identificador, però la cerca per NIF **no** acredita la titularitat; la suma global inclou drets promocionals amb normes diferents.
- `sif/public/api/students/economics.php`: POST amb HMAC i rols **d'Intranet**, sense autorització d'alumne de WEB.
- `intranet-alumne/inc/CampusPaymentSession.php`: principal Moodle autenticat al domini de campus. La sessió no s'hereta automàticament a WEB.
- `web/app/inc/Uc106VerifiedCampusAccess.php`: pont curs→compte Moodle de matrícules històriques. No prova per si sol quin titular té dret a un crèdit monetari o promocional.

## Contracte de seguretat (fase imprescindible)

1. Obtenir la identitat al canal autentificat. El DNI, NIE, email, curs o identificador de compte aportats per l'usuari públic **no** autoritzen una cerca de saldo.
2. Emetre un *handoff* de titularitat entre campus i WEB per servidor, amb nonce, marca temporal, entorn, curs, origen, estat de revocació, reutilització prohibida i verificació del vincle amb la titularitat del saldo SIF. No confiar en cap atribut verificat passat per JS.
3. Consumir el handoff només al WEB del mateix entorn; no enviar dades personals o UUID de crèdit a query strings. Cookies `Secure`, `HttpOnly`, `SameSite` adequada, CSRF i `Cache-Control: no-store`. Separar autenticació de consulta econòmica.
4. WEB→PAY consulta interna firmada, per actor/rol autoritzat específic de lectura, amb idempotència o anti-replay i registre privat de la consulta. No heretar rols amplis d'Intranet i no fer el lector públic anònim.
5. El SIF comprova titular, curs, matrícula/destinatari i dret d'aplicació abans de calcular import. El saldo monetari i promocional no són equivalents. Considerar estat ACTIVE, revisió, caducitat, reserves, crèdits de font especial, moneda i capacitat de la factura.
6. Retornar una projecció mínima per a la UI: tipus distingit, import en cèntims i estat; sense NIF, saldo d'altres persones, UUID sensible ni informació de compte. Mostrar targeta només quan hi ha **saldo elegible positiu**. Error/timeout/0/conflicte/identitat no verificada = ocultar.
7. La consulta **no** concedeix ús. L'aplicació futura haurà de reservar/consumir el saldo sota locks i idempotència al SIF per a factura/pagament/inscripció exactes. Mantenir `COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE` fins que aquest segon flux sigui funcional i acceptat.

## Interface proposada (NO implementada encara)

```json
{"ok":true,"eligible":true,"monetary_available_cents":1200,"promotional_available_cents":0,"as_of":"2026-11-03T12:00:00Z"}
```

Aquesta estructura és un **exemple de contracte**, no una resposta real ni una garantia de saldo. Els dos imports s'han de validar independentment. El sistema ha de denegar `eligible=true` sense prova d'identitat i d'aplicabilitat al curs.

## Escenaris d'acceptació

- Alumne no autenticat, document d'una altra persona, nonce reutilitzat o caducat, host/BD equivocats, rol sense permís, token d'un altre curs o entorn → no consulta i no retorna saldo.
- Alumne autenticat sense saldo, saldo 0, saldo revocat, pendent revisió o caducat, saldo totalment reservat, promo incompatible → no mostra targeta.
- Titular amb diversos crèdits compatibles → import exacte en cèntims, sense doble comptar reserves ni sumar promocions indegudament.
- Error SIF, timeout, resposta incompleta o inconsistència d'identitat → fail closed; l'usuari pot continuar inscrivint-se sense saldo quan la resta del circuit ho permet.
- Dos navegadors, dos cobraments simultanis, repetició de callback → revalidació econòmica separada dins la transacció SIF. La previsualització no és un compromís fiscal.
- Regressió: `simulation` només a WEB-DEV / `web_dev`; `real` no renderitza targeta fictícia i `off` no renderitza res.

## Fases proposades

1. Aprovar i implementar el handoff d'identitat (UC-106) amb proves d'entorn i de titularitat SIF.
2. Implementar el lector intern, els filtres d'elegibilitat i la resposta mínima en una PR específica, encara darrere de flags OFF.
3. Connectar i provar la presentació en WEB-DEV, sense habilitar crèdits a pagament.
4. Implementar després, en una PR fiscal independent, la reserva i aplicació real del crèdit al SIF, amb revisió de negoci i fiscal.
5. Validar navegadors, MySQL, HTTP, HMAC, concurrència i FTP abans d'un GO a PRE/PROD.

**NO-GO:** aquest document no concedeix accés a saldos, no activa cap endpoint i no autoritza SQL, SMTP, Redsys, AEAT ni dades reals.
