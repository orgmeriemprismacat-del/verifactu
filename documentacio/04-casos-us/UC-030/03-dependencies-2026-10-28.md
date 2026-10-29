> **Actualització de la candidata:** DEP-UC030-01 té ara una [continuació implementada i provada localment](05-continuacio-revisada-2026-10-28.md), inactiva i pendent de ratificació operativa; encara no integrada a main. DEP-UC030-02 continua al propietari. DEP-UC030-03 separa la coherència del diagnòstic global #924/#922 del recorregut executable UC030. Es conserva a continuació la reproducció del primer tall.

# UC-030 — Dependències reproduïdes i propietat, 28/10/2026

> **Estat posterior vigent:** [dossier07](07-composicio-canonica-2026-10-28.md).
> SUPERADES PARCIALMENT les mancances de codi DEP01/03/04 i del manifest:
> resoltes i provades a la composició #1391. DEP02 ja és integrada a main.
> Continua pendent la integració autoritzada d'UC030; el text següent és històric.

> **Reconsulta posterior a 9159449:** [estat vigent i DEP-UC030-04](06-descoberta-i-revalidacio-fronts-2026-10-28.md).
> La descoberta d'IDs ja està implementada al recorregut propi. DEP-UC030-02
> té correcció en branca #1316, encara no a main. Les noves branques #922/#924
> comparteixen fitxers amb UC030 i només consumeixen el certificat UC031:
> substituir-les literalment provoca un FAIL de composició reproduït.
> La propietat i la manca de codi descrites més avall són fotografies històriques.

Base: `ebc252d5fbe687741405b14262c1feddb821b272`. No merge ni activació.

