# UC-006 · Auditoria reconciliada sobre main (09-10-2026)

## Identificació i estat

Format documental: **UC v1** · Perfil: `index-v1` · Revisió de portada: **2026-10-16**.

**CONTRAST GRÀFIC I PÀGINES/PERMISOS · 16/10/2026.** Tres vistes visibles a GitHub i 6 superfícies HTTP relacionades inventariades. Signatures i contracte de fragment, no recorregut exhaustiu. Fitxa existent corregida; sense tancament E2E ni desplegament. **CONSOLIDACIÓ PARCIAL:** fragments contrastats traspassats al dossier; definició, implementació i proves pendents diferenciades.

**DOCUMENTAT / IMPLEMENTAT / PROVAT / VERIFICAT / DESPLEGAT:** consultar les evidències del tall indicat a cada document. La conformitat de format no certifica exactitud funcional, proves o producció.

[Norma i plantilla comunes](../../00-governanca-documental/format-dossiers-uc-v1.md) · [Manifest del dossier](dossier.json).

## Fitxa funcional

[Document existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-006.md) — **REFERENCIA_NO_REVALIDADA**. Fitxa existent amb correcció d’actors/permisos i fonts de pàgines. Resta d’afirmacions i recorregut complet pendents. [Fragments contrastats al dossier](10-fragments-contrastats-2026-10-16.md); la referència completa conserva el seu estat.

## UML

| Peça | Document | Estat i cobertura |
| --- | --- | --- |
| Casos d'ús | [Obrir document](02-uml-actual-main-i-final-candidat.md) | **REFERENCIA_NO_REVALIDADA** · Referència amb notació o apartat del tipus; cobertura DESENVOLUPAT/FINAL i renderització pendents de revalidar. |
| Classes | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-006-devolucio-saldo-compensacio.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Seqüència | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-006-devolucio-saldo-compensacio.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Activitats | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-006-devolucio-saldo-compensacio.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Estats | [Obrir document](02-uml-actual-main-i-final-candidat.md) | **REFERENCIA_NO_REVALIDADA** · Referència amb notació o apartat del tipus; cobertura DESENVOLUPAT/FINAL i renderització pendents de revalidar. |
| Components | [Obrir document](02-uml-actual-main-i-final-candidat.md) | **REFERENCIA_NO_REVALIDADA** · Referència amb notació o apartat del tipus; cobertura DESENVOLUPAT/FINAL i renderització pendents de revalidar. |

## Traçabilitat, proves i evidències

