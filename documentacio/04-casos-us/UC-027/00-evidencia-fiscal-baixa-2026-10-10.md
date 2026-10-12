# UC-027 / UC-072 — Frontera de baixa econòmica i decisió fiscal

> **Reconciliació 12/10/2026 (auditoria PR #516):** els guards, validador, tests i runner de #516 ja existeixen a `main` amb els mateixos blobs Git; `EnrollmentCancellationExecutionService::assertFiscalEvidence()` crida ambdós guards. La descripció anterior «no integrat» ha quedat superada. Aquesta comprovació és de codi, no execució runtime ni desplegament. Persistència causal de la baixa, revalidació del fingerprint i proves multi-factura/E2E continuen pendents. [Evidència de contingut](../../../00-control/04-auditories/2026-10-12-pr-antigues-contingut-segona-passada.md).

**Tall de revisió:** 10/10/2026. **Integració només documental de la PR #516, sense cap canvi al codi de `main`.** En aquell tall les correccions de guard i tests encara es descrivien com a candidates; la comprovació de contingut del 12/10 les identifica ja a main. No s'acredita aquí execució ni desplegament. Aquest document és una correcció limitada i verificable de l'evidència `NO_FISCAL_EFFECT`, **no** el tancament de UC-027/072. El catàleg vigent històric continua a `documentacio-pendent-validacio/06-fitxes-funcionals/uc-027.md` i `uc-072.md`; preservar-ne les fitxes originals.

## Problema P0 confirmat en MAIN

`EnrollmentCancellationExecutionService::assertFiscalEvidence()` tenia dues rutes:

- `RECTIFICATION_COMPLETED`: busca relació entre la R indicada i la factura origen. **No** compara import/cadena completa, motiu de baixa o equivalència del dret a contraprestació.
- `NO_FISCAL_EFFECT`: buscava esdeveniment `FISCAL_CORRECTION_CLASSIFIED` del mateix UUID original amb estat `SUCCEEDED/REUSED`, **sense inspeccionar `CHANGESET_JSON.classification.decision`**. Per tant, un esdeveniment de decisió `RECTIFICATION` podia autoritzar erròniament `NO_FISCAL_EFFECT`, si compartia l'original.

L'orquestrador `FiscalCorrectionClassifier` de la PR #500 **produeix només** `decision=RECTIFICATION`. No hi ha evidència que produeixi `NO_FISCAL_EFFECT` amb el contracte estricte. La branca evita interpretar una classificació de rectificació com a absència d'efecte fiscal; també impedeix marcar una R com a completada quan el tipus/mode no concorden amb la classificació. **No inventa cap aprovació nova**.

## Codi originat a la PR #516 — presència integrada comprovada el 12/10/2026

- `sif/src/Service/CancellationNoFiscalEffectEvidenceGuard.php` (nou): exigeix event existent, `RESOURCE_TYPE=FACTURA`, UUID original coincident, action/result autoritzats, changeset JSON íntegre amb `classification.source_uc=UC-74`, `classification.decision=NO_FISCAL_EFFECT`, `reason_code`, `policy_version` i `source_fingerprint` presents; rebutja `invoice_type` o `rectification_mode` en un no-effect.
- `sif/src/Service/EnrollmentCancellationExecutionService.php`: la ruta `NO_FISCAL_EFFECT` invoca el guard i denega 409 en cas d'inconsistència, **abans de cap moviment econòmic**; el flux `RECTIFICATION_COMPLETED` també invoca el guard específic de classificació descrit més avall.
- `sif/tests/Unit/CancellationNoFiscalEffectEvidenceGuardTest.php`: proves de classificador R usat com a no-effect, event aliè, JSON malformat i evidència que sí conté decisió explícita.
- `sif/src/Service/CancellationRectificationEvidenceGuard.php`: per `RECTIFICATION_COMPLETED` cal classificació UC-074 realment `RECTIFICATION`, de la mateixa factura original, amb tipus R1/R3/R4 i mode S/I concordants amb la rectificativa **emesa i vinculada**.
- `EnrollmentCancellationDecisionValidator`: ara exigeix `classification_event_uuid` per declarar `RECTIFICATION_COMPLETED`; la simple referència a UUID de R ja no és suficient.
- `sif/tests/Unit/CancellationRectificationEvidenceGuardTest.php`: regressions d'error d'origen, tipus, mode, R5 i classificació NO_FISCAL_EFFECT utilitzada com a R.
- `sif/tests/run-cancellation-no-fiscal-effect-pure.php`: runner sense MySQL, per executar per SSH/local si hi ha fitxers checkout. No s'ha executat sobre HEAD encara; CI disponible no acreditada.

## Limitacions importants d'aquesta protecció

**Aquesta PR és fail-closed i pot bloquejar una baixa que fins ara s'hauria resolt amb un esdeveniment insuficient. És intencional mentre no existeixi el nou productor UC-074 de NO_FISCAL_EFFECT.** La correcció no ha de convertir-se en «solució completa» amagant aquest estat a la UI: mostrar `REVIEW_REQUIRED`/conflicte fins a disposar de justificació real, especialment en factures ja emeses.

El `source_fingerprint` s'exigeix **present**, però **encara no es recalcula** contra el registre fiscal actual sota `FOR UPDATE` en aquesta ruta. Per tant, no afirmar coherència de font certificada. Cal introduir validador/revalidator amb el mateix contracte d'identitat + versió + entorn que #500, però per una decisió explícita no rectificadora.

`RECTIFICATION_COMPLETED` continua amb el risc de relació només formal, sense prova que la R sigui per **aquesta baixa** i resolgui **l'import final adequat**. Necessita altre lot d'integració basat en el ledger de l'operació i el resultat AEAT. No bloquejar un canvi acadèmic només per banc pendent sense decisió funcional: la separació d'estats ha de ser deliberada.

## Fluxos de prova que falten (criteris UC-027 i UC-072)

| Escenari | Resultat esperat |
|---|---|
| Factura emesa, 0 € cobrats, baixa que anul·la el servei | Encara requereix resolució fiscal; mai `NO_FISCAL_EFFECT` per falta de pagament |
| Refund per càrrec Redsys duplicat, factura i contraprestació correctes | Moviment `REFUND`; no generar R pel refund sol, no saltar classificació |
| Event UC-074 `RECTIFICATION` però formulari baixa tria `NO_FISCAL_EFFECT` | **409**, sense refund ni compensació ni avanç de fase acadèmica |
| Event UC-074 `NO_FISCAL_EFFECT` sense fingerprint o policy | **409**, revisió |
| R vinculada a factura però per un canvi anterior diferent | **PENDENT: 409**; encara falta validar causalitat / equivalent fiscal |
| Baixa grup/pack/USOC amb diverses factures/arrels | `REVIEW_REQUIRED` fins assignació/factura per receptor |
| Servei parcial, quota de gestió retinguda, devolució menor que descompte fiscal | Cal valorar prestació/IVA i calcular S final o I delta; no copiar `return_amount` |
| Devolució externa encara no confirmada | No registrar `REFUND` fictici, mantenir estat de liquidació pendent |
| S: import final + imports rectificats originals; I: només delta | Verificar els vectors contra `Aeat/FiscalMapper` i XML; builder encara pendent |

## Relació documental i ordre

- [Matriu canònica de 94 variants reals de PrisMa](../../06-compliment-aeat/matriu-prisma-casos-reals-variants-postemissio-2026-10-10.md) (integrada en #524); l'anàlisi històrica de 25 supòsits de la PR #496 continua pendent de reconciliació.
- PR #500: classificador rectificatiu UC-074 (no produeix NO_FISCAL_EFFECT).
- PR #502: verificació AEAT worker (apilada sobre #500).
- PR #510: bloqueig de R2/R5.
- Aquest lot UC-027 únicament corregeix la interpretació d'una evidència.

No s'han executat proves en MySQL (`sif_test`), AEAT ni servidor FTP. **No desplegar encara / NO-GO de funcions de baixa/rectificació fins a enllaç de tots els gates.**
