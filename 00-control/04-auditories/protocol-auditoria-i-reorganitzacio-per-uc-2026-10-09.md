# Protocol de treball per cas d'ús (UC) — Auditoria, reorganització i lliurament

**Acord adoptat:** 2026-10-09. **Tipus:** norma de treball transversal, no certificació de cap UC.
**Àmbit:** repositori `orgmeriemprismacat-del/verifactu`. **Canònic** per als xats especialitzats de casos d'ús.

## 1. Repartiment de responsabilitats

- **Xat específic de cada UC:** recupera l'auditoria feta; contrasta els fitxers reals i les PR; executa les correccions justificades; decideix, prova i integra els canvis del seu perímetre; manté la fitxa, els UML, les evidències i la traçabilitat.
- **Xat global de reorganització:** governa l'arbre, els índexs i protocols comuns, inventaris transversals, components compartits, consistència entre UC, seguretat/CI general i seguiment d'integracions. No duplica les auditories detallades de cada UC.
- **Font entre xats:** fitxers del repositori amb ruta, branca, SHA, PR, prova i estat. Les converses prèvies són antecedents, no evidència tècnica per si soles.

Cada auditoria reprèn el treball existent: consultar fitxes i registres, branques i PR obertes, commits i proves, i **evitar tornar a començar de zero**.

## 2. Quatre perspectives de contrast (sempre separades)

| Perspectiva | Font de contrast | Prohibició |
| --- | --- | --- |
| ORIGINAL | `original/`, ruta + SHA de blob + commit | No editar ni confondre automàticament amb PROD |
| ACTUAL PRODUCCIÓ | Fitxer/hash/versió real desplegats, entorn i evidència operativa | Si no hi ha accés/evidència, indicar **NO VERIFICAT** |
| DESENVOLUPAT | `sif/`, `codi-drive/`, `web/`, `intranet/`, `intranet-alumne/`, `intranet-tutor/`, PR/branques; SHA exacte | No donar per executat ni desplegat allò que només és a Git |
| FINAL | Disseny aprovat i contractes objectiu | No etiquetar objectius com a implementació real |

Per cada afirmació funcional registrar separadament **DOCUMENTAT, IMPLEMENTAT, PROVAT, VERIFICAT, DESPLEGAT i PENDENT**, amb font i evidència. Una prova estàtica, lint o CI fallida no prova un flux HTTP/MySQL ni PROD.

## 3. Revisió exhaustiva exigida a cada UC

1. **Funcional:** actors, rols, permisos, pre/postcondicions, flux principal, alternatives, errors, casos límit, comunicacions i criteris d'acceptació.
2. **Interfície:** inventari per pàgina i apartat de modals, botons, formularis, camps, esdeveniments, AJAX, rutes i plantilles.
3. **Codi real:** PHP/JS/CSS, classes i mètodes, `include/require`, autoload, dependències dinàmiques, endpoints, headers, rewrites i callbacks; associar ruta, línies, SHA i commit.
4. **Dades/integracions:** esquema, taules, lectures/mutacions SQL, transaccions, migracions, serveis SIF, Redsys/AEAT, pagament i factura si corresponen.
5. **Seguretat/consistència:** autenticació, permisos al servidor, CSRF, GET/POST, idempotència amb comparació de payload, concurrència, resposta a duplicats, traça i gestió d'errors.
6. **Proves:** localitzar les ja existents; executar el que sigui possible; distingir lint/estàtiques, unitàries, integració, HTTP, E2E i evidències d'entorn.

No extrapolar una revisió de 3 fitxers a tota l'aplicació. Indicar explícitament l'abast examinat i el no examinat.

## 4. Reorganització de codi (decisió per fitxer)

| Origen o destí | Regla |
| --- | --- |
| `original/` | **Immutable**. La seva càrrega la prepara la usuària. No moure ni corregir originals per adaptar-los a una UC |
| `sif/` | Nucli nou existent: no duplicar, reconstruir ni moure; només correccions funcionals justificades i provades en una PR de la UC |
| `codi-drive/` | Còpies de contrast i dependències de CI; no migrar-les en bloc ni suposar desplegament |
| `web/` | Només codi desenvolupat/modificat verificat de web/ecommerce |
| `intranet/` | Tot el codi de la intranet principal amb VeriFactu integrat: conservat, adaptat i nou, revisat per lots. Traspàs actual parcial |
| `intranet-alumne/`, `intranet-tutor/` | Només canvis verificats de portals corresponents |
| `documentacio-pendent-validacio/` | Històric preservat, no promoció automàtica |
| `documentacio/04-casos-us/UC-XXX/` | Fitxa, UML i traçabilitat vigents **contrastats**, amb estat per peça |
| `00-control/` | Governança, registre de decisions, riscos, inventaris i vincles transversals; no copiar la fitxa funcional aquí |

**Actualització de l'abast d'INTRANET (14/10/2026):** la regla anterior «només codi desenvolupat/modificat» queda **SUPERADA PER [DEC-INTRANET-CODI-COMPLET-2026-10-14-01](../01-governanca/DEC-INTRANET-CODI-COMPLET-2026-10-14.md)**. El destí final és l'aplicació completa amb les adaptacions integrades; la revisió i la traçabilitat per lot continuen sent obligatòries.

