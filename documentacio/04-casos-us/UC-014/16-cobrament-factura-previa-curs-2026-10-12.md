> **CONTROL DE VIGÈNCIA (14/10/2026) — estat d'integració de candidata SUPERAT PER [PR #812](https://github.com/orgmeriemprismacat-del/verifactu/pull/812) i [Matriu canònica P1 WEB–PAY–SIF](../../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md).** El circuit CURS F1 preemesa/planner/projecció s'ha fusionat a main. Es conserven els requisits d'immutabilitat i els límits de la prova anterior; MySQL, E2E i possible conflicte de staging encara han de ser contrastats.

# UC-014 / UC-004 — Cobrar per PAY una factura CURS emesa abans del cobrament

Data: 12/10/2026. Tipus: correcció d'implementació d'una decisió **ja aprovada**, no una nova política fiscal.

Fonts: DEC-FRAC-2026-10-11-01; auditoria WPS-02 de PR #773; implementació de #743 (confirmació de dades de facturació) i circuit de cobrament de RedsysCourseSettlementHandler.

## Problema comprovat a main

UC-004 registra un claim a invoice_before_payment_coverage quan emet una F1 abans del pagament. RedsysCoursePaymentIntentService::lockAndAssertUnclaimed rebutjava aquest mateix claim amb un 409 abans de crear la intenció PAY, mentre que RedsysCourseSettlementHandler::selectReceiptPlan i PaymentService poden aplicar un CHARGE a una F1 existent sense generar-ne una altra.

Exemple: inscripció CURS amb contracte 100,00 EUR, factura F1 preexistent de 100,00 EUR, cap cobrament, PAY sol·licita 100,00 EUR. Abans de la correcció: 409; no hi havia DS_ORDER ni cobrament. Resultat esperat: un únic DS_ORDER, un CHARGE de 100,00 EUR atribuït a la F1 ja emesa, sense segon registre d'emissió.

## Contracte implementat en aquesta candidata

1. El checkout CURS normal conserva el lock transaccional d'inscripció compartit amb UC-004, la comprovació del deute SIF i la revocació d'enllaços. Es reemplaça **només en aquesta ruta** el veto indiscriminat del claim per una validació de cobertura.
2. Si no existeix claim UC-004 es conserva el circuit de facturació en el cobrament. Si existeix claim, cal exactament **una** factura original, F1 sèrie A ISSUED, marcada EMESA_ABANS_COBRAMENT=1, amb ordre fiscal vàlid, sense rectificativa i per l'import total del contracte original.
3. La factura ha de tenir una sola relació d'origen INSCRIPCIO a aquesta matrícula, una única línia positiva d'aquesta inscripció (més descomptes negatius explícits vàlids) i quadratura exacta en cèntims. No es poden convertir factures compartides PACK/GRUP en CURS.
4. Es comparen les dades del **destinatari fiscal ja emès** amb la pantalla de confirmació PAY. El pagador declarat pot ser una persona diferent. Una modificació real del destinatari d'una F1 emesa requereix circuit fiscal propi; no es reescriu la factura.
5. El total de les assignacions confirmades sobre aquesta factura ha de ser igual al saldo SIF conciliat per la inscripció. Reversals, efectes no confirmats, imports diferents, cobertura insuficient o múltiples claims => 409 abans de Redsys.
6. El snapshot immutable de la intenció incorpora payment.before_payment_invoice_uuid (nullable). Els reintents comparen la mateixa referència, a més de DS_ORDER, import, confirmació fiscal i estat original.
7. Després del callback signat, el worker torna a comprovar el claim i la factura i exigeix **una única assignació** a la mateixa UUID congelada per exactament l'import del rebut; new_invoice_amount ha de ser null. No es fabrica una segona F1 ni s'escull una factura alternativa.
8. Els manejadors especialitzats Alumne PrisMa/USOC mantenen els seus guards de cobertura; no s'habiliten per aquesta correcció sense reconciliar la seva ruta fiscal.

## Proves de regressió disponibles

Runner aïllat sense base de dades:

    php sif/tests/run-uc014-prior-invoice-no-db.php

Cobreix un pagament total, una fracció sobre F1, cap claim, destinatari diferent, factura compartida, rectificativa, ordre fiscal absent, import alterat, assignacions discordants o no confirmades, claims duplicats, assignació exacta al callback, intent de reemissió, substitució de F1 i canvis de claim entre preparació i callback.

**No compta com a E2E ni valida SQL real.** Els mocks només modelen les respostes esperades de PDO. Lint PHP, runner PHP real, MySQL 8, concurrència amb dues connexions, Redsys TEST, PDF/QR, AEAT, integració WEB→PAY i recuperació després de callback parcial continuen sent gates independents fins disposar d'evidències. No s'han executat migracions ni proves sobre dades reals.

## E2E mínim pendent de validar abans d'activació

- E01: F1 prèvia 100,00 / pendent 100,00 -> DS_ORDER -> callback correcte -> CHARGE 100,00 aplicat a l'UUID original, cap nova F1, relacions i fons coherents, projecció WEB.
- E02: F1 100,00 / primer cobrament 30,00 i després 70,00 -> dues claus externes, mateix UUID de factura, sense duplicat d'import.
- E03: Doble notificació/replay/redirecció PAY amb confirmació fiscal immutable -> recuperació del mateix efecte, cap nou cobrament/factura.
- E04: F1 compartida amb dues matrícules, rectificada, amb import erroni, amb pagament no confirmat o amb destinatari modificat -> bloqueig **abans** del TPV i cap side effect.
- E05: Emissió UC-004 i preparació PAY simultànies sota el mateix lock; callback contra rectificació/canvi de saldo simultani; dues sessions MySQL 8 i rollback.
- E06: USOC/Alumne PrisMa amb claim -> no bypass; una factura històrica UC-011 sense ordre de registre no es tracta com a nova F1.
- E07: Integració FTP DEV/TEST i navegació WEB→confirmació facturació→PAY→Redsys test→SIF; consultar logs/estats i conciliació, sense activar PRE/PROD.

## Estat d'aquesta proposta

Codi preparat en una branca **DRAFT / NO-GO PRE/PROD**. Revisió de seguretat, proves reals i conciliació de lock/transaccions al worker encara obligatòries. No moure saldo legacy ni alterar la factura original per forçar la prova. Referències: #773, #780, #713, #702, #747 i DEC-FRAC-2026-10-11-01.
