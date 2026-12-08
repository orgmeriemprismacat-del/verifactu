# DEC-INTRA-INVENTARI-2026-11-27-01 — Inventari viu de funcionalitats de la intranet de gestió

- **Estat:** ACORDADA.
- **Data:** 27/11/2026.
- **Aprovació:** la responsable del projecte, en resposta afirmativa ("fes") a la proposta de mantenir un únic inventari a GitHub i actualitzar la fila de cada funcionalitat a la mateixa PR on es desenvolupa, integra o valida.
- **Traçabilitat:** [PR #1965](https://github.com/orgmeriemprismacat-del/verifactu/pull/1965), [inventari canònic](../03-inventaris/inventari-funcional-intranet.md), [AGENTS.md](../../AGENTS.md), [plantilla de PR](../../.github/PULL_REQUEST_TEMPLATE.md).

## Motiu i alternatives

La migració de la intranet no pot limitar-se als fluxos fiscals. Cal preservar la paritat amb les pantalles i accions originals, controlar les noves funcionalitats i distingir el codi disponible de l'accés habilitat i la validació efectiva. Es descarta mantenir un llistat només en xats, Trello o PR independents, perquè no garanteix una visió acumulativa ni traçable. Les issues, dossiers UC i Trello continuen sent complementaris; no se'n creen duplicats només per reflectir l'inventari.

## Regla de treball

1. Abans de modificar una funcionalitat de la intranet de gestió, consultar l'inventari i identificar l'ID estable afectat (o afegir fila nova si no existeix). Aplica també a una PR WEB/PAY/SIF o d'infraestructura amb impacte funcional en la intranet.
2. En la mateixa PR, actualitzar les files afectades: funcionalitat/origen, codi i PR/issue, estat de desenvolupament, ruta/ACL/gates, evidència i següent pas. Si no hi ha impacte funcional, justificar-ho a la descripció de la PR; no canviar artificialment una fila.
3. Separar `MAIN` (codi present), `PARCIAL`, `BRANCA`, `PENDENT`, `REVISAR` i `BACKLOG`. No eliminar IDs ni marcar complet per un merge, una prova simulada o un fitxer existent. En cas de funcionalitat retirada, conservar ID i decisió explícita amb motiu i substitut, si escau.
4. QA i DEV/PRE/PROD són independents: indicar abast, data, versió/commit i evidència real. Una simulació o comprovació estàtica no és prova funcional ni de servidor. Si una validació o desplegament es fa fora d'una PR de codi, preparar una PR documental d'actualització amb l'evidència. No indicar resultats que no s'han verificat.
5. Les PR en curs poden referenciar l'inventari i conciliar-lo abans de fusionar-se; no reactivar gates, retirar 503 o alterar regles per complir la checklist. Abans de merge contrastar la fila amb el darrer `main`; després de merge, actualitzar la traça quan correspongui.

## Àmbit i límits

Inclou la intranet de gestió `intranet/`, original `original/intranet/`, referència `codi-drive/intranet-actual/`, fluxos transversals que l'afecten i tots els mòduls no fiscals. Els portals d'alumnes/tutors són altres canals; només es relacionen si hi ha dependència. No modifica cap decisió fiscal, permís, flag, prioritat de desplegament o autoritat SIF. No certifica que totes les funcionalitats s'hagin recuperat. El possible mode transitori continua pendent de decisió separada.

## Estat de lliurament

- DOCUMENTAT: inventari i norma de manteniment, 183 files inicials actualitzades el 27/11/2026.
- IMPLEMENTAT: seguiment documental a la PR #1965; instrucció AGENTS i checklist de PR.
- PROVAT/VERIFICAT: consistència estructural de les files i estats, referències de PR/issue contrastades selectivament; no QA del codi ni tots els endpoints.
- DESPLEGAT: no aplica; només documentació, cap acció en hosting/BD/runtime.
- Pendents: cens real de `apartats`/`funcionalitats`/ACL, revisió de dependències i QA per entorn. El control de plantilla i AGENTS és procedimental, no una barrera automàtica de CI.
