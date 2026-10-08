# Proposta de divisió de 00-control — 2026-10-08

**Estat:** matriu de classificació prevista, sense moviment de fitxers. Els noms originals continuen sent la font fins al PR de migració.

## Estructura proposada
```text
00-control/
  README.md
  01-governanca/
  02-planificacio/
  03-inventaris/
  04-auditories/
  05-qualitat-i-cobertura/
  06-desplegaments/
  07-integracions/
  99-historic/
```

## Matriu antiga → nova (proposta; no executada)
| Origen | Destí |
|---|---|
| `estat-projecte.md`, `registre-decisions.md`, `bloquejos-fitxes-r2.md` | `01-governanca/` |
| `pla-de-treball.md`, `pla-*.md`, `estimacio-*.json`, `estimacio-*.md`, `cua-executable-r2.md` | `02-planificacio/` |
| `inventari-fonts-pla-2026-09-15.md`, `matriu-registres-r2.md`, `revisio-codi-drive-2026-09-25/` | `03-inventaris/` (la revisió datada pot quedar a auditories amb índex a inventaris) |
| `auditoria-auditories-2026-09-23/` | `04-auditories/` |
| `checklist-completitud.md`, `cobertura-*.md`, `verificacio-pla-r2.json`, `revisio-cobertura-pantalles-2026-10-04/` | `05-qualitat-i-cobertura/` |
| Actes i manifests de release i desplegament futurs | `06-desplegaments/` |
| `trello/`, `trello-import/` | `07-integracions/` |
| `*_2026-09-20.md`, `guia-xat-pont.md`, `mapa-xats.md`, `informacio-a-recuperar-del-xat-antic.md` | `99-historic/` |

**Regles de prioritat:** si un fitxer datat és una auditoria, mantenir-lo amb les auditories; si és un snapshot d'un document viu, preservar-lo sota `99-historic/` amb referència al document viu. No moure automàticament els fitxers híbrids sense revisar contingut i enllaços.

## Normes
1. `00-control/` registra governança, decisions, estat, planificació, criteris de qualitat i índexs d'evidència. No substitueix la documentació tècnica per UC ni el codi verificat.
2. Cada document ha d'indicar `VIGENT`, `PENDENT DE VALIDACIÓ`, `SNAPSHOT` o `HISTÒRIC`, la data de tall, la branca/commit quan correspongui i la font d'evidència.
3. La traçabilitat base és `UC/troballa → tasca → PR/commit → prova → evidència → decisió`.
4. No duplicar continguts entre documentació i control: conservar un fitxer canònic i referenciar-lo.
5. Conservar íntegrament snapshots i registres d'auditoria; els renames amb `git mv` (o operació equivalent rastrejable) només després de verificar totes les referències i l'historial.
6. Els arxius executables de `trello-import/` són eines d'integració: no executar-los ni canviar-los en aquesta fase.
7. Els desplegaments TEST/PREPROD/PROD es relacionen amb commit SHA, release/tag, moment, actor, resultat, proves, evidències i rollback; `main` mai no equival automàticament a PROD.

## Migració dividida en PRs
- **PR A:** índex amb taxonomia i matriu (només documentació, com aquest fitxer).
- **PR B:** governança i planificació, enllaços actualitzats, validació d'integritat.
- **PR C:** inventaris i auditories, conservant versions datades.
- **PR D:** qualitat/cobertura, Trello i històric; revisar scripts i automatitzacions.
- **PR E:** arxius de desplegament i policies de retenció, sense afectar entorns.

## Criteris d'acceptació de cada PR de moviment
- Nombre de fitxers conservat, SHA de contingut igual abans i després per als moviments purs.
- Matriu old→new completa i verificació d'enllaços Markdown, codi, workflows i scripts.
- Cap secret nou, cap dada personal exposada i cap eliminació d'evidències.
- No canvia `sif/`, `original/` ni codi executable d'aplicació.
- Revisió en PR, sense modificació directa de `main` ni desplegament.
