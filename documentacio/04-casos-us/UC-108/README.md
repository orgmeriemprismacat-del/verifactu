# UC-108 · Tastet gratuït — dossier d'auditoria vigent

## Identificació i estat

Format documental: **UC v1** · Perfil: `index-v1` · Revisió de portada: **2026-10-16**.

**CONTRAST GRÀFIC I PÀGINES/PERMISOS · 16/10/2026.** Tres vistes visibles a GitHub i 1 superfícies HTTP relacionades inventariades. Signatures i contracte de fragment, no recorregut exhaustiu. Fitxa existent corregida; sense tancament E2E ni desplegament. **CONSOLIDACIÓ PARCIAL:** fragments contrastats traspassats al dossier; definició, implementació i proves pendents diferenciades.

**DOCUMENTAT / IMPLEMENTAT / PROVAT / VERIFICAT / DESPLEGAT:** consultar les evidències del tall indicat a cada document. La conformitat de format no certifica exactitud funcional, proves o producció.

[Norma i plantilla comunes](../../00-governanca-documental/format-dossiers-uc-v1.md) · [Manifest del dossier](dossier.json).

## Fitxa funcional

[Document existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-108.md) — **REFERENCIA_NO_REVALIDADA**. Fitxa existent amb correcció d’actors/permisos i fonts de pàgines. Resta d’afirmacions i recorregut complet pendents. [Fragments contrastats al dossier](10-fragments-contrastats-2026-10-16.md); la referència completa conserva el seu estat.

## UML

| Peça | Document | Estat i cobertura |
| --- | --- | --- |
| Casos d'ús | [Obrir document](13-prova-integrada-cinc-classes-2026-10-10.md) | **REFERENCIA_NO_REVALIDADA** · Referència amb notació o apartat del tipus; cobertura DESENVOLUPAT/FINAL i renderització pendents de revalidar. |
| Classes | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-108-implementacio-hardening-2026-09-29.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Seqüència | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-108-implementacio-hardening-2026-09-29.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Activitats | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-108-implementacio-hardening-2026-09-29.md) | **REFERENCIA_NO_REVALIDADA** · SVG i font editable de contrast parcial. No revalida totes les vistes ni el diagrama íntegre. |
| Estats | **PENDENT** | **PENDENT** · No s'ha identificat una peça específica en els documents UML examinats; revisió manual necessària. |
| Components | **PENDENT** | **PENDENT** · No s'ha identificat una peça específica en els documents UML examinats; revisió manual necessària. |

## Traçabilitat, proves i evidències

