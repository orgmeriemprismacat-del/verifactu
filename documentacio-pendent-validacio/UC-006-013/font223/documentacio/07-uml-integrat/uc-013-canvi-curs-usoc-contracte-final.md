# UC-013 · Contracte FINAL — canvi de curs USOC amb dos pagadors

**Data:** 08/10/2026  
**Estat:** CONTRACTE FINAL DOCUMENTAT · IMPLEMENTACIÓ ESPECÍFICA RECONCILIADA AL PR #223 · VERIFICACIÓ CI/PREPRODUCCIÓ PENDENT

## 1. Objectiu

Definir el contracte obligatori per canviar de curs una inscripció USOC quan poden existir dues obligacions independents:

- part alumne;
- part entitat USOC.

El canvi de curs no pot reutilitzar cegament imports, factures ni pagaments del curs origen.

## 2. Precondicions

1. La inscripció origen està identificada inequívocament per `ID_INSC + IDPAG`.
2. Si `TIPUS_DESC != 4`, el flux USOC no aplica.
3. Si existeix `usoc_financing_case` o evidència fiscal USOC, el legacy genèric queda bloquejat fins a completar aquest contracte.
4. Les factures existents i els diners realment cobrats s'han de recuperar del SIF.
5. El preu del curs destí es resol al servidor; el navegador no és font d'autoritat monetària.

## 3. Snapshot obligatori

### Origen

- `ID_INSC`;
- `IDPAG`;
- curs/edició origen;
- `TIPUS_DESC`;
- `VALID_DESC`;
- factura alumne i estat;
- factura entitat i estat;
- total/cobrat/refund/net de cada pagador;
- checkpoint `usoc_financing_case`.

### Destí

- curs/edició destí;
- preu estàndard;
- preu USOC de l'alumne;
- part entitat;
- despeses de gestió;
- receptor fiscal;
- validesa de la condició USOC al destí.

## 4. Invariants d'import

Per al contracte actual:

`standard_target_amount = student_target_amount + entity_target_amount`

Les despeses de gestió, quan pertoquin, formen part de l'obligació de l'alumne i no de la de l'entitat.

Imports:

- màxim dues decimals;
- cap notació científica;
- cap arrodoniment silenciós;
- càlcul intern en cèntims enters.

`student_target_amount = 0` queda fail-closed fins que s'aprovi el circuit de curs gratuït.

`entity_target_amount = 0` queda fora del contracte actual fins decisió explícita.

## 5. Validació USOC al destí

`VALID_DESC=1` només es pot conservar si el contracte comercial continua aplicant al curs/edició destí.

Si no es pot acreditar, el canvi queda:

`REVIEW_REQUIRED`

No s'ha d'inventar una nova validació ni concedir automàticament el descompte.

## 6. Tractament fiscal per pagador

### Sense factura origen

No es crea rectificativa fictícia.

### Amb factura origen activa

Si canvia el servei/concepte o import, s'ha d'aplicar el mecanisme fiscal aprovat —rectificació i, si escau, nova factura— per cadascun dels dos pagadors separadament.

### Amb factura ja rectificada/cancel·lada

No es torna a rectificar cegament. Estat:

`REVIEW_REQUIRED`

## 7. Diners reals

No es copia el camp legacy `PAGAMENT` com si fos evidència de moviment real.

Per cada pagador:

`available_real_funds = charges - refunds`

Després:

- si `available_real_funds < target_obligation`: queda pendent;
- si són iguals: queda compensat;
- si `available_real_funds > target_obligation`: hi ha excés.

L'excés no es converteix automàticament en saldo. Requereix decisió explícita: refund, saldo auditable o altra política aprovada.

## 8. Ordre d'execució FINAL

