# DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01

**Estat de la decisió:** APROVADA per la responsable el 12/10/2026.  
**Estat tècnic:** candidat parcial a PR #747, sense activació, cap E2E ni desplegament.

## Decisió funcional confirmada

«El curs que té pendent en el qual s'ha donat de baixa». Si queda un deute econòmic després de la baixa, la seva relació d'origen és **l'ID de la inscripció i el curs originals** dels quals la persona s'ha donat de baixa. No ha d'existir cap inscripció nova o activa només per cobrar-lo. Una baixa acadèmica o l'anul·lació d'un enllaç no extingeixen automàticament un deute legítim; el seu import exigible es determina després de les correccions i moviments econòmics/fiscals corresponents.

Una URL o intenció de pagament és una **autorització de cobrament**, separada de:
- inscripció/curs originals;
- obligació i pendent econòmic;
- pagador responsable de satisfer el pendent;
- destinatari fiscal de la factura;
- titularitat original dels diners ja ingressats.

Bloquejar una URL no cancel·la factura, deute ni pagament real. El cobrament i les rectificatives antics són immutables i conserven les seves relacions.

## Altres casos confirmats

**Canvi de curs:** invalidar autorització associada a la inscripció d'origen; el curs destí només pot cobrar la cobertura que efectivament li pertoqui per traça econòmica, no per copiar el saldo.

**Baixa:** es conserva l'obligació pendent del curs d'origen fins que el ledger determini 0 o una altra situació econòmica; l'enllaç antic no es reactiva. Si hi ha dret a devolució, no generar CHARGE nou.

**GRUP persones → escola:** quan una escola assumeix el saldo encara pendent, els antics enllaços individuals afectats deixen d'autoritzar càrrecs; preservar els pagaments individuals fets, reconciliar cada import i evitar dues persones obligades simultàniament pel mateix import. Canviar el pagador no converteix automàticament l'escola en destinatari fiscal de factures ja emeses. L'assumpció formal i correccions de factura continuen pendents de la seva implementació específica.

**Pagament compartit:** aplicar l'ordre real d'inscripció acordat a DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01; no confondre ordre de cobrament i ordre d'inscripció. Verificar que l'ID numèric utilitzat provisionalment a #711 coincideix amb l'ordre funcional.

## Regles de seguretat de la implementació

- Requerir actor autenticat i rol de gestió amb autorització explícita al SIF; el client del navegador no tria actor o pagador.
- Bloquejar la font de l'enllaç `CURS/USOC_ALUMNE + ID_INSC + IDPAG` fins i tot sense `UUID_INTENT`, i cancel·lar només els intents encara `PENDING` sense resultat bancari.
- Mantenir `DS_ORDER` antic no reutilitzable i verificar el bloqueig abans de crear-ne cap altre.
- Un callback signat que arriba després d'invalidar l'intent s'ha de registrar com a `REVIEW`, no ignorar ni convertir automàticament en factura/cobrament nou.
- No generar enllaç substitutiu sense una obligació vigent, un responsable autoritzat, una decisió de facturació coherent i una autorització nova amb versió pròpia.
- El pas de confirmació de dades fiscals anterior al TPV és una decisió diferent (DEC-PAY-BILLING-CONFIRM-2026-10-12-01). Cap enllaç nou pot ometre aquesta confirmació quan s'implementi.

## Distinció entre fet, codi i pendent

**FET:** la regla de deute del curs de baixa està acordada. Existeixen registres de matrícula a WEB i moviment econòmic a SIF; `A_PAGAR - PAGAMENT` no és prova del pendent real després de rectificatives o canvis.

**CODI EN BRANCA:** #747 prepara bloqueig d'origen, revocació d'intents, connector signat backend Intranet/SIF i guarda de checkout CURS. El read-only de dades econòmiques de la matrícula d'origen usa el SIF existent.

**CODI ADDICIONAL EN BRANCA:** controlador AJAX `intranet/ajax/facturacio/sifBloquejarEnllacPagament.php` amb sessió, permís d'edició, origen i CSRF propi (`csrf_sif_link_admin`); pantalla administrativa `intranet/facturacio-sif-bloquejar-enllac.php` i recursos locals JS/CSS amb previsualització i confirmació expressa, sense cobrament; `DATA_BAIXA` registrada exigida per motiu `WITHDRAWAL`. L'anul·lació per curs afecta els intents CURS/USOC de la mateixa inscripció i IDPAG. **ENCARA PENDENT:** desplegar i validar la pantalla/endpoint en Intranet DEV, comprovació completa dels enllaços antics a totes les pàgines WEB abans del TPV, nova autorització per deute després de baixa, assumpció atòmica del grup per escola, comprovació fiscal, proves reals, migracions i desplegament.

