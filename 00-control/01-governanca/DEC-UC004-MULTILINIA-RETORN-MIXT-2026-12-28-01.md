# DEC-UC004-MULTILINIA-RETORN-MIXT-2026-12-28-01

Data: 28/12/2026. Abast sol·licitat per Meriem: compensacions indirectes, devolucions conjuntes mixtes i factures històriques/multilínia PACK/GRUP. Implementació incremental en mode transitori; sense canvi de política fiscal, activació de flags, execució de migració o desplegament.

## Contracte implementat

- UC028/FAC044: el rebut extern signat pot contenir parts de matrícula i de línia lliure V7 d'una mateixa entitat beneficiària. Es conserva el rebut complet i el hash original; la reserva, els lots, el baseline i l'ACK WEB són exclusivament de la matrícula. Les línies lliures requereixen expedient aprovat propi, origen CHARGE confirmat i titularitat i capacitat exactes. Un REFUND, assignacions fiscals per factura, slices V7 per arrel, prova duradora dels expedients i verificació de replay dins la transacció SIF. No es crea una segona devolució ni un moviment WEB per una línia lliure.
- Compensació indirecta: retorn sobre lots de matrícula ja compensats i reservats, únicament amb cadena monetària existent i titularitat signada de cada crèdit intermedi, backing i aplicació verificats. La redempció directa d'un saldo, crèdits promocionals i orígens no acreditats continuen REVIEW.
- PACK/GRUP: projecció mixta d'un mateix rebut amb arrels històriques i V7 per matrícules disjuntes. Es verifica el repartiment monetari complet, els descomptes nets i els enllaços comercials; cada propietari conserva el seu ACK. La devolució conjunta de diversos membres amb el mateix IDPAG exigeix el cens comercial immutable exacte i locks de tota la família. En transferència, els lots originals i el propietari comercial han d'acreditar aquell cens.
- INTRA mostra l'import de l'expedient propi i, quan correspon, el total del rebut i la part de línies lliures.

## Límit operatiu

Es mantenen els gates i fences existents. No es declara GO d'emissió V7 (assertIssueSupported continua tancat). No queda resolta la generació/aplicació nativa V7 de compensacions ni la preparació de totes les reserves multiorigen de compensació; els historials amb una mateixa matrícula a les dues arrels, amb ajustos no reconciliats o sense titularitat completa continuen REVIEW. Tampoc s'unifica per inferència una família de compra amb una altra d'origen del crèdit. La validació física DEV inclourà la concurrència i la recuperació entre commit SIF i ACK WEB.

## Evidència de proves

- PHP WASM: lint dels fitxers PHP modificats; node --check del JS.
- uc004-multiline-no-db (70 PASS); uc004-multiline-economic-journal-sqlite (110 PASS, inclou els 70 anteriors); uc004-historical-partial-shared-no-db (21 casos); fac044-shared-family-projection-no-db (PASS); UC088 scoped settlement (45 PASS).
- Suite compartida de distribució: 134 PASS i una fallada observada també al baseline. Suites UC028 workflow/transaction: fallades de fixtures/contractes SQL prèviament observades al baseline; suite d'evidència signada sense Sodium en aquest runtime. No es declaren verdes.
- MySQL8 real, HTTP, TPV, WEB real, migració i QA de DEV/PRE/PROD: NV. No s'ha cursat cap cobrament ni devolució real.
