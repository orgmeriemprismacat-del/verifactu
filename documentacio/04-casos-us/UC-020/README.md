# UC-020 — Paquet candidat de revalidació

**31/12/2026 · Recàlcul de preu CURS sense espera artificial:** [DEC-WEB-PREU-CICLE-2026-12-31-01](../../../00-control/01-governanca/DEC-WEB-PREU-CICLE-2026-12-31-01.md). Deduplicació per entrades exactes, render segur, finalització de l'estat en excepcions/timeout, confirmació temporalment bloquejada i 20 s per preview AJAX (no delay). Preserva les regles UC020a/c/d i el POST definitiu. 21 escenaris per còpia WEB/PAY, 11 CJ i 14 ACUM, modal i manifest PASS offline. DEV real després de transferència pendent; cap flag activat.

**26/10/2026 · [Integració revisada i autoritzada explícitament](../UC-020b/66-integracio-main-autoritzada-2026-10-26.md)**, PR #1317. Main entrant `46da43261…`, codi combinat provat `e4bc667a6…`; 46 documentals, 16 integració, 12 UC116, 7 addicionals, 27 Node, 5 UC013/074, auditoria43/entrypoints66 i 187 lints PASS. La nova instrucció explícita «revisa si es pot integrar la pr amb el main i si es pot integra-la» supera el bloqueig anterior per manca de confirmació. L’execució efectiva i el SHA de fusió es verifiquen a la PR; les notes datades de branca inferiors són històriques. Proves d’entorn, DDL, flags i desplegament continuen separats.

**26/10/2026 · estat vigent de consolidació, [dossier 65](../UC-020b/65-provider-canonical-lliurament-i-barrera-cobrament-2026-10-26.md):** provider canònic de sis hooks i lliurament UC020b pel worker existent completats al codi `9c128ec3cab8a7b4bb7e5b8487b8b73f0b58c4f2`, sobre `main@33f16191…`, PR #1317. Barrera central a banc/factura/pagament/fons; línia pública neutra del descompte. **46/46 runners documentals (provider 117), 16/16 integració (preview66), 12/12 UC116 (359), 7/7 regressions addicionals, 27/27 Node i 110/110 lints PASS.** Manifest PAY 1121 paths presents; totes les entrades de main preservades. Dels 49 paths protegits, 36 idèntics i 13 adaptats amb traça. **Desenvolupament complet en branca dins l’abast aprovat; integració a main, dades antigues i verificació d’entorn separades i pendents.** Cap DDL, flag operativa, grant real, SMTP, purga real, FTP o desplegament. Les afirmacions datades inferiors que deixaven provider/lliurament sense codi queden SUPERADES PARCIALMENT PER aquest dossier; les altres notes conserven exclusivament el seu SHA.

**26/10 · regla de validació corregida i implementada:** [dossier 64 UC020b/UC116](../UC-020b/64-validacio-sense-reacceptacio-idpag-retencio-2026-10-26.md), codi `3b7cef6d9dc2a0f739ac882c1b6697d889148bb2`. No es requereix reacceptació de tarifa; l’alta usa IDPAG canònic, la denegació aplica AP/ordinària i els justificants s’eliminen sempre als tres mesos (dia homòleg o últim del mes). 44 runners documentals, 16 d’integració, 12 UC116, 27 Node i 65 lints PASS. Fonts UC107/UC020c/d preservades; nou serveis UC116 canviats per decisió expressa. Provider comercial i lliurament de notificació UC020b continuen sent desenvolupament pendent; les comprovacions de hosting estan separades. Cap merge, DDL, flags o desplegament.

**25/10 · continuació executiva:** [barrera econòmica UC020b](../UC-020b/61-barrera-economica-executable-2026-10-25.md) al commit `308bd54d...`: lectures de ledgers i revalidació de pagament WEB connectades al preflight/CAS/finalitzador, **41/41 runners documentals**. No equival a fence intercanal qualificat ni a activació.

**Continuació 25/10:** [correccions executives de lectures PDO i COMMIT incert](../UC-020b/60-lectures-silencioses-commit-incert-2026-10-25.md), commit `de55834e...`; **40/40 runners documentals**, amb before/after COMMIT i recuperació per clau estable. Supera el recompte de 39 del primer tall, sense convertir FakePDO en validació física ni resoldre decisions pendents.

**25/10/2026 · candidat de consolidació tècnica:** [codi, SHA, correccions natives i pendents precisos](2026-10-25-consolidacio-tecnica-main.md). Base main `175bb506...`, codi candidat `f1875b34...`; 16/16 runners PHP d'integració (preview 66/66), 39/39 documentals, promocions i regressions UC107/116 executades. Preservats els 49 paths protegits de main. Aquest tall supera només els pendents de desenvolupament provats; provider privat/decisions UC020b i validació física continuen oberts. Sense merge ni activació/desplegament.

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
