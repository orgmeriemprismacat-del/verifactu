# UC-044 — Evidència de parseig sintàctic dels diagrames Mermaid (02/11/2026)

> **Estat:** VALIDACIÓ SINTÀCTICA LOCAL EXECUTADA; **renderització visual GitHub/navegador NO VERIFICADA**. Aquesta acta és documental, sense modificacions de PHP, JS de producte, SQL, CI o configuracions; no prova un desplegament.

## 1. Fonts i versió fixa

- **Branca:** `docs/uc044-auditoria-uml-20261029`, PR [#1412](https://github.com/orgmeriemprismacat-del/verifactu/pull/1412).
- **Base de codi contrastada:** `main@dd9fb575890413e0dae155faa0a2c60c76aef890` (02/11/2026). Els components UC044 no havien canviat de blob respecte al tall anterior.
- **Fonts Mermaid efectivament analitzades:** [01 — especificació original, 3 blocs](01-manteniment-mapping-web-2026-10-16.md) i [13 — models complementaris, 4 blocs](13-uml-complementari-main-2026-10-29.md).
- **Motor de parseig local:** mòduls de parser/diagram de **Mermaid 11.12.2** inclosos en els assets preinstal·lats de l'entorn d'execució, invocats amb **Node.js v22.16.0**. No s'han descarregat dependències ni enviat fonts a cap web externa.
- **Límit metodològic important:** els parsers de diagrama `class`, `sequence`, `flow`, `state` i `er` es van invocar amb un DOM mínim simulat i hooks de sanitització substituïts *només durant la prova en Node*, sense render SVG o integració al navegador. Això **valida el parseig**, no el layout, les fonts, la llegibilitat ni la compatibilitat visual de GitHub.

## 2. Defecte reproduït i corregit

La primera execució va donar error a la **seqüència** del dossier 01, al missatge:

```text
S-->>I: Error; reintentar mateixa clau
```

Mermaid interpreta el punt i coma com a separador de sentències; el parser produïa `Parse error ... Expecting SOLID_OPEN_ARROW ... got NEWLINE`. El text del diagrama s'ha corregit sense alterar la semàntica:

```text
S-->>I: Error, reintentar mateixa clau
```

**Després d'aquesta correcció:** la validació sintàctica dels set blocs exactes és satisfactòria. S'ha verificat que la còpia usada localment conserva **la mateixa longitud i FNV-1a de 32 bits** del bloc Markdown extret directament de GitHub, un control de concordança de font; FNV no és un hash criptogràfic.

## 3. Resultats i empremtes de les entrades validades

Les empremtes SHA-256 següents identifiquen el **text UTF-8 interior de cada bloc Mermaid**, sense els delimitadors Markdown; no són empremtes del fitxer `.md` complet.

| Dossier i bloc | Tipus | Longitud (unitats UTF-16) | FNV-1a de concordança | SHA-256 de font | Parser |
|---|---|---:|---|---|---|
| 01 · 1 | classDiagram | 391 | `9e5ee3cc` | `f6fcb6a921e2ea97b59d1de3ec8b82228c91d575bf8c3661a5fb40a12e26c4f1` | **PASS** |
| 01 · 2 | sequenceDiagram | 698 | `5b35204c` | `6403994f600b67ee30cc70f91116b9a33ca58a5588717f82cf988e6f822649d5` | **PASS** |
| 01 · 3 | flowchart TD | 436 | `ed500f93` | `1b205b6b42cc39fe89ca87141de60567f4d16fadae3857cd97109d3cd4215f3e` | **PASS** |
| 13 · 1 | flowchart LR | 818 | `fec4e622` | `a84462a7ad4411e9a61dc1d24ca9b642483d8154015345e9e787db3dd6a56842` | **PASS** |
| 13 · 2 | stateDiagram-v2 (ordre SIF) | 618 | `de8d4487` | `af55e133a973a84f2454a5ac32f2fa8c82eff0e5c018376c65803db1d4d426de` | **PASS** |
| 13 · 3 | stateDiagram-v2 (vincle WEB) | 582 | `9b2271a6` | `1456953578398771cbcefadda71f53daed9d4f40443a1bdb9ad01ff23bdb0bd9` | **PASS** |
| 13 · 4 | erDiagram | 1623 | `2e6ca85e` | `1ec4d70b9e08ed8f41bfb06879cea8c68f3fb7a9562f864ff8a2a6f226385685` | **PASS** |

**Balanç:** **7/7 blocs parsejats sense error** després de la correcció del dossier 01. L'anàlisi comprova la sintaxi de cada tipus de diagrama, però no equival a una prova visual, a una aprovació d'arquitectura ni a un test E2E UC044.

## 4. Precisió de classificació documental

- `classDiagram`, `sequenceDiagram` i `stateDiagram-v2` representen notacions properes a UML de classes, seqüència i estats.
- `flowchart` representa **fluxos d'activitat i mapa funcional de casos d'ús**; no és un diagrama de casos d'ús UML formal (Mermaid no ofereix nativament aquesta notació).
- `erDiagram` representa un **model entitat-relació lògic**, **no** un diagrama de classes UML ni un FK físic entre les bases de dades SIF i WEB.
- El nombre `7/7` és de **blocs Mermaid** validats sintàcticament, no un nombre de «7 diagrames UML canònics» ni una acreditació de la versió de producte.

## 5. Pendent verificable

1. Renderitzar els set blocs a GitHub o amb una versió fixada de Mermaid CLI en un navegador real i conservar imatges de control o logs de render, fent seguiment de desbordament i llegibilitat. **NO EXECUTAT**.
2. Revisar visualment la frontera SIF↔WEB i les cardinalitats lògiques; cap línia entre esquemes no s'ha d'interpretar com a FK ni com a commit distribuït.
3. Verificar si la versió de Mermaid utilitzada al visor corporatiu difereix de la 11.12.2; si canvia, repetir el parseig i el render.
4. Mantenir les evidències funcionals, normatives, MySQL i del hosting **separades** d'aquesta acta de sintaxi.

**Veredicte:** sintaxi de les fonts Mermaid **VERIFICADA LOCALMENT (7/7)**; **presentació visual NO VERIFICADA**.
