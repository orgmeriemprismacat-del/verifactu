# UC-076 — Crear un registre de subsanació

**Actualització UC031 integrada:** el recorregut de subsanació i recuperació d'aquesta addenda s'ha incorporat a main per #1392, merge `ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`. [Verificació, abast i límits](../UC-031/06-integracio-main-2026-10-28.md). **SUPERADES PER aquesta integració** les mencions «en candidata / no integrat» de l'addenda següent, que es conserva com a fotografia anterior; entorn i validació fiscal operativa continuen pendents.

## Reconciliació UC031 — 28/10/2026

**SUPERADA PARCIALMENT PER la [implementació UC031](../UC-031/04-desenvolupament-complet-2026-10-28.md)** la declaració històrica següent «cap pendent de codi»: l'auditoria posterior va reproduir la incompatibilitat REJECTED/DEAD_LETTER i els modes X/S. La continuació del front #1316, composta a #1392, els resol amb font provada, aprovació vinculada, consumidor actualitzat i certificat de recuperació UC077/054. **Desenvolupament complet en aquesta candidata; encara no integrat a main.** Es preserven les integracions i SHA històrics següents, el snapshot immutable, el replay i els permisos. Entorn/validació fiscal operativa ajornats; cap merge o activació autoritzats per aquest increment.


**IMPLEMENTACIÓ TANCADA I INTEGRADA A MAIN.** PR [#1332](https://github.com/orgmeriemprismacat-del/verifactu/pull/1332) fusionada el26/10/2026,22:06:28UTC; commit `c9c055b642502ceab7777dc7256348061e807a30`. Arbre integrat `13b0b58ffa69faf0ecac1d08bfea6a02fc518a3e`, idèntic al publicat i verificat a main. [Rebut de verificació](../../05-proves-i-evidencies/UC-076/2026-10-26-main-closure/main-integration-verified.json). Cap pendent de codi per al recorregut auditat; configuració efectiva, entorn, validació fiscal i desplegament continuen pendents. Les fotografies anteriors es conserven com a històric.

**Tall de tancament de la implementació i fusió expressament autoritzada:** [recorregut canònic, SHA, consolidació i proves](12-tancament-implementacio-main-2026-10-26.md). SUPERATS PARCIALMENT els talls següents quant al bloqueig de merge i la connexió del circuit comú. La integració efectiva es comprova a #1332; no desplegat, entorn ajornat.

**Tall vigent reconciliat amb main762:** [circuit, identitat preparada i proves noves](11-reconciliacio-main-762-2026-10-26.md). Històric dels talls anteriors a continuació.

**Continuació d’identitat:** [suport PRE/PROD preparat, inactiu i amb proves](10-preparacio-identitat-pre-prod-2026-10-26.md). SUPERADA PARCIALMENT la manca d’aquest codi compartit; no autoritza activacions.


**Tall vigent compost sobre main cf062:** [entrada comuna, fonts, proves i pendents](09-consolidacio-entrada-comuna-2026-10-26.md). Les referències següents conserven la història de cada tall.

**Entrada comuna implementada (continuació 26/10):** [traspàs autoritzat de la
factura seleccionada i recorregut UC-076](08-entrada-comuna-2026-10-26.md).
**SUPERADA PARCIALMENT** la manca d'entrada comuna dels talls anteriors per a
la variant de correcció del registre sobre factura immutable correcta. El
traspàs només crea context de navegació; proposta/aprovació/execució continuen
al contracte canònic. Configuració, integració a main i entorn es mantenen separats.

**Tall històric després de l'avanç de main:** [reconciliació amb main `33f16191f`](07-reconciliacio-main-33f-2026-10-26.md).
UC-009/054/077 de #1297 ja són integrats a main; es preserven exactament i
s'hi afegeix UC-074/075/076 de #1316 a la mateixa candidata #1332. La confirmació
de reintents UC-054 de main supera el bloqueig antic atribuït a la proposta
d'alertes. No s'autoritza cap merge o activació d'UC-076. Els talls de sota
continuen com a històric, amb els seus SHA i proves.

**Consolidació posterior en la candidata #1332:** el backend i consumidor de
#1316 `2ee8926` es recopilen amb el front AEAT #1297 `1701621` sobre main
`c9cea28`. [Composició, fonts i límits actualitzats](06-integracio-candidata-2026-10-26.md).
**SUPERADA PARCIALMENT PER aquesta consolidació** la manca del delta UC-076
a #1332 indicada al lliurament anterior. L'entrada comuna #1333, les decisions
materials, l'entorn i la integració efectiva a main continuen separats.

**Continuació Intranet 26/10/2026:** consumidor específic implementat sobre el
contracte real de #1316: proposta, confirmació, execució, consulta i recuperació
després de pèrdua de resposta/sessió. 79 comprovacions noves PASS (38 SQL,
19 autorització, 7 sessió, 4 gates i 11 DOM/fetch). Sense nou classificador ni
canvis als fitxers de la pantalla comuna d'un altre front. **SUPERADA PARCIALMENT
PER aquesta continuació** la manca de consumidor específic; l'enllaç des de la
pantalla comuna i la consolidació de #1332 continuen pendents d'integració.

- [Consumidor vigent, rutes, fonts, dependències i proves](05-consumidor-intranet-2026-10-26.md).
- [Evidència d'aquest increment](../../05-proves-i-evidencies/UC-076/2026-10-26-intranet/README.md).

**Implementació backend 26/10/2026:** font real des del snapshot immutable,
preview → aprovació UC-074 → executor existent → consulta/recuperació, a #1316.
**22 casos SQL PASS**, 32 comprovacions prèvies PASS i regressions dels consumidors.
Font/execució ja no són només un verifier 503. Flags OFF; no integrat a main,
no desplegat. La pantalla/cas comú UC-074 i la verificació d'entorn són separats.

- [Implementació vigent, API, font, persistència, recuperació i límits](03-implementacio-reconstruccio-snapshot-2026-10-26.md).
- [Reconciliació final amb UC-075](04-reconciliacio-uc075-2026-10-26.md).
- [Evidències finals i fonts exactes](../../05-proves-i-evidencies/UC-076/2026-10-26-reconciled/README.md).

- [Auditoria inicial preservada, abans de completar el backend](01-auditoria-consolidacio-2026-10-26.md).
- [UML del codi revisat i contracte objectiu separat](02-uml-revalidat-2026-10-26.md).
- [Evidència executable, procedència per fitxer i SHA](../../05-proves-i-evidencies/UC-076/2026-10-26/README.md).
- [Política canònica de correccions AEAT](../../06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md).

Les fitxes i UML antics a `documentacio-pendent-validacio/` es conserven com a
històric. **SUPERADA PER aquest dossier** la seva fotografia tècnica quant a
modalitats, `RegistroAlta`, transicions i dependències; no es promociona ni
certifica en bloc el contingut antic.
