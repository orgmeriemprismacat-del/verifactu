# UC-006 — Enllaç nou de pagament del deute del curs original després de baixa

**Data:** 12/10/2026 · **PR:** #747 (DRAFT) · **Estat:** codi candidat, flags OFF, cap desplegament ni E2E acreditat.

## Regla funcional aprovada

El deute que continua pendent després d'una baixa pertany a la mateixa inscripció i curs originals. Invalidar l'enllaç antic no anul·la deute, factures ni els cobraments confirmats. Per cobrar-lo cal un **nou enllaç independent**, sense reactivar acadèmicament la matrícula, amb pagador declarat al PAY i confirmació de les dades fiscals abans del TPV.

## Circuit tècnic preparat

1. Intranet recupera la inscripció original; el SIF exigeix `DATA_BAIXA`, un link antic bloquejat per motiu `WITHDRAWAL`, una sola factura original F1 emesa sense rectificatives, i reconcilia quanties exactes amb cobrament i fons. Import WEB `PAGAMENT` i ledger SIF han de quadrar.
2. SIF prepara l'expedient amb SHA-256 de matrícula, curs, data de baixa, factura, import, cobraments previs i lots. Inicialment `PREPARED_NOT_PAYABLE`, amb idempotència per inscripció.
3. Gestió financera autenticada, amb rol i confirmació explícita, pot **publicar** un token aleatori de 256 bits, guardat únicament com a SHA-256 i amb caducitat de 30 minuts; estat `LINK_ISSUED`. L'enllaç nou apunta a `https://pay-dev.prisma.cat/deute-baixa?token=...` o PAY-TEST. No reutilitza `DS_ORDER` ni la URL antiga. El token es mostra una sola vegada per copiar-lo. *No s'envia cap email automàtic.*
4. PAY rep el token al servidor, el desa en una sessió HttpOnly/Secure/SameSite i redirigeix a la URL neta abans de renderitzar dades personals. SIF signat retorna factura original i destinatari fiscal ja emès.
5. La pàgina **confirma les dades de facturació existents** i recull el nom/document del **pagador real que inicia el pagament**. Si cal canviar destinatari fiscal, no es pot fer des del checkout d'una F1 emesa; cal tractament fiscal separat abans de cobrar.
6. El POST exigeix sessió, CSRF, mateix origen, empremta de dades fiscals i relectura del saldo sota locks SIF. Crea `WITHDRAWN_COURSE_DEBT` amb `DS_ORDER` nou i intenció Redsys immutable; reintents sense callback només reutilitzen exactament la mateixa ordre si pagador/fiscalitat/import/terminal coincideixen. Si ja hi ha callback o CHARGE, no torna a presentar la mateixa ordre.
7. Redsys comunica la resposta signada a `/api/redsys/callback.php`. El dispatcher selecciona `RedsysWithdrawnDebtSettlementHandler`, separat del worker ordinari CURS.
8. El worker, sota una única transacció SIF, comprova signatura, DS_ORDER, intenció, dades fiscals i saldo, i crea **un CHARGE + una assignació de cobrament a la factura F1 existent + un lot EXTERNAL_ALLOCATION** de la inscripció original; marca l'expedient `SETTLED`. **No emet cap factura nova i no reactiva la inscripció.**
9. El wrapper posterior al commit executa `WithdrawnDebtLegacyPaymentSyncService`: comprova factura F1 no rectificada, CHARGE, assignacions i tots els lots; només actualitza `inscripcions.PAGAMENT` a WEB sota transacció, conservant `DATA_BAIXA`, `INSC CURS` i curs original. Si falla WEB, el worker reintenta aquesta projecció, però el SIF reutilitza l'únic pagament confirmat.

## Seguretat i límits

- `SIF_WITHDRAWAL_DEBT_AUTHORIZATION_ENABLED`, `SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED`, `SIF_WITHDRAWAL_DEBT_PUBLIC_ENABLED` i `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED`: OFF per defecte; restringits a DEV/TEST i amb `SIF_PAYMENT_LINK_REVOCATION_ENABLED=1`.
- Dependències: migracions `000010`, `000011`, `000012` i `000013`; entorns WEB/SIF/Intranet, secrets HMAC, Redsys TEST, SSL i manifest FTP complet.
- Situacions NO cobertes: més d'una factura, factura rectificada, baixa amb compensació/refund/trasllat/crèdit, grup compartit, pagador traspassat a escola, dades econòmiques històriques no conciliades, callback ambigu, falta d'atribució del pagament. Tot això ha de resultar en 409/REVIEW i NO-GO; no eliminar guards.
- L'enllaç i el token són **autorització per intentar cobrar**, no prova de pagament. El retorn de navegador no es considera confirmació. Un callback tardà després d'anul·lació, expiració o REVIEW queda a conciliació/incidència.
- La política comercial i la factura original s'han de considerar correctes: que hi hagi `DATA_BAIXA` no genera deute per si sol.
- Les operacions poden implicar dues BDs; el SIF és la font fiscal. La projecció WEB és post-commit i reintentable, no transacció distribuïda.

