# DEC-SIF-FAC001-RECUPERACIO-TPV-HISTORIC-2026-12-27-01

**ACORDADA per Meriem, 27/12/2026:** preparar SQL o codi de recuperació de cobraments TPV històrics aptes que consten a GESTIÓ i no al SIF, sense duplicar cobraments ni factures, mantenint mode transitori. No autoritza l'execució ni l'extensió a PROD.

## Implementació i abast

S'adopta un importador privat CLI PAY-DEV, en lloc d'INSERT SQL directes: reusa PaymentService, PaymentActionGateway, auditoria i reserva de rebut DS_ORDER. L'analitzador continua de només lectura; no s'incorpora cap botó ni flag. El resum aportat és 1.519 candidats (130.148,52 EUR), 4 comandes repetides (240 EUR) i 335 factures rectificades (28.562 EUR). Es tracta com a sostre, no com a autorització per importar totes les files sense verificació. Es deixa fora tota ambigüitat, registre fiscal, moviment/assignació/rebut preexistent o evidència TPV pendent de tractar pel propietari corresponent.

En cas d'èxit: CHARGE REDSYS amb SOURCE_CHANNEL MIGRATION, data original, idempotència estable per font i comanda, assignació a la factura HISTORICAL/NO_VERIFACTU existent; sense emetre ni tornar a facturar, sense fabricar callbacks o evidència signada, ni enviar AEAT o correus. L'estat econòmic es recalcula per l'owner canònic; les dades fiscals i data de pagament existent es preserven.

**Estat:** implementat en branca; proves PHP WASM de sintaxi i pla pur locals PASS; MySQL/hosting, permisos, recompte DEV real, execució i desplegament NV. No GO de PROD. Cap canvi de runtime-secrets ni activació de flags. Vegeu [runbook](../../documentacio/07-operacio-i-desplegaments/FAC001-RECUPERACIO-TPV-HISTORIC-DEV-2026-12-27.md).
