# UC-026 / UC-071 · Auditoria i redisseny del canvi de curs

**Tall:** 2026-10-04 · **Base contrastada:** `main@7d035f6c0c400191cbe9b457b254c4264a4a8442`

## 1. Conclusió executiva

El `main` contrastat tenia una previsualització SIF útil, però la confirmació acabava sempre a
`Intranet::realitzarCanviCurs_modalCanviCurs()`. Això feia que un únic executor legacy
barregés alta destí, baixa origen, camps econòmics legacy, IDPAG, Moodle i correus.
Per tant, el preflight era un **guard davant del llegat**, no un orquestrador SIF.

El contracte final passa a ser:

`PREVIEW → CONFIRMACIÓ → EVENT → MOVIMENT ECONÒMIC → EFECTE FISCAL → ACTUALITZACIÓ ACADÈMICA/MOODLE → COMUNICACIONS`.

## 2. Estat per capa

| Àrea | DOCUMENTAT | IMPLEMENTAT a main inicial | VERIFICAT | Resultat d'aquesta branca |
|---|---|---|---|---|
| Preview preu/fiscal/econòmic | Sí | Parcial | Tests escrits | ampliat |
| Factures existents | Parcial | només una factura detallada | parcial | llista completa prevista |
| Factura abans de cobrament | requerida | no exposada | no | incorporada al read model |
| Saldo | requerida | no | no | incorporat al read model |
| Descomptes | dispersos legacy | no al preview SIF | no | snapshot explícit |
| Canvi successiu A→B→C | documentat | sense event propi | no | parent event |
| Event de canvi | pendent | no | no | `course_change_event` |
| Moviment econòmic | pendent | camps legacy | no | ledger `course_change_economic_movement` |
| Efecte fiscal | parcial | proposta només | no | fase obligatòria; bloqueja acadèmic si UC-74 pendent |
| Acadèmic/Moodle | legacy | monolític | operatiu legacy | queda com adapter extern, no autoritat econòmica |
| Comunicacions | legacy inline | sí | no idempotent | outbox després d'acadèmic |

## 3. Regles econòmiques

- **mateix import**: reassignar únicament fons realment cobrats;
- **import superior**: reassignar cobrat i crear `RECEIVABLE` per la diferència;
- **pagament parcial**: conservar fons cobrats i pendent, sense fabricar `CHARGE`;
- **compensació**: només fins al saldo disponible; la resta continua pendent;
- **import inferior**: la confirmació exigeix triar `REFUND` o `CREDIT`;
- **devolució/saldo**: no es dedueixen d'una rectificativa; són decisió econòmica separada;
- **canvi successiu**: el nou event apunta al darrer event de la inscripció origen/destí.

El ledger de canvi és previ al pas fiscal perquè el canvi de curs encara no disposa necessàriament
de l'ID de la nova inscripció. L'`enrollment_fund_movement` existent continua sent el ledger
d'atribució per inscripció quan la destinació ja existeix; no s'ha de crear un segon moviment bancari.

## 4. Regla fiscal

La previsualització pot proposar `NONE`, `RECTIFY_DIFFERENCE`,
`RECTIFY_AND_REISSUE` o `REVIEW_REQUIRED`, però UC-74 continua sent el contracte
d'aprovació de la via fiscal.

Per tant:

- `NONE` → event passa a `ACADEMIC_PENDING`;
- rectificació/reemissió → event queda `FISCAL_PENDING`;
- només `fiscal_complete` amb evidència permet avançar a acadèmic;
- múltiples factures o context ambigu → confirmació bloquejada.

Això impedeix executar Moodle o donar de baixa l'origen abans de resoldre una factura emesa.

## 5. Diagrama de seqüència final

```mermaid
sequenceDiagram
autonumber
actor G as Gestió
participant UI as Canvi curs
participant O as CourseChangeCommandService
participant DB as course_change_event
participant M as course_change_economic_movement
participant F as UC-74 / executor fiscal
participant A as Adapter acadèmic/Moodle
participant N as notification_outbox

G->>UI: seleccionar destí
UI->>O: preview
O-->>UI: cursos, imports, descomptes, factures, factura prepagament, cobrat, saldo, diferència, accions
G->>UI: confirmar resolució econòmica
UI->>O: confirm + fingerprint + idempotency
O->>DB: CONFIRMACIÓ + EVENT
O->>M: MOVIMENT ECONÒMIC
alt hi ha efecte fiscal
  O-->>UI: FISCAL_PENDING
  G->>F: aprovar/executar via UC-74
  F->>O: fiscal_complete + evidència
end
O-->>UI: ACADEMIC_PENDING
UI->>A: alta destí / baixa origen / Moodle
A->>O: academic_complete
O->>N: encolar comunicacions idempotents
O-->>UI: COMPLETED
```

## 6. Proves mínimes

Matriu obligatòria:

1. mateix import, pagat complet;
2. superior, sense pagar;
3. superior, pagament parcial;
4. superior amb compensació de saldo;
5. inferior + devolució;
6. inferior + saldo;
7. factura pendent;
8. factura emesa abans de cobrament;
9. factura emesa que exigeix rectificativa;
10. múltiples factures → bloqueig;
11. canvi successiu A→B→C;
12. reintent idempotent;
13. fingerprint caducat;
14. fiscal pendent impedeix acadèmic;
15. comunicació només després d'acadèmic.

## 7. Integració de runtime

La intranet ja confirma contra `manage.php` abans de l'adapter acadèmic.
`realitzarCanviCurs_modalCanviCurs()` queda en mode `sifManaged`: no és autoritat
econòmica/fiscal, no envia comunicacions inline i retorna `target_enrollment_id`.
Després la intranet invoca `academic_complete`, que encola comunicacions a l'outbox.

**Pendent operatiu:** els events `FISCAL_PENDING` necessiten l'evidència/execució de la via
UC-74/UC-05 abans de poder reprendre la fase acadèmica. No es fa cap rectificativa fictícia
ni es deixa avançar Moodle mentre aquest pas sigui pendent.


## 8. Gate fiscal verificable

`completeFiscal()` ja no accepta una afirmació lliure del client. Per avançar de
`FISCAL_PENDING` a `ACADEMIC_PENDING` comprova dins la mateixa transacció:

1. `sif_audit_event.ACTION = FISCAL_CORRECTION_CLASSIFIED`;
2. `RESULT = SUCCEEDED`;
3. l'event UC-74 pertany exactament a la factura original del preview immutable;
4. existeix `factura_rectificacio` entre la rectificativa informada i l'original;
5. per `RECTIFY_AND_REISSUE`, existeix també una factura de reemissió diferent;
6. l'evidència queda persistida a `course_change_fiscal_effect`.

Això separa **classificació fiscal**, **execució fiscal real** i **continuació acadèmica**.
