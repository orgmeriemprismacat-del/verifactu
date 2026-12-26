# DEC-INTRA-FAC001-UX-PARITAT-2026-12-25-01 — Analitzador TPV: ús i paritat històrica

**Acord exprés de Meriem, 25/12/2026:** implementar les millores de l'analitzador, revisar paritat amb l'original i integrar amb main mantenint mode transitori, cap flag activat.

## Contracte i comportament

- 25 registres per defecte amb selector 25/50/100, capçalera fixa dins la taula amb scroll, rang i pàgina, cerca local sense accents per comanda/titular/concepte. Recomptes del fitxer clicables per estat del SIF/lectura o GESTIÓ, filtres combinables via selectors, accés a incidències i neteja. Tots els registres es mantenen consultables, inclosos ignorats i mal formats. No es dispara cap petició per filtrar.
- L'original cercava autoritzacions i devolucions autoritzades, coincidència a factures per data, comanda, tipus i import amb signe; si no trobava coincidència, cercava titular/data/import/tipus amb comanda buida. Mostrava operacions absents i enllaçava alumne o factures. Vista No localitzat a GESTIÓ i enllaços de consulta actuals restaurats (alumne #/document i factura #/dni/document), sense habilitar cap escriptura; les ACL de destinació continuen vigents.
- La font històrica és ConnexioGestio, gestio_dev.factures a DEV. El fallback permet num_comanda NULL o 0 (enter històric), només sense candidat per comanda, i manté data, import, tipus i titular; les coincidències múltiples, data discrepant o import discrepant no es consideren absències. No reprodueix l'excepció personal codificada de l'original, la conversió de titular a enter, ni el log TXT sense estructura. Els candidats no autoritzen emetre.
- Diferència intencionada: el lector modern classifica errors/ignorats, no infereix pagaments del CSV, i informa discrepàncies i possibles duplicats; no restaura el circuit antic de pagaments. El cas de crear factura manual conserva la condició explícita existent, els seus guards i el procés independent.
- ANALYZE és consulta CSV/GESTIÓ. RECONCILE és opt-in amb confirmació i guarda de permisos, intenta concordar totes les files PARSED (independentment del filtre) contra les evidències i registres del SIF; desa diagnòstic de conciliació (reconciliation_run i reconciliation_item, traça i control de petició intern), amb estats MATCHED/PENDING/CONFLICT/MISSING_SOURCE. No crea cobraments, assignacions, factures, devolucions ni registres fiscals AEAT; tampoc actualitza factures històriques. El resultat no substitueix verificació del moviment. Reintents de la mateixa anàlisi mantenen la clau d'idempotència existent.
- No s'altera el contracte del backend de conciliació, ni les ACL, CSRF, HMAC, configuració, flags, DDL, secrets o escriptors. Cap desplegament.

## Evidència i límits

PASS Node: sintaxi JS i tpv-analyzer-shell.test.cjs, incloent lectura GESTIÓ, fallback SQL estàtic, paginació, cerca, filtres, incidències, enllaços, gate OFF i conciliació simulada de totes les files malgrat filtres. QA real de PHP/MySQL/HTTP/visual i CSV Redsys real pendent de l'entorn; no és autorització de release.

**Actualització 25/12/2026:** la presentació amb filtres tècnics separats o taula de dotze columnes queda SUPERADA PER [DEC-INTRA-FAC001-UX-OPERATIVA-2026-12-25-01](./DEC-INTRA-FAC001-UX-OPERATIVA-2026-12-25-01.md). Es mantenen la resta de decisions vigents, tenint en compte la inspecció de només lectura posterior.
