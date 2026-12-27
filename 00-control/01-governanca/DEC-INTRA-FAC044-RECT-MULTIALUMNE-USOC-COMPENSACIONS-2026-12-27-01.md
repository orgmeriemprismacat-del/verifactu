# DEC-INTRA-FAC044-RECT-MULTIALUMNE-USOC-COMPENSACIONS-2026-12-27-01

**Acordada per Meriem, 27/12/2026:** completar rectificatives multialumne, les
correccions fiscals USOC d'alumne i entitat i la persistència de compensacions
històriques; integrar a main, mode transitori, cap flag activat.

## Implementació i límits

- FAC044 V2/V3 admet una rectificativa nativa UC074/UC005 de diferències sobre
  una F1 PACK/GRUP amb línies d'inscripció separades i ORIGIN per membre del
  mateix IDPAG. L'original ALTA, ORDRE de línia, identificadors físics dels
  lots, selector natiu i imports abans/després han de quadrar. Cap línia
  d'un altre alumne es pot tocar. La prova emesa ha de coincidir amb l'auditoria
  nativa. La primera rectificació només: la cadena amb múltiples correccions
  ja aplicades, les línies consolidades sense tall per membre i els reemplaçaments
  compartits no acreditats segueixen en revisió. No es canvien titulars.
- UC013/USOC canvi de curs: comprovar el cas usoc_financing_case natiu i
  els dos UUID, imports F1 i relacions fiscals diferents abans de les
  rectificatives. Verificar després els R i els ACK UC005 independents,
  abans de les F1 de destinació i compensacions. No equival a permetre
  traspassar arbitràriament el finançament de l'entitat fora d'UC013.
- Compensació històrica: seleccionar UUID exacte del pagament COMPENSATION
  des del terminal de conciliació existent. Es comprova el rebut complet,
  l'aplicació al crèdit, el graf, la partició única i les assignacions
  CREDIT_COMPENSATION preexistents. La migració 999005 afegeix atribució
  append-only i una projecció fiscal dels dos punters absents. Auditar i
  recuperar per command_id i hash; sense INSERT a payment_transaction,
  payment_allocation o enrollment_fund_movement ni UPDATE al crèdit.
  Rebuig de lots aliens, partió ambigua, rebuts sense assignació ni crèdit
  verificable. Només s'afegeix l'atribució, no s'acredita saldo disponible.

## Alternatives descartades

- Rectificar tota la factura compartida o deduir la part per un percentatge.
- Fer servir la factura de l'entitat com si fos pagament particular de l'alumne.
- Reescriure moviments històrics o generar una compensació substitutiva.

## Validació, entorn i desplegament

Implementació de codi i proves locals; els tests PHP/SQLite no substitueixen
MySQL8 ni HTTP contra DEV. La migració 999005 s'ha de planificar després
de 999004, amb escriptors desactivats i la BD de DEV validada. No aplicada.
El mode transitori i els gates existents no es modifiquen. No GO de desplegament,
cap emissió fiscal real ni operació amb dades de producció.
