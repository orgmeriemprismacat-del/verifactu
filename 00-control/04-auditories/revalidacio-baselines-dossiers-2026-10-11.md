# Revalidació de baselines dels dossiers UC — control transversal (11/10/2026)

> **Recuperació documental 12/10/2026 des de #656:** el contingut següent conserva el tall de l'11/10, no certifica el HEAD actual. L'estat antic de #655 és superat: consta fusionada amb commit `4a0e1db4b320e97880f26c7387fff7ca58b182c9`. Els riscos i gates es revaliden per separat; no es dedueix desplegament de la fusió. [Auditoria de recuperació](2026-10-12-pr-antigues-contingut-segona-passada.md).

> **Tall de control:** `main@2dcee01273b6525941218bbf787ad373ee3d2eb1`, 2026-10-11. **Abast:** triatge estàtic de dossiers prioritaris i comprovació aprofundida d'UC-006. No és una auditoria completa de totes les UC ni prova de desplegament. `documentacio-pendent-validacio/` conserva originals/històric; `documentacio/04-casos-us/` conté dossiers revisats en diferents dates: *revisat documentalment* no vol dir *actualitzat a HEAD*.

## 1. Troballa confirmada

**UC-006:** el paquet `documentacio/04-casos-us/UC-006/{00,01,02,03}*.md` encara descriu a diversos llocs l'executor econòmic, `ECONOMIC_PENDING`, `economic_complete` i migracions com a exclusius de PR #217 o absents de `main@6912af0`. A `main@2dcee01` els quatre elements **hi són**; a més, PR #217 està tancada sense merge directe. L'absència d'una fusió directa de la PR no demostra absència de codi (pot haver-hi reimplementació, extracció o integració alternativa). Detall, SHAs, riscos encara oberts i prova de wiring: [UC-006 revalidació actual](../../documentacio/04-casos-us/UC-006/07-revalidacio-baseline-main-2026-10-11.md).

## 2. Inventari inicial dels talls documentals examinats

Aquesta taula és una **cua de revalidació**; no afirma que totes les declaracions siguin errònies ni que totes les funcionalitats s'hagin incorporat. Les dates i SHAs són els que declaren els fitxers, no s'han tornat a executar tots els UC contra HEAD.

| UC | Referència/document mostrejat | Baseline declarada | Estat de revalidació |
| --- | --- | --- | --- |
| UC-001 | `00-fitxa-i-estat-2026-10-09.md` | `3951b6a0` | Tall antic; confrontar emissió i nou contracte de fraccions |
| UC-002 | `00-auditoria-baseline-cobrament-2026-10-09.md` | `58c04cfa` | Tall antic; reavaluar rutes pagament i PR tancades/altres integracions |
| UC-003 | `00-fitxa-funcional-quatre-estats.md` | `eda2f15f` | Tall antic; reavaluar worker, resultat terminal i fencing |
| UC-004 | `00-fitxa-i-inventari.md` | `eda2f15f` | Tall antic; reavaluar factura abans del pagament i cobertura real |
| UC-005 | `01-fitxa-auditoria-tracabilitat.md` | `21aca531` | Porta avisos d'històric i addendes; revisar l'última conciliació abans d'atribuir manques |
| UC-006 | `00-auditoria-reconciliada-2026-10-09.md` | `6912af02` | **ERROR FÀCTIC CONFIRMAT** de presència d'executor; revalidació publicada |
| UC-007 | `00-fitxa-quatre-estats-i-inventari.md` | `eda2f15f` | Conté avís d'històric de l'11/10; cal seguir-lo |
| UC-009 | `00-auditoria-reconciliada-2026-10-09.md` | Tall d'octubre anterior | Reavaluar runtime AEAT/worker i gates; no deduir PROD |
| UC-011 | `00-auditoria-contrastada-2026-10-09.md` | `f237ad44`, addenda `b0e78ccd` | Addenda existent del 10/10; revisar contractes de migració històrica |
| UC-013 | `00-auditoria-reconciliada-2026-10-09.md` | `a3f576f8` | Reavaluar USOC i dobles pagadors; comparar PR integrades |
| UC-015 | `00-auditoria-represa-2026-10-09.md` | `a3f576f8` | Addenda 10/10; reavaluar worker Redsys i fraccions del pack |
| UC-016 | `00-auditoria-contrastada-2026-10-09.md` | `a3f576f8` | Reavaluar grup, atribució a participants i fraccions |

