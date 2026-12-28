# DEC-INTRA-FAC036-TRANSFER-INTENTS-MULTIPLES-2026-12-28-01

Data 28/12/2026 · Aprovació: Meriem (petició expressa en aquest xat) · FAC-036 / UC023 / UC014.
Estat: implementació candidata, proves de política sense BD; verificació física DEV pendent.

## Decisió i motiu

SUPERADA PARCIALMENT la limitació de DEC-INTRA-FAC036-TRANSFER-INTENT-PENDENT-2026-12-28-01
(PR #2683) a una única intenció amb el mateix import. Una transferència bancària
real i acreditada és un cobrament diferent d'una intenció TPV pendent; no cal
cancel·lació bancària d'una intenció que no té evidència de cobrament.

Per a una inscripció CURS ordinària, la transferència és admissible segons el
saldo real i la cobertura fiscal, independentment dels imports dels intents
anteriors, encara que n'hi hagi diversos. Es valida cada intenció amb el seu
propi import, DS_ORDER, instantània i operació comercial d'origen. El contracte,
edició, participant, descomptes i moneda han de ser compatibles. La transferència
crea la seva pròpia operació comercial amb clau UC023|MANUAL_TRANSFER| més l'àmbit
vigent, sense modificar el graf, import, punter o estat TPV original. El conjunt
i els hashes es vinculen al snapshot i al journal. El camí està limitat a 100
intencions; qualsevol historial que no es pugui explicar íntegrament queda en
revisió.

La mateixa regla s'aplica a una fracció posterior ordinària sobre F1 anteriors
UC023 amb cobertura i cobrament exactament verificats; només s'exclouen els
orígens coberts verificats i es torna a contrastar el conjunt abans d'emetre i
confirmar. Els intents poden tenir un paid_before anterior al saldo confirmat,
però no superior. Un contracte no fraccionable no es converteix en fraccionable.

## Alternatives descartades i garanties

- No canviar l'import, esborrar, anul·lar, reutilitzar, ni fingir la notificació
  o el cobrament dels intents originals. No sumar imports esperats al saldo.
- Retenir els locks Redsys dels DS_ORDER afectats en ordre estable abans del
  FLOW, revalidar origen i absència de notificacions, cues, revocacions,
  autoritzacions/reserves i moviments/claims. Si apareix una comanda nova o una
  evidència incompatible, repetir la comprovació o revisar.
- Conservar la protecció de l'emissor únic, idempotència de rebut, journal
  durable, cadena fiscal i projecció/postcommit originals.
- El callback real tardà manté el seu origen i deduplicació DS_ORDER. El
  liquidador CURS vigent compara contra el saldo confirmat i genera incidència
  si hi ha excés; si hi ha saldo i cobertura compatibles, el rebut genuí segueix
  el recorregut normal, no torna a emetre la F1 de la transferència. No es
  reobre ni es reescriu l'overlay històric exactament coincident ja consumit
  sota #2683; aquest historial continua amb el seu tractament de revisió.
- No ampliar aquí la primera emissió multifiscal ni especialistes PACK, GRUP,
  USOC i REGAL, ni casos amb diners confirmats o titularitats incompatibles.

## Desplegament i proves

Mode transitori i ACL/gates vigents intactes. Cap flag activat, cap migració nova,
cap actuació sobre DEV/PRE/PROD. Desplegar selectivament els serveis de
`sif/src/Service/` modificats i el JS INTRA `intranet/public/js/facturacio-crear-factura-manual.js`.
Prova nova `sif/tests/manual-uc023-pending-tpv-transfer-set-no-db.php` (21 casos
negatius; imports propis, múltiples intents, ordre estable, fraccions),
regressions pending-tpv-transfer (20 negatius), commercial-review i external-tpv-pending-intent
(10 negatius), lint de 9 serveis PHP i sintaxi JS: PASS en PHP WASM/Node.
No es presenten com a proves SQL, HTTP, callbacks físics o emissors de DEV;
validar en hosting el flux amb rebuts acreditats, concurrència real de
notificació i resultat amb una sola factura per cobrament. NO GO operatiu.
