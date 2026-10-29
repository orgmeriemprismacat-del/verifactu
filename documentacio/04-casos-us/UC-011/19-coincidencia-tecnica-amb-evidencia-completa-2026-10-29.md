# UC-011 — Una coincidència numèrica no acredita la conciliació tècnica (29/10/2026)

**Propietari:** PR #870. **Dependència estructural:** PR #1410. **Main de contrast:** `bb95be488c51ab96be01252af434f083fad696b6`.
No s'alteren taules, dades reals, assignacions, AEAT, documentació original ni els scripts propietaris de #1410.

## Defecte de la projecció existent

`HistoricalStudentEconomicReconstructor` qualificava una matrícula com a
`TECHNICAL_MATCH_REVIEW_REQUIRED` quan `PAGAMENT` històric coincidia amb el
net atribuït SIF i hi havia qualsevol UUID vinculat. Això també permetia una
**falsa coincidència 0=0** sense pagament verificat i podia ignorar factures
compartides, un segon document sense cap assignació, classificació fiscal
divergent i incidències independents de canvi/baixa.

## Correcció implementada a la branca

- Només comptar com a evidenciades les factures amb assignació SIF de moviment
  `CONFIRMED`, tipus conegut, import exacte positiu i import de moviment
  vàlid, després del filtratge d'origen exclusiu.
- Exigir que **tots** els UUID de factures vinculades a la matrícula tinguin
  aquesta evidència i que el net atribuït coincideixi amb l'indicador històric.
  Cap factura afegida només per un grup o una ID deduïda no fa de prova.
- Comprovar les incidències de matrícula, incloses les del lifecycle, **abans**
  de concedir l'etiqueta positiva de coincidència tècnica. Una incidència deixa
  `REVIEW_REQUIRED` sense intentar reparar-la automàticament.
- Mantenir `fully_reconciled=false`, `requires_review=true`, deute autoritatiu
  `null` i cap alta de `CHARGE`, `REFUND`, factura o assignació. Aquesta
  etiqueta no verifica l'extracte bancari, no valida fiscalment l'operació
  ni autoritza migració.

## Regressió reproduïble (dades exclusivament sintètiques)

Nou runner independent:
`php sif/tests/run-uc011-student-economic-technical-match-no-db.php`.
Inclou una coincidència genuïna, 0=0 sense moviment, factura compartida,
assignació orfe, segona factura no cobrada, classificació divergida,
lifecycle amb evidència pendent, saldo històric diferent i absència
d'escriptura/autoritat de deute.

**Estat de proves:** runner versionat, **execució sobre checkout PHP complet
pendent**. La revisió d'aquesta continuació és de codi i de fonts a GitHub;
no s'atribueix cap resultat PASS que no s'hagi executat. MySQL8 i E2E
encara pendents.

**NO-GO:** els 293 casos R sense prova individual, els 495 orígens sense
vincle, 49 atribucions, les dates divergents i la custòdia d'originals
requereixen acreditació independent. Cap importació, DDL, merge o desplegament.
