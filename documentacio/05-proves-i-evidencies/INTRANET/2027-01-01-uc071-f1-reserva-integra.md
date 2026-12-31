# UC071 — F1 amb rebut íntegrament reservat (01/01/2027)

PR #3033, AL-010/AL-011. Base de treball `ee72ddb5922c876edb1189d4d0f1249dfdb1a06f`.
Main observat `a0d475a7fedd8ccfa29d540daf615df994e3e621`: els 35 commits posteriors
a la revisió anterior corresponen a migració i governança, sense solapament
amb aquest increment. No s'executen migracions ni s'integra la PR.

## Problema i abast

El contracte natiu previ exigia que tota F1 rectificada aportés algun
cèntim al curs de destí. Això impedia, per exemple, 90 EUR pagats en
dues F1 (30+60), canvi a curs de 60 EUR, amb reserva pròpia de 30 EUR
sobre la primera factura. No s'ha de traspassar simbòlicament un
cèntim ni repartir els diners per FIFO per evitar el bloqueig.

## Implementació

- Nou contracte independent `UC071_FISCAL_ISSUE_PLAN_V2`, amb
  `reserve_by_lot` exhaustiu per a cadascun dels lots reservats i la
  seva F1 original. L'abast V1 immutable es manté. El paquet de candidat
  anuncia el nou esquema només amb superàvit i diverses F1.
- Les correccions signades han de coincidir exactament amb les F1
  originals que financen el destí o retenen el rebut reservat. Si
  hi ha lot compartit, ambdues seleccions han de tenir el mateix
  original. Abans de PREPARED es comprova el cobrament complet i la
  correspondència amb el moviment físic; no es rectifica per una
  relació deduïda del preu.
- `UC071_MULTI_FISCAL_HANDOFF_V2` conserva la selecció signada de
  la reserva, les R i F1 reals i els emparellaments de traspàs
  estrictament reals. Una F1 només reservada és rectificada amb
  UC074/005, verificada terminal i reclamada al mateix registre de
  documents fiscals. No es fabrica parella amb la F1 destí.
- L'àncora de compatibilitat continua sent una parella de traspàs
  existent, fins i tot si la F1 íntegrament reservada ordena primer.
  Cada original i R, també els no traspassats, té el mateix claim
  únic. La comprovació de la recuperació repeteix l'abast i la
  identitat del rebut; la devolució posterior no crea un nou lot.
- La reserva i el traspàs s'executen pel mateix savepoint FAC044
  existent; la devolució V5 continua sent una operació independent.
  Cap saldo disponible, pagament fictici ni regla nova d'IVA.

## Casos de prova

- 90 EUR rebuts en dues F1: 60 transferits íntegres de la segona,
  30 reservats íntegres de la primera. F1 original sense parella:
  sí claim fiscal, cap moviment de transferència.
- Mapping omès, lot extra, F1 equivocada, canvi de titular fiscal
  o rectificativa no íntegra: REVIEW.
- Esquema V1 sense nova prova: manté el rebuig del cas no acreditat.
- Proves esteses `sif/tests/course-change-native-surplus-no-db.php`
  i `sif/tests/course-change-native-surplus-no-db.cjs`. 21 suites
  Node PASS. PHP CLI no disponible: fixture PHP i QA MySQL/DEV no
  executats. Cal provar el productor independent real de V2,
  rectificatives, reserva pròpia, recuperació i devolució parcial
  posterior V5, sense una rectificativa duplicada.

Continuen els límits de l'emissor UC005: històrics NO_VERIFACTU,
documents sense ALTA immutable, fonts compartides i línies fiscals
mixtes sense contracte. Les despeses amb cobertura manual existent
continuen al seu propietari; no es dedueix una fiscalitat multiàmbit.
Sense flags, canvis de dades, SMTP, TPV, AEAT o desplegament.
