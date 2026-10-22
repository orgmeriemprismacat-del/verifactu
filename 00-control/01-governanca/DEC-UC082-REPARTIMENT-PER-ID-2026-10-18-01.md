# DEC-UC082-REPARTIMENT-PER-ID-2026-10-18-01 — Cobraments compartits PACK i GRUP

**Estat: ACORDADA / RATIFICADA expressament per la responsable (18/10/2026).** Precisió funcional d'una operativa ja existent i amb implementacions parcials canòniques. No és autorització de merge, migració, activació, modificació fiscal ni desplegament.

## Regla vigent confirmada

1. Cada participant o curs conserva una fila de WEB.inscripcions, amb ID numèric, IDPAG compartit i A_PAGAR **individual**, calculat en donar d'alta la matrícula. Per GRUP, el preu per participant surt dels trams de descomptes_grup segons el nombre de participants registrats. Per PACK, els imports es desglossen entre inscripcions i el total és la suma d'aquests imports, no un prorrateig nou de la UC-082.
2. El total de la compra és SUM(A_PAGAR) de les inscripcions vàlides del mateix IDPAG, amb el pagament anterior mantingut per inscripció.
3. Cada **cobrament real confirmat** s'atribueix a les inscripcions del mateix IDPAG en ordre **inscripcions.ID ASC numèric**. Per cadascuna s'aplica només el mínim entre el rebut encara disponible i el seu saldo pendent (A_PAGAR menys diners ja atribuïts i verificats). S'avança a la següent únicament quan s'ha cobert la primera o s'ha esgotat el cobrament. Els reintents i les fraccions posteriors conserven el ja atribuït. Tot en cèntims enters.
4. UC-082 només pot **comparar**, amb dades verificades de SIF i de WEB, sense fabricar nous CHARGE/REFUND/factures ni escriure directament a l'antiga BD. WEB.PAGAMENT és una projecció que cal contrastar amb payment_transaction, payment_allocation i els moviments de fons per inscripció; el mateix IDPAG pot tenir diferents DS_ORDER legítims.
5. Devolucions, traspassos, canvis de curs, múltiples factures i cobraments de titulars diferents requereixen l'historial i la cobertura SIF. Si no hi ha dades suficients, REVIEW_REQUIRED i no atribució inventada.

Aquesta regla tracta l'**assignació d'un cobrament confirmat**; no substitueix el contracte fiscal per distribuir línies d'una factura nova, ni decideix la fiscalitat de fraccionaments.

## Prova original i divergència històrica

- original/web/DescompteGrup.php (blob dcda092f484ddf962d0ad4869514b32aa093846e): pren el tram de descomptes_grup segons el nombre de persones, escriu el preu per participant com A_PAGAR i comparteix IDPAG.
- original/web/PagamentGrupAutomatic.php (blob 172d1d17260c03b54bf2672a00388373ad4d46d0): suma A_PAGAR i PAGAMENT per IDPAG.
- original/web/realitzaPagamentGrupAutomatic.php (blob 4e78c6f7f1b495d5b6e27c968e5057363fbe8a74): reparteix seqüencialment el rebut, però el SELECT de membres **no incorpora ORDER BY**.
- original/web/realitzaPagamentPackAutomatic.php (blob 2663169e20954190f312b441aa7fcd6c60ad1d5f): reparteix seqüencialment amb **ORDER BY A_PAGAR DESC**, no ID ASC.
- Les branques parcials d'ambdós callbacks originals poden assignar PAGAMENT al valor de la nova fracció sense sumar el prèviament cobrat; no restaurar aquesta lògica ni les escriptures fiscals directes del llegat.

La confirmació funcional actual fixa ID ASC i **SUPERADA PER** aquesta ratificació queda qualsevol inferència d'ordre implícit o de prioritat per import per al sistema nou. Les fonts originals i el seu estat històric no es reescriuen.

## Implementació canònica i frontera UC-082

**Ja a main** (no duplicar):
- sif/src/Service/GroupPaymentAllocationPlanner.php, blob f68b507afe64b0cf991944999ed808514d5600b1: ordenació numèrica i intervals de cobrament abans/després.
- GroupConfirmedReceiptFundAttributionService.php, blob 13469fc66078f32051b3433da3e4b95bf6b25e73: consulta sota transacció SIF de factura, línies i cobrament confirmat.
- SharedEnrollmentOrderedNetSharePlanner.php, blob 0232607deadc3de877d202e7ec7febd113c9c86d, i SharedOrderedReceiptAttributionGuard.php, blob 3be488ddbfcfce7a77ed7a71e13e7595bd2da33c: prioritat ID ascendent i cèntims.
- SharedOrderedReceiptCommercialGuard.php, blob 6004d28ab4f2632d2c3c7dfa1f58ad016f8ef16e: evita pagar un inscrit posterior mentre n'hi ha un d'anterior pendent.
- Proves versionades: sif/tests/run-uc016-group-allocation-planner-tests.php (blob 4445c4dc726eeff68d749105cdb1bf8add1431f5) i run-shared-receipt-distribution-pure.php.

**Pendent propi UC-082:** la PR #992 manté els lots IDENTITY_ONLY. Falta connectar un productor/contrast **read-only** autoritatiu dels imports, estats i historial de SIF/WEB amb les resolucions UC-053, sense fer servir sync() ni altres mutadors per obtenir una vista. Coordinar amb PR #918, #903 i #946, propietàries d'altres serveis. No és cert que manqui **l'algoritme de repartiment** en el codi canònic.

**Motiu:** conservar el preu d'inscripció i assignar cada cobrament a qui pertoca, de manera estable i comprovable. **Alternatives descartades:** dividir a parts iguals, prorratejar proporcionalment el rebut, prioritzar A_PAGAR DESC, assumir l'ordre físic d'una consulta sense ORDER BY i tractar WEB.PAGAMENT com a prova d'ingrés. Es preserven les decisions DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-01/02/03/05 i DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01.

**Estat:** documentació ratificada en branca; algoritmes parcials existents a main; connector UC-082 no integrat; proves pròpies canòniques disponibles però **no reexecutades** en aquest tall; entorn/BD/concurrència/E2E **NO EXECUTATS**. Cap GO fiscal, funcional complet ni de desplegament.
