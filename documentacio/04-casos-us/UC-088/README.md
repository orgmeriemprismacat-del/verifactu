# UC-088 — Agrupació i línies d'una factura multiconcepte

> **16/11/2026 · pas fiscal obligatori PACK/GRUP:** en cada pagament nou s'ha d'oferir la confirmació de les dades fiscals de la inscripció/responsable o l'entrada d'un altre destinatari, **abans** del resum final i de Redsys. Un resum previ sense intent bancari no pot saltar aquesta pantalla. Un intent llançat conserva la identitat immutable i es tracta com a recuperació, no com a compra nova. [Decisió aprovada](../../../00-control/01-governanca/DEC-UC088-PAS-FISCAL-OBLIGATORI-2026-11-16-01.md). Implementació candidata en branca, proves HTTP/FTP pendents.


> **Conciliació del treball local amb main actual:** [guard de consentiment GRUP, promoció selectiva i reexecució del circuit canònic](23-conciliacio-treball-local-main-2026-10-27.md). Es conserva #1349; no s’afegeix un segon executor.

> **Integració comprovada 27/10/2026:** [#1349 MERGED](https://github.com/orgmeriemprismacat-del/verifactu/pull/1349), commit `0250a89b0a23af2a9180bfdfd51030052afe4d4a`. [Conciliació de #1346 i nova verificació sobre main](22-conciliacio-pr1346-main-2026-10-27.md). SUPERADA la fotografia inferior «només local» quant a integració; hosting i desplegament continuen pendents.


**Revisió vigent: 27/10/2026.** L'objectiu és decidir si conceptes comercials ja qualificats poden compartir document fiscal, sense deduir-ho de l'`IDPAG` ni del nombre de cobraments. **Implementació local completada** del classificador i del circuit actiu PACK/GRUP de pagaments independents per receptor, amb proves locals diferenciades de l'activació i del desplegament.

- [Circuit complet, persistència, checkout, callback i recuperació](21-completitud-implementacio-2026-10-27.md).

- [Auditoria, implementació i evidències d'aquesta revisió](18-auditoria-implementacio-agrupacio-2026-10-26.md).
- [Fitxa funcional vigent](19-fitxa-funcional-vigent-2026-10-26.md).
- [UML actual i final](20-uml-actual-final-2026-10-26.md).

## Contracte vigent

La decisió [DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01](../../../../00-control/01-governanca/DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md), integrada a `main`, exigeix **un receptor fiscal per pagament real**. Un mateix `IDPAG` pot contenir diverses compres; receptors diferents exigeixen pagaments independents, cadascun amb `DS_ORDER` i `UUID_PAYMENT` propis. Un receptor comú pot tenir una factura multilínia o diverses factures segons la cobertura prèvia i les obligacions aplicables.

Es mantenen les decisions [DEC-FRAC-2026-10-11-01..06](../../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) i [DEC-INT-PACK-GRUP-2026-10-12-01](../../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md): no duplicar factures ja emeses, no fabricar cobraments, conciliar cèntims i preservar la traça per inscripció. Pagador declarat, titular dels fons, alumne i receptor fiscal són identitats diferents.

**PENDENT VALIDACIÓ FISCAL:** destinatari legal segons servei i pagaments de tercers. La compatibilitat aritmètica i documental no acredita per si sola aquesta elegibilitat. La variant d'amics continua **APARCADA** i la venda de llibres d'una altra societat és **HISTÒRICA / INACTIVA**.

## Lectura de l'històric

Les fitxes de `documentacio-pendent-validacio/` i els dossiers 02–17 es conserven com a antecedents datats. **SUPERADA PARCIALMENT PER DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01** qualsevol menció antiga a un CHARGE per a factures de receptors diferents. Les afirmacions antigues que el validador no reconcilia totals queden també superades pel codi actual `InvoicePayloadValidator::assertLineTotalsMatchHeader`.

Les PR [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856), [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), [#932](https://github.com/orgmeriemprismacat-del/verifactu/pull/932) i [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) s'han consultat el 26/10/2026 i continuen obertes, en DRAFT i sense fusió completa. Les peces promocionades selectivament a `main` no acrediten la integració de tota una PR.

**Desplegament:** no efectuat en aquesta revisió; cap activació de flags ni canvi d'entorn.

## Integració autoritzada 27/10/2026

[Decisió de fusió i revalidació sobre main](../../../../00-control/01-governanca/DEC-UC088-FUSIO-2026-10-27-02.md): 41 proves MySQL i tots els contracts UC088/WEB repetits sobre el codi compost. El SHA efectiu i estat de merge figuren a la PR; no implica desplegament.
