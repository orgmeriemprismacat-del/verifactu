## Seguiment 30/12/2026 · CURS release efectiva / PACK referència

[DEC-UC107-PACK-CURS-DEPLOY-TRACE-2026-12-30-01](../../../00-control/01-governanca/DEC-UC107-PACK-CURS-DEPLOY-TRACE-2026-12-30-01.md): log real CURS encara antic; marcador segur GET 405 per verificar versions. PACK error genèric real i fallback HTTP 200 corregit amb referència, sense duplicar petició. Proves locals PASS; DEV post-FTP, pagament i conciliació pendents.

# UC-015 — Comprar pack

> **Integració vigent 27/10/2026:** el circuit PACK per receptor ja és a main per [#1349](https://github.com/orgmeriemprismacat-del/verifactu/pull/1349), merge `0250a89b0`. [Conciliació de l'alternativa #1346, verificació i estat d'entorn](../UC-088/22-conciliacio-pr1346-main-2026-10-27.md). Implementació integrada; acceptació DEV i desplegament separats. La fotografia anterior de PACK íntegre no descriu tota aquesta ampliació.


> **Estat vigent 26/10/2026:** [PACK íntegre amb receptor únic: desenvolupament integrat per #946/#1311 i portes offline PASS; acceptació DEV pendent](2026-10-26-tancament-desenvolupament-i-acceptacio-dev.md). El tall següent és històric i no substitueix aquest estat. La UC015 global no es dona per tancada.

> **Nota d'integració 10/10/2026:** document recuperat de la PR #392. L'estat i els SHA de codi descriuen el tall de revisió indicat, no una revalidació del desplegament ni dels canvis funcionals posteriors a `main`. No s'han executat proves MySQL/Redsys.\n\n> **Actualització 10/10/2026:** [PR #340 worker UC-003](https://github.com/orgmeriemprismacat-del/verifactu/pull/340) i [PR #413 consumidor/verificador UC-015](https://github.com/orgmeriemprismacat-del/verifactu/pull/413) substitueixen #216 com a candidates prioritàries de la ruta `DS_ORDER → queue → worker`. **No fusionar fins validar MySQL i preproducció.**


**Estat a 09/10/2026:** auditoria documental i estàtica **parcialment contrastada** sobre `main@a3f576f8cd0b`. **ACTUAL PRODUCCIÓ NO VERIFICADA**; codi a `main` ≠ desplegament. Cap autorització de cutover ni de desplegament.

## Documents d'aquest tall

1. [00 · Auditoria de represa](00-auditoria-represa-2026-10-09.md) — fonts, SHA, quatre estats, PR i decisions de fitxers.
2. [01 · Fitxa i traçabilitat](01-fitxa-tracabilitat-2026-10-09.md) — actors, pàgines PK-A01..PK-A10, A04b/A04c, dades, errors, proves i dependències.
3. [02 · UML ACTUAL desenvolupat / FINAL](02-uml-pagines-actual-final-2026-10-09.md) — 12 diagrames/fluxos per pàgina i acció; **sense render ni E2E verificat**.

Els originals de fitxa v1.18 i els UML previs segueixen **preservats** a `documentacio-pendent-validacio/06-fitxes-funcionals/uc-015.md` i `documentacio-pendent-validacio/07-uml-integrat/`; no els actualitzar ni considerar automàticament vigents.

## Enllaços de coordinació

- [#392 — PR documental original (conservada per traçabilitat)](https://github.com/orgmeriemprismacat-del/verifactu/pull/392)
- [#216 — tokens/pagaments i worker dirigit DS_ORDER (draft gran i divergent)](https://github.com/orgmeriemprismacat-del/verifactu/pull/216)
- [#271 — integració navegador gp2 PACK/GRUP (draft; cutover pendent)](https://github.com/orgmeriemprismacat-del/verifactu/pull/271)
- [#246 — staging comercial PACK integrat](https://github.com/orgmeriemprismacat-del/verifactu/pull/246)
- [#264 / #265 / #266 / #269 — hardening ja integrat](https://github.com/orgmeriemprismacat-del/verifactu/pull/269)

## Accions independents pendents

- Extreure sense divergència les funcionalitats no integrades de #216 **sense modificar a cegues** els workers Redsys compartits amb UC-003, UC-006 i UC-063.
- Resoldre amb negoci la política de TTL, fallback i reemissió per als enllaços històrics abans de posar #271 en producció.
- Executar PHP lint, tests selectius UC015 i MySQL en `sif_test*`, concurrència, Redsys E2E, evidència de cua→worker→factura/pagament/ledger/outbox→sync, notificació SMTP (UC-058).
- Revisar bit a bit paritat de desplegament `codi-drive/web-actual` i `pay-prisma-cat-canvis-verifactu` abans de trasllats justificats a `web/`.
- Consultar `main` recent i les PR actives **just abans** de qualsevol canvi o merge.

**NO-GO PRODUCCIÓ.** Els documents poden passar una revisió documental independent; la UC funcional continua sense certificació de producció.