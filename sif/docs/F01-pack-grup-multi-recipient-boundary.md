# F-01 — Frontera fiscal PACK/GRUP multi-receptor (14/10/2026)

**Estat:** implementació parcial, codi en branca, **NO-GO funcional**. Aquest canvi no activa PRE/PROD ni afirma tenir un executor N-F1. Prioritat P1, issue canònic #679.

## Problema verificat a main

* `PackMultiRecipientReceiptPartitionPlanner` i `PackMultiRecipientAtomicResultGuard` són purs. El planner no fa settlement; el guard no pot acreditar escrits sense una relectura SIF posterior.
* `PackMultiRecipientLockedPreflightService::preview()` acaba la transacció abans de retornar. El seu resultat és **informatiu**; no serveix com a prova de bloquejos vigents quan s'emet factura.
* `PackMultiRecipientLockedCoverageRepository` espera partides `BILLING_RECIPIENT`, mentre que `PackPaymentCommercialStager` crea un únic `PAYER` i associa totes les línies a aquest. Una inscripció amb DNI diferent no acredita automàticament el seu destinatari fiscal.
* `SharedReceiptDistributionCoordinator::route()` continua refusant diversos `recipient_key`. `InvoiceService::settleSharedConfirmedReceipt()` actualment només emet com a màxim una nova F1.
* A GRUP, `PARTICIPANT` i responsable `PAYER` no equivalen a dues o més persones destinatàries de factura.

## Delta d'aquesta branca

1. `PackMultiRecipientFrozenRecipientGuard` comprova **sota les mateixes lectures bloquejades del repository** que cada `ID_INSC` comercial té exactament el destinatari fiscal congelat per SIF i confirmat a PAY. Comprova conjunt sencer, ordre, duplicats, IDPAG, PACK, digest de snapshot, data de confirmació i pluralitat real de receptors.
2. `PackMultiRecipientLockedCoverageRepository::planLocked()` requereix aquesta prova **abans** del planner. Dades comercials que s'han estadiat manualment com a `BILLING_RECIPIENT` sense consentiment SIF no superen el preflight.
3. `PackBillingConfirmationPolicy` i `GroupBillingConfirmationPolicy` rebutgen mapes multi-receptor que avui quedarien ignorats mentre l'executor només facturaria al receptor únic.
4. `RedsysPackPaymentIntentService` prohibeix injectar `confirmed_pack_recipients` o destinataris fiscals per ítem des del snapshot d'entrada. No n'accepta cap sense el futur pas de verificació i congelació SIF.
5. Proves unitàries pures dels guards i regressions dels dos contractes PAY; test d'integració MySQL de rebuig abans de crear l'intent.

## Contracte intern que encara cal materialitzar

Perquè el lector multi-receptor pugui aprovar una operació, l'intent SIF ha de tenir un camp **generat només pel servidor després d'una confirmació fiscal explícita**:

```json
{
  "confirmed_pack_recipients": {
    "idpag": 940,
    "pack_id": 21,
    "snapshot_sha256": "<el digest real de confirmed_pack_scope>",
    "recipients": [
      {"id_insc": 701, "recipient_key": "NIF:12345678Z"},
      {"id_insc": 702, "recipient_key": "NIF:B12345678"}
    ]
  }
}
```

És una **interfície interna proposada**, no una decisió fiscal nova, ni una dada que el navegador pugui autoafirmar. Manca l'acció PAY i el writer SIF que n'autoritzi cada destinatari (nom/NIF/adreça/correspondència), així com el stager per línia, sense reinterpretar inscripcions històriques. Per GRUP cal un contracte equivalent separat. Mai deduir propietari dels fons a partir d'aquest destinatari fiscal.

## Mancances per tancar F-01 — ordre tècnic