- [Fragments funcionals contrastats al dossier](10-fragments-contrastats-2026-10-16.md): Contracte local i/o límits de dependències, fonts i pendents específics; no validació íntegra ni nova prova de negoci.
- [Contrast gràfic, pàgines i permisos](revisio-grafica-pagines-permisos-2026-10-16.md): Mètodes/línies, gates terminals, sessió, rols, CSRF i abast per frontera; revisió parcial.
- [Evidència de 3 SVG i fonts editables](10-evidencia-contrast-grafic-2026-10-16.json): Estil comú i hashes. No promociona el perfil ni certifica E2E.
- [Revisió funcional parcial 16/10/2026](revisio-funcional-2026-10-16.md): Observació específica, components, dependències PR i criteri de comprovació; sense proves de negoci reexecutades.
- [00-auditoria-reconciliada-2026-10-09](00-auditoria-reconciliada-2026-10-09.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.
- [01-fitxa-funcional-i-tracabilitat](01-fitxa-funcional-i-tracabilitat.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.
- [03-proves-evidencies-i-gates](03-proves-evidencies-i-gates.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.

Antecedents enllaçats, **sense promoció ni revalidació del contingut històric**:

- [Fitxa funcional històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-006.md) — NO_REVALIDAT.
- [uc-006-activitats-pagines-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-006-activitats-pagines-actual-final.md) — NO_REVALIDAT.
- [uc-006-auditoria-tracabilitat-2026-10-03](../../../documentacio-pendent-validacio/07-uml-integrat/uc-006-auditoria-tracabilitat-2026-10-03.md) — NO_REVALIDAT.
- [uc-006-classes-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-006-classes-actual-final.md) — NO_REVALIDAT.
- [uc-006-devolucio-saldo-compensacio](../../../documentacio-pendent-validacio/07-uml-integrat/uc-006-devolucio-saldo-compensacio.md) — NO_REVALIDAT.
- [uc-006-inventari-artefactes](../../../documentacio-pendent-validacio/07-uml-integrat/uc-006-inventari-artefactes.md) — NO_REVALIDAT.
- [uc-006-sequencies-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-006-sequencies-actual-final.md) — NO_REVALIDAT.
- [uc-006-verificacio-test-preproduccio-2026-10-04](../../../documentacio-pendent-validacio/07-uml-integrat/uc-006-verificacio-test-preproduccio-2026-10-04.md) — NO_REVALIDAT.

## Pendents i criteri de tancament

Completar contrast de totes les branques/callers i les sis peces UML, permisos per recurs i proves d’entorn. Els stubs terminals i canals sense bootstrap no acrediten flux habilitat. Vegeu revisio-grafica-pagines-permisos-2026-10-16.md.

Les peces PENDENT o REFERENCIA_NO_REVALIDADA requereixen revisió de contingut. El control automàtic exigeix un pendent explícit; no el dona per resolt.

## Documents conservats

- [Extracte funcional contrastat i pendents acotats](10-fragments-contrastats-2026-10-16.md)
- [00-auditoria-reconciliada-2026-10-09](00-auditoria-reconciliada-2026-10-09.md)
- [01-fitxa-funcional-i-tracabilitat](01-fitxa-funcional-i-tracabilitat.md)
- [02-uml-actual-main-i-final-candidat](02-uml-actual-main-i-final-candidat.md)
- [03-proves-evidencies-i-gates](03-proves-evidencies-i-gates.md)
- [04-p1-vinculacio-factura-desti](04-p1-vinculacio-factura-desti.md)
- [05-pantalla-factures-a-tornar-legacy](05-pantalla-factures-a-tornar-legacy.md)
- [06-reserva-desti-pre-commit-economic](06-reserva-desti-pre-commit-economic.md)
- [07-atribucio-cobraments-compartits-2026-10-12](07-atribucio-cobraments-compartits-2026-10-12.md)
- [07-revalidacio-baseline-main-2026-10-11](07-revalidacio-baseline-main-2026-10-11.md)
- [08-gate-transversal-cicle-economic-2026-10-12](08-gate-transversal-cicle-economic-2026-10-12.md)
- [09-manual-shared-existing-invoice-2026-10-12](09-manual-shared-existing-invoice-2026-10-12.md)
- [11-traspas-pagador-escola-operacio-atomica-2026-10-12](11-traspas-pagador-escola-operacio-atomica-2026-10-12.md)
- [14-lot-pur-readonly-decisio-i-deute-2026-10-13](14-lot-pur-readonly-decisio-i-deute-2026-10-13.md)
- [2026-10-12-decisions-conversa-pendent-revisio-documental](2026-10-12-decisions-conversa-pendent-revisio-documental.md)
- [2026-10-12-deute-baixa-autoritzacio-no-cobrable](2026-10-12-deute-baixa-autoritzacio-no-cobrable.md)
- [2026-10-12-deute-baixa-redsys-cobrament](2026-10-12-deute-baixa-redsys-cobrament.md)
- [2026-10-12-manual-shared-lifecycle-review](2026-10-12-manual-shared-lifecycle-review.md)
- [2026-10-12-pay-consulta-enllac-revocat](2026-10-12-pay-consulta-enllac-revocat.md)
- [2026-10-12-revocacio-pay-deute-baixa](2026-10-12-revocacio-pay-deute-baixa.md)
- [2026-10-12-server-global-order-continuacio](2026-10-12-server-global-order-continuacio.md)
- [2026-10-13-dormant-takeover-guard](2026-10-13-dormant-takeover-guard.md)
- [2026-10-13-readonly-debt-service-union](2026-10-13-readonly-debt-service-union.md)
- [Revisió funcional parcial 16/10/2026](revisio-funcional-2026-10-16.md)
- [Contrast gràfic i permisos](revisio-grafica-pagines-permisos-2026-10-16.md)
- [Evidència dels fragments gràfics](10-evidencia-contrast-grafic-2026-10-16.json)
