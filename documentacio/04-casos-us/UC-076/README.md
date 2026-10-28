# UC-076 — Crear un registre de subsanació

## Reconciliació UC031 — 28/10/2026

**SUPERADA PARCIALMENT PER la [implementació UC031](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc031-consolidacio-20261028/documentacio/04-casos-us/UC-031/04-desenvolupament-complet-2026-10-28.md)** la declaració històrica següent «cap pendent de codi»: l'auditoria posterior va reproduir la incompatibilitat REJECTED/DEAD_LETTER i els modes X/S. La continuació del front #1316, composta a #1392, els resol amb font provada, aprovació vinculada, consumidor actualitzat i certificat de recuperació UC077/054. **Desenvolupament complet en aquesta candidata; encara no integrat a main.** Es preserven les integracions i SHA històrics següents, el snapshot immutable, el replay i els permisos. Entorn/validació fiscal operativa ajornats; cap merge o activació autoritzats per aquest increment.

**Continuació d’identitat:** [suport PRE/PROD preparat, inactiu i amb proves](10-preparacio-identitat-pre-prod-2026-10-26.md). SUPERADA PARCIALMENT la manca d’aquest codi compartit; no autoritza activacions.

**Entrada comuna implementada (continuació 26/10):** [traspàs autoritzat de la
factura seleccionada i recorregut UC-076](08-entrada-comuna-2026-10-26.md).
**SUPERADA PARCIALMENT** la manca d'entrada comuna dels talls anteriors per a
la variant de correcció del registre sobre factura immutable correcta. El
traspàs només crea context de navegació; proposta/aprovació/execució continuen
al contracte canònic. Configuració, integració a main i entorn es mantenen separats.

**Consolidació posterior:** [#1332](https://github.com/orgmeriemprismacat-del/verifactu/pull/1332)
recull el codi font d'aquest front `2ee8926` sobre main
`33f16191f1d8006c94a742e011ddd04162a02a90`, que ja integra AEAT #1297.
[Tall, fonts, regla vigent i evidència de la candidata](https://github.com/orgmeriemprismacat-del/verifactu/blob/integration/uc075-main-candidate-20261026/documentacio/04-casos-us/UC-076/07-reconciliacio-main-33f-2026-10-26.md).
**SUPERADA PARCIALMENT PER aquesta consolidació** la manca del delta UC-076 a
#1332 indicada a les notes històriques. La font executable d'aquest front es
conserva; aquí només es corregeixen dues referències alienes del registre a
`021`, com a main, i s'actualitza la traça documental. No s'han canviat regla,
causes, rols o flags. Entrada comuna #1333 i entorn continuen pendents.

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