1. pricing server-side destí;
2. preview per pagador;
3. `prepare` durable amb `requestId` i semàntica congelada: destí, imports, número de canvi, motiu, observacions i política de comunicació;
4. garantia d'una sola execució activa `COURSE_CHANGE` per `ID_INSC + IDPAG`;
5. materialització legacy exacta una sola vegada amb marcador determinista `SIF-USOC-CC:<hash>` i `IDPAG` destí separat;
6. recovery de la destinació pel marcador si la resposta o la sessió es perden;
7. binding destinació ↔ execució SIF;
8. represa de la mateixa matrícula si el destí existeix però l'origen encara no s'ha tancat;
9. marcador final `SIF_USOC_CC_ACADEMIC_COMPLETE:<hash>` després de completar la fase acadèmica/Moodle;
10. verificació durable `LEGACY_COMPLETED` contra identitat, import, estat, tancament origen i marcador acadèmic;
11. efectes fiscals SIF;
12. compensació/reassignació de fons reals per pagador;
13. comunicació post-canvi via outbox idempotent;
14. reconciliació;
15. `COMPLETED` o `REVIEW_REQUIRED`.

## 9. Idempotència

Mateix `requestId` + mateixa semàntica congelada:

- reutilitza l'execució;
- no duplica matrícula;
- no duplica factura;
- no duplica rectificativa;
- no duplica payment/allocation.

Mateix `requestId` + payload diferent:

- `CONFLICT`;
- cap nou efecte.

## 10. Recuperació després de fallada parcial

La sessió del navegador no és evidència durable suficient.

Cada fase ha de poder reconstruir-se amb:

- checkpoint SIF;
- marcador legacy determinista i matrícula destí recuperable;
- `ID_INSC + IDPAG` separats d'origen i destí;
- identificador d'event/request;
- estat de factures i moviments.

Divergència entre la reserva i la realitat legacy:

`REVIEW_REQUIRED`.

Origen tancat sense marcador acadèmic final coherent:

`REVIEW_REQUIRED`.

Fallada Moodle en mode SIF:

- no s'escriu el marcador acadèmic;
- no es permet `LEGACY_COMPLETED`;
- no s'inicien efectes fiscals.

## 11. Casos de prova obligatoris

| ID | Cas | Resultat esperat |
| --- | --- | --- |
| US13-CC-01 | destí mateix import | compensació exacta per pagador |
| US13-CC-02 | destí més car | pendent separat alumne/entitat |
| US13-CC-03 | destí més barat | excés separat, sense saldo automàtic |
| US13-CC-04 | entitat encara no facturada | cap refund fictici d'entitat |
| US13-CC-05 | entitat parcialment cobrada | màxim compensable = net real |
| US13-CC-06 | factura origen ja rectificada | REVIEW_REQUIRED |
| US13-CC-07 | retry mateix payload | cap duplicat |
| US13-CC-08 | retry payload divergent | CONFLICT |
| US13-CC-09 | fallada després reserva | recovery sense repetir reserva |
| US13-CC-10 | fallada després legacy | recovery sense repetir mutació |
| US13-CC-11 | pricing destí ambigu | fail-closed |
| US13-CC-12 | alumne 0 € | fail-closed |
| US13-CC-13 | entitat 0 € | fail-closed |
| US13-CC-14 | >2 decimals/notació científica | fail-closed |
| US13-CC-15 | excés de fons | requires_follow_up explícit |

## 12. Estat

- **DOCUMENTAT:** sí.
- **IMPLEMENTAT AL PR #223 SOBRE `main` ACTUAL:** pricing server-side, preview, prepare durable, materialització legacy amb marcador recuperable, `IDPAG` destí separat, binding, handoff durable, executor fiscal/econòmic per pagador, compensació traçable i recovery idempotent.
- **VERIFICAT ESTÀTICAMENT/CONTRACTUALMENT:** proves específiques afegides per pricing, target, fund plan, preview, preparation, binding, handoff, executor, idempotència, boundary intranet, API i preflight.
- **PENDENT D'EVIDÈNCIA D'EXECUCIÓ:** CI del SHA resultant —els workflows del 08/10/2026 no han arribat a crear steps/runner—, preflight real i E2E navegador/preproducció.
