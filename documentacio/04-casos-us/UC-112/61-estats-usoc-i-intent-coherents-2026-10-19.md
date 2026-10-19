# UC-112/61 · Estats comercials USOC i intenció Redsys coherent — 19/10/2026

**Candidata:** [#1181](https://github.com/orgmeriemprismacat-del/verifactu/pull/1181) (no a main). Abast només checkout USOC_ALUMNE del servei especialitzat, respectant l'owner UC-019/USOC del preparador `UsocCommercialStager`.

## Defecte i decisió de codi

El guard de cobrament/factura incorporat a UC-112/60 denegava operacions amb `UUID_PAYMENT` o `UUID_FACTURA`, però podia continuar una operació amb `STATUS=REVIEW`/terminal sense aquests punters, o una fila `INTENT_CREATED` amb `UUID_INTENT` nul. El preparador comercial USOC no validava aquestes combinacions dins del reús.

L'estat inicial de `UsocCommercialStager::stageStudent()` és `READY_FOR_INVOICE`; després de crear i vincular una intenció bancària es passa a `INTENT_CREATED`. La recuperació `VerifiedIntentRetirementService::retire()` torna una operació impagada i retiradament verificada a `READY_FOR_PAYMENT` amb `UUID_INTENT=NULL`. Aquest darrer cas és legítim i no s'ha de bloquejar.

## Implementació

El mètode privat `RedsysCoursePaymentIntentService::assertUsocCommercialUnsettled(array)` comprova sota el lock ja adquirit:

| STATUS | UUID_INTENT | Resultat |
| --- | --- | --- |
| READY_FOR_INVOICE | NULL | Continuar controls |
| READY_FOR_PAYMENT | NULL | Continuar controls (retirada verificada) |
| INTENT_CREATED | Present | Continuar controls del reús |
| REVIEW, CANCELLED, altres | Qualsevol | Denegar / conciliació |
| INTENT_CREATED | NULL/buit | Denegar / conciliació |
| READY_FOR_INVOICE, READY_FOR_PAYMENT | Present | Denegar / conciliació |
| Qualsevol amb UUID_PAYMENT o UUID_FACTURA | Qualsevol | Denegar / conciliació |

L'acceptació d'un estat no equival a crear un nou intent: posteriorment segueixen funcionant els guards de cinc fonts bancàries, del snapshot, de la caducitat i del pagador. El registre de retirada verificada no es crea ni es modifica aquí.

S'han ampliat les regressions del runner `sif/tests/run-uc112-specialized-bank-reuse-no-db.php` amb **9 casos específics** (dos estats vàlids, REVIEW/CANCELLED/desconegut i quatre combinacions incoherents de punter), conservant les proves de pagament/factura del dossier 60.

**Estat:** IMPLEMENTAT EN CODI DE CANDIDATA / NO INTEGRAT A MAIN. El nou runner PHP, MySQL8, Redsys, worker, fiscalitat, SMTP i entorns no s'han executat en aquest tall. No hi ha merge, DDL, flags ni desplegament; UC-115 continua PAUSADA.
