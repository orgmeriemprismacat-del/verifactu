# DEC-MIG-PRIORITY-REBUILD-2027-01-01-01 — Migrar i reconstruir abans de l'auditoria global

**ACORDADA expressament per Meriem, 01/01/2027:** prioritzar WEB i SIF operatius; acabar i executar la migració/reconstrucció abans del cens i conciliació globals, mateix panell i main, no repetir migracions, no modificar dades ni activar flags durant la programació.

Motiu: una observació global sobre registres encara no reconstruïts produeix avisos esperables i impedeix avançar. Alternatives: esperar tots els originals i auditoria global (retarda dependències independents), o permetre escriptures sense comprovació (rebutjat). S'aprova l'ordre prioritzat amb precondicions vinculades al lot i conciliació posterior.

**SUPERADA PARCIALMENT** la porta d'auditoria global prèvia dels acords DEC-MIG-ECONOMIC-EXECUTION-2027-01-01-01 i DEC-MIG-PACK-FINAL-2027-01-01-01/02 exclusivament en les rutes operatives delimitades:
- Economic: format OPERATIONAL, chain immutable i proves revisades. No es requereix auditoria global ni aplicar tota la cadena. Els jobs que poden solapar-se amb altres plans exigeixen els set segells; les rutes derivades específiques poden usar prefix. Contrast documental exact del lot i els owners canònics. No fabricar ORIGIN, CHARGE/REFUND ni evidències.
- PACK: OPERATIONAL_UNPAID, només cohort activa amb zero pagat i sense dependència fiscal, despeses ni snapshot natiu. Mateix pla, journal, controls de copia/freeze i aprovació; els altres PACK segueixen la ruta B històrica. Sense canviar originals ni afegir transferències en aquesta ruta.
- Els processos de la cua es classifiquen A/B; el census priority-check passa a contrast posterior, es pot pausar i reprendre sense reinici. Cap nou flag, cap nou cron independent. Cap SQL prod ni dada modificats per aquesta PR.

La part històrica dels acords anteriors, permisos, congelació i còpia restaurable, absència de GO automàtic, conciliació de cada escriptura i auditoria global final romanen vigents. No es declara preparada una prova que no existeix ni es modifica un manifest segellat. PENDENT VALIDACIÓ FISCAL i funcional a hosting; la programació no és l'autorització per APPLY. Traçabilitat: READMEs dels dos propietaris, runbook PACK i contractes PHP.
