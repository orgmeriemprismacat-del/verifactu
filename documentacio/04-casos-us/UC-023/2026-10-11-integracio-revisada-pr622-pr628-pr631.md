# Fraccionament: integració revisada de #622, #628 i #631

Estat: desenvolupament en branca d'integració, **NO-GO**. Cap migració ni
desplegament executat. No substitueix la qualificació E2E, fiscal o de hosting.

## Baseline i selecció

Baseline main: `9f12d36fd9d044e93547f67bb4d272619e33ed5e`.
HEADs revisats: #622 `f3235200f9818ea86ff3ce9a8e7dacf1b6cd34ad`,
#628 `41f983906cebc9f5b5046df71fa826d5370b888b`,
#631 `c3a854985edd93a13f05815a19af2dbf866baced`.

S'ha fet una integració de tres vies dels fitxers canviats contra main,
preservant els canvis de main posteriors als punts de partida de les PR.
No equival a fusionar les PR originals. No tancar-les abans d'acreditar
la correspondència dels canvis i la revisió d'aquesta branca.

| Canvi | Decisió aplicada |
|---|---|
| Descomptes i línies fiscals de #622 | Conservar una única implementació; descartar les variants duplicades de #631 |
| Cobrament sobre factura prèvia de #631 | Conservar, sense exigir que el nou rebut hagi creat les línies fiscals antigues |
| Saldo SIF i bloqueig per inscripció de #628 | Conservar; no usar el primer paid_before com una segona obertura històrica |
| Materialització parcial global d'InvoiceRepository | Corregir: només la ruta explícita issueCourseInstallmentInvoice pot admetre import inferior a la línia comercial |
| Polítiques independents al worker | Connectar ConfirmedReceiptInvoiceRoutingPolicy; els altres planificadors es conserven com a contractes històrics, no com a autoritat del worker |
| Tipus comercial CURS obligatori | Corregir: verificar també CURS_PAYMENT amb identitat i snapshot congelat, sense reescriure dades històriques |
| Factura anterior ja pagada | Incloure-la com a cobertura esgotada; no rebutjar automàticament un cobrament posterior |
| Bloqueig advisory per ID_INSC + IDPAG | Corregir a ID_INSC per evitar callbacks concurrents del mateix curs amb contextos d'enllaç diferents |

## Contracte comercial real

El checkout normal de main crea operacions `CURS_PAYMENT`, amb origen
`ID_INSC:<id>|IDPAG:<idpag>|PAID_BEFORE:<centims>` i NET_AMOUNT del rebut.
El checkout Alumne PrisMa crea una operació `CURS` pel contracte complet.
No són intercanviables per un simple canvi de nom.

`CourseCommercialReceiptScope` verifica ambdós models i retorna el context
canònic d'inscripció i total contractual. Per CURS_PAYMENT, verifica origen,
IDPAG, import del rebut, import comercial, paid_before i contract_total del
PRICE_SNAPSHOT_JSON; no accepta un total només perquè el navegador l'enviï.
La cobertura fiscal nova s'agrega per inscripció, amb bloqueig compartit
`redsys_course_balance_lock`, sense sobreescriure els punters primaris.

El worker calcula els cobraments atribuïts a la inscripció al ledger SIF,
no sumant tot un IDPAG indiscriminadament. Transferències, reversions i
devolucions encara exigeixen reconciliació explícita.

Per una factura prèvia, el cobrament no ha materialitzat la seva línia fiscal.
La intenció immutable, payment_allocation i course_payment_fiscal_link
preserven la traça del nou rebut; no s'exigeix un enllaç MATERIALISED_AS
fals ni s'altera l'origen comercial de la factura antiga.

## Proteccions de main conservades

PaymentService conserva comparació de payload, reconciliació d'ingrés extern
i suport de diverses assignacions. La ruta general d'InvoiceService conserva
el guard de cobertura. L'emissor parcial continua restringit a cobrament
Redsys signat, positiu, relacionat i amb cobertura fiscal conciliada.

La documentació històrica d'UC-023 diu en diversos apartats que el builder
manual no accepta identificador de fracció: a main ja accepta operation_id,
installment_id, external_event_id i receipt_id. Cal llegir aquells apartats
com a històric anterior a la correcció, no com a inventari del codi vigent.
La clau antiga es conserva només per compatibilitat de reintents.

## Bloquejos que NO s'han retirat

1. **Rebut mixt o diverses factures obertes:** el planificador comú calcula
   correctament les parts, però el worker bloqueja el cas abans d'emetre o
   registrar res. La persistència atòmica i la migració dels vincles per
   assignació encara no estan implementades ni provades. No activar-lo.
2. **Històric fiscal no conciliat:** el repositori de cobertura bloqueja
   factures antigues no representades al ledger. No es fa backfill automàtic.
3. **Rectificatives, canvis, baixes, devolucions:** no s'infereix cobertura
   efectiva ni saldo disponible a partir de la sola resta d'un REFUND.
4. **Packs/grups/USOC finançat fraccionat:** aquesta integració no acredita
   orquestració completa ni autoritza activació. El model d'afiliació i el
   de finançament USOC s'han de justificar amb dades de servidor.
5. **Data real del cobrament:** CREATED_AT de callback no prova la data de
   liquidació externa. La qualificació ADVANCE/INSTALLMENT encara necessita
   contracte de data fiable i prova de callback retardat.
6. **Intencions denegades/caducades i regeneració d'IDPAG:** no retirar guards
   sense un circuit explícit de reconciliació; el lock de saldo no converteix
   aquestes situacions en nous rebuts vàlids.
7. **Regressions de tots els canals:** executar suite MySQL i comprovar
   compatibilitat de materialització de línies i descomptes, no només runners purs.

## Validació exigida

- PHP lint dels fitxers canviats i runners purs a PHP 8.3.
- Nou runner `run-reviewed-course-commercial-scope-pure.php`: model real
  CURS_PAYMENT, 50+40, model CURS/AP, origen aliè, IDPAG aliè, import alterat,
  precisió invàlida, snapshot absent, factura anterior pagada i pla mixt 30+20.
- Workflow `reviewed-course-installment-integration.yml` afegit; no proclamar
  PASS abans de recuperar-ne el resultat.
- MySQL aïllat: checkout real → snapshot → callback signat → worker → factura
  → pagament → ledger → replay, tant curs normal com AP.
- Factura prèvia, descomptes, dos callbacks concurrents, fallada després de
  commit i recuperació, cobertura històrica i rebuig de rebut mixt sense mutació.
- PRE/AEAT/PDF/QR i validació del hosting abans d'activació pública.

Integrar aquesta branca com a canvi de desenvolupament no acredita cap GO.
No aplicar les tres PR originals per separat ni desplegar-ne un paquet complet.

## Resultat local observat

PHP 8.3: 73 comprovacions pures PASS, 0 FAIL. Aquests runners comproven
polítiques i contractes; no acrediten persistència MySQL, concurrència,
recuperació després de commit ni emissió PRE/AEAT.


## Substitució aprovada de les PR originals

Meriem ha confirmat «aplica doncs» el 2026-10-11: #622, #628 i #631
queden tancades sense fusionar i substituïdes per [#655](https://github.com/orgmeriemprismacat-del/verifactu/pull/655).
Les branques i l'historial es conserven. Decisió canònica:
DEC-INT-FRAC-2026-10-11-02, al registre de decisions d'aquesta branca.

Aquesta aprovació només concentra el treball d'integració a #655.
No autoritza el merge ni el desplegament i no elimina els pendents de
persistència mixta, MySQL, CI i validació fiscal/PRE.
