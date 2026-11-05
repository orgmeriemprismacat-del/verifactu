# EXEC-MIGRACIO-NOMES-SQL-2026-10-29-06

**Estat:** ACORDADA per instrucció expressa de la responsable el29/10/2026.
**Font:** «només uns SQL ara per crear taules, afegir camps que falten, canviar
camps, índexs i restriccions, sense migrar dades».

La presentació requerida és un SQL autònom per BD, consultable/descarregable
directament a GitHub. El lliurament principal no són ZIP, scripts Python,
inventaris de pendents o extensions opcionals. Es reutilitzen els deltes i
contractes ja auditats de #1410; no es crea un altre model de dades.

**SUPERADA PARCIALMENT** la modalitat de lliurament de l'acord05 basada en
paquets amb executors externs i fragments SOURCE_ONLY: aquests es conserven com
a antecedent i suport de desenvolupament. Els nous SQL integren les comprovacions
necessàries amb instruccions SQL i delimiten qualsevol canvi encara no resolt.
Les instruccions SET/PREPARE i SELECT de metadades només serveixen per validar
o condicionar DDL; no són càrrega de dades.

No incloure còpies de registres, INSERT/UPDATE/DELETE/REPLACE, seeds, highwater
IDPAG, emissions o altres efectes fiscals. No DROP/TRUNCATE ni ledger manual.
Excloure staging UC011 opcional i taules candidates UC130 de la fase bàsica.
Preservar la intranet antiga fora del circuit i els SQL canònics històrics.

Alternativa descartada: tornar a lliurar un paquet de migració de dades o
presentar tot el contingut anterior com a DDL mínim. L'autorització és de
preparació i proves locals, no d'execució sobre les BD DEV/producció ni merge.
SIF conserva l'obligació de conciliar posteriorment la seva estructura amb el
mecanisme canònic de migracions; preparar DDL no autoritza escriure el ledger.

**Traça:** #1410; `scripts/migration/structure-2026-10-29/sql-only/`.
DOCUMENTAT/IMPLEMENTAT/PROVAT es registren amb l'evidència concreta. Sense
verificació al hosting o desplegament; sense qualificació global de completitud.
