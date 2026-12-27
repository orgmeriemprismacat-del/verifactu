# DEC-INTRA-FAC044-SUCCESSIVES-USOC-COMP-SENSE-ASSIGNACIO-2026-12-27-01

**Acordada per Meriem, 27/12/2026:** completar rectificatives multialumne
consolidades i successives, reassignacions fiscals lliures USOC i compensacions
històriques sense atribució fiscal. Integrar a main, mode transitori, cap flag.

## Implementació

- FAC044 V2/V3: acceptar la línia consolidada UC004 només quan el mapatge
  natiu immutable de membres, les relacions IDPAG i les revisions UC005
  acrediten la quota inicial i vigent de cadascun. Utilitzar el vector
  complet abans/després, sense modificar els germans ni confondre una línia
  física compartida amb el saldo de la matrícula. Comparar la reducció al
  cèntim amb els lots seleccionats. Les rectificatives especialistes de
  línies separades utilitzen la cadena canònica, també en operacions
  successives. Rebutjar substitucions, import negatiu final, canvis aliens,
  manca d'ALTA o ACK, i recuperació que no acabi a la rectificativa pròpia.
- Una F1 original pot tenir successives reserves i claims FAC044 **només**
  en el flux de diferències natives acotades: validar la decisió durable
  de cada traspàs anterior, el seu hash, la rectificativa i la seva
  reclamació independent. Una reserva estrangera pendent continua
  excloent el nou traspàs. Els claims de R i F1 de reemplaçament continuen
  exclusius; els propietaris UC071/legacy no guanyen permisos addicionals.
- USOC: admetre origen lliure de la quota de l'alumne amb F1 de
  `usoc_financing_case.UUID_STUDENT_INVOICE`, relació i import natius,
  autorització independent, protecció comercial i saldo disponible.
  Enviar al flux fiscal, no al traspàs genèric. No consumir la quota de
  l'entitat ni modificar import/dret de finançament. Destinació USOC V2
  continua exigint la F1 de l'alumne ja vinculada al cas natiu. Una nova F1
  de destinació USOC sense propietari natiu encara no és executable.
- Compensació històrica: si la COMPENSATION original ja està confirmada
  i els lots immutables tenen factura/línia F1 exactes però falta totalment
  o parcialment CREDIT_COMPENSATION, el terminal històric existent
  calcula la diferència sense escriptures en la previsualització.
  Exigeix referència de crèdit, hash, cronologia, assignacions preexistents,
  graf monetari complet, imports WEB i capacitat fiscal. En confirmació
  afegeix només les assignacions que falten sota els bloquejos i
  autoritzacions vigents, recalcula estat de cobrament i comprova de nou el
  graf real abans de commit. No crea pagament, crèdit, moviment, factura,
  devolució ni canvia el saldo del crèdit. Recuperació d'ACK i replay
  lligats al journal propi. Quan falten tant assignació com punters, només
  es deriva l'F1 d'un consumidor natiu posterior amb factura origen explícita
  i una única línia d'inscripció acreditada, i el graf s'ha de tancar complet.
  Confirmació atòmica amb assignacions i vinculació append-only; la migració
  999005 anterior continua necessària per als punters absents. No es
  requereix cap migració nova.
- Límits explícits: compensacions sense assignació, punter fiscal
  ni consumidor natiu que acrediti inequívocament la línia, factures originals rectificades en la nova via
  d'assignació, línies no individualitzables, finançament lliure de l'entitat
  USOC i operacions que impliquin múltiples matrícules origen en una
  mateixa autorització FAC044 continuen en REVIEW. No es fabrica
  cap partició ni s'aprova implícitament una decisió fiscal nova.

## Alternatives descartades

- Desbloquejar globalment els claims d'original o reutilitzar una rectificativa.
- Reemetre la part d'un membre amb l'import total de la F1 consolidada.
- Disposar del finançament USOC de l'entitat com si fos cobrament ordinari.
- Inferir una atribució per saldo WEB, país, nom o import coincident, o tornar
  a consumir el crèdit.

## Evidència i límits de release

Continuació de [DEC anterior](./DEC-INTRA-FAC044-RECT-MULTIALUMNE-USOC-COMPENSACIONS-2026-12-27-01.md);
implementació de codi. Lint PHP WASM i 12 suites focals/regressions locals
PASS, incloses SQLite aïllades, dades sintètiques de prova, cap emesa/cobrada.
No hi ha acceptació HTTP amb Intranet/PAY, MySQL8 real, concurrència real
o desplegament acreditats. PENDENT VALIDACIÓ FISCAL dels nous supòsits.
Cap flag, secret, ACL, esquema de runtime o entorn modificat. No GO per
activar flags; verificar el circuit en DEV amb els gates existents quan
s'hagi desplegat. No s'ha aplicat cap migració en un hosting.
