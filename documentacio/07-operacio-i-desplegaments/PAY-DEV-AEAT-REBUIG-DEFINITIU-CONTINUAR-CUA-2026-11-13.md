# PAY-DEV · Continuar la cua AEAT després d'un rebuig fiscal definitiu

**13/11/2026 · Prioritat del projecte: que un rebuig individual no aturi totes les factures següents.**

## Abast i principi de seguretat

La nova selecció de cua pot continuar enviant el següent registre, en ordre de generació, encara que un registre anterior segueixi a `DEAD_LETTER` / `REJECTED`. L'excepció només és possible quan la resposta **Incorrecto** està ancorada a un HTTP 200 i a l'intent/registre fiscal exacte, és indubtable, no és duplicada, i consten **la incidència AEAT_REJECTED, el seu journal OPEN i l'esdeveniment AEAT_OPERATIONAL_ALERT**.

Aquesta continuació és només de **transport**:
- `fiscal_queue.STATUS=DEAD_LETTER` i `factura_registres.ESTAT_AEAT=REJECTED` **no canvien**.
- La factura original, el payload congelat, el HASH_FACT i l'historial d'intents **no es reescriuen ni es tornen a enviar**.
- L'incident fiscal continua pendent per gestionar des del panell SIF i, un cop comprovada la projecció, des de la intranet.
- La subsanació posterior requereix el seu propi procediment fiscal i no es considera executada perquè la cua continuï.

Si falta una prova, si el resultat anterior és `UNCERTAIN`, `STARTED`, `REVIEW`, hi ha duplicat, un hash incorrecte, manca incidència/journal/alerta, un error de BD o un certificat UC030/UC031 erroni: **NO es salta** la cua.

## Arquitectura

- `AeatDefinitiveRejectionContinuationProof` valida el terminal fent servir `FiscalSubsanationAeatState::terminalProof()`, que ja compara l'intent, el registre fiscal, el payload immutable, les respostes i els hashes de les evidències. L'autorització automàtica també requereix que tots els intents anteriors siguin explícitament `FAILED` (no enviats).
- `FiscalQueueSchedulingHead` comprova primer les resolucions certificades UC031/UC030 i, només quan no hi ha certificat, considera aquest nou estat **CONTINUED_REJECTED**. Fa servir exactament la mateixa regla en `headForWorker`, `claimNext` i preflight.
- `FiscalQueueMetricsRepository` i `AeatQueueOperationalAlerts` separen el recompte de rebutjos continuables del de rebutjos que bloquegen. `unresolved_dead_letter` encara compta la incidència, `continued_terminal` els rebutjos amb continuació admissible, i `blocked_terminal` els no continuables.
- `FiscalSubsanationAeatState::terminalProof()` amplia només de forma **optativa** la lectura de `ANULACIO` rebutjada. El contracte habitual de subsanació no canvia.
- No s'introdueix cap DDL ni es modifica el worker canònic `run-aeat-worker.php`, el SOAP o la cua fiscal.

## Activació controlada DEV / AEAT TEST

La bandera és **OFF** per defecte. Un desplegament del codi nou per si sol no canvia la política històrica:

```ini
SIF_AEAT_MODE="test"
SIF_AEAT_VERIFIED_REJECTION_CONTINUE_ENABLED="0"
SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED="0"
```

**Després de desplegar de manera coherent tots els fitxers del manifest** i validar el codi PHP:

1. Amb el flag d'enviament **a 0**, activar exclusivament la bandera de continuació en el fitxer privat DEV: `SIF_AEAT_VERIFIED_REJECTION_CONTINUE_ENABLED="1"`.
2. Executar `scripts/comvive-postpayment-aeat-readiness.php` (només lectura, sense arguments) des de Comvive.
3. Comprovar als logs privats `aeat-preflight-last.json` i `postpayment-aeat-readiness-last.json` que `unresolved_dead_letter=1`, `continued_terminal=1`, `blocked_terminal=0`, i que el cap operatiu de cua és la **primera factura PENDING posterior a la ID 4**. Si l'evidència 4 no passa o hi ha una altra incidència, es mantindrà `blocked_terminal>0` i NO-GO.
4. Només després de validar preflight i seleccionar conscientment la factura de prova, activar **temporalment** `SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED=1` i executar **una sola vegada** `scripts/comvive-postpayment-aeat-test.php`. Si la cua selecciona un altre registre o mostra `REVIEW` / `DEAD_LETTER`, no forçar reintents.
5. Inspeccionar el resultat AEAT TEST i retornar el flag d'enviament a **0**. La tasca recurrent encara no s'ha d'activar abans de les proves funcionals de Comvive.

**No** canviar els registres de la BD, no moure ID 4 manualment a `SENT`/`PENDING`, no esborrar intents, no modificar hashes, no executar migracions històriques ni crear BD noves.

## Proves i limitacions

Fonts de proves sense DB: `sif/tests/run-aeat-definitive-rejection-proof-no-db.php`, `sif/tests/run-aeat-rejection-continuation-scheduling-no-db.php` i `sif/tests/run-aeat-rejection-continuation-contract-no-db.php`.

La revisió de fonts no substitueix el test PHP ni el test d'integració MySQL a l'entorn real. **Cap enviament AEAT ni canvi de dades s'ha executat en preparar aquesta correcció.** Una incidència fiscal pot seguir oberta mentre la cua transmet registres posteriors, però no equival a una factura acceptada.

## Referències tècniques

- AEAT, FAQ de VeriFactu: en incidències no s'ha d'interrompre la facturació; es gestionen els enviaments posteriors.
- AEAT, traçabilitat: el registre posterior incorpora la referència al registre **generat** anterior; la cadena no s'ha de reinterpretar segons les respostes de recepció.
- La política de salt **no és un flag de l'AEAT** sinó una implementació pròpia acotada i verificable del SIF.
