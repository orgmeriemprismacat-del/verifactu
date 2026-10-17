# UC-117 — Forward-port selectiu revisat sobre main (17/10/2026)

**Candidat de consolidació tècnica**, no una activació funcional universal ni un GO d'entorn. **No fusionat, no desplegat, sense migració ni canvi de flags.** Aquest dossier no altera les decisions de negoci pendents de la fitxa UC-117.

## 1. Tall canònic i procedència exacta

- Main de partida: `eedccad53b4b5a67bbdd7dc786590c71ec746fcd`.
- Branca nova: `integration/uc117-selective-main-20261017`, commit inicial `1dc704dcc1338795c2dcd3f528730d192b84462f`, pare únic el commit de main indicat. Git: **ahead 1 / behind 0**, diff selectiu **28 fitxers**.
- Procedència dels blobs: **22** fitxers del lot UC-117/GIFT de [#943](https://github.com/orgmeriemprismacat-del/verifactu/pull/943) i **6** fitxers del preview personal main-compatible de [#1091](https://github.com/orgmeriemprismacat-del/verifactu/pull/1091). Els blob SHA són exactament els dels heads revisats, sense copiar carpetes senceres.
- `AGENTS.md`, protocol de decisions i registre canònic de main revisats. `original/` i `codi-drive/` són referències immutable i no s'han importat.
- La branca **NO copia** l'antic `sif/config/pay-domain-deployment.json` de #943. Conserva el manifest actual de main i declara les quatre dependències GIFT/UC117 en un overlay per a composició additiva posterior.

## 2. Implementació inclosa

**GIFT/UC018 dins SIF:** `CommercialEntitlementRepository` i `GiftRedemptionService` revisats, amb dues classes noves: `CommercialEntitlementReplayEvidence` i `GiftEntitlementTransitionGuard`. Cicle especialitzat ja existent ISSUE/CLAIM/RESERVE/CONSUME/RELEASE; reintents de titular i consum amb causa i esdeveniments originals, codi hash canònic, comparació sota lock, transacció obligatòria i comprovació de venciment contra el rellotge del motor SQL. La recuperació d'un dret consumit pot portar **una nova clau de petició** si és la **mateixa matrícula**, sense fabricar una causa històrica nova o fer un segon càrrec. Un GIFT consumit en una matrícula diferent continua denegat. No es fa cap RELEASE automàtic després d'una fallada del TPV.

**Auditoria de només lectura:** `CommercialEntitlementLifecycleAudit` i CLI privat per detectar estructures inconsistents i drets històrics sense traça. No dona accés a identificadors personals ni repara dades retrospectivament.

**PAY/packaging:** compositor `compose-uc117-pay-manifest.cjs` i overlay amb quatre paths obligatoris; rebutja pèrdues respecte al baseline, duplicats i symlinks cap a fora del checkout. `--mode=preview`/check/emit no muten el manifest canònic. La composició efectiva continua pendent de la integració amb els manifests més recents.

**WEB/previsualització personal:** `PersonalPromotionPreview` de #1091 permet `ACUM=1` quan es consulta un sol codi, amb titular privat, `VALID_NOW` de MySQL i contracte antic d'11 camps. El preview **no permet, per si sol, apilar un cupó sobre un altre descompte** ni autoritza la inscripció.

## 3. Proves i estat exacte, sense atribucions indegudes

- Executat amb Node 22, fonts Git exactes de #943 reproduïdes localment: **24/24 PASS** en el compositor/manifest, dos blobs `git hash-object` idèntics; cap modificació de checkout.
- Executat amb PHP 8.4.24 i `php -n`, fonts exactes de #1091: **31/31 PASS** del helper de preview i **13/13 PASS** de l'endpoint real amb connector en memòria; 3 lints PHP PASS. No HTTP/MySQL real.
- Històric d'evidència SIF de #943: **19/19 PASS** de CLAIM i **26/26 PASS** de RESERVE→CONSUME sobre classes d'una revisió anterior; no reutilitzar-los com a prova de tot el repositori final si el blob de GIFT ha evolucionat. Els mètodes `assertCommittedConsumption()` i `assertClaimedHolder()` de la versió actual tenen harnesses acotats **8/8 cadascun**, amb font textual i empremta comprovades, però la suite del repositori complet **NO EXECUTADA íntegrament** sobre el checkout combinat.
- Els tests versionats a `sif/tests/` i els workflows permeten executar la validació offline quan es disposi del checkout natiu. GitHub Actions als heads previs dels PR origen retornaven `failure` amb `steps=[]`; **CI NO ACREDITADA**, mai declarar-la PASS.
- **NO EXECUTAT**: MySQL 8 real, concurrència de dues sessions, WEB HTTP/browsers, SMTP, Redsys, AEAT, PDF/QR, verificació fiscal, PRE/PROD, migracions, flags i dades històriques reals.

## 4. Dependències que impedeixen tancar UC-117 global

- **#1052** continua integrant UNIQUE/MEETING i requereix reconciliar el seu manifest contra el main més recent (8 SIF + 3 WEB runtime absents al tall revisat).
- **#978** implementa promoció temporal i càlcul seqüencial `ACUM` però manté fail-closed l'ús combinat fins que el claim i l'evidència immutable de dues components estiguin integrats; el seu manifest ometia quatre dependències fiscals de main al tall.
- La fitxa UC-117 `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW` encara marca com a **PENDENT** el contracte transversal de tipologies de drets, transferibilitat, expiració, cancel·lació i restitució. No implementar polítiques no aprovades ni reescriure factures emeses.
- La regla UC106 aprovada manté inscripcions impagades persistents. No inferir venciment ni alliberament automàtic de `promocions.USED` amb Redsys KO.

**Estats:** codi seleccionat IMPLEMENTAT EN CANDIDAT SOBRE MAIN / proves offline PARCIALMENT EXECUTADES amb fonts comprovades / CI i entorn NO VERIFICATS / **NO FUSIONAT** / NO DESPLEGAT. Ni merge a main, ni FTP, ni migració, ni flags, ni secrets.

## Actualització selectiva posterior — paquet PAY coherent a la branca

**SUPERADA PARCIALMENT** la fotografia inicial en què el manifest PAY tenia les quatre dependències GIFT/UC117 només a l'overlay pendent. Aquestes dependències s'han incorporat additivament a `sif/config/pay-domain-deployment.json` **en aquesta branca**, sobre el mateix blob de `main` `ec313701ccb289f3f2db05cade8525830b56fbe8`, sense substituir les rutes dels altres fronts. El candidat té blob `dae95f7f7a07a86dfb3a9b90f31db20abd2d81bb`.

Comparació estructural amb el main: **SIF 908 → 912** (quatre fonts UC117 existents i verificades), **WEB 124 → 124**, **WEB runtime 653 → 653**; **cap baixa ni cap duplicat** a les tres llistes. L'overlay continua versionat per reconcilair la procedència de les quatre fonts, no com a substitut del manifest complet. La CI `.github/workflows/uc117-entitlement-ledger-offline.yml` (blob `a99e6490114a623e9520b050a912d2c024c5b0a9`) inclou ara `--mode=check` amb el manifest del commit base de main i falla si el candidat perd qualsevol ruta de les tres llistes o alguna dependència UC117.

**No és un deploy ni una garantia sobre #1052/#978:** aquests fronts tenen manifests diferents i s'han de reconciliar amb aquest candidat abans de la integració conjunta. No executar FTP, DDL, activació de flags ni merge sense autorització. Per a la comprovació original `ISSUE` i les seves 44 proves PHP locals acotades, veure el [dossier 16](16-issue-gift-immutable-original-2026-10-17.md).
