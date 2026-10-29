# EXEC-UC011-COBRAMENT-UNKNOWN-2026-10-29-05 — Cap cobrament inferit

**Motiu:** requisit vigent UC-011: no inventar cobraments, devolucions o deutes amb dades històriques. No és una aprovació fiscal nova ni un GO de migració.

**Criteri tècnic:** una factura HISTORICAL/NO_VERIFACTU/MIGRACIO s'importa amb ESTAT_COBRAMENT=UNKNOWN, sense canviar el valor documental DATA_PAGAMENT. Només un procés econòmic canònic amb evidència bancària/comptable pot acreditar posteriorment moviments i assignacions; mai el simple SOURCE_CHANNEL=MIGRACIO.

**Contrast:** 63.977 factures SIF del dump 28/10, de les quals 12.056 PAID amb un CHARGE REDSYS CONFIRMED migrat i assignació exacta; 51.921 UNKNOWN sense assignació. Tots els moviments tenen DS_ORDER i IDPAG, però no PROVIDER_REF ni REFERENCIA_BANCARIA. Coherència interna comprovada, evidència externa NO ACREDITADA.

**Implementació:** builder/repo rebutgen PAID/PARTIAL/REFUNDED etc amb 422 abans de SQL i conserven SOURCE_ID/UUID idempotents. Els PAID ja importats no es reescriuen. Tests nous versionats no executats en checkout MySQL complet. Alternatives rebutjades: inferir PAID de data_pagament o PAGAMENT de la matrícula, crear CHARGE artificial, corregir estats existents amb UPDATE cec.

**Traça:** PR #870, dossier documentacio/04-casos-us/UC-011/15-no-inferir-cobraments-i-conflictes-aeat-2026-10-29.md. PR #1410 propietària de DDL, ledger i backfill. Import real, AEAT, merge i desplegament NO AUTORITZATS.
