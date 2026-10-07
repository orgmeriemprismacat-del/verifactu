# UC-013 · Evidència d'auditoria i inici de tancament · 08/10/2026

## Identitat

- Repositori: `orgmeriemprismacat-del/verifactu`
- Branca: `audit/uc-013-tancament-2026-10-08`
- Base en la darrera comparació: `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`
- Estat respecte de main en la darrera comparació: **ahead, 0 behind**
- Objectiu: tancar mancances P0 independents del gran orquestrador de canvi de curs.

## Canvis documentals

Afegits:

- `documentacio/07-uml-integrat/uc-013-classes-actual-final.md`
- `documentacio/07-uml-integrat/uc-013-sequencies-actual-final.md`
- `documentacio/07-uml-integrat/uc-013-canvi-curs-usoc-contracte-final.md`

Actualitzats:

- fitxa funcional;
- activitats ACTUAL/FINAL;
- auditoria i traçabilitat.

El contracte de canvi de curs queda documentat com a FINAL però **no** es presenta com a implementat a `main`.

## Hardening monetari

Afegit:

- `Prisma\Sif\Domain\DecimalAmount`.

Aplicat al nucli auditat UC-013:

- `LegacyUsocInvoicePayloadBuilder`;
- `RedsysUsocInvoiceService`;
- `UsocEntityInvoiceService`;
- `LegacyUsocSnapshotRepository`;
- `UsocFinancingCaseRepository`;
- `UsocStudentInvoiceLinkRepository`;
- `UsocCaseReconciler`.

Invariants nous:

- imports en cèntims enters;
- més de dues decimals → fail-closed;
- notació científica → fail-closed;
- base/descompte/import alumne han de reconciliar exactament;
- import entitat del snapshot ha de coincidir amb el descompte/factura entitat;
- retries no depenen d'arrodoniment `float`.

Proves afegides:

- `DecimalAmountTest`;
- regressions monetàries a `LegacyUsocInvoicePayloadBuilderTest`.

## Intranet / preproducció

Corregit:

- menú USOC exigeix `SIF_USOC_UI_ENABLED=1` i rol de `SIF_USOC_MENU_ROLES`;
- rols normalitzats en majúscules;
- pantalla autònoma exigeix flag + rol;
- assets de `alumnes-mostrar-alumne.php` i `alumnes-usoc-financament.php` passen a same-origin per evitar barrejar `intranet-pre` amb JavaScript/CSS de producció.

Afegit:

- `codi-drive/intranet-actual/preflight-sif-usoc-runtime.php`;
- `sif/scripts/compare-usoc-preflight-evidence.php`;
- `scope=sif_usoc` + `safe_config` al preflight SIF existent.

El comparador exigeix:

- els dos preflights verds;
- mateix key-id;
- mateix signed path;
- tots els rols de menú inclosos als rols manage del SIF;
- UI intranet habilitada.

Els secrets no s'inclouen a l'evidència.

## Proves de contracte afegides/actualitzades

- `UsocIntranetMenuContractTest`;
- `UsocIntranetUiContractTest`;
- `UsocIntranetRuntimePreflightScriptTest`;
- `UsocPreflightEvidenceCompatibilityTest`;
- `DecimalAmountTest`;
- regressions del builder USOC.

## Estat

- **DOCUMENTAT:** paquet ACTUAL/FINAL ampliat.
- **IMPLEMENTAT EN BRANCA:** precisió monetària, feature flag/rol, same-origin i preflight multi-host.
- **VERIFICAT ESTÀTICAMENT:** sí durant l'auditoria.
- **CI DEL SHA DE BRANCA:** pendent d'execució/acreditació.
- **PREFLIGHT REAL PREPRODUCCIÓ:** pendent.
- **E2E NAVEGADOR/PREPRODUCCIÓ:** pendent.
- **CANVI DE CURS USOC EXECUTIU ESPECÍFIC:** pendent de reconciliar sobre el main actual.
- **PRODUCCIÓ:** no acreditada.

## Següent bloc P0

Implementar o reconciliar sobre aquesta branca, sense importar cegament el PR #152 divergit:

1. pricing server-side del destí USOC;
2. target resolver i fund plan per pagador;
3. preview específic;
4. preparation durable amb request/hash;
5. reserva/binding de destí;
6. handoff legacy durable;
7. executor fiscal/econòmic;
8. retry/recovery idempotent;
9. preflight específic del canvi de curs;
10. CI + E2E navegador/preproducció.
