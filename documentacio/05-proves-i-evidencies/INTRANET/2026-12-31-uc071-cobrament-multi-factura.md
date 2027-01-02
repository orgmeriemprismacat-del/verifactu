# UC071 — continuïtat PAY del segell fiscal natiu V2 (31/12/2026)

PR #3033, AL-010/AL-011. Revisió contra el cap previ de la PR
`f3f594a6c2e65c1d2626c48710634574fba72c91`. El main ha avançat externament
a `4517a13613f270339a2da82dd5ecb0648ab8399a` (#3076: migració de relacions
històriques); els 15 fitxers d'aquest canvi no se solapen amb aquesta revisió.
No s'ha integrat aquesta PR a main ni executat cap migració.

## Defecte reproduït per lectura de codi

El consumidor de cobrament només reconeixia el diari UC071 manual V1 d'una
parella de documents i refusava qualsevol efecte fiscal. En el pla natiu V2
una operació pot tenir diversos segells fills de transferència i un lliurament
fiscal independent amb diversos F1 originals/reemesos. Això deixava la matrícula
de destí amb una diferència a pagar però sense una prova compatible amb
el checkout, el callback Redsys i la projecció WEB. Límits de cobrament físic
per F1 tampoc comptaven els diners traspassats en el moment d'escriure.

## Correcció implementada (DEV, gates existents)

- Lectura del segell natiu complet via el verificador de lots existent
  (`verifiedBatch`), sense reconstruir nous lots ni assentaments: event,
  autorització original, tots els fills i els ACK econòmic/acadèmic/comunicats.
  Només després de COMPLETED; documents i efecte fiscal comprovats.
- Cada F1 reemès té cobertura i transferència pròpies. Comprovació completa
  dels documents origen/destí, arrels de pagament originals, assignacions
  directes per pagament/F1, IDPAG i línia real. Cap doble ús d'arrel, lot
  estrany, reversió, segon abonament, nou saldo o cobrament sense prova.
- El planificador CURS existent distribueix la diferència per ordre fiscal
  immutable i no crea una altra factura. Funciona per una o diverses
  factures reemeses; el callback repeteix el mateix planificador. La
  comprovació atòmica del repositori de pagaments suma el traspàs al
  cobrament directe abans de permetre nova assignació. Altres canals
  a aquest àmbit natiu concret requereixen reconciliació del seu propietari.
- AP amb descompte aprovat i cobertura nativa exacta: el checkout ordinari
  revalida el preu, titularitat/IDPAG i import i evita l'emissor AP especial
  que podria facturar de nou. Manté la ruta UC004 existent amb claim i els
  controls ordinaris dels altres descomptes.
- Per a un NEW natiu parcial, es rebutja abans de PREPARED un F1 amb
  línies que l'actual propietari de cobrament CURS no podria atribuir
  (més d'una línia positiva de matrícula o descompte en la pròpia línia).
  La recuperació d'operacions ja preparades no canvia; no es rectifica
  ni s'emet res per arreglar dades anteriors des d'aquest control.
- No s'escriu un pagament fictici ni es canvia l'estat fiscal de cobrament
  basat en assignacions físiques. No es canvien els criteris de rectificació,
  despeses/reserves, devolucions V5, ni es fan consentiments nous.

## Evidència i estat

IMPLEMENTAT a la branca de PR. 17 suites Node disponibles al checkout parcial
han passat, inclosa `course-change-native-collection-no-db.cjs`; dues de
FAC044 no s'han executat per manca de dependències del checkout parcial.
Són fixtures DOM/controlador i contractes de codi, no una prova integral.
La nova fixture PHP `course-change-native-collection-no-db.php` inclou F1
múltiples, diversos originals a un destí, cobrament 25 EUR amb 50 EUR
traspassats a una obligació de 90 EUR, assignació 10+15, absència de nova
factura, límit/ACK/IDPAG/lots/assignacions intercanviades i rebuig d'arrels
duplicades. No s'ha executat (no hi ha CLI PHP aquí); tampoc MySQL,
Redsys signat, enviaments, DEV real ni concurrència de propietaris.
Pendent de QA PHP i prova integral DEV: factura rectificada + F1(es)
reesmesa(es), canvi complet, enllaç PAY, dos cobraments/fraccions,
projecció exacta, AP, destinatari fiscal diferent del pagador i reintents
de notificació. Verificar també lectura de cobertura/estat fiscal a Consulta
amb el propietari de factures (traspàs no és una entrada de caixa).
Continuen els límits V2 ja documentats: fonts històriques no conciliades,
àmbits mixtos amb despeses, superàvit/reserva, successions amb fiscalitat
no resuelta, línies no admeses pel propietari, i proveïdors/credencials
independents reals. No donar per implementat o verificat allò que queda
expressament en REVIEW. Sense merge, desplegament, flags, migracions
ni dades reals.
