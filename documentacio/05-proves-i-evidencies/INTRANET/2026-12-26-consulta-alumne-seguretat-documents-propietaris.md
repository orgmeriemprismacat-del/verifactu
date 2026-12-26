# Consulta alumne V12 · seguretat, documents i propietaris (26/12/2026)

Base: `ba10a48a27decae628774e8bb6262275096c00d3` (#2339). Referència: els cinc HTML V12 (fitxa, consulta informació, canvi de curs, baixa i gestió de diners). El mode transitori i els gates existents no es modifiquen.

- Suite de seguretat: assertions actualitzades a la cerca parametritzada, observacions per DNI binari i els dos canals documentals autoritzats. Es mantenen ACL, CSRF, àmbits i controls de mutació.
- Factures: nou contracte DEV signat `selected_enrollment_documents` amb permisos FULL, àncora exacta, relacions de matrícula i rectificatives, metadades PDF i audit durable. No llegeix pagaments, assignacions, saldos ni cues fiscals. La Intranet exigeix cobertura documental explícita; no degrada a l'API antiga. Cal desplegar PAY/SIF i Intranet conjuntament. Els gates de descàrrega continuen vigents.
- Identitat: una correcció conflictiva no amaga les altres comprovades; avís de parcialitat. PAY no reutilitza el correu històric davant una correcció explícita buida. Es conserva el pagador autoritzat i el responsable de grup, i no s'introdueix cap dependència ni modificació automàtica de correu Moodle. El propietari real de canvi de curs Moodle conserva les comprovacions i configuració dedicada.
- Gestió de diners: l'empremta dels lots visibles de reserva incorpora expedient, versió, referències i cèntims; s'exigeix a previsualització i confirmació. Referències de lot duplicades o canvis obliguen a refrescar; el propietari FAC044 continua decidint l'autorització, import, reassignació i romanents. Destins amb títol WEB quan s'acredita sense ambigüitat, sinó codi i edició. No es fa cap moviment real.
- Es conserven la presentació V12, el shell comú, el modal de canvi/baixa i les comprovacions de certificats. No es declara paritat visual completa sense navegador.

## Evidència
- 15 suites Node de Consulta alumne (incloses 94 comprovacions de seguretat) PASS en mode estàtic/contracte.
- Contractes PHP WASM: transport acotat, documents contextuals i àmbit exacte, identitat parcial, contacte PAY i identitat vinculada, prova SQLite real del servei documental sense taules de pagament: PASS.
- Chromium no arrenca: el binari del navegador no està instal·lat al destí de l'enllaç del sistema. No s'ha executat la comparativa visual de navegador.
- No s'ha executat DEV HTTP amb sessió, MySQL del hosting, Moodle remot, emissió de certificats real ni escriptors econòmics amb dades reals. Aquesta revisió no acredita cap connexió, credencial, migració o aprovació privada. Les proves de l'entorn i els permisos/gates de release queden pendents; cap flag activat, cap dada modificada.
