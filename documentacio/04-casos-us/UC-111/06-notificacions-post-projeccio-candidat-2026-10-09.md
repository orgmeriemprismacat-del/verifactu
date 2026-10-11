# UC-111 · A111-03 — Candidat de notificació privada POST-projecció SIF

**Data:** 2026-10-09 · **Branca:** `feat/uc-111-secretary-outbox-post-projection-v2-2026-10-09` · **Base inicial:** `main@8a9053bb1f36d88d3956244d9228a31c0f818450` (ja inclou el pla pur via PR #326).  
**Estat:** CODI IMPLEMENTAT EN BRANCA; **NO CONNECTAT, NO DESPLEGAT, NO MERGE FINS MySQL 8 I CI**. Complement de [bloqueig P0](05-bloqueig-secretaria-smtp-sif-2026-10-09.md), [issue #311](https://github.com/orgmeriemprismacat-del/verifactu/issues/311), i [PR #290](https://github.com/orgmeriemprismacat-del/verifactu/pull/290) DRAFT.

## Què s'ha contrastat abans de fer codi

1. `sif/src/Repository/NotificationOutboxRepository.php` (blob `40e45329`): idempotència única, validació de recipient SHA-256, detecció de mateix key amb payload diferent, inserció transaccional `notification_outbox`.
2. `sif/src/Service/NotificationOutboxDeliveryService.php` (blob `3f3ea85f`): un `SENDING` incert **no es reintenta automàticament**; `FAILED` requereix revisió.
3. `sif/src/Service/NovicePromotionPrivateMailWorker.php` (blob `0f499fab`): l'enviament del **codi de descompte** és un procés diferent; **NO reutilitzar-lo** per a la decisió de secretaria.
4. `sif/src/Service/NovicePromotionSecretaryDecisionProjector.php` (blob `4d560e66`): el SIF projecta decisió després de `recent_titulat.VALIDAT`; no garanteix transacció distribuïda ni correspon a SMTP.
5. `codi-drive/intranet-actual/Intranet.php` (blob `daf68591`): el legacy continua fent `UPDATE` i SMTP abans de projecció. La peça nova **NO el substitueix** ni es pot donar per activada.

## Implementació selectiva nova a sif/

| Fitxer | Mètode / funció | Rol |
| --- | --- | --- |
| `sif/src/Service/NovicePromotionSecretaryNotificationPlan.php` | `build(uuidOperation, idInsc, decision, emailAlumne, emailSecretaria)` | Genera dues intencions d'enviament deterministes. Sense adreces en payload, ni token, ni codi promocional. No és una frontera d'autorització. |
| `sif/src/Service/NovicePromotionSecretaryNotificationService.php` | `enqueueConfirmedDecision(sifDb, legacyDb, uuidOperation)` | Inicia transacció SIF, bloqueja operació/validació/participant, confirma CURS JASOM, estat postprojecció, titular i decisió coherent amb `recent_titulat`, després encola les dues notificacions a la infraestructura ja existent dins el mateix commit SIF. |
| `sif/tests/Unit/NovicePromotionSecretaryNotificationPlanTest.php` | tres proves agrupades | Determinisme, dos destinataris, no PII ni tokens al payload, rebutjar decisió pendent/dades incorrectes. |
| `sif/tests/Integration/NovicePromotionSecretaryNotificationServiceTest.php` | cinc proves d'integració | Aprovació/reús, denegació sense dret, pendent, identitat o decisió divergents i canvi de destinatari. Fixtures temporals de legacy a MySQL `sif_test*`. |

**No** s'ha creat una taula nova ni un nou worker. `NotificationOutboxRepository` ja aporta les restriccions d'idempotència i el servei nou insereix tots dos avisos en una única transacció SIF (o fa rollback).

### Seqüència implementada només dins del servei nou

```plantuml
@startuml
title UC-111 A111-03 · nou component DESENVOLUPAT / NO WIRED
participant "Coordinador intern futur (PENDENT)" as C
database "Legacy: inscripcions/recent_titulat" as L
participant "NovicePromotionSecretaryNotificationService" as N
database "SIF: commercial_operation + discount_validation" as S
participant "NovicePromotionSecretaryNotificationPlan" as P
participant "NotificationOutboxRepository" as O
C -> N : enqueueConfirmedDecision(uuidOperation)
N -> S : BEGIN; SELECT op+validation+participant FOR UPDATE
N -> L : SELECT JASOM DNI,CORREU,VALIDAT
alt no projectada, pendent o divergent
 N -> S : ROLLBACK
 N --> C : 409; NO SMTP / NO outbox
else validació=VALIDATED/REJECTED i identitat concordant
 N -> P : build(2 recipients + decision)
 P --> N : 2 payloads amb recipient_hash
 N -> O : enqueue alumne + secretaria (keys estables)
 O -> S : INSERT notification_outbox, idempotent
 N -> S : COMMIT
 N --> C : 2 referències de missatge
end
note over C,O
Cap crida al worker SMTP ni a la web en aquest tall.
L'ordre actual del legacy encara està BLOQUEJAT.
end note
@enduml
```

## Invariants i riscos pendents abans de qualsevol cutover

- **Autorització:** el servei és intern i no valida actors d'un endpoint. Cal construir el coordinador autenticat, control de rol, CSRF, same-origin, HMAC i requestId durable.
- **Atomia:** la transacció protegeix només la BD SIF; llegir l'altra BD no és un commit distribuït. Persistència/reconciliació durable del canvi legacy i de la projecció continuen **PENDENTS**.
- **SMTP:** NO hi ha template/resolutor privat per als quatre possibles missatges ni enllaç amb `NotificationOutboxDeliveryService`. El servei NO envia res. El transport ha de verificar hash de correu, subjecte i decisió abans d'enviar; gestionar explícitament `SENDING` incert.
- **Falla del procés:** encara no hi ha job que recuperi `projectDecision` confirmat però encolament fallit. Cal reconciliació idempotent de notifications faltants.
- **Privacitat:** el payload guarda ID d'inscripció i decisió, però no email brut, credencials ni codi. Validar normes de retenció i permisos sobre l'outbox.
- **Canvi d'email:** el mateix key amb email diferent ha de donar **409** i revisió; no redirigir automàticament un correu ja registrat.
- **Curs i import:** el servei no prepara cap dret ni cap codi, i no altera `NovicePromotionGrantService`; continua requerint cobrament JASOM total i validació per concedir el dret.
- **Schema:** cal confirmar nom real `inscripcions.CORREU` sobre còpia test de la BD legacy; no inferir desplegament des de codi.
- **Concurrència:** `SELECT ... FOR UPDATE` i `UNIQUE idempotency_key` han de provar-se amb **dues sessions MySQL 8**, retries i fallades a mig commit.

## QA / evidències del 09-10

| Comprovació | Resultat |
| --- | --- |
| `php -l` sobre blob exacte `NovicePromotionSecretaryNotificationPlan.php` SHA Git `325f5f6e...` | **PASS, PHP 8.4.24 local** |
| 4 comprovacions independents de constructor d'intencions | **PASS 4/4, 0 FAIL** sobre el mateix blob |
| `php -l` servei SIF sobre blob exacte SHA `c3e1b2d4...` | **PASS, PHP 8.4.24 local** |
| Fitxers de proves de la branca | **UNITÀRIES: 3 mètodes / 21 assercions PASS local amb stub; INTEGRACIÓ MySQL: CREADES, NO EXECUTADES** |
| Suite MySQL 8 | **NO EXECUTADA**: entorn local sense `pdo_mysql` ni servidor MySQL de prova |
| HTTP i transport SMTP | **NO EXECUTATS**, cap adaptador connectat |
| CI del HEAD d'aquesta branca | **PENDENT**, no inferir PASS dels SHA antics |
| Desplegament / PROD | **NO VERIFICAT**; no s'ha desplegat res |

**Condició de merge:** aplicar/compilar els tests integració MySQL 8 sobre SHA final, verificar esquema, donar suport al cas de dues connexions i fixar CI. Només després es pot considerar integrar aquests serveis **inerts**. Activar el flux de secretaria és una fase posterior diferent i bloquejada per la issue #311.


## Estat de la integració preparatòria (11/10/2026)

Aquest servei es pot conservar a `main` **sense ser invocat per cap endpoint**. No hi ha coordinador actiu de decisió de secretaria ni connexió al handler SMTP; per tant, afegir la classe i els tests no encola cap notificació. Fins tenir proves MySQL reals amb dues connexions, prova de rollback de la segona notificació, decisió durable, identitat del receptor i revisió de permisos, **NO-GO de connexió funcional, enviament i desplegament**. La classe no resol l'atomicitat WEB→SIF.