- **A. Confirmació i estadiat:** UI PAY revisada, consentiment per destinatari fiscal, verificació SIF i `BILLING_RECIPIENT` per línia; conservar `PAYER` declarat i titularitat de fons independentment.
- **B. Executor real:** bloquejar intent/signatura/operació/cobertura i recalcular el pla en **una única transacció SIF**; materialitzar F1 noves per recipient (únicament net descobert i descompte proporcional acreditat); vincular `operation_line_invoice_link` i `fact_rels`; un sol CHARGE Redsys amb N `payment_allocation`, lots `enrollment_fund_movement` i evidència original, auditoria/fiscal_queue/outbox.
- **C. Verificació real:** rerelectura SIF d'UUID_F1, imports, línies, CHARGE, lots i propietat; passar `PackMultiRecipientAtomicResultGuard` sobre aquests registres, no sobre un array suggerit; rollback global davant qualsevol discrepància.
- **D. Replay i concurrència:** detectar CHARGE abans de planificar F1, revalidar tota la família existent per DS_ORDER; dos workers/dos DS_ORDER no creen dobles factures ni fraccions; cap PRE/PROD amb flags actius.
- **E. GRUP:** comprovar si hi ha un receptor fiscal o N receptors efectivament confirmats. El responsable i els participants no són un substitut d'aquesta confirmació.
- **F. Projecció:** WEB i correu només després de COMMIT SIF, durable i reintentable; no reobrir factura ni CHARGE per fallades externes.

## Acceptació obligatòria abans de GO

MySQL 8 amb dues connexions, web-dev/pay-dev/sif_dev: PACK A+B (dos F1, un CHARGE), PACK mixt (F1 existent parcial + F1 nova), GRUP únic vs multi, exactitud 0,01, reintents/replay, callback tardà, rollback a la segona F1, rectificatives, refusos i descomptes, outbox i custòdia fiscal.

**No s'ha executat encara cap prova MySQL/PHP per aquest PR; els tests afegits són codi, no evidència PASS.** Cap canvi d'activació de flags.


## Continuació 17/10/2026 · integritat de la data UTC congelada (UC-128)

**No hi ha cap nova aprovació fiscal ni executor N-F1:** la decisió funcional de 1 CHARGE + N F1 legítimes és a `main` via DEC-UC088, però l'execució internacional/multireceptor i la captura de consentiment per inscripció continuen PENDENT VALIDACIÓ FISCAL. Els guards de la branca #856 segueixen **fail-closed**, sense flag activat.

**Defecte de validació delimitat:** el `billing_confirmed_at` del mapa `confirmed_pack_recipients` només es validava amb regex de forma `YYYY-MM-DDTHH:mm:ssZ`, que admetia valors de calendari impossibles com `2026-02-30` i `25:00:00` dins d'un snapshot congelat. Ara `PackMultiRecipientFrozenRecipientGuard::assertMatches` comprova la data UTC amb `DateTimeImmutable::createFromFormat` i round-trip exacte. **No s'aplica TTL a l'hora de liquidar**: un consentiment legítim pot tenir anys i continuar preservat per conciliació/replay, subjecte a la resta del contracte immutable.

**Codi i proves al propietari #856:** guard `6775dd0cf680ec9c97779a700bd0996fb9d1509c`; prova unitària `d9895677984bc6599acac9dde28fcb3b60265a44` amb calendari impossible, any de traspàs vàlid i consentiment antic; runner pur `6161c4606a08c5e8d09ce715eb38e2e9f445be67` que incorpora ara la classe de proves del guard, i workflow `c5300b6343f6dd0ec7fe79093338f60cba317d37` amb lint i paths.

**Verificació executada:** PHP 8.4.24, `php -l` i contracte aïllat de la mateixa expressió/calendari **8/8 PASS**. **NO EXECUTAT**: runner exacte del repositori amb els nous tests, MySQL, Redsys, concurrència, emissió de N F1, AEAT, SMTP o hosting. [Evidència SHA i límits](../../documentacio/05-proves-i-evidencies/F01/2026-10-17-uc128-frozen-utc-calendar.json).

**PENDENT DE DECISIÓ i d'implementació legítima:** actor/procedència de consentiment fiscal individual, tipus documental per país i CP no-ES, regla fiscal de partició/sèrie/IVA/rectificacions, estadiat `BILLING_RECIPIENT` per línia i executor atòmic N F1 + 1 CHARGE. Fins llavors no generar receptors per inferència ni utilitzar `confirmed_pack_recipients` del navegador. Les comprovacions noves no són un GO. Cap merge, DDL, deploy ni flag.