## Criteris d'acceptació E2E pendents

- Baixa original, F1 de 180 €, primer CHARGE de 80 € completament atribuït; nou enllaç 100 €, confirmació fiscal, Redsys, webhook, un CHARGE, un lot, WEB PAGAMENT 180 € sense alterar estat acadèmic.
- Baixa amb 0,50 € pendent i rebuts històrics, sense arrodoniment ni fals negatiu.
- Dos clics/POST concurrents no creen dos `DS_ORDER`; reintents sense notificació reutilitzen la mateixa intenció i pagador; callback previ impedeix re-presentació.
- Repetir el worker després de caiguda abans/després de commit, o abans/després de projecció WEB: no duplica F1/CHARGE/fons.
- Callback bancari tardà en intent cancel·lat/expirat: REVIEW i conciliació, no alta automàtica.
- Rectificació, refund, credit, canvi de curs, persona→escola, falta de lot/assignació, pagament WEB diferent de SIF, matrícula no donada de baixa, rol incorrecte, CSRF, token robat/expirat, HMAC incorrecte, import alterat: bloqueig segur.
- Evidència PHP lint, validació MySQL 8 (dues connexions), treball Redsys TEST, navegador, FTP/DocumentRoot privat, lectura de base i workers, ruta/callback, proves AEAT si escauen.

## Estat real

**Tot el circuit té peces de codi a la PR #747, però no disposa de proves PHP/MySQL/FTP/Redsys E2E acreditades.** No s'ha activat cap flag ni migració, no s'ha pujat als entorns ni es pot comunicar que funcioni en producció. La PR va per darrere de main i no s'ha fusionat. L'enllaç és exclusivament candidat DEV/TEST fins verificar totes les barreres.

**Traçabilitat:** [PR #747](https://github.com/orgmeriemprismacat-del/verifactu/pull/747), [issue #741](https://github.com/orgmeriemprismacat-del/verifactu/issues/741), [E2E #702](https://github.com/orgmeriemprismacat-del/verifactu/issues/702), [confirmació fiscal #743](https://github.com/orgmeriemprismacat-del/verifactu/pull/743), decisions a `00-control/01-governanca/DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01.md`.

## Continuació: anul·lació del nou enllaç i concurrència

**Codi preparat a #747 (NO desplegat):** a més de revocar l'`IDPAG` antic, la secretaria pot cancel·lar la **nova** autorització `withdrawn_course_debt_authorization` pel seu UUID, amb identitat de matrícula original i actor financer signat. La nova acció `cancel_link` és exclusiva d'Intranet i exigeix sessió, mateix origen, CSRF específic, rol financer i confirmació expressa.

- `LINK_ISSUED` sense intenció bancària: es marca `CANCELLED`; el token aleatori anterior deixa de donar accés a PAY.
- `REDSYS_PENDING` **sense cap notificació ni cobrament**: sota lock de matrícula/autorització/intenció es marca `redsys_payment_intent.STATUS='CANCELLED'` i es registra `redsys_payment_intent_revocation` amb motiu `ADMIN_INVALIDATION`. L'autorització passa també a `CANCELLED`.
- Les dues variants creen un registre immutable a `withdrawn_course_debt_link_cancellation` (migració **000014**), amb actor i data. Idempotència només per la mateixa identitat d'actor i motiu, sense un segon intent.
- **Si Redsys ja ha notificat, existeix un CHARGE, l'intent està en REVIEW o l'expedient està SETTLED:** retorn 409 i conciliació; mai es canvia retrospectivament un cobrament confirmat. Callback tardà després de `CANCELLED` passa al circuit REVIEW i incidències.
- Un enllaç ja cancel·lat no reapareix en recarregar PAY. La pantalla d'Intranet buida l'URL mostrada després d'una cancel·lació confirmada.

**Límit comercial:** la cancel·lació no traspassa automàticament un pendent a una escola ni crea una altra F1 o `CHARGE`. L'operació PARTICULARS→ESCOLA continua pendent de transacció de grup amb fiscalitat reconciliada.

**Correcció de coherència fiscal:** `WithdrawalDebtEligibilityPolicy` comprova ara els mateixos detalls de línies/descomptes que `CourseEnrollmentFundAllocationService`: línia de producte sense descompte incorporat i ajustaments amb `IMPORT_BASE=0.00` i `DESC_IMPORT` equivalent al descompte. Dues regressions pures específiques escrites.

**Proves pendents:** cinc mètodes pures de política de cancel·lació escrits, sense execució MySQL/HTTP/E2E; carrera entre cancel·lació i callback real, confirmació fiscal obsoleta, caducitat i recuperació són NO-GO fins obtenir evidència. La branca no està fusionada ni desplegada.
