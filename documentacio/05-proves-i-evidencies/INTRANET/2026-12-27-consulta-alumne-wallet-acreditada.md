# Consulta alumne · Gestió de diners acreditada i peticions contextuals (27/12/2026)

## Abast i decisió

Continuació de la reestructuració dels cinc HTML (V12, PR #2401). La maqueta
indicava sis imports, però no hi havia un proveïdor del saldo del modal: els
sis valors eren estàtics «No acreditat». No es pot convertir PAGAMENT WEB,
una suma de documents o un expedient visible en disponibilitat.

- `StudentWalletSummary`: el mateix snapshot natiu de lots/receipts, prebaseline
  WEB/SIF i fence transversal de FAC044, amb la configuració privada **existent**
  del propietari de traspàs; no hi ha un altre compte, secrets o flags afegits.
  Consulta sota FLOW, sessions estrictes i rollback; no executa cap moviment.
- Les reserves s'obtenen de **tots** els lots de la matrícula, no només dels
  expedients visibles. Si falta un ACL, una atribució individual o la
  conciliació, resposta REVIEW amb imports null. Retorn confirmat únicament
  quan els assentaments UC028 amb ACK coincideixen amb les sortides de retorn
  registrades. Els cobraments originals corresponen a assignacions directes
  acreditades, no a una certificació d'absència d'altres cobraments històrics.
- El saldo conservat inclou l'import protegit. Disponible és un límit de lots
  després de la protecció i reserva, mai una autorització de debit. Es preserva
  el cas de reserva parcial i no se sumen imports compartits.
- INTRA: POST de lectura amb ACL Consulta alumne/FAC044, sessió i CSRF, rol
  econòmic FULL en SIF, matrícula/DNI exacte revalidat abans/després. Imports
  en cèntims i resposta d'àmbit estricte. Petició independent de l'historial
  i dels expedients, cancel·lació en navegar i neteja del valor anterior.
- Si no hi ha expedient compatible, es pot consultar, revisar i incorporar
  una petició signada d'excés, duplicat o reducció de preu de la matrícula
  exacta. La llista/petició revalida el publicador i l'ACL; el servidor
  comprova la selecció a la relectura i també el DNI WEB bloquejat en la
  creació. Es reutilitza el token, propietari FAC044, FLOW i idempotència;
  no hi ha nou productor de fons, devolució bancària o emissió fiscal.
- Conservació/decisió: segueixen les opcions autoritzades de l'expedient.
  Traspassos de reserva: continuen el propietari de la PR #2210 i els
  traspassos per lots, amb revalidació fiscal independent. Sense expedient
  compatible no s'inventa un productor ni es força una operació.
- Revisat el contracte vigent d'identitat: Moodle torna a ser independent
  segons l'acord de 25/12; PAY/SIF utilitzen el segell i invalidació de
  verificació quan canvia realment el receptor acadèmic. No se substitueix
  el pagador autoritzat ni es muten factures històriques.

## Gates i limitacions

Cap canvi de runtime, ACL, configuració efectiva, flags, DDL, secrets ni dades.
El lector utilitza les concessions existents INTRA/SIF i propietari runtime
FAC044; la incorporació utilitza els gates existents d'intake i escriptura,
amb la prova privada vigent. Sense aquests, les operacions es mantenen
inactives, no s'activen per mostrar paritat. La font actual de snapshot
admet l'àmbit individual reconciliat: àmbits compartits PACK/GRUP/USOC/REGAL,
MyISAM sense fence transaccional, cobraments antics sense lots i retorns
externs no acreditats poden quedar REVIEW. No és acceptació de DEV ni GO
operatiu. Resta productor independent d'operació sense expedient/sol·licitud
acreditada (especialment traspàs genèric), propietaris de família amb saldo
agregat i validació física del hosting.

## Proves locals

- Node: 34/34, inclosa la nova fixture de wallet (scope, format de cèntims,
  zero vs desconegut, resposta tardana, controls d'intake i regressió CSRF).
- PHP WASM 8.5.13: lint dels fitxers canviats, projector 27 assertions,
  FAC044 runtime owner/retention, DOM natiu V12 i segell identitat PAY/SIF.
- SQLite: 10 assertions amb SQL real d'ACL i reserves, rollback; proves
  existents de traspàs reservat/parcial i segell històric d'identitat PASS
  amb les dependències de main actualitzades. No és MySQL ni prova de
  locks físics. Avís de deprecació `PDO::sqliteCreateFunction` de fixture
  històrica a PHP 8.5; no és error de runtime de producció.
- MySQL del hosting, recorregut HTTP autenticat, serveis externs i
  acceptació visual dels cinc HTML al navegador: NO VALIDATS en aquest
  increment. No s'han executat cobraments, devolucions, correus o canvis
  d'identitat reals.
