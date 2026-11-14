# DEC-UC014-KO-SIGNAT-REINTENT-2026-11-14-01 — Recuperació d'un pagament CURS rebutjat

**Data:** 2026-11-14
**Estat funcional:** la responsable ha demanat corregir el bloqueig de `/efectPagAuto/` després d'un pagament fallit.
**Estat d'aquesta política tècnica concreta:** PROPOSADA per revisió en PR; no substituir decisions anteriors fins a l'acceptació i integració.
**Estat de lliurament:** DOCUMENTAT + IMPLEMENTAT EN BRANCA. No es considera PROVAT amb MySQL ni VERIFICAT ni DESPLEGAT.
**Relació:** incidència #1771; #1772 cobreix separadament els 20 selectors de retorn de sessió.

## Causa

`redsys_notifications.STATUS=ERROR` després d'un callback Redsys signat significa que l'ordre anterior no es va cobrar. Però `commercial_operation.UUID_INTENT` queda vinculat a la mateixa ordre, i `RedsysCoursePaymentIntentService` només reutilitza una intenció `PENDING` **sense cap evidència bancària**. Quan es repeteix `/efectPagAuto/`, la creació topa amb la referència antiga i la vista mostra «No podem preparar aquest pagament ara mateix».

És un cas diferent de `RETURN_CONTEXT_LIMIT`, que tracta la PR #1772. El codi `SIS0754 / 9754` pot aparèixer a la pantalla bancària sense un callback signat: en absència d'aquest últim **no existeix prova suficient per reobrir automàticament**.

## Política de recuperació restringida

- Només **CURS ordinari** amb operació `CURS_PAYMENT`, `INTENT_CREATED` i intent `CURS/PENDING`. No s'inclouen a aquesta primera implementació `TIPUS_DESC=1` (Alumne PrisMa especial), `TIPUS_DESC=4` (USOC) ni PACK/GRUP.
- Cal exactament **un** callback SIF `ERROR`, `SIGNATURE_VALID=1` i exactament **una** evidència `CAPTURED` de la notificació Redsys validada al callback canònic. Revalidar `DS_ORDER`, `IDPAG`, import, divisa 978, terminal, codi de resposta no autoritzat, versió i SHA-256 immutable dels paràmetres firmats.
- Només s'admeten com a resultat terminal de pagament els **codis de denegació 0101–0299**, l'error d'autenticació **9754** i l'anul·lació per titular **9915** quan arriben al SIF per un callback signat coherent; els errors tècnics o intermedis no tenen permís genèric. En particular, `0300`, `0400`, `0481`, `0900`, `8210`, `8220`, `9997`, `9998` i `9999` no autoritzen el reintent automàtic. `STATUS=REVIEW`, dues notificacions o contradiccions tampoc no autoritzen un segon cobrament.
- Cap `payment_transaction` del DS_ORDER, cap `payment_external_receipt_claim`, cap `redsys_callback_queue` de l'intent. Aquests tres orígens, junt amb l'evidència signada i la notificació, fan els **cinc registres obligatoris**; error SQL = NO-GO.
- El codi obté el **GET_LOCK d'inscripció** existent, obté el **GET_LOCK de DS_ORDER** compartit amb callback/worker abans de la transacció, bloqueja `enrollment_payment_flow_lock` i files relacionades amb `FOR UPDATE`.
- Dins la mateixa transacció que crea la nova intenció, afegeix una prova en `redsys_verified_intent_retirement` amb `VERIFIED_BY=sif:uc014:signed-ko-v1`, `BANK_REFERENCE=REDSYS_SIGNED_KO:<DS_ORDER>` i el `BANK_EVIDENCE_SHA256` del callback immutable; canvia l'intent vell a `CANCELLED` i allibera el vincle de l'operació comercial. Els registres de notificació i prova signada **no es modifiquen ni s'esborren**.
- La verificació de les proves d'aquest tipus es repeteix **a cada checkout següent**, junt amb les comprovacions de cobrament, retorn tardà, cobertura fiscal i saldo. La retirada manual d'un intent expirat sense callback manté la comprovació original que els cinc orígens són buits i que la verificació bancària és posterior a l'expiració.
- Si falla qualsevol comprovació, es reverteix tota la transacció; no s'emet ni factura, ni cobrament, ni correu, ni registre AEAT, i no es canvia la destinació de Redsys.

## Alternatives descartades

No eliminar `redsys_notifications`, ni `redsys_signed_callback_evidence`, ni les cookies per eliminar el bloqueig del banc. No posar `STATUS=PENDING` a un intent KO, no reutilitzar `DS_ORDER`, no donar per fallit un ordre només per l'URL de retorn, ni desbloquejar per TTL sense conciliació bancària. No prendre una acceptació HTTP 200 del TPV com a cobrament confirmat.

## Evidència i portes de validació

- Test pur de congruència: `php sif/tests/run-uc014-signed-ko-retry-pure.php` (autorització, 9754, 0400/0900, identitats/amount i contradiccions).
- **Pendent MySQL 8 real:** KO coherent → nova ordre; KO amb pagament/claim/queue → bloqueig; callback signat tardà mentre es renova; dos reintents simultanis; fraccions; invoice-before-payment; fallades SQL/PDO silent; rollback si falla creació del successor.
- **Pendent HTTP a PAY-DEV:** error bancari amb callback signat, nova confirmació fiscal i reintent, retorna a Redsys amb `DS_ORDER` nou; no apareixen cobrament/AEAT/worker/mail en l'intent KO.
- **Pendent:** comprovar l'esquema real de les cinc fonts i `redsys_verified_intent_retirement` a `sif_dev`, estat de claus HMAC i autenticació 3DS2. Cap canvi a PRO/PRE, flags, migracions ni correus sense aprovació de desplegament.

**Referència externa:** Redsys, documentació de codis `Ds_Response` i `SIS0754/9754`. L'error del navegador, sense notificació signada final, continua necessitant diagnòstic i conciliació; no es pot classificar com a KO signat des del client.
