> **ABAST RECTIFICAT PER PAUSA JA REGISTRADA (17/10/2026):** **REGALA/REGAL (UC-017 compra, UC-018 bescanvi i el cicle GIFT associat) està APARCAT** per indicació expressa de la responsable, en coherència amb `00-control/01-governanca/registre-decisions.md` (registre UC-107, 16/10: «REGAL/AMICS continuen aparcats»). **No és una dependència bloquejant del treball actiu UC-117 de codis promocionals.** No continuar auditoria, implementació, tests d'entorn ni integració de GIFT ara; preservar codi i evidències existents. La [PR #1128](https://github.com/orgmeriemprismacat-del/verifactu/pull/1128) queda **PAUSADA/DRAFT, NO MERGE**, ja que barreja GIFT i preview personal. El preview comercial i el claim d'UC-020c/d ja integrats a main es mantenen vigents, sense necessitar aquesta PR; `ACUM=1` en preview personal es tracta independentment a #1091, no ressuscitant GIFT. Els dossiers 14–26 conserven la seva evidència datada però qualsevol frase que presenti GIFT com a següent pas actiu o la #1128 com a candidata de merge queda **SUPERADA PARCIALMENT PER AQUESTA PAUSA**. No es declara cap altra UC acabada.

> **REVISIÓ VIGENT 17/10/2026 — main `f76463b7fedddbd566518c9fcb2b9967f3ba12f6`:** [Dossier 26 · recorregut WEB/GIFT, font original, contrast de PR i prova ledger/esquema](26-reauditoria-main-f764-ledger-2026-10-17.md). **UC-117 PARCIAL / NO-GO**. La candidata [#1128](https://github.com/orgmeriemprismacat-del/verifactu/pull/1128) conté les proteccions GIFT i l'acceptació ACUM1 només en branca; #1097/UC020c-d ja és a main. Nova prova del contracte `sif/tests/uc117_ledger_schema_contract.cjs`: **18/18 PASS estàtics**, sense BD. La resta d'evidències natives anteriors no s'han reexecutat en aquest tall. Les afirmacions de vigència i SHAs dels dossiers 21–25 són **SUPERADES PARCIALMENT**, no els resultats històrics. Sense merge ni desplegament.

> **CANDIDATA NETA 17/10/2026 (main `999286dba233`):** [Dossier 25 — integració directa sobre main, GIFT, preview i manifest](25-candidata-neta-des-de-main-2026-10-17.md). La implementació GIFT/preview està consolidada en una branca nova, **NO en main**; UC117 global PARCIAL / NO-GO, proves d'entorn pendents. Les fotos dels dossiers 21–24 són **SUPERADES PARCIALMENT** en estat/SHAs; les evidències històriques conserven el seu significat.

> **AUDITORIA VIGENT (2257d198e81b, 17/10/2026):** [Dossier 24 · sincronització selectiva de main, traça real, procedència i proves](24-revalidacio-main-i-sincronitzacio-selectiva-2026-10-17.md). La candidata #1113 preserva les peces GIFT/preview, incorpora 14 fonts canòniques de main recuperades i conserva el manifest PAY 960/124/673 sense pèrdua d'entrades. **UC117 PARCIAL / NO-GO.** Les fotografies dels dossiers 21–23 són **SUPERADES PARCIALMENT** pel que fa a SHA, fitxers nous a main i numeració de release; les proves històriques romanen delimitades al tall original.

# UC-117 — Cicle de vida de codis promocionals i drets futurs

> **REVALIDACIÓ MÉS RECENT (main 5e201bf, 17/10/2026):** [Dossier 23 · sincronització de contingut sense merge i 47 comprovacions PHP PASS](23-consolidacio-post-main-5e201-2026-10-17.md). Manifest PAY **960/124/673** (1.757 rutes). #1097 integrada; #1092 GIFT a la candidata #1113. UC117 **PARCIAL / NO-GO**, polítiques no GIFT/seguretat i verificació d'entorn pendents. **SUPERADA PARCIALMENT** la fotografia 0fe8a34 del dossier 22 i les xifres premerge del 21.

> **ESTAT REVALIDAT (17/10/2026, main `0fe8a34a516c545f144fc0d2263bf378d7dc6a1d`):** #1097 (UC-020c/d) **JA FUSIONADA A MAIN**; ACUM0 substitutiu, ACUM1 apilat i TIPUS15 legítim segons prova documental implementats però verificació d'entorn/flags pendent. #1092 GIFT i preview personal ACUM1 encara **NO INTEGRATS** (candidata #1113). [Dossier vigent 22](22-reauditoria-postmerge-1097-2026-10-17.md) **SUPERA PARCIALMENT** el resum premerge del dossier 21, que es conserva com a històric. #1115 és una altra candidata no fusionada i amb divergències pendents. **UC117 global PARCIAL; NO-GO.**


**Estat funcional global: PARCIAL / NO-GO.** El codi d'aquest dossier és un **candidat selectiu en branca**, no un merge a `main` ni un desplegament. La fitxa funcional canònica continua a `documentacio-pendent-validacio/06-fitxes-funcionals/uc-117.md` amb polítiques de restitució, cancel·lació, expiració i transferibilitat pendents.

## Dossiers i revalidació actual

- [26 · Reauditoria de main f764, contrast original/codi-drive i contracte ledger](26-reauditoria-main-f764-ledger-2026-10-17.md): **ANTECEDENT TÈCNIC, GIFT APARCAT**, 18 comprovacions estàtiques històriques; la #1128 no s'ha de promoure mentre duri la pausa.

- [03 · Privacitat del codi personal](03-privacitat-codi-personal-2026-10-16.md): protecció del titular a la previsualització.
- [14 · Previsualització personal `ACUM=1`](14-preview-personal-acum1-2026-10-17.md): consulta single-code sense autoritzar stacking.
- [15 · Forward-port selectiu sobre main](15-consolidacio-selectiva-main-2026-10-17.md): codi GIFT, dependències PAY, manifest additiu i origen #943/#1091.
- [16 · Emissió GIFT i event immutable `ISSUE`](16-issue-gift-immutable-original-2026-10-17.md): comprovació estricta d'idempotència abans de reutilitzar un dret i diagnòstic read-only de l'històric.
- [17 · Fixtures sintètics GIFT amb reset acotat i contracte CI](17-fixtures-gift-i-contracte-ci-2026-10-17.md): ISSUE/CLAIM de test, reset limitat per UUID i protecció dels tests offline.
- [18 · Preview GIFT amb traça ISSUE i auditoria RESERVE→CONSUME](18-preview-gift-i-auditoria-cadena-2026-10-17.md): lectura no bloquejant, prova original, 14 comprovacions read-only i regressions.
- [21 · Integració històrica #1092/#1097](21-integracio-1092-1097-main-2026-10-17.md): **antecedent premerge**; se'n conserva la procedència, amb avís de SUPERADA PARCIALMENT.
- [22 · Reauditoria postmerge de #1097 i correcció de #1113](22-reauditoria-postmerge-1097-2026-10-17.md): **ANTECEDENT, SUPERAT PARCIALMENT** pel tall posterior.
- [23 · Reconciliació sobre main 5e201 i GIFT offline](23-consolidacio-post-main-5e201-2026-10-17.md): **ANTECEDENT HISTÒRIC, SUPERAT PARCIALMENT** pel tall posterior i per la pausa GIFT, SHA, manifest i 47 PASS PHP històrics.

La base de #1092 va importar selectivament els fitxers revisats de #943 i #1091. **Les proves i canvis d'emissió GIFT del dossier 16 amplien aquell primer tall**, no cal tornar a fusionar les dues PR d'origen. Aquest README no inventa una política genèrica d'alliberament ni adapta automàticament el llegat.

## Frontera dels altres fronts

- [#1052](https://github.com/orgmeriemprismacat-del/verifactu/pull/1052): codi UNIQUE/MEETING i claim/preu WEB.
- [#978](https://github.com/orgmeriemprismacat-del/verifactu/pull/978): promoció temporal, acumulació i snapshot WEB→PAY/SIF.
- [#1092](https://github.com/orgmeriemprismacat-del/verifactu/pull/1092): candidat GIFT + preview personal + diagnòstic i dependències addititives.

Una implementació en PR no és codi integrat. Els manifests i executables finals han de conservar additivament el contingut de `main` i de cada font propietària. Les proves PHP/Node locals no substitueixen MySQL de dues connexions, HTTP/SMTP/Redsys, factura/PDF/QR, AEAT ni E2E DEV/PRE.

**No executar migracions, FTP, desplegaments, activacions o merge sense autorització independent.**

## Integració coordinada amb UC-020c/d (17/10/2026)

La [integració selectiva #1092 + #1097](21-integracio-1092-1097-main-2026-10-17.md) conserva el recorregut GIFT, la previsualització personal, el claim WEB i el snapshot temporal compost en **una candidata separada de `main`**, sense considerar cap d'aquests canvis desplegat. El manifest PAY es compon additivament (919 SIF / 124 WEB / 662 WEB-runtime) sense eliminar dependències anteriors. La prova conjunta de manifest és `sif/tests/uc117_uc020cd_manifest_union_gate.cjs`; les proves d'entorn, BD, pagament i fiscalitat continuen pendents.

**SUPERADA PARCIALMENT PER aquest apartat** només la indicació anterior que no existia cap candidata conjunta de #1092 i #1097; la #1092 continua OPEN/DRAFT, mentre que la #1097 consta fusionada a main (vegeu dossier 22) i tots els pendents funcionals, fiscals i E2E de la fitxa es mantenen. La protecció de les rutes legades retirades resta a [#1106](https://github.com/orgmeriemprismacat-del/verifactu/pull/1106), sense duplicació aquí. No merge, FTP, migracions, flags ni desplegament.
