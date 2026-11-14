> **ACTUALITZACIÓ DE CRITERI 14/11/2026:** La responsable descarta expressament Moodle com a mètode per verificar o autenticar el saldo de les inscripcions. **SUPERADA PARCIALMENT PER** [DEC-UC029-SENSE-MOODLE-EMAIL-OTP-2026-11-14-01](DEC-UC029-SENSE-MOODLE-EMAIL-OTP-2026-11-14-01.md). El punt 1 següent és històric i no es pot desplegar. La candidata de la PR #1741 retira físicament aquestes dependències. Es conserva la compensació SIF i la recuperació econòmica, sense habilitar el consum públic fins a autoritzar el pagador i provar el codi temporal.

# DEC-UC029-WEB-CREDIT-PILOT-2026-11-13-01 — Prova de saldo monetari SIF i checkout WEB

**Data:** 13/11/2026
**Estat de decisió:** PROPOSADA. La responsable encarrega resoldre el saldo, però això NO aprova un consentiment fiscal nou o una excepció de titularitat.
**Estat de lliurament:** documentat / implementat parcialment en branca / proves natives i entorn pendents / no integrat / no desplegat.
**Normes prèvies:** DEC-WEB-CREDIT-BALANCE-MODES-2026-11-03-01, DEC-FRAC-2026-10-11-01..06, UC-029, UC-014, UC-004/069, UC-106, DEC-GOV-2026-10-11-01.

## Problema

Un DNI arbitrari introduït a la inscripció WEB no acredita la propietat del saldo de SIF. El crèdit monetari es compensa contra una factura; no és un descompte comercial. Cal conservar una recuperació durable i idempotent després d'un COMMIT SIF si el WEB falla.

## Criteri tècnic implementat com a candidata

1. WEB-DEV crea un estat secret dins una sessió Secure/HttpOnly associada al mateix navegador. Moodle DEV autentica el compte real, genera una afirmació de backend HMAC de 90 s i WEB la revalida contra una vinculació SIF. Un ticket opac d'un sol ús retorna al navegador: el claim privat es desa xifrat.
2. El lector intern SIF retorna només import monetari i promocional separats, sense DNI ni UUID. El pilot es limita al crèdit sintètic de sif_dev, SOURCE_TYPE DEV_FIXTURE, SOURCE_ID 20261112, titular 00000000T, curs configurat i estat ACTIVE.
3. Fins que s'aprovi un mecanisme de consentiment econòmic i fiscal del comprador WEB, el formulari públic no pot ordenar COMPENSATION: el bloqueig COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE continua aplicant-se. Mostrar saldo no és dret de disposició.
4. Un operador autoritzat per la via UC004-V2/UC069 interna pot confirmar la F1 original i compensar saldo amb CreditBalanceService en la mateixa transacció SIF, sota una comanda UUID estable, HMAC i rols.
5. Aquesta mateixa transacció escriu uc029_course_credit_handoff; després del COMMIT la projecció ordinària porta el pagament a web_dev.inscripcions. Una fallada postcommit conserva PENDING_WEB i només pot reintentar la mateixa projecció, sense nova F1, altra compensació o Redsys.
6. El circuit PAY existent llegirà el saldo WEB/SIF conciliat; si queda pendent, Redsys TEST només pot crear l'import restant verificat. Un saldo 100% evita intent de 0 euros.

## Alternatives expressament rebutjades

- Consulta de saldo per DNI/correu autoconsignat o per l'API interna d'Intranet sense autoritzar.
- Saldo fictici del navegador com a diner fiscal, pagament WEB sense ledger SIF, preu de factura reduït fictíciament.
- Repetició d'una factura o d'una compensació davant timeout o resposta incerta.
- Préstec d'un rol fiscal de l'operador a un navegador públic.

## Estat i validacions obligatòries

El flux de compra **pública** encara no està acabat. Cal validar com el comprador dona consentiment fiscal UC069 i com es resol el destinatari sense autoritat d'un operador d'Intranet; el model de procedència monetària i reserves; la connexió Moodle DEV real; l'aplicació a altres orígens; el circuit de pagament fraccionat; MySQL8/HTTP/HMAC/dues connexions/replays, AEAT TEST/PDF i Redsys TEST. El pilot és només CURS d'una matrícula i un destinatari.

No aplicar SQL, activar flags, enviar SMTP, AEAT, Redsys, desplegar o fusionar com a complet fins a qualificar entorn i prendre les decisions pendents. La petició de desenvolupament no autoritza automàticament operacions fiscals o bancàries.

**Traçabilitat:** issue #1494 i #1619; PR #1598, #1650, #1725 i la branca UC029 20261113.
