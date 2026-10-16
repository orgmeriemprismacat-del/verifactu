# UC-013 · Reconciliació real de repositori, 09/10/2026

## Identificació i estat

Format documental: **UC v1** · Perfil: `index-v1` · Revisió de portada: **2026-10-16**.

**CONTRAST GRÀFIC I PÀGINES/PERMISOS · 16/10/2026.** Tres vistes visibles a GitHub i 1 superfícies HTTP relacionades inventariades. Signatures i contracte de fragment, no recorregut exhaustiu. Fitxa existent corregida; sense tancament E2E ni desplegament. **CONSOLIDACIÓ PARCIAL:** fragments contrastats traspassats al dossier; definició, implementació i proves pendents diferenciades.

**DOCUMENTAT / IMPLEMENTAT / PROVAT / VERIFICAT / DESPLEGAT:** consultar les evidències del tall indicat a cada document. La conformitat de format no certifica exactitud funcional, proves o producció.

[Norma i plantilla comunes](../../00-governanca-documental/format-dossiers-uc-v1.md) · [Manifest del dossier](dossier.json).

## Fitxa funcional

[Document existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-013.md) — **REFERENCIA_NO_REVALIDADA**. Fitxa existent amb correcció d’actors/permisos i fonts de pàgines. Resta d’afirmacions i recorregut complet pendents. [Fragments contrastats al dossier](10-fragments-contrastats-2026-10-16.md); la referència completa conserva el seu estat.

## UML

| Peça | Document | Estat i cobertura |
| --- | --- | --- |
| Casos d'ús | [Obrir document](02-uml-repositori-actual-final-candidat.md) | **REFERENCIA_NO_REVALIDADA** · Referència amb notació o apartat del tipus; cobertura DESENVOLUPAT/FINAL i renderització pendents de revalidar. |
| Classes | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-013-orquestrar-doble-facturacio-usoc.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Seqüència | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-013-orquestrar-doble-facturacio-usoc.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Activitats | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-013-orquestrar-doble-facturacio-usoc.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Estats | [Obrir document](02-uml-repositori-actual-final-candidat.md) | **REFERENCIA_NO_REVALIDADA** · Referència amb notació o apartat del tipus; cobertura DESENVOLUPAT/FINAL i renderització pendents de revalidar. |
| Components | **PENDENT** | **PENDENT** · No s'ha identificat una peça específica en els documents UML examinats; revisió manual necessària. |

## Traçabilitat, proves i evidències

- [Fragments funcionals contrastats al dossier](10-fragments-contrastats-2026-10-16.md): Contracte local i/o límits de dependències, fonts i pendents específics; no validació íntegra ni nova prova de negoci.
- [Contrast gràfic, pàgines i permisos](revisio-grafica-pagines-permisos-2026-10-16.md): Mètodes/línies, gates terminals, sessió, rols, CSRF i abast per frontera; revisió parcial.
- [Evidència de 3 SVG i fonts editables](10-evidencia-contrast-grafic-2026-10-16.json): Estil comú i hashes. No promociona el perfil ni certifica E2E.
- [Revisió funcional parcial 16/10/2026](revisio-funcional-2026-10-16.md): Observació específica, components, dependències PR i criteri de comprovació; sense proves de negoci reexecutades.
- [00-auditoria-reconciliada-2026-10-09](00-auditoria-reconciliada-2026-10-09.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.
- [01-fitxa-funcional-tracabilitat](01-fitxa-funcional-tracabilitat.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.
- [03-proves-evidencies-gates](03-proves-evidencies-gates.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.

Antecedents enllaçats, **sense promoció ni revalidació del contingut històric**:

- [Fitxa funcional històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-013.md) — NO_REVALIDAT.
- [uc-013-activitats-pagines-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-013-activitats-pagines-actual-final.md) — NO_REVALIDAT.
- [uc-013-auditoria-tracabilitat-2026-09-29](../../../documentacio-pendent-validacio/07-uml-integrat/uc-013-auditoria-tracabilitat-2026-09-29.md) — NO_REVALIDAT.
- [uc-013-orquestrar-doble-facturacio-usoc](../../../documentacio-pendent-validacio/07-uml-integrat/uc-013-orquestrar-doble-facturacio-usoc.md) — NO_REVALIDAT.

## Pendents i criteri de tancament

Completar contrast de totes les branques/callers i les sis peces UML, permisos per recurs i proves d’entorn. Els stubs terminals i canals sense bootstrap no acrediten flux habilitat. Vegeu revisio-grafica-pagines-permisos-2026-10-16.md.

Les peces PENDENT o REFERENCIA_NO_REVALIDADA requereixen revisió de contingut. El control automàtic exigeix un pendent explícit; no el dona per resolt.

## Documents conservats

- [Extracte funcional contrastat i pendents acotats](10-fragments-contrastats-2026-10-16.md)
- [00-auditoria-reconciliada-2026-10-09](00-auditoria-reconciliada-2026-10-09.md)
- [01-fitxa-funcional-tracabilitat](01-fitxa-funcional-tracabilitat.md)
- [02-uml-repositori-actual-final-candidat](02-uml-repositori-actual-final-candidat.md)
- [03-proves-evidencies-gates](03-proves-evidencies-gates.md)
- [04-inventari-sql-fronteres-i-migracions-2026-10-10](04-inventari-sql-fronteres-i-migracions-2026-10-10.md)
- [04-p1-import-alumne-sense-factura-entitat-2026-10-10](04-p1-import-alumne-sense-factura-entitat-2026-10-10.md)
- [05-p1-retry-factura-entitat-estat-cobrament-2026-10-10](05-p1-retry-factura-entitat-estat-cobrament-2026-10-10.md)
- [2026-10-13-consolidacio-canvi-curs-223-475](2026-10-13-consolidacio-canvi-curs-223-475.md)
- [Revisió funcional parcial 16/10/2026](revisio-funcional-2026-10-16.md)
- [Contrast gràfic i permisos](revisio-grafica-pagines-permisos-2026-10-16.md)
- [Evidència dels fragments gràfics](10-evidencia-contrast-grafic-2026-10-16.json)