**Incidència de seguiment:** [#1388](https://github.com/orgmeriemprismacat-del/verifactu/issues/1388),
amb prova, fitxers canònics, propietari i criteris de resolució d'aquestes dues dependències.

## DEP-UC030-01 — Correcció pendent darrere d'un rebuig terminal

**Estat:** BLOQUEJAT / recuperació funcional incompleta al recorregut revisat.
**Propietari:** UC-077 (worker/cua) amb UC-054/009 (diagnòstic/operació);
consumidors UC-030/075. Fonts obertes #922/#924; implementació terminal
integrada #1340. No s'implementa un desbloqueig competidor en aquesta PR.

### Defecte i prova

1. Una anul·lació acaba amb resultat AEAT `REJECTED` i cua `DEAD_LETTER`.
2. La proposta correctora amb `RECHAZO_PREVIO` és admissible pel validador.
   El servei recupera el snapshot original sense esborrar el predecessor.
3. La nova cua queda `PENDING` després del capçal rebutjat.
4. El worker real selecciona el primer `STATUS <> 'SENT'` i retorna
   `HEAD_REQUIRES_REVIEW`. Cap transport és invocat.
5. Les dues operacions de reconciliació llegides exigeixen un element `REVIEW`.
   Si reconcilien un rebuig, el resultat torna a ser `DEAD_LETTER`. No s'ha
   trobat una operació autoritzada de revisió/alliberament del capçal terminal
   en aquest recorregut.

El bloqueig de seguretat és correcte; la represa completa després de la
correcció no està resolta. La seva resolució ha de ser canònica i conservar
la resposta terminal, l'ordre i la traça. Aquest dossier no decideix que
«saltar DEAD_LETTER» o reetiquetar-lo `SENT` sigui una solució vàlida.

| Fitxer | Blob de main revisat | Paper |
| --- | --- | --- |
| `sif/src/Service/FiscalRecordTransitionValidator.php` | `0bdc8d27b4d26e996cc02ade63bab3dd2d610217` | Admet RECHAZO_PREVIO conegut; bloqueja resultats incerts. |
| `sif/src/Aeat/SerialWorker.php` | `30b2a357f019eef56ca4cc4e6b28af666413df33` | Primer element no SENT; bloqueig del capçal. |
| `sif/src/Service/FiscalQueueProcessor.php` | `44927c38c8fb5f6918788a9ca2992b4fb177f454` | Remissió, resposta i reconciliació amb la cua. |
| `sif/src/Repository/FiscalQueueRepository.php` | `995896ee1227bfbaf0d69a8090b9a2e526809d04` | REJECTED→DEAD_LETTER i reviewForUpdate només REVIEW. |
| `sif/src/Service/AeatReviewReconciliationService.php` | `ab83e67bcaa6ab16c7b3d204ce66a1424a644a8b` | Reconciliació de ledger sense reenviament. |
| `sif/src/Service/AeatEvidenceReconciliationService.php` | `13b0533be11a0f2a6c843a97e3d45584319aaaaa` | Reconciliació d'evidència privada, mateix estat terminal. |

Ordre reproduïble, sense BD ni xarxa:

```bash
php sif/tests/run-uc030-rejected-cancellation-boundary-no-db.php
php sif/tests/run-uc030-rejected-cancellation-boundary-no-db.php --require-recovery
```

La primera acaba amb **25 comprovacions de seguretat PASS** i informa
`functional_recovery=BLOCKED`. La segona converteix el bloqueig reproduït en
**exit 1 / FAIL funcional esperat**. És una contraprova diagnòstica del tall,
no una prova d'un procediment d'alliberament. Utilitza les classes reals i un
model PDO estricte; no demostra concurrència, MySQL ni remissió al servei AEAT.
Els sentinels de transició no es presenten com a snapshots aprovats pel guard
d'origen; la suite UC-075 separada prova el writer i els snapshots/XSD reals.

### Criteris de resolució per al front propietari

- Definir el contracte de revisió/alliberament del capçal rebutjat conegut,
  amb rol, evidència, traça immutable i relació amb la correcció posterior.
- Distingir rebuig terminal conegut, intents esgotats, incertesa i HOLD global;
  cap alliberament implícit per crear un registre nou o tancar una incidència.
- Implementar el contracte al worker/cua/operació existent, amb idempotència,
  control de concurrència i resultat recuperable. No prescriure SQL manual.
- Actualitzar la reproducció de frontera quan hi hagi el nou contracte i
  provar que el successor arriba exactament una vegada al transport autoritzat,
  mentre els caps incerts continuen bloquejant. El test de seguretat actual
  és una fotografia explícita, no una prohibició de la futura correcció.
- Executar després els gates d'entorn ajornats amb autorització.

## DEP-UC030-02 — Mapping documental antic REJECTED→SENT

**Estat:** drift documental confirmat; font compartida preservada en aquest lot.
**Fitxer:**
`documentacio/06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md`,
blob `4cc155d893780902b081787d28900b0aa2ea0300`, §6.

La frase REJECTED→SENT queda **SUPERADA PARCIALMENT PER**
`DEC-UC077-MERGE-2026-10-26-01` i el codi #1340 integrat. El resultat actual
és REJECTED→DEAD_LETTER, amb resposta preservada. El document és al diff obert
de #1316; es deriva la reconciliació del text al front propietari, amb aquest
dossier i la prova, sense publicar una versió competidora de la política.

## Altres fronteres preservades

| Front/fitxer | Tractament en UC-030 |
| --- | --- |
| #1316, FiscalRecord*, API i UI UC-075/076 | Codi seleccionat ja integrat per #1332; conservar aprovació, origen i recuperació. |
| #1296/#1333, executor i UI comuna | Integració selectiva #1358 comprovada. No usar un diff de branca antiga per substituir main. |
| #1338, preview/process-fiscal-record.php | Canvis encara en branca; no importar ni competir. La via legacy continua default-deny fora de TEST explícit. |
| #922/#924, worker/operació/diagnòstic | DEP-UC030-01/02 documentades; no relaxar l'ordre ni crear una altra cua. |
| `factura_registre_control` | La inserció per ANULACIO no és un requisit aprovat trobat; la generalització de la fitxa antiga queda corregida documentalment. |
| SIN_REGISTRO_PREVIO amb ALTA local pendent | Predicat local present i provat; seqüència remota i acceptació AEAT NO EXECUTADES, sense nova interpretació fiscal en aquest lot. |

Els pendents anteriors estan separats de configuració/hosting. Les proves
d'entorn ajornades no justifiquen eliminar aquestes dependències de codi ni
marcar tota la UC com a desenvolupament complet.