**No auditat en aquesta passada:** la resta de dossiers UC, incloent UC-008, UC-010, UC-012, UC-014 i tots els que no figuren a la mostra. No deduir-ne ni vigència ni error sense inspecció. La majoria de referències d'aquesta taula estan obsoletes com a **SHA actual**, encara que el contingut històric pugui continuar sent correcte.

## 3. Regla de publicació d'un dossier «revisat»

1. **Fotografia immutable:** conservar el títol i baseline original de qualsevol auditoria històrica. No reescriure taules del 09/10 com si haguessin estat observades a l'11/10.
2. **Addenda actual per UC:** publicar `revalidacio-baseline-main-AAAA-MM-DD.md` en el dossier viu, amb SHA complet de MAIN i data; enllaçar-la al capdamunt dels documents que puguin induir a error.
3. **Triangulació obligatòria:** contrastar fitxa funcional, UML `ACTUAL`, rutes i classes reals, **wiring dels endpoints**, esquemes/migracions, tests escrits, execucions amb logs i estat actual de PR. Comparar igualment decisions canòniques de `00-control/01-governanca/`.
4. **Qualificació en 5 dimensions:** DOCUMENTAT, IMPLEMENTAT a `main`, PROVAT (amb execució/commit), VERIFICAT (amb evidència), DESPLEGAT (amb SHA/BD/config de l'entorn). Deixar explícit el motiu del NO-GO, no propagar automàticament l'estat del document al codi.
5. **Control de frases caducables:** revisar especialment «no existeix a main», «només PR #N», «encara draft/oberta», «no hi ha migració», «fase no implementada», «tests només definits» i etiquetes UML `ACTUAL/FINAL`. Una PR `closed/unmerged` no prova absència funcional.
6. **No homologació automàtica:** deixar `documentacio-pendent-validacio/` intacta, com a arxiu de fonts. La revisió exigeix contingut fiable **ara** i evidències; no consisteix a moure fitxers en bloc.
7. **Quan HEAD canvia:** un dossier pot ser històricament vàlid però **pendent de reconciliació del HEAD**. El control ha d'identificar-ne el tall i derivar a l'última addenda verificada. Prioritzar UC-001/002/003/004/006/013/014/015/016/023, perquè comparteixen factura, cobrament i fraccionament.

## 4. Gates comuns abans de marcar «validat»

- Codi implementat i accessible des de l'adaptador real del canal; no només classe o fitxer a `codi-drive/`.
- Migracions aplicades i contracte físic MySQL comprovat; no només SQL versionat.
- Tests executats sobre SHA documentat, regressions de pagaments parcials, factures compartides i pagadors diferents; proves de concurrència i recuperació després del commit.
- Rols, flags, HMAC/CSRF, documents i transport extern comprovats en l'entorn corresponent.
- Decisions fiscals/negoci aprovades traçades al GitHub. **Fraccionament en curs:** #622, #628 i #631 consten tancades sense merge directe, i #655 és oberta/draft (consulta posterior al tall de `main` indicat). No atribuir a `main` el disseny executable de #655 ni marcar UC-001/002/003/004/006/013/014/015/016/023 com a validades per aquesta PR; revalidar-les de nou després de la integració i les proves del fraccionament.
- Evidència de desplegament per entorn separada de CI i d'acceptació funcional.

## 5. Seguiment

**Fet en aquesta passada:** error concret UC-006 contrastat amb blobs, endpoint, DDL, tests i estat PR; addenda nova; avisos d'antiguitat enllaçats des del dossier.

**Pendent:** reconstruir per UC la matriu completa codi/main/proves/E2E, revisar les conclusions que haguessin caducat i actualitzar UML `ACTUAL` sense alterar el `FINAL` aprovat. Cada actualització ha de citar SHA i prova; no alliberar cap bloqueig per una correcció purament documental.
