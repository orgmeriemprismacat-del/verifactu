# Consolidació de la font WEB/PAY #578

Continuació de **DEC-PR-HYGIENE-2026-10-12-01** encarregada expressament per Meriem. Font #578 `0cb95373453afc2ad12739f6916d31a4f3cbe610`, branch `refactor/pay-canonical-source-runtime-2026-10-11` (consultar el manifest per al nom exacte), tall main `3e592da09650ebdb87db959429f75005ffedce04`.

189 blobs font rellegits, 7 exactes a main a la mateixa ruta. 134 rutes checkout-legacy/checkout-support contrastades amb web/: 69 exactes després del trasllat. Total 76 amb cobertura byte a byte i 113 sense cobertura exacta acreditada; les diferències no equivalen a mancances funcionals ni a descart autoritzat.

#578 es retira administrativament com a candidata directa, amb fonts i branches conservats. [Seguiment #740](https://github.com/orgmeriemprismacat-del/verifactu/issues/740), [manifest complet](2026-10-12-pr-578-font-release-consolidacio.json). Continuen #697 WEB completa i #271 tokens gp2/TTL, així com #726 privadesa. No es declara absorció íntegra.

La font admet CDNs/Kit remot a PayCheckoutRemoteScriptAudit; main els rebutja segons DEC-PAY-PRIVACY-2026-10-12-01. No recuperar aquesta whitelist antiga, callbacks legacy o generació d'ordres en bloc. Cal classificar les 113 rutes, incloent helpers agrupats, PayPackEditionSummary, metadata, staging/runners i documentació. La release actual continua sent la base.

#501 mantinguda oberta: 28 fitxers contrastats contra main, cap blob exacte a la mateixa ruta. CommercialTaxSnapshotGuard i test no hi són, ni la política a la ruta històrica. Diferències de SHA no neguen cobertura parcial de l'exempció; impedeixen declarar-la plenament absorbida sense contrast funcional. No s'aprova cap criteri fiscal nou ni es tanca aquesta candidata.

DOCUMENTAT: aquesta auditoria i manifest a main. IMPLEMENTAT: cap runtime nou en aquesta passada. PROVAT: només comparació remota de contingut, sense suites PHP/Node/MySQL/browser. VERIFICAT al hosting/DESPLEGAT: no. No es construeix release ni s'activen flags; DEV/TEST ajornats, NO-GO PRE/PROD.