**NO-GO:** sense MySQL 8, concurrència i callback tardà verificats no activar PRE/PROD ni marcar el circuit complet.

Enllaços: [PR #747](https://github.com/orgmeriemprismacat-del/verifactu/pull/747), [issue #741](https://github.com/orgmeriemprismacat-del/verifactu/issues/741), [issue #702](https://github.com/orgmeriemprismacat-del/verifactu/issues/702), [PR #713](https://github.com/orgmeriemprismacat-del/verifactu/pull/713).

## Continuació: expedient del deute del curs original (preparat, no cobrable)

**Sense decisió comercial nova:** es manté la regla aprovada que el pendent d'una baixa és el del curs/inscripció originals. L'enllaç anul·lat no s'ha de reactivar.

**IMPLEMENTACIÓ PARCIAL EN BRANCA #747:** `WithdrawalDebtEligibilityPolicy`, `WithdrawalDebtEligibilityService`, `WithdrawalDebtAuthorizationService`, taula `withdrawn_course_debt_authorization` (migració `2026_10_12_000012`), API interna signada `/api/withdrawn-course-debt/manage.php`, adaptador d'Intranet i formulari de previsualització i preparació. Les comprovacions es fan contra les factures i el ledger SIF, no amb `A_PAGAR-PAGAMENT`, amb cèntims exactes, empremta immutable i un únic expedient preparat per inscripció.

**NO confondre amb nova URL de pagament:** `PREPARED_NOT_PAYABLE` no crea token bearer, `DS_ORDER`, Redsys, factura ni `CHARGE`. La variant només admet una factura F1 original no rectificada i sense moviments transformadors; família fiscal complexa o desquadrada => 409. L'actor de la Intranet no pot usar-ho per traspassar pagador a escola. El nou checkout amb confirmació de dades fiscals, worker idempotent, distribució dels fons i callback real **PENDENTS**; PRE/PROD NO-GO i sense migració ni proves MySQL executades.

[Fitxa d'implementació i criteris d'acceptació](../../documentacio/04-casos-us/UC-006/2026-10-12-deute-baixa-autoritzacio-no-cobrable.md).

## Implementació complementària — invalidar també el nou link del curs de baixa

**No és una decisió comercial nova:** segueix vigent que el deute subsistent és del curs original de la baixa i que cancel·lar una autorització de cobrament no esborra factura, saldo ni cap import rebut.

**REGLA DE SEGURETAT APLICADA EN CODI A #747:** l'operador de facturació pot anul·lar també el **nou** enllaç específic `WITHDRAWN_COURSE_DEBT`. Si només existeix `LINK_ISSUED`, s'invalida l'URL; si ja existeix `REDSYS_PENDING` però no hi ha notificació ni cobrament, s'anul·len conjuntament l'autorització, la intenció Redsys i les seves auditories. Amb resultat bancari, REVIEW o SETTLED no es pot fer una anul·lació neta: cal conciliació.

**Traçabilitat immutabilitzada:** migració `2026_10_12_000014_add_withdrawn_debt_link_cancellation.sql`, actor autenticat, data, motiu ADMIN_INVALIDATION, referència a UUID_AUTH i, si escau, a UUID_INTENT. Mètode `WithdrawnDebtPaymentLinkService::cancel`, política `WithdrawnDebtLinkCancellationPolicy`, API signada d'Intranet i formulari amb confirmació. La confirmació no canvia mai DATA_BAIXA ni les assignacions econòmiques originals.

**Revisió de fidelitat fiscal:** el validador del saldo original comprova les mateixes restriccions de la línia positiva i els descomptes que l'assignador de fons; un deute que no es pogués assignar a la F1 no ha de produir un nou intent de pagament.

**ESTAT:** implementat només en la branca #747, amb proves pures escrites però no executades i migracions/desplegament E2E pendents; la PR està endarrerida respecte de main. NO-GO PRE/PROD. El trasllat automàtic de pagador a escola encara no està resolt.
