# UC-016 · Main recent reconciliat i gate de release estricte (27/10/2026)

**Estat:** actualització real de la candidata [PR #1350](https://github.com/orgmeriemprismacat-del/verifactu/pull/1350), únicament en la branca DRAFT. **No** és un merge a main ni un desplegament. No s'han aplicat flags, DDL/SQL de hosting, FTP, Redsys, SMTP o AEAT.

## 1. Reconciliació additiva amb main

- Main anterior integrat a la candidata: `0250a89b0a23af2a9180bfdfd51030052afe4d4a`.
- Main entrant: `a1479e8ff1f309ab423f37f13edd19d4c4a82b05`.
- Candidata abans de sincronitzar: `70fb3f92d773207c0a9c8baba9e8318195823bb5` (inclou els dos commits de gate `392d85f6dd0e829e215a272c0cfe8d91191e368b`, `70fb3f92d773207c0a9c8baba9e8318195823bb5`).
- Tres arbres Git recursius complets, `truncated=false`: **437 rutes** de main diferents de la base anterior, **436 rutes no tocades** per la candidata i incorporades amb els SHA literals de main, **0 supressions**, **1 solapament** real a `sif/config/pay-domain-deployment.json`.
- Unió additiva de manifest: totes les llistes de la candidata i main preservades, sense pèrdues ni reescriptura de serveis. 12 nous `sifFiles` de main incorporats; WEB i WEB-runtime sense entrades exclusives de main.
- L'arbre resultant `9a078ba49c1de9a59b91f61e5fd614c3f7ba7f03` es va rellegir de GitHub i verificar: cap canvi nou de main perdut, cap canvi exclusiu de candidata perdut; discrepàncies històriques de candidat/main fora del delta preservades expressament.
- Merge Git **de dos pares només en branca DRAFT**, commit `8c4932784a120a7a37f9a000913d82d1db6bb8b8`: pares `70fb3f92d773207c0a9c8baba9e8318195823bb5` i `a1479e8ff1f309ab423f37f13edd19d4c4a82b05`. A la comprovació posterior: **169 ahead / 0 behind** contra aquell main i `mergeable=true`. La branca continua `draft=true`; no s'ha modificat main.

## 2. Defecte real de release detectat i resolt dins #1350

Una auditoria del **checkout Git complet** del nou arbre (23.221 blobs Git, sense truncament) ha inspeccionat les fonts runtime `sif/src/**/*.php`, `sif/public/api/**/*.php` i `sif/database/migrations/**/*.sql` contra `sifFiles`.

**Abans de la correcció:** 1 font SIF present al repo, però no declarada al manifest:
`src/Domain/CreditCompensationReceiptIdentity.php` (blob exacte de main i candidata `d72e16f4393251667483a62d6a5dc1ddc104239b`). El gate estricte del builder l'hauria rebutjat. No és una nova implementació UC-016 i no s'ha modificat la classe de l'altre front.

**Correcció només declarativa:** commit `23d326736ff03f3904384b5e786f2a1463b022cc`, manifest blob `cb42b66bd71c19bfb310e159ff9e53fe4c166519`.

Auditoria física **estàtica del Git HEAD corregit**, no execució del builder:

| Control | Resultat |
| --- | --- |
| Arbre Git recursiu | 23.221 blobs, no truncat |
| Manifest `sifFiles` | 1.236 fitxers, cap duplicat, cap font absent |
| Manifest `webFiles` | 135 fitxers, cap duplicat, cap font absent |
| Manifest `webRuntimeFiles` | 706 fitxers, cap duplicat, cap font absent |
| Runtime SIF PHP/SQL comprovat | 1.004 fonts, **0 sense declarar** |
| Dependències privades PAY | 90/90 amb font física i camí de lliurament |
| Contractes UC-016 / UC-088 / UC-130 inspeccionats | 10/10 patrons de font presents |

Preservades les dues rutes: `RedsysGroupPaymentIntentService::create()` amb `Uc130LegacyCheckoutOwnershipGuard` i `SharedPaymentFractionIngressBoundary` per al cobrament GRUP ordinari, i `createRecipientScoped()` per a UC-088. `SharedReceiptLegacyProjectionService` conserva `recipient_scoped_protocol`, `selected_inscription_ids`, `projection_scope` i identitats de lots sense casts prematurs. **Inspecció estructural, no verificació de transacció/negoci.**

## 3. Gate executable ara versionat, pendent d'execució

El workflow `.github/workflows/uc016-grup-funds-and-projection-no-db.yml` s'ha ampliat en els commits `392d85f6dd0e829e215a272c0cfe8d91191e368b` i `70fb3f92d773207c0a9c8baba9e8318195823bb5`:

1. Node natiu per a `web/tests/pay_domain_release_safety_test.cjs` (builder real en fixture sintètica i comprovació de privadesa).
2. Builder real `sif/scripts/build-pay-dev-overlay.cjs` sobre el checkout del workflow, en directori temporal de sortida, amb `--require-complete` i inspectors PHP de WEB/PAY/SIF.
3. Exigir resultat `codeDependenciesComplete===true`, sense dependències privades absents, font Git neta, SHA de font i `readyToActivate===false`. Fallar tancat i netejar tot el paquet temporal.
4. Es mantenen els **sis** runners PHP del workflow (cinc comptabilitzats en el 79/79 històric i el runner de vuit casos UC-130/UC-088 encara sense execució acreditada sobre aquesta branca).

**NO EXECUTAT en aquest tall:** cap invocació nativa de Node/PHP sobre el checkout complet del HEAD fusionat, ni el builder `--require-complete`, MySQL 8, transaccions/locks, Redsys, HTTP WEB-DEV→PAY-DEV, worker, projector real contra WEB, SMTP/PDF/AEAT o desplegament FTP. Els **79/79 PHP + 35/35 Node** documentats anteriorment pertanyen a la candidata antiga #1334 i a arbres/fixtures acotats, **no** al HEAD actual #1350.

**Criteri pendent de GO de release DEV:** executar workflow amb passos reals (Actions històric fallava sense `steps`), comprovar `--require-complete` sobre HEAD exacte i, després d'un desplegament DEV autoritzat, verificar MySQL/Redsys TEST/HTTP/callback/projecció amb evidència. Cap GO PROD implícit.

## 4. Composició UC-088 de main sobre UC-016 (nou tall del 27/10)

Amb main avançat a `1232ce6906fa06949d88aa495093e66599af4a8a` (tres commits nous des de `a1479e8`), el contrast de tres arbres complets ha identificat **12 rutes modificades per main, 8 independents i 4 realment divergents**. Els vuit fitxers independents s'han portat literalment des de main, incloent la decisió `DEC-UC088-CONCILIACIO-GUARDS-2026-10-27-03` i el runner nou de consentiment.

Els quatre conflictes s'han resolt **per composició de codi**, no triant una còpia antiga ni descartant la implementació UC-088 aprovada:

- `GroupBillingConfirmationPolicy.php`: conserva `SharedPaymentFractionIngressBoundary`, els controls de fiscalitat F-01 i els IDs/quantitats exactes UC-016; incorpora `SharedSingleRecipientWorkerBoundary` tant sobre l'entrada i el `group_scope` com sobre el snapshot font abans de normalitzar.
- `RedsysGroupPaymentIntentService.php`: manté `Uc130LegacyCheckoutOwnershipGuard`, el `createRecipientScoped()` de protocol separat UC-088 i el guard profund de fraccions UC-016; incorpora el guard PACK/GRUP sobre l'entrada ordinària i el snapshot autoritatiu.
- `SharedSingleRecipientWorkerBoundary.php`: amplia selectors prohibits a arrel, scope, item i inscripció **en tots dos tipus PACK i GRUP** (incloses marques `uc088_scope` i `recipient_scoped_protocol`); conserva la comprovació més estricta de la candidata quan la clau `inscription` està present però és NULL.
- `run-uc088-worker-single-recipient-boundary-no-db.php`: incorpora literalment els nous casos de main per selectors NULL i protocol separat; conserva els casos de la candidata per wrapper `inscription` absent versus NULL.

La composició es va auditar sobre l'arbre Git complet, amb **0 fonts del candidat perdudes fora dels quatre fitxers compostos** i **0 nous fitxers independents de main perduts**. Es va publicar amb merge Git de dos pares `f2d867da0a1d9ede70febb967339b54550494f9f` dins #1350; cap merge de #1350 a main.

Al workflow `uc016-grup-funds-and-projection-no-db.yml`, commit `1d18ff5be1ac4a960ed1946bcfd7252051bad50c`, s'han afegit els lint i runners **`run-uc088-group-consent-boundary-no-db.php`** i **`run-uc088-worker-single-recipient-boundary-no-db.php`**, que permetran verificar nativament la composició, al costat dels tests UC-016 i del builder estricte. Estan **versionats però NO executats** amb PHP sobre aquesta composició.

**Auditoria posterior estàtica**, sobre `1d18ff5be1ac4a960ed1946bcfd7252051bad50c`: arbre Git complet de 23.227 blobs; 1.236 SIF, 135 WEB i 706 WEB-runtime sense cap font absent; 1.004 fonts runtime PHP/SQL cobertes, 90/90 dependències PAY; 0 invariants estructurals absents. PR #1350 `mergeable=true`, DRAFT, 173 commits ahead / 0 behind en el tall consultat. Les 24 suites PHP, 16 JS i 7 MySQL descrites al dossier de la UC-088 sobre la seva pròpia candidata **no** demostren l'execució d'aquesta composició nova. No activació de flags ni deploy.
