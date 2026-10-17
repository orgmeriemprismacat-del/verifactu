# UC-117 — Cicle de vida de codis promocionals i drets futurs

**Estat funcional global: PARCIAL / NO-GO.** El codi d'aquest dossier és un **candidat selectiu en branca**, no un merge a `main` ni un desplegament. La fitxa funcional canònica continua a `documentacio-pendent-validacio/06-fitxes-funcionals/uc-117.md` amb polítiques de restitució, cancel·lació, expiració i transferibilitat pendents.

## Dossiers vigents en aquest candidat

- [03 · Privacitat del codi personal](03-privacitat-codi-personal-2026-10-16.md): protecció del titular a la previsualització.
- [14 · Previsualització personal `ACUM=1`](14-preview-personal-acum1-2026-10-17.md): consulta single-code sense autoritzar stacking.
- [15 · Forward-port selectiu sobre main](15-consolidacio-selectiva-main-2026-10-17.md): codi GIFT, dependències PAY, manifest additiu i origen #943/#1091.
- [16 · Emissió GIFT i event immutable `ISSUE`](16-issue-gift-immutable-original-2026-10-17.md): comprovació estricta d'idempotència abans de reutilitzar un dret i diagnòstic read-only de l'històric.
- [17 · Fixtures sintètics GIFT amb reset acotat i contracte CI](17-fixtures-gift-i-contracte-ci-2026-10-17.md): ISSUE/CLAIM de test, reset limitat per UUID i protecció dels tests offline.
- [18 · Preview GIFT amb traça ISSUE i auditoria RESERVE→CONSUME](18-preview-gift-i-auditoria-cadena-2026-10-17.md): lectura no bloquejant, prova original, 14 comprovacions read-only i regressions.

La base de #1092 va importar selectivament els fitxers revisats de #943 i #1091. **Les proves i canvis d'emissió GIFT del dossier 16 amplien aquell primer tall**, no cal tornar a fusionar les dues PR d'origen. Aquest README no inventa una política genèrica d'alliberament ni adapta automàticament el llegat.

## Frontera dels altres fronts

- [#1052](https://github.com/orgmeriemprismacat-del/verifactu/pull/1052): codi UNIQUE/MEETING i claim/preu WEB.
- [#978](https://github.com/orgmeriemprismacat-del/verifactu/pull/978): promoció temporal, acumulació i snapshot WEB→PAY/SIF.
- [#1092](https://github.com/orgmeriemprismacat-del/verifactu/pull/1092): candidat GIFT + preview personal + diagnòstic i dependències addititives.

Una implementació en PR no és codi integrat. Els manifests i executables finals han de conservar additivament el contingut de `main` i de cada font propietària. Les proves PHP/Node locals no substitueixen MySQL de dues connexions, HTTP/SMTP/Redsys, factura/PDF/QR, AEAT ni E2E DEV/PRE.

**No executar migracions, FTP, desplegaments, activacions o merge sense autorització independent.**

## Integració coordinada amb UC-020c/d (17/10/2026)

La [integració selectiva #1092 + #1097](21-integracio-1092-1097-main-2026-10-17.md) conserva el recorregut GIFT, la previsualització personal, el claim WEB i el snapshot temporal compost en **una candidata separada de `main`**, sense considerar cap d'aquests canvis desplegat. El manifest PAY es compon additivament (919 SIF / 124 WEB / 662 WEB-runtime) sense eliminar dependències anteriors. La prova conjunta de manifest és `sif/tests/uc117_uc020cd_manifest_union_gate.cjs`; les proves d'entorn, BD, pagament i fiscalitat continuen pendents.

**SUPERADA PARCIALMENT PER aquest apartat** només la indicació anterior que no existia cap candidata conjunta de #1092 i #1097; les PR originals continuen OPEN/DRAFT i tots els pendents funcionals, fiscals i E2E de la fitxa es mantenen. La protecció de les rutes legades retirades resta a [#1106](https://github.com/orgmeriemprismacat-del/verifactu/pull/1106), sense duplicació aquí. No merge, FTP, migracions, flags ni desplegament.
