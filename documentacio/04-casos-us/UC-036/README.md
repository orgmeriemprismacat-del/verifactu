> **ESTAT DOCUMENTAL I CÒDI — AUDITORIA 29/10/2026:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` té implementació del circuit intern PDF/QR/worker/custòdia/descàrrega HMAC integrada, amb proves locals versionades de MySQL, HTTP i QR òptic. **No hi ha evidència de validació al hosting, activació de flags/cron ni desplegament**, i la declaració responsable global localitzada és un esborrany històric. Vegeu la [nova especificació, auditoria i matriu de requisits](09-auditoria-especificacio-i-tracabilitat-2026-10-29.md) i l'[UML vigent candidat](10-uml-operatiu-2026-10-29.md). Aquests dos documents són **només en PR** fins a integrar-los. Els paràgrafs inferiors amb «candidat/no main» corresponen a talls històrics i no canvien les decisions vigents. #1360, #1361, #1190 estan fusionades; #923 i #1183 no ho estan directament, sinó que les seves correccions es van promoure selectivament. **No equival a certificació SIF ni a GO de producció.**

> **CONSOLIDACIÓ UC-036 · 27/10/2026:** el circuit backend està integrat a main per [#1360](https://github.com/orgmeriemprismacat-del/verifactu/pull/1360) (commit ef40b909), i les regressions dels endpoints INTRANET amb flags OFF i de la descàrrega legacy retirada per [#1190](https://github.com/orgmeriemprismacat-del/verifactu/pull/1190) (commit 3c1b90bc). Aquest increment promou selectivament els blobs canònics de [#1183](https://github.com/orgmeriemprismacat-del/verifactu/pull/1183): a INTRANET només es mostra «Descarregar» per a documents READY/ARCHIVED amb ID decimal canònic, i s'actualitza el pin JS junt amb els tests. [Dossier UI/07](07-ui-disponibilitat-i-id-documental-2026-10-19.md). Les referències històriques de sota a «pendent de merge» o «sense MySQL/QR òptic» han estat SUPERADES respecte al codi i proves locals pels [resultats MySQL, HMAC i PDF de 27/10](2026-10-27-mysql-http-pdf.md); no equivalen a validació al hosting. Sense FTP, flags, DDL, SMTP, AEAT ni desplegament. Actions encara no acredita execució funcional (jobs amb steps=[]).

> **POSTMERGE VIGENT (18/10/2026):** `DocumentDownloadId`, endpoint HMAC amb límit de 128 KiB i declaració al manifest PAY **integrats a main per [#1177](https://github.com/orgmeriemprismacat-del/verifactu/pull/1177)**, merge `1a584036647f73aec9477973264df85e5ef63125`. La fotografia inferior «només en branca de #923» queda **SUPERADA PER #1177** quant al codi, no als tests/host. Autenticació signada, estat `READY|ARCHIVED`, rol `FULL` i hash privat preservats. No hi ha cap dret nou de Facturae/XML o QR PNG independent per a destinataris. Proves HTTP/HMAC/ACL reals, MySQL i servidor **NO EXECUTADES/AJORNADES**, sense GO/FTP/DDL/flags/deploy.

# UC-036 · Descàrrega/consulta fiscal signada i identificador documental

> **ESTAT 18/10/2026: CODI CANDIDAT, NO MAIN.** La frontera del document i el parser `DocumentDownloadId` de la PR propietària [#923](https://github.com/orgmeriemprismacat-del/verifactu/pull/923) estan promoguts **selectivament** a `integration/uc087-uc078-secure-download-20261018`, sense modificar la PR d'origen. PDF/QR/custòdia ja són codi a main per #1170, i el lector #939; **IDOtro OFF**, sense aprovar formats XML/PNG addicionals per al destinatari.

El contracte és **POST només**, 128 KiB màxim abans de config/SQL/HMAC, autenticació HMAC abans de parsejar `document_id`, identificador decimal canònic 1–2147483647 sense casts permissius, resolució de rol `FULL`, control de factura/estat `READY|ARCHIVED`, lectura de bytes privats/hash i resposta `no-store`. L'ID no és cap permís per si mateix.

**[Dossier d'integració UC078/13](../UC-078/13-integracio-descarrega-segura-2026-10-18.md)** · [Evidència de SHA i 31 controls estàtics](../../05-proves-i-evidencies/UC-078/2026-10-18-integracio-descarrega-segura-main.json). Els runners PHP/Node `run-uc036-*` i `uc036-manifest-coverage.test.cjs` són codi incorporat de #923, no proves executades en el HEAD conjunt. Resultats històrics dels mateixos blobs, atribuïts al propietari: 27 + 23 + 6 PASS. MySQL, HTTP/HMAC/ACL real, PDF QR òptic, hosting i crash #696 **NO EXECUTATS / AJORNATS**.

**No confondre amb desplegament:** sense FTP/SQL/DDL/migracions/flags/AEAT, cap document fiscal lliurat a usuaris en aquest lot. Les decisions de formats continuen a `DEC-UC078-FORMATS-2026-10-16-01`. Registre XML AEAT separat de PDF/QR.

## Revalidació i increment local — 27/10/2026

[Contracte, implementació i proves locals](2026-10-27-custodia-i-descarrega.md).
Es preserva la generació/cua PDF amb QR existent; la lectura privada limita
ara també els bytes llegits després de comprovar la mida. Nou runner amb
repositoris, política FULL, fitxers privats i auditoria reals sobre SQLite
sintètic, incorporat al workflow UC-036. No acredita MySQL, hosting ni desplegament.

### Continuació: MySQL, HTTP HMAC i QR òptic

[Implementació i prova local del circuit complet](2026-10-27-mysql-http-pdf.md):
41 tests MySQL i 24 comprovacions d'emissió/worker/custòdia/HTTP signat real;
vuit PDF de dos motors i lectura òptica independent correctes. Política no-store
aplicada també als errors. **SUPERADA** la manca de comprovació local del conjunt;
validació del hosting i desplegament continuen pendents.
