# UC071 — canvi amb F1 de cobrament i F1 prèvia totalment impagada

PR #3033, AL-010/AL-011. Increment sobre `7d35eea5fb855a9b0aa0227c194645381936e049`.

El productor natiu exigia una arrel de cobrament per cada F1 original.
Això excloïa una combinació de rebuts directes amb una F1 UC004 dedicada
emesa abans de cobrar i sense cap pagament.

- Nou esquema independent `UC071_FISCAL_ISSUE_PLAN_V3`, que manté
  V1 i V2 sense canviar les aprovacions anteriors. El camp
  `unfunded_originals` conté exactament una F1 UC004 (claim únic
  d'origen); `reserve_by_lot` continua sent exhaustiu quan hi ha reserva.
  Aquesta F1 no aporta cap lot, cèntim ni parella de traspàs.
- Descoberta amb locks SIF: F1 INTRANET dedicada, ALTA congelada,
  identitat matrícula/IDPAG, una línia positiva sense descompte,
  claim UC004 immutable, estat pendent i absència de data de pagament,
  de qualsevol assignació de pagament o moviment monetari (incloses
  referències de traspàs). Històrics, AEAT incompatible, compartits,
  atribució no acreditada i documents amb altres línies continuen en REVIEW.
- Es comprova la mateixa identitat abans de PREPARED, els casos UC074/005
  exactes i la titularitat fiscal original. El propietari original
  emet la R íntegra i la nova cobertura. L'original impagat no modifica
  l'import del traspàs ni crea cobrament o devolució nous.
- `UC071_MULTI_FISCAL_HANDOFF_V3` registra totes les correccions,
  conserva només parelles de traspàs reals i segella un digest de la
  prova UC004 impagada. La recuperació torna a llegir els fets i claims.
- Tests: cobrament de 60 EUR amb una F1 addicional sense cobrament;
  schema, document omès/injectat, document realment pagat,
  parella falsa, historical/receipt roots: rebuig. 21 suites Node
  PASS (fixtures i contractes de codi); PHP CLI no disponible, prova
  PHP afegida i no executada, MySQL i DEV pendents.

No es relaxen UC005 ni UC004, no s'aproven classificacions ni
s'executen documents, no s'activen flags, ni migracions o desplegaments.
Cal qualificar productor independent V3 i provar la represa física,
els locks, el pla fiscal i la posterior cobertura PAY a DEV. Continuen
fora del contracte els històrics NO_VERIFACTU i les combinacions
multiàmbit de despeses/excés que no tenen prova fiscal actual.
