# UC-130 — Validació estàtica documental i UML (24/10/2026)

**Fonts:** PR #1301 DRAFT respecte de main 175bb506144a2b13223f310a83e5a79e8eb4536f. Les comprovacions es van fer amb lectura directa de blobs GitHub de la branca; no s'han executat peticions reals, migracions ni proves de codi.

| Prova | Estat | Precisió |
|---|---|---|
| 18 diagrames UML font presents | **PASS 18/18** | Existència a PR #1301 |
| startuml / enduml únics per fitxer | **PASS 18/18** | Validació delimitadors |
| Blocs if/endif, alt/end, note/end note i claus equilibrats | **PASS 18/18** | Comprovació estructural JS, no compilació PlantUML |
| Enllaços relatius dels 8 documents del dossier | **PASS 55/55** | Inclou l'enllaç a directori uml/ |
| Catàleg històric (142, 001..129 + 13 variants) sense UC-130 a main | **PASS documental** | Alta formal pendent |
| PR #1301 vs main | **REVISAT** | 20 commits nous a main des de la base, 8 fitxers canviats sense solapament amb els 32 de PR #1301 en aquest tall |
| Compilació/renderització PlantUML SVG/PNG | **NO EXECUTAT** | PlantUML no disponible a l'entorn local |
| Validació visual dels 18 diagrames | **NO EXECUTAT** | No confondre origen amb diagrama renderitzat |
| GI-01..GI-54, HTTP, MySQL, E2E, concurrència, SIF | **NO EXECUTAT** aquí | No existeix pantalles UC130 operatives verificades |

## Pas següent de proves

En un entorn amb PlantUML instal·lat, executar comprovació de sintaxi amb el renderer sobre els 18 fitxers .puml i registrar **ordre, versió i codi de sortida**, generar SVG/PNG i comprovar la visualització. Si falla qualsevol diagrama, corregir i reexecutar; publicar l'evidència sense falsos PASS.

Caldran addicionalment MySQL 8 amb dues connexions, preus per curs/pacte, ACL/CSRF, primer cobrament inclòs parcial, intents incerts i pagament de fraccions restants via les UC econòmiques; mantenir proves d'entorn ajornades fins a autorització.

**No s'ha fet:** merge, DDL, FTP, flags, Redsys, AEAT o desplegament.

## Revalidació després de l'inventari i el README ampliat (24/10/2026)

**PASS 61/61** referències relatives comprovades sobre **12 documents** de la UC-130 i l'entrada d'inventari, sense enllaços interns trencats. Es reconeixen explícitament els enllaços a carpetes, com ara uml/, com a directoris GitHub vàlids. Aquesta comprovació amplia la fotografia anterior de 55/55; **SUPERADA PER aquest nou recompte únicament la xifra de referències**, no canvia l'estat NO EXECUTAT de renderitzat PlantUML, MySQL, HTTP o E2E. Estat PR #1301 OPEN/DRAFT, sense merge. L'arbre es va comprovar després del commit 2e2d39e627d1bc59c3b84dd2f2cc7643a0c4803a.
