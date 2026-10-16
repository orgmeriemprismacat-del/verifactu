# UC-058 · Gestionar l'outbox de notificacions

## Identificació i estat

Format documental: **UC v1** · Perfil: `index-v1` · Revisió de portada: **2026-10-16**.

**CONTRAST DE FLUX I CORRECCIÓ DIRECTA DE FITXA · 16/10/2026.** 18 revisions d’afirmacions amb IDs i fonts preservats. Classes, seqüència i activitats del fragment DESENVOLUPAT reescrites. Abast estàtic acotat; resta revisió per pàgina/acció i prova d’entorn. **CONSOLIDACIÓ PARCIAL:** fragments contrastats traspassats al dossier; definició, implementació i proves pendents diferenciades.

**DOCUMENTAT / IMPLEMENTAT / PROVAT / VERIFICAT / DESPLEGAT:** consultar les evidències del tall indicat a cada document. La conformitat de format no certifica exactitud funcional, proves o producció.

[Norma i plantilla comunes](../../00-governanca-documental/format-dossiers-uc-v1.md) · [Manifest del dossier](dossier.json).

## Fitxa funcional

[Document existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-058.md) — **REFERENCIA_NO_REVALIDADA**. Abast funcional i vigència precisats a la revisió del 16/10; recorregut complet i afirmacions restants pendents de contrast. [Fragments contrastats al dossier](10-fragments-contrastats-2026-10-16.md); la referència completa conserva el seu estat.

## UML

| Peça | Document | Estat i cobertura |
| --- | --- | --- |
| Casos d'ús | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-058-gestionar-outbox-notificacions.md) | **REFERENCIA_NO_REVALIDADA** · Document o apartat UML existent localitzat; pendent de revalidar-ne abast, vistes i vigència. |
| Classes | [Obrir document](04-classes-fragment-desenvolupat.md) | **REVISAT_PARCIAL** · Fragment DESENVOLUPAT traspassat i contrastat; SVG/Mermaid existents. FINAL, altres accions i entorn pendents. |
| Seqüència | [Obrir document](05-sequencia-fragment-desenvolupat.md) | **REVISAT_PARCIAL** · Fragment DESENVOLUPAT traspassat i contrastat; SVG/Mermaid existents. FINAL, altres accions i entorn pendents. |
| Activitats | [Obrir document](06-activitats-fragment-desenvolupat.md) | **REVISAT_PARCIAL** · Fragment DESENVOLUPAT traspassat i contrastat; SVG/Mermaid existents. FINAL, altres accions i entorn pendents. |
| Estats | **PENDENT** | **PENDENT** · Peça específica no localitzada per nom/notació en els antecedents indexats; cal comprovar-la manualment. |
| Components | **PENDENT** | **PENDENT** · Peça específica no localitzada per nom/notació en els antecedents indexats; cal comprovar-la manualment. |

[Galeria amb tots els diagrames visibles](01-uml.md).

## Traçabilitat, proves i evidències

- [Fragments funcionals contrastats al dossier](10-fragments-contrastats-2026-10-16.md): Contracte local i/o límits de dependències, fonts i pendents específics; no validació íntegra ni nova prova de negoci.
- [Renderització de 3 fragments DESENVOLUPAT](09-evidencia-fragments-2026-10-16.json): SVG estàtics i Mermaid amb hashes; 3/3 renderitzats, sense certificar flux complet ni entorn.
- [Revisió funcional parcial 16/10/2026](revisio-funcional-2026-10-16.md): Observació específica, components, dependències PR i criteri de comprovació; sense proves de negoci reexecutades.
- [Pla de revisió i referències](02-tracabilitat-i-pendents.md): Índex de documents existents i feina pendent; sense nova prova funcional.

Antecedents enllaçats, **sense promoció ni revalidació del contingut històric**:

- [Fitxa funcional històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-058.md) — NO_REVALIDAT.
- [uc-058-gestionar-outbox-notificacions](../../../documentacio-pendent-validacio/07-uml-integrat/uc-058-gestionar-outbox-notificacions.md) — NO_REVALIDAT.

## Pendents i criteri de tancament

Concretar el procediment de revisió/reconciliació per SENDING ambigu o FAILED i l’autorització del responsable; el servei no fa reintent automàtic universal. Provar pèrdua de resposta SMTP i cancel·lació amb enviament en curs. La presència d’outbox no acredita transport ni lliurament; no es decideix aquí un reenviament nou. Resta completar la UC fora del fragment i acreditar entorn.

Les peces PENDENT o REFERENCIA_NO_REVALIDADA requereixen revisió de contingut. El control automàtic exigeix un pendent explícit; no el dona per resolt.

## Documents conservats

- [Extracte funcional contrastat i pendents acotats](10-fragments-contrastats-2026-10-16.md)
- [Índex de UML existents](01-uml.md)
- [Pla de revisió i referències](02-tracabilitat-i-pendents.md)
- [Revisió funcional parcial 16/10/2026](revisio-funcional-2026-10-16.md)
- [Evidència dels fragments UML](09-evidencia-fragments-2026-10-16.json)
- [Classes · fragment DESENVOLUPAT](04-classes-fragment-desenvolupat.md)
- [Seqüència · fragment DESENVOLUPAT](05-sequencia-fragment-desenvolupat.md)
- [Activitats · fragment DESENVOLUPAT](06-activitats-fragment-desenvolupat.md)
