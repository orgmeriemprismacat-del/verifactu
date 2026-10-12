# UC-006 — Preparació del deute del curs d'una inscripció donada de baixa

> **ACTUALITZACIÓ DE IMPLEMENTACIÓ (12/10/2026):** aquesta fitxa descriu l'etapa inicial `PREPARED_NOT_PAYABLE`. La PR #747 ara conté també **codi candidat** de nova URL PAY, confirmació fiscal i worker Redsys sobre la F1 existent. Cap flag activat ni prova MySQL/FTP/E2E acreditada; segueix **NO-GO**. Vegeu [fitxa completa actual](2026-10-12-deute-baixa-redsys-cobrament.md).

**Data:** 2026-10-12 · **Implementació candidata:** PR #747 · **Estat:** DRAFT, només DEV/TEST, NO-GO PRE/PROD.

## Regla aprovada

El deute econòmic que continuï pendent després d'una baixa pertany al **mateix curs i inscripció original**. No s'ha de reactivar acadèmicament aquella inscripció ni crear-ne una de fictícia. La URL vella, ja bloquejada, no es pot tornar a utilitzar. Ni `A_PAGAR - PAGAMENT` de WEB ni la mera condició de baixa acrediten per si sols l'import fiscal exigible.

## Què prepara aquesta continuació

- `WithdrawalDebtEligibilityService`: dins d'una transacció SIF i amb lock de la matrícula original, llegeix WEB sense filtre de matrícula activa, comprova `DATA_BAIXA`, `IDPAG` i registre de revocació per `WITHDRAWAL`. Llegeix factures `ORIGIN` de la mateixa inscripció, línies, assignacions, lots de fons, crèdits i intents Redsys pendents o en revisió.
- `WithdrawalDebtEligibilityPolicy`: càlcul **exacte en cèntims** d'una única factura F1 sèrie A `ISSUED`, sense cap rectificativa vinculada. Exigeix una línia positiva del curs original i només ajustaments negatius verificables; `SUM(línies)=TOTAL`; els `CHARGE CONFIRMED` anteriors han de quadrar cadascun amb els seus `payment_allocation` i `enrollment_fund_movement`. Si hi ha refund, compensació, trasllat, reversió, crèdit, altra factura compartida, pagament sense assignació, errors o intents pendents, retorna **409**, no inventa un saldo.
- La previsualització genera una empremta SHA-256 que inclou inscripció, curs acadèmic, data de baixa, factura, saldo i totes les atribucions positives confirmades. Un canvi material invalida la confirmació.
- `WithdrawalDebtAuthorizationService`: amb relectura i revalidació sota lock, persisteix una autorització interna amb identitat UUID, import exacte i fingerprint. Només pot haver-hi un expedient `PREPARED_NOT_PAYABLE` per inscripció original. Mateixa proposta repetida es retorna idempotentment; divergències exigeixen revisió.
- Nova taula `withdrawn_course_debt_authorization` a migració `2026_10_12_000012`, sense modificar inscripcions, factures, pagaments o lots.
- Endpoint intern `POST /api/withdrawn-course-debt/manage.php`, HMAC, actor de gestió amb rol financer explícit; accions `preview` i `prepare`. Sense rol `PAYMENT_CHANNEL`. Flags `SIF_PAYMENT_LINK_REVOCATION_ENABLED` i `SIF_WITHDRAWAL_DEBT_AUTHORIZATION_ENABLED`, tots dos OFF per defecte.
- Client signat i servei d'Intranet, AJAX amb sessió/origen/CSRF i secció de pantalla per veure el deute original i **preparar l'expedient**, mostrant clarament que encara no es pot cobrar.

## Limitació fiscal deliberada

Aquesta primera variant **només prepara expedients d'una factura original no rectificada**, totalment atribuïda a una inscripció. No cobreix automàticament baixes amb rectificatives, devolucions, compensacions, transferències de fons, crèdits, factures compartides, múltiples factures o historic no conciliat. Tampoc no crea una nova obligació fiscal: només llegeix una factura que ja existeix.

**`PREPARED_NOT_PAYABLE` no és un enllaç de pagament.** No existeix token bearer públic, nova intenció Redsys, `DS_ORDER`, ús del TPV, worker de liquidació ni `CHARGE`. No es pot enviar a un alumne com si fos un enllaç cobrable. Per convertir-lo en cobrable cal una futura implementació que:
1. confirmi dades de facturació (decisió #713);
2. construeixi un nou token amb versió pròpia i no reutilitzi l'IDPAG antic com a credencial;
3. revisi de nou la família fiscal, el deute i els intents sota els locks SIF;
4. enregistri Redsys, callback signat, un CHARGE, assignació de factura i lot de fons, sense emetre una F1 duplicada;
5. reconcilï WEB després del commit i permeti REVIEW de callbacks tardans.

Si una baixa amb una rectificativa deixa deute fiscalment exigible, cal un conciliador específic de la **família fiscal vigent**, no eliminar els guards.

## Separació del cas GRUP → escola

L'escola que assumeix el pendent necessita una decisió/operació **atòmica sobre el grup**; conservar pagaments individuals confirmats, invalidar conjuntament autoritzacions individuals i revisar factures prèvies i el destinatari fiscal. `PAYER_TRANSFER` individual continua retornant 409. Aquesta proposta de deute de baixa no canvia el responsable de pagament.

## Estat de proves

- Proves pures per `WithdrawalDebtEligibilityPolicy` **escrites** amb escenaris 80/180, 180/180, falta de revocació, baixa absent, rectificativa, grup, refund, transferència, compensació, manca de lot, crèdit i import amb decimals incorrectes.
- **Sense execució de PHP/MySQL/FTP/E2E acreditada** en aquesta continuació. L'emissió del document de l'expedient no acredita cobrament, conformitat fiscal, factura, AEAT ni idempotència de Redsys.
- Migració encara NO executada a `sif_dev` o `sif_test`; dependències WEB/Intranet de DEV/TEST encara requereixen verificació física.

**Enllaços:** [PR #747](https://github.com/orgmeriemprismacat-del/verifactu/pull/747), [issue #741](https://github.com/orgmeriemprismacat-del/verifactu/issues/741), [E2E #702](https://github.com/orgmeriemprismacat-del/verifactu/issues/702), decisió `DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01`.
