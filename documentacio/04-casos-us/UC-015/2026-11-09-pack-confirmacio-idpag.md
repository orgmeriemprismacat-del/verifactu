# UC-015 — Correcció del lector de confirmació PACK, 09/11/2026

**Estat:** correcció tècnica en branca, pendent de comprovació HTTP/MySQL a DEV.
**Abast:** confirmació immediata d'una nova inscripció PACK a
/packs/confirmacio/v2.HASH (no modifica checkout Redsys, factures, pagaments
històrics ni la gestió de GRUP).

## Defecte verificat al codi de main

- El writer web/public/ajax/enviarInscripcioPack.php emet
  uc015PackConfirmationHash($idInserit, $keyEncr): idInserit és inscripcions.ID.
- PackConfirmationToken::decode() retorna aquesta identitat.
- El lector mostrar_pagina_confirmacio_pagament_grup_automatic.php la
  passava a new PagamentGrupAutomatic($original_idInsc), però
  la classe espera inscripcions.IDPAG i consulta totes les inscripcions
  relacionades amb aquest IDPAG.
- La recuperació anterior només s'executava amb l'excepció 2409;
  els guards actuals poden rebutjar la consulta amb altres excepcions.
- El JS de confirmació tampoc mostrava errors de la consulta AJAX.

## Correcció

1. Validar el token v2 i exigir exactament una clau keyEncriptar activa.
2. Consultar inscripcions per l'ID signat, amb TIPUS_INSC=P,
   inscripció activa i una única fila; extreure l'IDPAG persistent.
3. Construir la vista només amb aquest IDPAG; eliminar el fallback
   basat en l'excepció 2409 i la conversió SQL a double.
4. Retornar HTTP 400/409/503 segons token, elegibilitat o fallada
   de servei, sense filtrar secrets o dades personals. Mostrar una
   instrucció segura al navegador i versionar el JS per evitar caché.
5. No emetre intenció de pagament, ordre, factura, alta ni email en
   aquest lector. La confirmació fiscal i Redsys mantenen els guards propis.

## Regressions i acceptació

- Prova offline de contracte:
  node web/tests/uc015_pack_confirmation_idpag_contract.cjs.
- PHP lint:
  php -l web/public/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php.
- En un PACK de dues inscripcions a DEV, comprovar que el HASH v2
  d'una inscripció resol el mateix IDPAG de totes les files, mostra
  el resum original, passa a confirmació fiscal i després a Redsys TEST.
- Comprovar token modificat, caducat, matrícula anul·lada, dues claus
  actives, BD no disponible i AJAX sense cookie: cap cas ha de crear intents.
- Després, només amb pagament de prova autoritzat: verificar DS_ORDER,
  UUID_INTENT, callback, UUID_PAYMENT, CHARGE únic, assignacions,
  factura i retorn SIF. No deduir PASS de la sola PR.

## Decisions, dependències i límits

- Fraccionament: DEC-FRAC-2026-10-11-01/05, registre de decisions.
- Enllaç revocable i reassignació d'IDPAG: issue #741 (UC-021).
  Aquesta correcció no implementa revocació explícita del token de
  confirmació vinculat a inscripcions.ID quan es reemet un IDPAG.
- PACK multireceptor i fraccions específiques: issue #778 i UC-088.
- Acceptació pendent: issues #1300 (PACK) i #1381 (GRUP).
- Reparació tècnica, sense nova decisió comercial/fiscal. No implica
  GO de desplegament, activació de flags, migració, Redsys real,
  SMTP, AEAT ni producció.