- [Fragments funcionals contrastats al dossier](10-fragments-contrastats-2026-10-16.md): Contracte local i/o límits de dependències, fonts i pendents específics; no validació íntegra ni nova prova de negoci.
- [Contrast gràfic, pàgines i permisos](revisio-grafica-pagines-permisos-2026-10-16.md): Mètodes/línies, gates terminals, sessió, rols, CSRF i abast per frontera; revisió parcial.
- [Evidència de 3 SVG i fonts editables](10-evidencia-contrast-grafic-2026-10-16.json): Estil comú i hashes. No promociona el perfil ni certifica E2E.
- [Revisió funcional parcial 16/10/2026](revisio-funcional-2026-10-16.md): Observació específica, components, dependències PR i criteri de comprovació; sense proves de negoci reexecutades.
- [00-auditoria-i-fitxa-2026-10-09](00-auditoria-i-fitxa-2026-10-09.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.
- [02-matriu-tracabilitat-i-acceptacio](02-matriu-tracabilitat-i-acceptacio.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.
- [06-frontera-transaccional-i-proves-2026-10-09](06-frontera-transaccional-i-proves-2026-10-09.md): Evidència o auditoria conservada del seu propi tall; no reexecutada ni revalidada en aquest lot.

Antecedents enllaçats, **sense promoció ni revalidació del contingut històric**:

- [Fitxa funcional històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-108.md) — NO_REVALIDAT.
- [uc-108-activitats-pagines-tastets-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-108-activitats-pagines-tastets-actual-final.md) — NO_REVALIDAT.
- [uc-108-auditoria-tracabilitat-2026-09-29](../../../documentacio-pendent-validacio/07-uml-integrat/uc-108-auditoria-tracabilitat-2026-09-29.md) — NO_REVALIDAT.
- [uc-108-classes-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-108-classes-actual-final.md) — NO_REVALIDAT.
- [uc-108-implementacio-hardening-2026-09-29](../../../documentacio-pendent-validacio/07-uml-integrat/uc-108-implementacio-hardening-2026-09-29.md) — NO_REVALIDAT.
- [uc-108-sequencies-actual-final](../../../documentacio-pendent-validacio/07-uml-integrat/uc-108-sequencies-actual-final.md) — NO_REVALIDAT.
- [uc-108-tastet-repte-gratuit](../../../documentacio-pendent-validacio/07-uml-integrat/uc-108-tastet-repte-gratuit.md) — NO_REVALIDAT.
- [uc-108-vistes-grafiques-activitats-pagines](../../../documentacio-pendent-validacio/07-uml-integrat/uc-108-vistes-grafiques-activitats-pagines.md) — NO_REVALIDAT.

## Pendents i criteri de tancament

Completar contrast de totes les branques/callers i les sis peces UML, permisos per recurs i proves d’entorn. Els stubs terminals i canals sense bootstrap no acrediten flux habilitat. Vegeu revisio-grafica-pagines-permisos-2026-10-16.md.

Les peces PENDENT o REFERENCIA_NO_REVALIDADA requereixen revisió de contingut. El control automàtic exigeix un pendent explícit; no el dona per resolt.

## Documents conservats

[Portada anterior conservada íntegra](README-abans-format-v1-2026-10-16.md) · SHA-256 `e0b0f435969c439784cf1dbb9f6b4990985ef34f05627346a6ea511b4539c77e`. La nova portada substitueix només la navegació; les decisions, els estats i els límits del contingut anterior no queden derogats.

- [Extracte funcional contrastat i pendents acotats](10-fragments-contrastats-2026-10-16.md)
- [00-auditoria-i-fitxa-2026-10-09](00-auditoria-i-fitxa-2026-10-09.md)
- [01-uml-actual-final-reconciliats](01-uml-actual-final-reconciliats.md)
- [02-matriu-tracabilitat-i-acceptacio](02-matriu-tracabilitat-i-acceptacio.md)
- [03-validacio-contracte-post-2026-10-09](03-validacio-contracte-post-2026-10-09.md)
- [04-transport-frontend-post-i-token-2026-10-09](04-transport-frontend-post-i-token-2026-10-09.md)
- [05-frontera-backend-post-2026-10-09](05-frontera-backend-post-2026-10-09.md)
- [06-frontera-transaccional-i-proves-2026-10-09](06-frontera-transaccional-i-proves-2026-10-09.md)
- [07-contracte-ruta-real-post-2026-10-09](07-contracte-ruta-real-post-2026-10-09.md)
- [08-inventari-esquema-legacy-readonly-2026-10-09](08-inventari-esquema-legacy-readonly-2026-10-09.md)
- [09-read-model-consultes-i-idempotencia-2026-10-09](09-read-model-consultes-i-idempotencia-2026-10-09.md)
- [10-revalidacio-transaccional-doble-lectura-2026-10-09](10-revalidacio-transaccional-doble-lectura-2026-10-09.md)
- [11-classificacio-outcome-commit-rollback-release-2026-10-10](11-classificacio-outcome-commit-rollback-release-2026-10-10.md)
- [12-sessio-mysql-estricta-i-prova-dos-clients-2026-10-10](12-sessio-mysql-estricta-i-prova-dos-clients-2026-10-10.md)
- [13-prova-integrada-cinc-classes-2026-10-10](13-prova-integrada-cinc-classes-2026-10-10.md)
- [14-corregir-fals-positiu-prova-get-lock-2026-10-10](14-corregir-fals-positiu-prova-get-lock-2026-10-10.md)
- [15-prova-lectura-real-controlada-sense-alta-2026-10-10](15-prova-lectura-real-controlada-sense-alta-2026-10-10.md)
- [16-indexos-uniques-global-vs-estat-nullabilitat-2026-10-10](16-indexos-uniques-global-vs-estat-nullabilitat-2026-10-10.md)
- [Revisió funcional parcial 16/10/2026](revisio-funcional-2026-10-16.md)
- [Contrast gràfic i permisos](revisio-grafica-pagines-permisos-2026-10-16.md)
- [Evidència dels fragments gràfics](10-evidencia-contrast-grafic-2026-10-16.json)
