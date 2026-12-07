# UC-023 · Muntatge selectiu de la pantalla «Passar pagaments» d'Intranet

**Data:** 24/10/2026. **Abast:** composició del formulari prèviament desenvolupat a l'entrada canònica d'UC-002, sense obrir cap acció fiscal o bancària.

## Implementació
- `intranet/alumnes-pagaments.php`: es preserva íntegra la resposta **503 incondicional abans de la sessió i de qualsevol include**. En el codi posterior, la pàgina autenticada inclou el panell UC-023 només si el gate específic ho permet.
- `intranet/Uc023PassarPagamentsPageIntegration.php`: dos bloquejos independents, `SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED=1` i `SIF_ENV` development/test/preproduction; revalida **rol d'edició** amb `Uc002PaymentAccess::open(true)` i només llegeix el fragment fix de templates sota el root Intranet. Permís denegat o fragment absent → no es mostra res.
- `intranet/js/uc023-passar-pagaments-page-mount.js`: inicialitza el JS `passar-pagaments-uc023-form.js` ja canònic; si falta, amaga el panell. Sense `fetch`, cap servidor destinatari, submit, CHARGE ni F1.
- La pantalla disposa de TPV/BBVA/Caixa, referència amb ajuda, confirmació humana del banc, modes fiscals original/entitat/nova i confirmació visual, però **no pot registrar ni acceptar un cobrament o confirmar un receptor fiscal**. Així no es presenta una declaració de navegador com a fet bancari o fiscal.
- Regressió sense BD `intranet/tests/uc023-passar-pagaments-page-composition-test.php` preparada per provar OFF, origen del fragment, barrera 503, ACL/flags i absència de submissió; no executada en aquesta integració.

## Queda fora d'aquest tall
La consulta real d'entitats del servidor, la selecció d'un receptor fiscal confirmat per SIF, la vinculació amb l'operació comercial congelada, el POST intern HMAC `human-bank-review.php` (encara hard-503), el `ManualFirstFractionApprovedSettlement` i la recuperació TPV són parts del circuit conjunt a tancar amb #1233/#1238 i UC-002/047/058. No assumir que aquesta composició staged n'acredita la completitud ni fer un segon escriptor monetari.

**Estat:** codi de pantalla compost després de merge, però **no obert, no provat HTTP/MySQL, no desplegat**. No modificar `503/410`, DDL, SMTP, FTP, flags, fiscalitat, AEAT o banc real. Tests d'entorn ajornats per acord [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). Decisió conjunta vigent `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01`.
