# Revisió de cobertura funcional del 04/10/2026

Aquest paquet publica la revisió de pantalles, funcionalitats i casos d’ús elaborada a partir de GitHub. La fotografia analitzada és el commit `d3fcc829c319b27ec97d8e02d1cf800ec953739b` del 04/10/2026; la publicació es prepara el 05/10/2026 sobre un main posterior.

**Llegir primer:** [informe i conclusions](informe-cobertura.md).

## Contingut

| Document | Què conté |
| --- | --- |
| [Matriu de cobertura](cobertura-pantalles.md) · [JSON](cobertura-pantalles.json) | 239 entrades de pantalles, rutes i plantilles, amb funcionalitat, UC relacionats, cobertura i feina pendent. |
| [Peces a crear o ampliar](peces-a-crear.md) · [JSON](peces-a-crear.json) | 18 famílies candidates, 10 grups d’ampliacions i 2 formalitzacions de CSV ja documentats. |
| [Estat dels 142 casos](estat-142-casos.md) · [JSON](estat-142-casos.json) | Síntesi de diagrames, auditoria i implementació al tall de la revisió. |
| [Annex conceptual](annex-192-pantalles.md) · [JSON](annex-192-pantalles.json) | Correspondència proposada de les 192 pantalles/accions de la documentació prèvia. |
| [Variants i plantilles](variants-plantilles.md) · [JSON](variants-plantilles.json) | 60 variants agrupades per objectiu funcional, amb límits de la revisió. |
| [Rutes web](rutes-web.md) · [JSON](rutes-web-verificades.json) | 127 regles PHP contrastades amb l’arbre de GitHub. |
| [Manifest](manifest-final.json), [recomptes](resum-final.json), [validació](validacio-lliurament.json) | Referències i hashes de fonts, resum estructurat i resultat de les comprovacions documentals. |

## Com interpretar els resultats

Els identificadors GAP/AMP/FOR són identificadors de treball d’aquesta revisió. No creen IDs canònics ni tanquen casos. Les 239 entrades inclouen variants de formulari; no equivalen a 239 casos d’ús.

Els estats tècnics, referències de PR i pendents es conserven com a fotografia del tall indicat. Cal contrastar els canvis posteriors de main abans d’utilitzar-los per planificar implementació. Aquesta publicació no revalida l’execució dels casos ni el desplegament productiu.

## Validació del paquet

Comprovats els recomptes 239/18/10/2, els enllaços entre documents, els IDs i els camins de GitHub referenciats al tall. La revisió original va verificar 351 fonts i 393 documents reutilitzats contra l’arbre de GitHub. El paquet inclou les conclusions i dades de traçabilitat; les fonts del repositori s’enllacen al seu commit.
