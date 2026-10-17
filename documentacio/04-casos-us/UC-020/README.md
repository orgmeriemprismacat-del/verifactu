# UC-020 — Paquet candidat de revalidació

**Estat de la fitxa històrica: CANDIDAT EN REVISIÓ, NO VERIFICAT NI DESPLEGAT.** La implementació posterior UC-020c/d sí que està integrada a `main` segons el registre de la PR #1097. El codi integrat no implica verificació operativa.

Els documents històrics segueixen íntegres a `documentacio-pendent-validacio/`. Aquestes còpies candidates s'han reubicat sense alterar l'històric; els enllaços als documents no revisats apunten explícitament a la carpeta històrica.

## UC-020d — contracte i UML revalidats sobre main (17/10/2026)

**Codi integrat a main per #1097; documentació nova pendent de la seva PR pròpia.** Aquesta secció distingeix el claim/acumulació implementats de les proves finals d'entorn **NO EXECUTADES**; no és un GO de deploy, DDL, flags ni Redsys.

- [Fitxa funcional UC-020d vigent: UNIQUE/MEETING, ACUM0/1, privadesa, transacció UC107, errors, PAY/SIF i classificació de fitxers](uc-020d-fitxa-funcional-vigent-2026-10-17.md).
- [UML UC-020d postmerge: casos d'ús, activitats, seqüències UNIQUE/ACUM1/PAY, classes, estats, ER i components](uc-020d-uml-integrat-main-2026-10-17.md).
- [Test estàtic nou de traçabilitat del contracte i UML](../../../web/tests/uc020d_postmerge_documentation_contract_test.cjs) (no prova MySQL o HTTP).
- [Evidència UC-020d: 56/56 PASS PHP natiu aïllat, Node --check i 48 comprovacions estàtiques](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020d-postmerge-offline-natiu.md), **NO** E2E.

**SUPERADA PER A UC-020d:** la proposta històrica de fer el consum `USED/CONSUMED` del cupó després del callback bancari a `documentacio-pendent-validacio/07-uml-integrat/uc-020d-aplicar-codi-promocional.md`. El codi integrat registra el claim dins del COMMIT acadèmic WEB i no fa alliberament automàtic per Redsys KO. Es preserven sense modificacions la fitxa i els UML històrics.

## UC-020c — documentació i UML vigents de main (17/10/2026)

La **fitxa canònica** i l'**UML actualitzat** són els següents; complementen els documents UC-020 generals centrats en Alumne PrisMa i **substitueixen per a UC-020c** les vistes de disseny de `documentacio-pendent-validacio`:

- [Fitxa funcional UC-020c vigent: actors, ACUM0/1, TIPUS15, errors, UC107, PAY/SIF i estats](uc-020c-fitxa-funcional-vigent-2026-10-17.md).
- [UML UC-020c integrat: casos d'ús, activitats, seqüències WEB/PAY, classes, estats, ER i components](uc-020c-uml-integrat-main-2026-10-17.md).
- [Test de contracte de traçabilitat documental/UML](../../../web/tests/uc020c_documentacio_uml_contract_test.cjs) (comprovació estàtica, no E2E).
- [Evidència de parser Mermaid local i comprovació estructural PlantUML (18/10/2026)](../../05-proves-i-evidencies/UC-020/2026-10-18-uc020c-uml-parser-local.json): **10/10 diagrames Mermaid PASS al parser natiu**, amb fonts exactes comprovades; **7/7 controls estructurals PlantUML PASS**. **No s'han generat ni validat SVGs visuals**, i el renderitzador natiu PlantUML no s'ha executat.
- [Test de regressió de procedència dels diagrames i resultat del parser](../../../web/tests/uc020c_uml_native_parser_evidence_contract_test.cjs), [workflow de comprovació documental](../../../.github/workflows/uc020c-uml-documentation-offline.yml). Aquest test comprova que els fitxers UML no han canviat des de l'auditoria, **no substitueix el parser**.

**Codi IMPLEMENTAT I INTEGRAT A MAIN** per PR #1097; **VERIFICACIÓ FINAL CONJUNTA PENDENT** per MySQL, WEB/HTTP/UC107, Redsys, PAY/SIF, factura/PDF/QR/AEAT, permisos i DEV/PRE. Flags OFF, DDL i desplegament no executats. UML complet no equival a GO operatiu.

- [Fitxa funcional candidata](uc-020.md)
- [Classes ACTUAL/FINAL](uc-020-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-020-sequencies-actual-final.md)
- [Activitats per pàgina](uc-020-activitats-pagines-actual-final.md)
- [Traçabilitat](uc-020-auditoria-tracabilitat-2026-09-29.md)
- [Matriu de proves](uc-020-matriu-proves-ap-01-84.md)
- [Evidència CI 06/10 (sense execució de steps)](../../05-proves-i-evidencies/UC-020/uc-020-evidencia-ci-2026-10-06.md)

- [UC-020c/d · claim ACUM1, cupó substitutiu ACUM0, precedència TIPUS15 i snapshots WEB→PAY/SIF](2026-10-17-uc020cd-integracio-atomica-main-pr1097.md) — **CODI INTEGRAT A `main`** via PR #1097, merge `951ab95ad370c952e0da47983b0f9afeaa68876b` el 17/10/2026. [Contrast exacte amb original i codi-drive](2026-10-17-uc020c-contrast-original-acum-type15.md). La matrícula revalida imports i fonts; ACUM1 conserva dues reduccions i ACUM0 substitueix l'anterior amb una sola prova; els flags WEB/SIF segueixen OFF. **VERIFICACIÓ FINAL CONJUNTA PENDENT:** PHP/JS conjunt, MySQL dues sessions, HTTP/SMTP/Redsys, PAY/SIF, PDF/QR/AEAT, E2E DEV/PRE, DDL i grants. No desplegat ni habilitat.

## Gates de validació

- Executar tests PHP/JS i MySQL del commit final.
- Verificar l'idempotència per `requestId` amb payload igual i diferent.
- Resoldre la concurrència multioperador del P05 amb lock/CAS.
- Comprovar el resultat real de `VALID_DESC` quan es denega un descompte però es reconeix Alumne PrisMa, i absència de notificacions duplicades.
- Fer E2E/cutover autoritzat; el merge no equival a un desplegament.
