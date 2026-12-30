> **REVALIDACIÓ SOBRE MAIN · 02/11/2026:** la PR #1415 ha incorporat **main → branca** sense cap merge a main (commit de conciliació `0f456283ec51e86baf238f4ead6b92c745b38131`). `main@dd9fb575890413e0dae155faa0a2c60c76aef890`: 55 paths rellevants de UC-036 i executables documentals tenen blobs idèntics respecte del tall anterior; QR multipàgina segueix a última pàgina en mostres locals i [#1423](https://github.com/orgmeriemprismacat-del/verifactu/issues/1423) està oberta. [Acta 19 amb detall, límits i gates](19-revalidacio-main-i-qa-documental-2026-11-02.md). **No s'han repetit tests funcionals ni acreditat el hosting.**

> **TALL CANÒNIC AUDITAT — 29/10/2026:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Implementació interna PDF/QR, worker, custòdia, descàrrega HMAC, UI i auditoria integrada al codi de `main` per #1170/#1177/#1190/#1360/#1361. Proves locals publicades, **cap validació acreditada al hosting, CI funcional, activació de flags/cron, ni desplegament**. Les PR #923 i #1183 no van fusionar directament; els seus blobs seleccionats van passar per integracions posteriors. Els paràgrafs històrics de sota queden conservats i superats on contradiuen aquest tall. La declaració responsable global localitzada segueix en esborrany.

> **AVÍS QR MULTIPÀGINA:** les proves locals documentades situen el QR a l'última pàgina (6/6 tFPDF i 5/5 Dompdf); la FAQ AEAT de 21/10/2026 indica la primera pàgina. Risc de compliment documentat al [dossier 18](18-incidencia-qr-primera-pagina-2026-10-29.md) i la [issue #1423](https://github.com/orgmeriemprismacat-del/verifactu/issues/1423). No es pot declarar conformitat completa del PDF/QR fins resoldre-ho; no afecta directament la validació HMAC/custòdia.

## Índex de consolidació documental — PR #1415 (encara no main)

| Peça | Ús | Estat |
| --- | --- | --- |
| [09 · Especificació, auditoria i traçabilitat](09-auditoria-especificacio-i-tracabilitat-2026-10-29.md) | Contracte funcional/tècnic, components, matriu requeriment→diagrama→codi→test, incidències i procedència | PREPARADA EN PR |
| [10 · UML operatiu](10-uml-operatiu-2026-10-29.md) | Casos d'ús, activitat, seqüència, estats reals de `document_job`, components i ER | PREPARADA EN PR |
| [11 · API HTTP/HMAC i errors](11-contracte-api-hmac-i-errors-2026-10-29.md) | Flux INTRANET→PAY, JSON, headers, status, ACL FULL, auditories i variables | PREPARADA EN PR |
| [12 · Matriu d'acceptació i QA](12-matriu-acceptacio-qa-2026-10-29.md) | 36 escenaris amb evidència local/històrica i pendents de hosting | PREPARADA EN PR |
| [13 · Runbook operatiu i recuperació](13-runbook-operatiu-i-recuperacio-2026-10-29.md) | Entorns, control de custòdia, diagnòstics read-only, retries, incident i bloquejos CLI | PREPARADA EN PR |
| [14 · Matriu fiscal BOE/AEAT](14-tracabilitat-fiscal-sif-2026-10-29.md) | Exigències legals vs. decisions internes, codi, proves i declaració global | PREPARADA EN PR |
| [15 · Riscos i gates de tancament](15-riscos-gates-i-tancament-2026-10-29.md) | Modalitat QR, migració STORAGE_REF, QA/CI, hosting i acta de verificació pendent | PREPARADA EN PR |
| [17 · Acta documental estàtica](17-acta-verificacio-documental-estatica-2026-10-29.md) | Enllaços, fences, 7 Mermaid i F01–F36; no render ni E2E | PREPARADA EN PR |
| [18 · Troballa QR primera pàgina](18-incidencia-qr-primera-pagina-2026-10-29.md) | Evidència multipàgina QR a l'última pàgina, contrast AEAT i seguiment a [issue #1423](https://github.com/orgmeriemprismacat-del/verifactu/issues/1423) | RISC FISCAL DOCUMENTAT |
| [19 · Revalidació del nou main i QA documental](19-revalidacio-main-i-qa-documental-2026-11-02.md) | 55 blobs revisats idèntics entre 29/10 i 02/11; reconciliació no destructiva de main, QR #1423 i QA estàtica | PREPARADA EN PR |
| [16 · Revisió UML i contractes de codi](16-revisio-uml-i-contractes-implementats-2026-10-29.md) | Auditoria de 5 discrepàncies UML; corregides al dossier 10, amb la validació visual de GitHub encara pendent | PREPARADA EN PR |

**Documents previs ja a main i mantinguts com a evidència/historial:** [07 · defecte i correcció de UI](07-ui-disponibilitat-i-id-documental-2026-10-19.md) · [08 · revalidació del recorregut i retirada legacy](08-revalidacio-recorrut-canonico-regressio-legacy-2026-10-20.md) · [dossier local de custòdia](2026-10-27-custodia-i-descarrega.md) · [dossier local MySQL/HTTP/PDF](2026-10-27-mysql-http-pdf.md).

**Fonts compartides:** [UC-078](../UC-078/README.md) (generació i format), [UC-055](../UC-055/README.md) (custòdia/retries), [AGENTS.md](../../../AGENTS.md) (governança), [entorns SIF](../../../sif/config/ENVIRONMENTS.md). Les fitxes de `documentacio-pendent-validacio/` no són canòniques quan declaren absent el worker o el descàrrega.

**Estat:** `DOCUMENTACIÓ PREPARADA` per al perímetre descrit, no `DOCUMENTACIÓ COMPLETA A MAIN`. La validació en host, el cron i l'expedient global de compliment continuen sense evidència suficient. No merge automàtic.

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
