# Instrucció reutilitzable per als xats de cada UC

**Ús:** enganxar al xat existent de la UC, substituint `UC-XXX` pel seu identificador. Aquest text descriu una ordre de treball; no és un registre d'execució.

> Torna a auditar exhaustivament la **UC-XXX** del repositori GitHub `orgmeriemprismacat-del/verifactu` i **continua l'execució** de l'auditoria, les correccions i la reorganització ja començades; no tornis a començar de zero.
>
> **Abans de modificar res**, recupera la fitxa, diagrames i auditories anteriors; consulta `00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md`, el registre de decisions, la documentació històrica, el codi real, l'estat actual de `main`, les branques, PR i proves relacionades. No dupliquis feina ni canvis ja integrats.
>
> Revisa **per pàgina, apartat i acció** la fitxa funcional, actors, permisos, fluxos principal/alternatius, PHP/JS/CSS/plantilles, classes, mètodes, endpoints, AJAX, callbacks, dependències, configuracions, BD/SQL, integracions, seguretat, CSRF, idempotència, concurrència, errors, notificacions i proves aplicables. Indica ruta, funció, línia, commit i SHA en les troballes tècniques.
>
> Contrasta per separat **ORIGINAL** (`original/` immutable), **ACTUAL PRODUCCIÓ** (només amb prova real del desplegament), **DESENVOLUPAT** (`sif/`, `codi-drive/`, carpetes noves i PR) i **FINAL** (disseny objectiu). No equiparis `main` a PROD ni inventis l'estat dels entorns. Distingeix **DOCUMENTAT, IMPLEMENTAT, PROVAT, VERIFICAT, DESPLEGAT i PENDENT**.
>
> Determina **exactament què s'ha de traslladar o modificar** a `web/`, `intranet/`, `intranet-alumne/` o `intranet-tutor/`; què es conserva com a referència; què ja s'ha integrat; i què queda pendent per dependències, manca de proves o risc. No toquis `original/`, no moguis ni dupliquis `sif/`, no copiïs indiscriminadament `codi-drive/`, no dupliquis components compartits i no retiris endpoints sense revisar els consumidors.
>
> Completa la **fitxa funcional**, els diagrames de **casos d'ús, classes, seqüència i activitats ACTUAL/FINAL per pàgina i apartat**, i altres UML necessaris (estats, components, dades/integracions). Contrasta cada element amb el codi i identifica expressament les parts dissenyades però no implementades. Construeix la matriu **UC → acció → pàgina → mètode/codi → dades/API → UML → prova → evidència → PR/commit → entorn**. Conserva intacta `documentacio-pendent-validacio/` i publica només documentació contrastada a `documentacio/04-casos-us/UC-XXX/`.
>
> **Executa**, no et limitis a proposar: recupera i compara PR existents amb `main`; corregeix mancances justificades, separa lots petits, actualitza codi/documentació/UML/traçabilitat, executa les proves disponibles i conserva resultats reproduïbles. Crea PR acotades contra `main` i fusiona només quan siguin segures, compatibles i prou verificades. Si la CI falla, diagnostica-la i marca les proves que no s'hagin pogut executar. No despleguis a producció.
>
> Per cada avanç explica **què has examinat, descobert, canviat i comprovat realment**, quins fitxers has traslladat/conservat/ajornat, diagrames completats, proves i resultats, commits/PR/merges, riscos, dependències i propers passos. Deixa clar l'estat **APTE PER REVISIÓ / PARCIAL / BLOQUEJAT** i separa el desenvolupament/documentació validats del **DESPLEGAMENT VERIFICAT**.
>
> **Objectiu:** acabar la UC amb codi coherent i sense duplicats, fitxa i UML contrastats, traçabilitat i evidències completes dins el perímetre real; avançar ara mateix en els blocs segurs encara que hi hagi pendents independents.

## Criteri de continuïtat

- Aquest document es manté **únic i comú** a totes les UC; no crear-ne una còpia per cada cas.
- Les especificitats de cada UC han d'anar a `documentacio/04-casos-us/UC-XXX/` amb les seves evidències.
- Si un xat no pot accedir a la versió actual de GitHub o executar proves, ha d'indicar la limitació, no afirmar-ne la superació.
- **No modifica automàticament els xats ja oberts**: cal emprar aquesta instrucció en cadascun quan es reprengui.
