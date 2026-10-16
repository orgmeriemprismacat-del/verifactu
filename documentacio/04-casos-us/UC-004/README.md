# UC-004 · Emetre factura abans de cobrar

## Identificació i estat

Format documental: **UC v1** · Perfil: `index-v1` · Revisió de portada: **2026-10-16**.

**CONTRAST GRÀFIC I PÀGINES/PERMISOS · 16/10/2026.** Tres vistes visibles a GitHub i 7 superfícies HTTP relacionades inventariades. Signatures i contracte de fragment, no recorregut exhaustiu. Fitxa existent corregida; sense tancament E2E ni desplegament. **CONSOLIDACIÓ PARCIAL:** fragments contrastats traspassats al dossier; definició, implementació i proves pendents diferenciades.

**DOCUMENTAT / IMPLEMENTAT / PROVAT / VERIFICAT / DESPLEGAT:** consultar les evidències del tall indicat a cada document. La conformitat de format no certifica exactitud funcional, proves o producció.

[Norma i plantilla comunes](../../00-governanca-documental/format-dossiers-uc-v1.md) · [Manifest del dossier](dossier.json).

## Fitxa funcional

[Document existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-004.md) — **REFERENCIA_NO_REVALIDADA**. Fitxa existent amb correcció d’actors/permisos i fonts de pàgines. Resta d’afirmacions i recorregut complet pendents. [Fragments contrastats al dossier](10-fragments-contrastats-2026-10-16.md); la referència completa conserva el seu estat.

## UML

| Peça | Document | Estat i cobertura |
| --- | --- | --- |
| Casos d'ús | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-004-cas-us-actual-final.md) | **REFERENCIA_NO_REVALIDADA** · Document o apartat UML existent localitzat; pendent de revalidar-ne abast, vistes i vigència. |
| Classes | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-004-cas-us-actual-final.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Seqüència | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-004-cas-us-actual-final.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Activitats | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-004-cas-us-actual-final.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Estats | [Obrir document](01-uml-actual-final.md) | **REFERENCIA_NO_REVALIDADA** · Referència amb notació o apartat del tipus; cobertura DESENVOLUPAT/FINAL i renderització pendents de revalidar. |
| Components | **PENDENT** | **PENDENT** · No s'ha identificat una peça específica en els documents UML examinats; revisió manual necessària. |

## Traçabilitat, proves i evidències

- [Fragments funcionals contrastats al dossier](10-fragments-contrastats-2026-10-16.md): Contracte local i/o límits de dependències, fonts i pendents específics; no validació íntegra ni nova prova de negoci.
- [Contrast gràfic, pàgines i permisos](revisio-grafica-pagines-permisos-2026-10-16.md): Mètodes/línies, gates terminals, sessió, rols, CSRF i abast per frontera; revisió parcial.
- [Evidència de 3 SVG i fonts editables](10-evidencia-contrast-grafic-2026-10-16.json): Estil comú i hashes. No promociona el perfil ni certifica E2E.
- [Revisió funcional parcial 16/10/2026](revisio-funcional-2026-10-16.md): Observació específica, components, dependències PR i criteri de comprovació; sense proves de negoci reexecutades.
- [02-tracabilitat-i-gates](02-tracabilitat-i-gates.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.
- [03-p06-backend-proves-i-bloquejos](03-p06-backend-proves-i-bloquejos.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.
- [05-p06-intranet-integracio-i-proves](05-p06-intranet-integracio-i-proves.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.

Antecedents enllaçats, **sense promoció ni revalidació del contingut històric**:

- [Fitxa funcional històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-004.md) — NO_REVALIDAT.
- [uc-004-activitats-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-004-activitats-actual-final.md) — NO_REVALIDAT.
- [uc-004-auditoria-tracabilitat-mancances](../../../documentacio-pendent-validacio/07-uml-integrat/uc-004-auditoria-tracabilitat-mancances.md) — NO_REVALIDAT.
- [uc-004-cas-us-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-004-cas-us-actual-final.md) — NO_REVALIDAT.
- [uc-004-classes-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-004-classes-actual-final.md) — NO_REVALIDAT.
- [uc-004-emetre-factura-abans-cobrar](../../../documentacio-pendent-validacio/07-uml-integrat/uc-004-emetre-factura-abans-cobrar.md) — NO_REVALIDAT.
- [uc-004-inventari-artefactes](../../../documentacio-pendent-validacio/07-uml-integrat/uc-004-inventari-artefactes.md) — NO_REVALIDAT.
- [uc-004-sequencies-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-004-sequencies-actual-final.md) — NO_REVALIDAT.
- [uc-004-tancament-auditoria-2026-10-03](../../../documentacio-pendent-validacio/07-uml-integrat/uc-004-tancament-auditoria-2026-10-03.md) — NO_REVALIDAT.

## Pendents i criteri de tancament

Completar contrast de totes les branques/callers i les sis peces UML, permisos per recurs i proves d’entorn. Els stubs terminals i canals sense bootstrap no acrediten flux habilitat. Vegeu revisio-grafica-pagines-permisos-2026-10-16.md.

Les peces PENDENT o REFERENCIA_NO_REVALIDADA requereixen revisió de contingut. El control automàtic exigeix un pendent explícit; no el dona per resolt.

## Documents conservats

[Portada anterior conservada íntegra](README-abans-format-v1-2026-10-16.md) · SHA-256 `fa68c379c9ec68ace8cd400cb9eb688c5bba1e394d849b9fceff6821dfa054f8`. La nova portada substitueix només la navegació; les decisions, els estats i els límits del contingut anterior no queden derogats.

- [Extracte funcional contrastat i pendents acotats](10-fragments-contrastats-2026-10-16.md)
- [00-fitxa-i-inventari](00-fitxa-i-inventari.md)
- [01-uml-actual-final](01-uml-actual-final.md)
- [02-tracabilitat-i-gates](02-tracabilitat-i-gates.md)
- [03-p06-backend-proves-i-bloquejos](03-p06-backend-proves-i-bloquejos.md)
- [04-p06-intranet-js-diferencial](04-p06-intranet-js-diferencial.md)
- [05-p06-intranet-integracio-i-proves](05-p06-intranet-integracio-i-proves.md)
- [06-p06-diagrames-cerca-i-document-fiscal](06-p06-diagrames-cerca-i-document-fiscal.md)
- [07-validacio-entrada-signada-2026-10-10](07-validacio-entrada-signada-2026-10-10.md)
- [08-p06-validacio-tipus-pdf-2026-10-10](08-p06-validacio-tipus-pdf-2026-10-10.md)
- [09-p06-contracte-resposta-status-2026-10-10](09-p06-contracte-resposta-status-2026-10-10.md)
- [11-p06-consolidacio-317-343-2026-10-12](11-p06-consolidacio-317-343-2026-10-12.md)
- [2026-10-13-consolidacio-factures-consulta-documents-703-816](2026-10-13-consolidacio-factures-consulta-documents-703-816.md)
- [Revisió funcional parcial 16/10/2026](revisio-funcional-2026-10-16.md)
- [Contrast gràfic i permisos](revisio-grafica-pagines-permisos-2026-10-16.md)
- [Evidència dels fragments gràfics](10-evidencia-contrast-grafic-2026-10-16.json)
