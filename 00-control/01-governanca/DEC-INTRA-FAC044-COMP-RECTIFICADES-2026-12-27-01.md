# DEC-INTRA-FAC044-COMP-RECTIFICADES-2026-12-27-01

**Acordada per Meriem, 27/12/2026:** completar reassignacions lliures
de l'entitat USOC, noves factures USOC, compensacions sobre factures
rectificades i traspassos multialumne d'origen. Integrar a main, mode
transitori, cap flag activat. Continuació de
[DEC anterior](./DEC-INTRA-FAC044-SUCCESSIVES-USOC-COMP-SENSE-ASSIGNACIO-2026-12-27-01.md).

## Abast implementat en aquesta iteració

- Recuperació de compensacions històriques sobre F1 rectificada: el terminal
  existent només reconstrueix la diferència acreditada de CREDIT_COMPENSATION,
  no emet un document ni una aplicació de crèdit nous. Valida els ALTA congelats
  de l'original i totes les rectificatives, línies, titularitat de la recepció
  COMPENSATION, cap comercial, import assignat i cronologia.
- Si falta també el punter físic, tots els consumidors han de ser compatibles
  amb una única F1 i almenys un consumidor natiu explícit ha de precedir la
  primera rectificació. Si ja hi ha l'assignació però manca el punter, s'aplica
  la mateixa comprovació, inclòs el cas de diferència zero. No inferir per
  saldo WEB o capacitat nova. Acceptar relacions històriques INSCRIPCIO i
  ENROLLMENT. Un rebut amb membres en diverses F1 conserva el repartiment
  exacte sense fusionar matrícules ni duplicar crèdits.
- La previsualització no escriu. En confirmació el propietari de factura
  manual històrica revalida el pla amb bloquejos; la via especialitzada només
  afegeix la diferència original a la F1, conserva el document/lot físic i
  aplica les proteccions natives i la comprovació de graf post-escriptura dins
  la transacció. Les F1 vives mantenen la comprovació habitual de capacitat.
  La vinculació durable prèvia 999005 continua essent necessària quan cal;
  cap migració nova ni aplicada al hosting.

## Límits i alternatives descartades

- No convertir una rectificativa en capacitat nova, no ressuscitar saldo
  disponible, no canviar un ALTA, no consumir crèdit dos cops ni assignar
  una compensació recent a una F1 tancada. Quan no existeix evidència
  inequívoca anterior a la rectificació, mantenir REVIEW.
- La reassignació lliure de la quota de l'entitat USOC (compte propi, no
  cartera de l'alumne), la nova F1 USOC vinculada al propietari natiu dins el
  flux FAC044 i el traspàs conjunt amb diverses matrícules origen sota una
  sola autorització i projecció atòmica **continuen pendents**. Les proves
  de rebuts multialumne històrics no certifiquen un traspàs multialumne nou.
- No relaxar els propietaris USOC existents, no marcar pagada la quota de
  l'alumne sense la corresponent conciliació i no encadenar traspassos
  independents com si tinguessin commit/ACK conjunt.

## Evidència i estat

Codi candidat DEV. Proves focals PHP WASM i SQLite aïllades amb dades
sintètiques: diferència parcial/total, punter físic o consumidor previ,
rebuig d'ALTA alterat, cronologia posterior o membre canviat, partició de
rebut mixt i regressions del graf monetari. PENDENT VALIDACIÓ FISCAL;
MySQL8/HTTP/hosting, concurrència real i desplegament NV. No s'han modificat
flags, entorns, ACL, secrets o configuracions de runtime; no GO d'activació.
