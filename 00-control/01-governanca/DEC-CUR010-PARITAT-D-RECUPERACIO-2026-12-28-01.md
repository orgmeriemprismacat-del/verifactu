# DEC-CUR010-PARITAT-D-RECUPERACIO-2026-12-28-01

**SUPERADA PARCIALMENT (28/12/2026)** per [DEC-CUR010-AJORNAMENT-ACREDITACIO-DEV-2026-12-28-01](DEC-CUR010-AJORNAMENT-ACREDITACIO-DEV-2026-12-28-01.md): la prova privada de concurrència dels escriptors s’ajorna com a requisit d’admissió de l’anul·lació DEV. La resta de proteccions, la revisió futura i els límits d’entorn es mantenen. El text següent documenta la decisió original.

**Aprovació expressa de Meriem, 28/12/2026.** CUR-010, Estat dels cursos, DEV transitori. Cap flag ni DDL.

- Paritat original: el cens de matrícules usa `INSC CURS IN ('0','1')` (original `cnsNumInsc`, `cnsNumPag`, `buscarNumEdicio`, `buscarNumInscEntitats`). Excloure també D abans de la lectura d'impacte i de la construcció del fingerprint, sense modificar matrícules o titularitat de rebuts compartits.
- L'acció de la fila torna a ser només la informació del curs. L'impacte es consulta al resum de canvis quan es proposa ANUL·LAT; no cal una vista prèvia per canvis ordinaris.
- Recuperació manual visible i autoritzada exclusivament al compte autenticat `meriem_developer`, amb ACL/CSRF i verificació també a PAY; no permet reutilitzar confirm per reprendre una arrel. Es conserva la vinculació de l'arrel a l'actor original; la delegació entre actors diferents no queda acreditada ni implementada per aquesta decisió.
- Diagnòstic de qualificació per a Developer: distingeix esquema, prova privada, inventaris, casos reals i servidor; dos PDO reals comproven un lock efímer sense modificar dades, no certifiquen la participació dels escriptors. No crear cron, no fabricar acreditacions, no eliminar la protecció d'admissió, no activar flags.
- Alternativa descartada: mostrar Impacte per a tots els registres, exposar recuperació a altres usuaris o donar per acreditada la concurrència sense prova real.
- Traçabilitat: substitueix els aspectes d'acció per fila i accés general a recuperació de DEC-CUR010-ESPAI-OPERATIU-2026-12-28-01; manté la resta de la decisió i DEC-CUR010-PHP-RETIRADA-SQL-2026-12-28-01. Implementació al mateix canvi; proves reals DEV/HTTP, visual i escriptors pendents.
