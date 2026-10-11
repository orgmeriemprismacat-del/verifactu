# UC-027 / UC-072 — validació de rectificativa declarada com COMPLETED

11/10/2026. Port selectiu de la PR #516 sobre `main` posterior a #591 i #593.

## Canvi
- `EnrollmentCancellationDecisionValidator` exigeix `classification_event_uuid` a més de l'UUID de la rectificativa quan l'operador declara `RECTIFICATION_COMPLETED`.
- `EnrollmentCancellationExecutionService` manté la validació de relació R→original, llegeix la factura rectificativa real i l'esdeveniment UC-074 aprovat i invoca `CancellationRectificationEvidenceGuard` (ja integrat a #591). Les comprovacions són abans de la fase econòmica.
- El guard exigeix decisió explícita `RECTIFICATION`, mateixa factura original, tipus R1/R3/R4, sèrie R i modalitat `DIFERENCIES` o `SUBSTITUCIO` concordant amb el vincle fiscal i la decisió.
- La branca `NO_FISCAL_EFFECT` de #593 es conserva sense canvis.
- Test pur existent del guard + un nou test del validador i runner de contracte estàtic. No s'afegeix cap migració ni s'invoca AEAT.

## NO-GO restant
**Una relació entre factures i una classificació compatible no prova que la rectificativa correspongui exactament a aquesta baixa**, ni l'equivalència d'import, base/IVA, causa, servei parcial, destinatari o cadena de rectificatives. Requereix confrontar-se amb el ledger de fons, l'estat immutable i el resultat AEAT.

També falta revalidar `source_fingerprint` contra l'original sota lock i una política explícita de `NO_FISCAL_EFFECT`. Les operacions que no poden aportar evidència queden bloquejades amb conflicte en lloc de donar un fals `COMPLETED`.

Les proves MySQL i E2E de baixes, amb casos d'1/múltiples factures, USOC/PACK/GRUP, imports S/I i refunds externs, **no s'han executat en aquesta integració**. No habilitar ni desplegar aquest lot sense proves a DEV/PRE i revisió funcional.

La PR #516 segueix oberta com a registre de mancances materials; la integració tècnica del seu guard **no és tancament fiscal de la baixa**.
