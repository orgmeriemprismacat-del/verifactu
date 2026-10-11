# Control d'auditoria UC-007 — 09/10/2026

> **Port selectiu 11/10/2026:** aquest dossier prové de l'auditoria #301. Els resultats i SHAs que conté són històrics. La incorporació del guard de rols al `main` no equival a E2E, preproducció ni autorització de cutover. Cal verificar sempre el HEAD actual.


**Responsable tècnic del lot:** auditoria específica UC-007 (evitar mutacions de les UC paral·leles). **Base inici:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`; l'estat de main **canvia durant el treball**, cal renovar SHA abans de qualsevol merge.

## Fonts / evidències

- Fusionades: [#135](https://github.com/orgmeriemprismacat-del/verifactu/pull/135), [#191](https://github.com/orgmeriemprismacat-del/verifactu/pull/191).
- **No fusionar íntegra:** [#219](https://github.com/orgmeriemprismacat-del/verifactu/pull/219) (draft, divergeix, inclou ubicacions documentals velles). Revisar i extraure fixes independents.
- Estructura acordada: `original/` immutable, `sif/` canònic, `codi-drive/` proveniència, `intranet/` només adaptadors desenvolupats i verificats, `documentacio-pendent-validacio/` preservada, `documentacio/04-casos-us/UC-007/` nova font de treball.
- Auditoria traçable per SHA, quatre estats, UML i gates: [dossier UC-007](../../documentacio/04-casos-us/UC-007/README.md).

## Lot actual

`audit/uc-007-rols-i-traçabilitat-2026-10-09`: **només** guard SIF `InternalInvoiceScopeResolver`, tests d'aquest guard i dossier. Inclou port revisat de #219 i un límit en bytes per evitar dependència `mbstring` per al guard. La prova aïllada del guard: 5/5 PASS; suite completa/MySQL/HTTP/CI/E2E: **PENDENTS**.

**Bloquejants d'UC-007**: rol de consulta en config real; lectura autoritzada/paginació, family rectificatives A→R1→R2; wrappers legacy GET/POST amb PII; assets F01 i AL-16/17/18; path/hash/ledger UC-080; execució de preflights amb `ready=true`; CI efectiva; producció **NO VERIFICADA**.

**Dependències UC compartides:** UC-001 (clients/actor/guard), UC-002 (pagaments), UC-004/005/074 (emissió/rectificatives), UC-042 (fitxa alumne), UC-055/078/080 (documents), UC-102/126 (exteriors). No substituïu fitxers d'aquestes UC ni copieu `Intranet.php` sencer sense rebase i proves.

## Handoff a Codex / xats paral·lels

Abans de modificar `sif/src/Service/InternalInvoiceScopeResolver.php` o `sif/tests/Unit/InternalInvoiceScopeResolverTest.php`, compareu amb aquesta branca/PR. Abans de tocar fitxers compartits consulteu `main`, PRs obertes i SHA actual. No compteu `main` com a desplegament. No feu merge global de #219; promoure només canvis amb regressions verificades.
