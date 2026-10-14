# UC-015/016 — Validació executable del pagador després de #840 / #861

**14/10/2026. Abast acotat:** contracte pur de pagador declarat abans de Redsys i compatibilitat amb la resolució/evidència del worker. No és la validació completa WEB–PAY–SIF.

## Talls i decisions

- #840 integrada: `71f59823da93e67aecc7dbb545696747d937f0e9`.
- Main contrastat: `7cb5a00398477989263df7ad8bc51eb1a85dcbe8`.
- #861 abans d'aquest increment: `4f4e1a667b25cc95df469df938d6d3e3d5a1f507`, branca `fix/p1-shared-payer-precharge-guard-20261014`, oberta i draft. Comparació: 9 commits propis i 1 de main pendent d'incorporar; no s'ha fusionat ni sobreescrit main.
- Aplicació tècnica de [DEC-GOV](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [DEC-FRAC-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) i del [contracte PAY atòmic ja integrat](../../../00-control/01-governanca/IMPLEMENTACIO-PAGADOR-PAY-ATOMICA-PACK-GRUP-2026-10-12.md). No s'aprova cap nova regla fiscal ni comercial.

L'estat anterior «només reproduccions aïllades» queda **SUPERAT PER aquesta validació, exclusivament pel que fa a la prova local**, a l'apartat de revalidació del [dossier 11](11-web-pay-sif-pack-grup-fraccions-2026-10-14.md): abans eren reproduccions aïllades; ara s'executen les dues classes de test reals amb bootstrap, autoload i dependències de la branca. L'històric i els NO-GO es conserven.

## Lliurament i reproducció

S'amplia `SharedReceiptCheckoutPayerResolverTest` amb cinc mètodes. El runner compartit existent ja inclou aquesta classe i `SharedAtomicIntentConfirmationGateTest`. S'afegeix un runner acotat, sense BD ni xarxa, i un pas al job PHP existent; no s'afegeixen jobs ni s'altera el job MySQL. Els filtres inclouen el test del resolver i la política comuna de camps.

```sh
php sif/tests/run-shared-payer-precharge-pure.php
```

**PHP CLI 8.4.24, subconjunt reconstruït amb blobs Git comprovats byte a byte; no checkout complet.** Cap mock substitueix el gate, el classificador, el resolver, Assert, bootstrap o autoload executats. No s'invoca `resolve(PDO)` ni es crea cap CHARGE real: es proven `assertConfirmed`, `fromFrozenIntent` i les comprovacions pures de replay.

| Execució | Resultat |
| --- | --- |
| Dues classes originals de #861, abans d'ampliar | 22 PASS / 0 FAIL |
| Mateixes classes amb les cinc regressions noves | 27 PASS / 0 FAIL, exit 0 |
| Tests ampliats contra gate i resolver exactes de main, resta del subconjunt candidat | 24 PASS / 3 FAIL, exit 1 |
| Sintaxi dels onze PHP del subconjunt | 11 PASS |
| Workflow | YAML i filtres comprovats; job MySQL intacte; no execució CI acreditada |

Les tres fallades del control negatiu són les proves de document ambigu, matriu de documents no suportats i document acceptat per la validació comuna de camps però incompatible amb settlement. És evidència reproduïble del defecte, no una execució de tota la suite de main.

## Cobertura comprovada

46 formes admeses i 18 valors rebutjats per cadascun dels dos canals. DNI/NIE i formes d'entitat són **classificació segons el contracte existent**, no verificació del document, del seu dígit de control, de titularitat bancària ni validació fiscal. `FOREIGN123` passa la política comuna de camps i queda rebutjat amb 409 al gate de #861; també és rebutjat pel resolver.

Quatre valors de referència d'evidència obtinguts executant el resolver anterior de main es conserven exactament. La normalització manté `DOC-SHA256` però no reescriu la declaració congelada ni el seu hash de procedència. Continuen passant els casos de pagador diferent del destinatari, pagadors diferents entre fraccions, ordre/inscripció alterats, múltiples lots, evidència absent i replay determinista.

[Evidència estructurada amb hashes, resultats i límits](evidencies/2026-10-14-pr861-payer-precharge.json).

## Estat i continuïtat

**DOCUMENTAT:** aquest annex i evidència. **IMPLEMENTAT:** correcció a #861, no a main en aquest tall; aquest increment afegeix proves/runner/CI/documentació, sense nou canvi al codi de negoci. **PROVAT:** només el subconjunt PHP indicat. **VERIFICAT:** hashes de fonts i control negatiu. **DESPLEGAT:** NO. Flags del hosting intactes.

Actions del head anterior: run `38535050820`, dos jobs amb `failure`, `steps=[]`, `runner_id=0`. No s'ha acreditat la causa ni s'ha ordenat cap reexecució manual en aquesta represa. No presentar les proves locals com a CI verda.

Pendents separats: suite compartida completa, MySQL 8 amb dues connexions, HTTP i Redsys TEST, fraccions successives i mixt 30+20 en transacció, revocació/concurrència, outbox, projecció WEB, documents i AEAT. No es toca la migració històrica ja feta ni els fronts de callbacks, writer, SMTP o guard d'entorn de PACK. Multireceptor fiscal continua sense GO; no es confon amb particulars→escola ni amb canvis posteriors de participants. **NO-GO d'activació PRE/PROD i dels casos fiscals pendents de validació.**


## Continuació transaccional preparada — cas mixt exacte i gate GRUP ampliat

Després de la validació pura anterior s'ha revisat el gate MySQL existent. El test històric `testMixedThirtyPreviouslyIssuedPlusTwentyNewUsesOneCharge` **no reproduïa el cas acordat complet**: partia d'una F1 prèvia de 30 EUR sense cobrament anterior. Per evitar una falsa equivalència s'ha afegit `testMixedFiftyIssuedTwentyPaidThenFiftyReceiptAllocatesThirtyPlusTwenty`, que prepara una F1 de 50 EUR, registra 20 EUR ja cobrats, rep un nou cobrament de 50 EUR i exigeix 30 EUR d'assignació a la F1 existent + 20 EUR de nova cobertura, un sol CHARGE nou i replay idempotent.

El runner `sif/tests/run-shared-atomic-receipt-mysql.php` ja executa tota `SharedReceiptAtomicSettlementTest`, per tant el cas nou entra automàticament. A més, s'ha ampliat la selecció de `RedsysGroupPaymentIntentServiceTest` per incloure reús d'intent, conflicte d'import, bloqueig després de callback validat, factura prèvia, cobertura bloquejada i reconciliació de projecció pagada.

**Estat:** TESTS ESCRITS I PUBLICATS, **NO EXECUTATS EN MySQL en aquesta represa**. GitHub Actions continua sense evidència executable útil: els runs anteriors del workflow compartit acaben amb `steps=[]` i `runner_id=0`. No es declara PASS transaccional ni E2E fins disposar d'una execució real sobre MySQL 8.4 / `sif_test` o equivalent. No s'ha reexecutat Actions manualment per no generar execucions sense diagnòstic mentre el problema de runner segueix sense causa acreditada.
