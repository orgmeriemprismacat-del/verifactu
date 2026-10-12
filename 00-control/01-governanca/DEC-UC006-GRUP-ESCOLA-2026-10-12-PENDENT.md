# DEC-UC006-GRUP-ESCOLA-2026-10-12 — PENDENT D'AUTORITZACIÓ

Estat: **DECISIÓ PARCIAL** (contracte econòmic ja acordat; autoritat i circuit fiscal encara pendents). Vincle: #679, #702, #741, #747.

## Contracte vigent que s'ha de preservar

1. El canvi de pagador **PARTICULARS → ESCOLA** assumeix només el **pendent real** de cadascuna de les inscripcions seleccionades, calculat en SIF sota locks. No torna a generar cap cobrament històric ni reassigna la titularitat dels diners que ja havien pagat els particulars.
2. En una baixa, el deute exigible roman a la inscripció/curs originals, no a una matrícula fictícia. Baixa, enllaç, deute i destinació fiscal són estats independents.
3. Les autoritzacions PAY individuals afectades s'han de revocar del costat servidor; els callbacks signats tardans entren en conciliació/REVIEW i no creen noves F1/CHARGE automàtiques.
4. **Canviar qui paga no canvia necessàriament qui figura a la factura**. Factura emesa a particular: revisar la correcció fiscal abans de facturar a l'escola; no esborrar ni reescriure F1 anteriors.
5. Pagament nou: un CHARGE per rebut confirmat, N payment_allocation, lots per ID_INSC, ordre d'inscripció, idempotència i projecció WEB només després de commit i quadratura integral.
6. Confirmació de dades de facturació abans del TPV (#713/#743). Canvi de pagador, versió o import invalida confirmacions i intents anteriors.

## Aspectes **NO decidits** (no inferir del rol del navegador)

- Rol facultat per aprovar l'assumpció escolar, prova documental d'acceptació, abast (deute complet o part específica) i moment d'efecte.
- Destinatari fiscal de cada fracció en els casos amb F1 particulars, rectificatives, exempció i cobrament previ.
- Origen SIF autoritatiu del saldo **després de** compensacions, devolucions i canvis. Cal un reconciliador de família completa; WEB.inscripcions.PAGAMENT no és el ledger.

## Estat tècnic

La política `GroupSchoolPayerTakeoverPolicy` només prepara un **snapshot fail-closed**, no canvia pagadors ni factura, no revoca enllaços i no dona cap autorització PAY. Les etiquetes `scope_locked`, `full_family_reconciled` i `link_intents_locked` són **precondicions de confiança que només pot establir un backend SIF** després de llegir de BD; la política pura no les acredita per ella mateixa.

La PR #747, separada i encara DRAFT, aporta revocació i nou pagament per baixa; abans de l'operació escola cal reconciliar-la amb main. **NO-GO PAY/PRE/PROD** fins a implementació completa, proves i aprovació explícita. No usar aquest fitxer com a autorització fiscal.
