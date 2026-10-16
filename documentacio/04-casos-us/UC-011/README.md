# UC-011 · Auditoria contrastada i decisió d'integració (09/10/2026)

## Identificació i estat

Format documental: **UC v1** · Perfil: `index-v1` · Revisió de portada: **2026-10-16**.

**CONTRAST GRÀFIC I PÀGINES/PERMISOS · 16/10/2026.** Tres vistes visibles a GitHub i 0 superfícies HTTP relacionades inventariades. Signatures i contracte de fragment, no recorregut exhaustiu. Fitxa existent corregida; sense tancament E2E ni desplegament. **CONSOLIDACIÓ PARCIAL:** fragments contrastats traspassats al dossier; definició, implementació i proves pendents diferenciades.

**DOCUMENTAT / IMPLEMENTAT / PROVAT / VERIFICAT / DESPLEGAT:** consultar les evidències del tall indicat a cada document. La conformitat de format no certifica exactitud funcional, proves o producció.

[Norma i plantilla comunes](../../00-governanca-documental/format-dossiers-uc-v1.md) · [Manifest del dossier](dossier.json).

## Fitxa funcional

[Document existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-011.md) — **REFERENCIA_NO_REVALIDADA**. Fitxa existent amb correcció d’actors/permisos i fonts de pàgines. Resta d’afirmacions i recorregut complet pendents. [Fragments contrastats al dossier](10-fragments-contrastats-2026-10-16.md); la referència completa conserva el seu estat.

## UML

| Peça | Document | Estat i cobertura |
| --- | --- | --- |
| Casos d'ús | [Obrir document](02-uml-actual-final-2026-10-09.md) | **REFERENCIA_NO_REVALIDADA** · Referència amb notació o apartat del tipus; cobertura DESENVOLUPAT/FINAL i renderització pendents de revalidar. |
| Classes | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-custodia-documents-originals.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Seqüència | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-custodia-documents-originals.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Activitats | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-custodia-documents-originals.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Estats | [Obrir document](02-uml-actual-final-2026-10-09.md) | **REFERENCIA_NO_REVALIDADA** · Referència amb notació o apartat del tipus; cobertura DESENVOLUPAT/FINAL i renderització pendents de revalidar. |
| Components | **PENDENT** | **PENDENT** · No s'ha identificat una peça específica en els documents UML examinats; revisió manual necessària. |

## Traçabilitat, proves i evidències

- [Fragments funcionals contrastats al dossier](10-fragments-contrastats-2026-10-16.md): Contracte local i/o límits de dependències, fonts i pendents específics; no validació íntegra ni nova prova de negoci.
- [Contrast gràfic, pàgines i permisos](revisio-grafica-pagines-permisos-2026-10-16.md): Mètodes/línies, gates terminals, sessió, rols, CSRF i abast per frontera; revisió parcial.
- [Evidència de 3 SVG i fonts editables](10-evidencia-contrast-grafic-2026-10-16.json): Estil comú i hashes. No promociona el perfil ni certifica E2E.
- [Revisió funcional parcial 16/10/2026](revisio-funcional-2026-10-16.md): Observació específica, components, dependències PR i criteri de comprovació; sense proves de negoci reexecutades.
- [00-auditoria-contrastada-2026-10-09](00-auditoria-contrastada-2026-10-09.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.
- [01-fitxa-i-tracabilitat-2026-10-09](01-fitxa-i-tracabilitat-2026-10-09.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.

Antecedents enllaçats, **sense promoció ni revalidació del contingut històric**:

- [Fitxa funcional històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-011.md) — NO_REVALIDAT.
- [uc-011-activitats-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-activitats-actual-final.md) — NO_REVALIDAT.
- [uc-011-classes-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-classes-actual-final.md) — NO_REVALIDAT.
- [uc-011-custodia-documents-originals](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-custodia-documents-originals.md) — NO_REVALIDAT.
- [uc-011-governanca-preflight-auditoria](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-governanca-preflight-auditoria.md) — NO_REVALIDAT.
- [uc-011-importar-factura-historica](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-importar-factura-historica.md) — NO_REVALIDAT.
- [uc-011-inventari-reconciliacio-documents](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-inventari-reconciliacio-documents.md) — NO_REVALIDAT.
- [uc-011-politica-fiscal-historica-i-multiemissor](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-politica-fiscal-historica-i-multiemissor.md) — NO_REVALIDAT.
- [uc-011-preflight-migracio-controlada](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-preflight-migracio-controlada.md) — NO_REVALIDAT.
- [uc-011-sequencies-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-sequencies-actual-final.md) — NO_REVALIDAT.
- [uc-011-tracabilitat-implementacio](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-tracabilitat-implementacio.md) — NO_REVALIDAT.

## Pendents i criteri de tancament

Completar contrast de totes les branques/callers i les sis peces UML, permisos per recurs i proves d’entorn. Els stubs terminals i canals sense bootstrap no acrediten flux habilitat. Vegeu revisio-grafica-pagines-permisos-2026-10-16.md.

Les peces PENDENT o REFERENCIA_NO_REVALIDADA requereixen revisió de contingut. El control automàtic exigeix un pendent explícit; no el dona per resolt.

## Documents conservats

- [Extracte funcional contrastat i pendents acotats](10-fragments-contrastats-2026-10-16.md)
- [00-auditoria-contrastada-2026-10-09](00-auditoria-contrastada-2026-10-09.md)
- [01-fitxa-i-tracabilitat-2026-10-09](01-fitxa-i-tracabilitat-2026-10-09.md)
- [02-uml-actual-final-2026-10-09](02-uml-actual-final-2026-10-09.md)
- [03-unicitat-origen-legat-2026-10-09](03-unicitat-origen-legat-2026-10-09.md)
- [Revisió funcional parcial 16/10/2026](revisio-funcional-2026-10-16.md)
- [Contrast gràfic i permisos](revisio-grafica-pagines-permisos-2026-10-16.md)
- [Evidència dels fragments gràfics](10-evidencia-contrast-grafic-2026-10-16.json)