Per cada fitxer candidat enregistrar: **UC propietària, origen, destinació, SHA ORIGINAL, SHA DESENVOLUPAT, diferències semàntiques, dependències, consumidors, proves, risc, decisió (traslladar / conservar / pendent / descartar candidat), PR i estat**.

**Components compartits:** una única ubicació canònica. Abans de modificar un component consumit per més UC, identificar propietaris, altres usos, compatibilitat i proves regressives. No crear còpies per UC.

**Prohibicions:** no traslladar carpetes senceres per semblança de noms; no substituir endpoints sense inventariar consumidors; no eliminar còpies o evidència; no inventar codis ni proves; no canviar la producció en la reorganització.

## 5. Diagrames i documentació per UC

Completar i contrastar **per pàgina/apartat/acció** quan correspongui:

- Casos d'ús i fitxa funcional (actors, passos, alternatives, excepcions i permisos).
- Classes **ACTUAL** i **FINAL**; separar l'observable al codi del disseny pendent.
- Seqüències **ACTUAL** i **FINAL**, amb mètodes, APIs, dades, errors, autorització i persistència.
- Activitats **ACTUAL** i **FINAL**, indicant decisions, fluxos alternatius i bloquejos.
- Estats, components, dades i integracions quan el cas els requereixi.
- Matriu **UC → acció → pàgina/apartat → fitxer/mètode → taula/API → UML → prova → evidència → PR/commit → entorn**.

Els UML històrics només poden entrar a `documentacio/` després de revalidar-se. No declarar **ACTUAL PRODUCCIÓ** un diagrama inferit d'una còpia de Git.

## 6. Execució, PR i criteris de merge

Per cada lot:
1. Recuperar els canvis i les PR ja existents; comparar contra `main` i identificar dependències amb altres UC. Evitar duplicació.
2. Registrar els riscos, especialment financers/fiscals, secrets, permisos, mutacions GET, migracions, callbacks i notificacions.
3. Aplicar només canvis **acotats i coherents** en branca temporal; actualitzar fitxes, UML, matriu i els checks afectats.
4. Executar proves reproduïbles i anotar-les amb data, commit, entorn, ordre de prova i resultat. Si una prova no es pot executar, marcar-la **NO EXECUTADA**. No donar per aprovada una Action en `failure`.
5. Revisar el diff, origen/destí, enllaços, regressions, duplicats, rutes i compatibilitat. **Merge a main** només si el lot no introdueix bloquejos funcionals i la validació és suficient per al seu abast.
6. El merge **no equival** a desplegament ni al tancament de la UC. Els canvis d'integració o cutover poden quedar en branca fins a proves HTTP/E2E i dependències resoltes.
7. No desplegar en aquest flux. Per producció cal paquet de versió, evidència d'entorn, migracions, GO/NO-GO i reversió apropiada (sense rollback fiscal d'una factura emesa).

La CI general té fallades conegudes; registrar-les com a bloqueig independent i no ocultar-les darrere de proves locals.

## 7. Registre d'avenç obligatori per cada UC

Al final de cada pas, registrar amb fonts verificables:

| Camp | Què ha de contenir |
| --- | --- |
| Tall | Branca, commit de `main`, altres SHA/PR examinades i abast real |
| Auditat | Pàgines, accions, codi i dades revisats |
| Diferències | ORIGINAL ↔ DESENVOLUPAT ↔ FINAL; PROD només amb evidència |
| Trasllats | Fitxers incorporats, conservats o ajornats, amb motiu |
| Documentació | Fitxes/UML completats i aquells encara pendents |
| Proves | Comanda, entorn, resultat i limitació |
| Integracions | Branca, commits, PR, merge i condicionants |
| Pendent | GAP, responsable/dependència, criteri de desbloqueig |
| Lliurament | **APTE PER REVISIÓ / PARCIAL / BLOQUEJAT**, separat de **DESPLEGAT** |

**Una UC només es dona per tancada** quan la seva traçabilitat cobreix el perímetre acordat, el codi i els UML són coherents, els riscos crítics estan resolts i les proves requerides tenen evidència; si PROD és desconegut, tancament documental/de desenvolupament i desplegament continuen separats.

## 8. Aplicació a les UC en curs

- **UC-002:** el codi parcial de dos endpoints 410 ja és a `intranet/`; el cutover de pagaments continua **NO_GO** fins migrar els consumidors GET, diferenciar la notificació de la mutació fiscal i completar les proves de servidor/SIF. Vegeu `documentacio/04-casos-us/UC-002/`.
- **Altres UC:** no donar per feta la reorganització només perquè existeix una auditoria anterior o una PR. Recuperar el tall vigent i aplicar aquest protocol dins el xat ja obert.
- **Protocol per enganxar a cada xat:** [Instrucció operativa per UC](instruccio-xat-uc-2026-10-09.md). Canviar exclusivament l'identificador i el context específic del cas.
