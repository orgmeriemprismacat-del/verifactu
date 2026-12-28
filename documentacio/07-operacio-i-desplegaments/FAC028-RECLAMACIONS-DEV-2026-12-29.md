# FAC-028 — Reclamacions de morosos a DEV (29/12/2026)

## Límit operatiu

El 503 incondicional del controlador PAY impedia arribar fins i tot a la previsualització. Ara només s'admeten les accions signades `preview_defaulter`, `prepare_defaulter` i `deliver_reminder` amb `stage=DEFAULTER` a l'host HTTPS de PAY DEV, amb SIF DEV i efectes fiscals apagats. La resta d'accions i entorns no s'admeten. El flag global de cicle de vida no es modifica; el cobrament/reconciliació bancària, FINAL, FIRST i COURSE_END continuen fora d'aquesta admissió.

El client INTRA té un transport dedicat que no depèn de l'URL de consulta de factures. Es mantenen ACL de ruta, CSRF, HMAC, rols de gestió, pins d'esquema i empremta de previsualització. El compte de DEV existent es pot reutilitzar només sota la mateixa política de credencial compartida dels altres owners DEV. No es creen usuaris ni es fan migracions.

L'enviament QA només és possible si PAY té la bústia de proves configurada i el transport SMTP autoritzat per la política ja existent a runtime. INTRA no duplica aquesta decisió amb un flag local. No s'envia a cap destinatari real. L'admissió no substitueix verificacions d'extensions, evidència de pagador, saldo i invitació de pagament. Si aquestes no estan disponibles, es manté el bloqueig del cas, no es fabrica cap enllaç ni es marca com reclamat.

## Desplegament FTP

Desplegar els fitxers canviats de SIF/PAY i INTRA de la mateixa revisió a DEV. Si PAY no disposa de la coinstal·lació privada `intranet/`, es pot copiar **la mateixa versió** dels fitxers originals sota `<arrel SIF>/private/uc012-intranet/`, conservant l'estructura:
- app/IntranetDebtClaimReminderMail.php
- app/Template.php
- app/IntranetPrivateTemplatePath.php
- templates/facturacio/control-morosos/responsable-grup-entitat.php
- templates/facturacio/control-morosos/alumnes-sense-certificat.php
- templates/facturacio/control-morosos/deutes-antics.php

No col·locar les plantilles a public. No cal un flag nou. La conciliació d'una acceptació existent no requereix el renderitzador ni els providers d'evidència. Per a la resta d'operacions cal la composició privada `private/course-terms-providers.php`, els proveïdors reals de fons i l'accés WEB/INTRA ja existent. La lectura privada no activa l'editor de terminis. L'autorització `LEGACY_NONE` només és vàlida si es pot acreditar que no hi ha extensions actives.

## Proves funcionals pendents

1. A DEV, verificar una inscripció de cada categoria amb permisos de Gestió; verificar també que una inscripció sense mandat o saldo verificable queda exclosa i que el rol de només lectura no pot preparar.
2. Preparar una sola inscripció elegible, comprovar la notificació PENDING i repetir la consulta: no s'ha de crear una segona reclamació.
3. Verificar el lliurament sense enviar. Només s'ha d'obtenir READY quan la font, el pagador, el saldo, la plantilla i la invitació actual són vàlids.
4. Si el PAY DEV ja disposa de les condicions de pagament i del SMTP QA, confirmar l'enviament a la bústia interna. Comprovar event APPLIED, outbox SENT, projecció WEB i còpia de Gestió; una acceptació amb projecció incompleta es reconcilia, no es reenvia.
5. Comprovar que no es pot cridar FIRST, COURSE_END, FINAL, cobrament o accions genèriques a través d'aquesta admissió.

La ruta d'invitacions CURS encara exigeix les seves pròpies portes de Payer V2 i Redsys; les invitacions PACK/GRUP exigeixen generació i evidència canònica. Els pagadors històrics sense mandat verificat no es consideren automàticament aptes. No s'activa cap flag per superar aquests controls. L'enviament end-to-end no està acreditat en aquest canvi: manca execució HTTP amb la configuració i les dades reals de DEV.

Els errors PAY retornen fase i referència sense SQL, adreces ni secrets. Cercar `FAC028 ref=...` als logs.
