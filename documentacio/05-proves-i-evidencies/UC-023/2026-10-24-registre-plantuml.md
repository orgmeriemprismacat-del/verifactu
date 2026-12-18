# UC-023 · Registre PlantUML i validació pendent · 24/10/2026

| Control | Resultat |
| --- | --- |
| `main` revisat | `62755589d449ea8ba2ce49a43f37bf2987e4bd74` |
| Font històrica | `documentacio-pendent-validacio/07-uml-integrat/uc-023-registrar-fraccio.md` · blob `fafcacc48f1fa64ea718821c03d7874fb45a7b4e` |
| PlantUML històrics copiats literalment | 4 |
| Diagrames PlantUML de recorregut actual | 7 |
| Validació estructural de delimitadors `@startuml`/`@enduml` i sense `!include` | **11/11 PASS (estructura només)** |
| Motor PlantUML disponible en aquest entorn | **NO**: executable/JAR absent |
| Script de render: `bash -n` sobre blob exacte `a1613e67b8bb1be50ae9e35cc60a47743a2f4c40` | **PASS**, PHP/Node/MySQL no implicats |
| Intent offline del script, sense JAR ni executable | **BLOQUEJAT, exit 127**: `motor PlantUML local no disponible` |
| `plantuml -checkonly` i render SVG oficial | **NO EXECUTATS / PENDENTS**, no atribuir PASS |
| Inspecció visual dels SVG i hash dels outputs | **PENDENTS** |
| PHP/Node/MySQL8/HTTP/HMAC/ACL/CSRF/E2E | **AJORNATS** a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239) |
| Redsys, producció, DDL, FTP, SMTP, AEAT, flags | **CAP ACCIÓ** |

Per completar el render: executar exclusivament en màquina local el `render-uc023-local.sh`, custodiar `manifest.txt` (SHA256 + version + HEAD) i SVG, comprovar-ne visualment els 11 diagrames, documentar PASS/FAIL per diagrama i adjuntar evidències a una PR. **No declarar aquesta preparació un render complet**.

**Proves funcionals (quan correspongui):** reprendre la matriu conjunta UC-002/023/047/058 amb checkout exacte, 24 suites UC-002 i regressions UC-023; entorn `sif_test*` exclusiu amb fixtures sintètiques i autorització separada si es fan proves destructives. Cobrir F1 existent/primera F1 manual, 1/N fraccions, idempotència, ACK ambigu, rollback i dues sessions, receptor fiscal immutable, projecció UC-047 postcommit, outbox UC-058 sense segon CHARGE/SMTP. Mantenir 503/410 i flags OFF fins a acceptació.

**Estats:** DOCUMENTAT en branca; RENDER OFICIAL: NO; PROVAT FUNCIONAL: NO; VERIFICAT HOSTING: NO; DESPLEGAT: NO.
