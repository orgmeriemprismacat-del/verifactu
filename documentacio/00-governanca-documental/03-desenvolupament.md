# 03 · Documentació de desenvolupament

**Finalitat:** explicar com està dissenyat, implementat, provat i mantingut el SIF i les seves integracions. És documentació d'enginyeria; no és automàticament la documentació del producte ni una prova de compliment fiscal.

## Rutes existents: conservar com a fonts

| Font | Contingut / regla |
| --- | --- |
| [Dossiers per UC](../04-casos-us/) | Contracte funcional, accions, rutes, persistència, estat i traçabilitat per UC |
| [UML integrat](../07-uml-integrat/) | Índex/diagrames amb diferents talls històrics; contrastar amb cada dossier UC |
| [UML i fitxes històrics pendents](../../documentacio-pendent-validacio/07-uml-integrat/) | Fonts per a verificació individual, no promoció automàtica |
| [Fitxes funcionals pendents](../../documentacio-pendent-validacio/06-fitxes-funcionals/) | Històric funcional, contrastar codi i decisions vigents |
| [Contractes i integracions](../03-contractes-i-integracions/) | API, callbacks, interoperabilitat i rutes |
| [Model de dades i diagnòstics](../05-bases-de-dades/) | Mapa de BD, diccionaris, decisions d'esquema i controls de consistència |
| [Proves i evidències](../05-proves-i-evidencies/) | Lligam prova/commit/entorn; no assumir que tota prova està executada |
| [Operació i desplegaments](../07-operacio-i-desplegaments/) | Runbooks tècnics, desplegament, rollback i recuperació |
| [Codi SIF](../../sif/) i [canals](../../web/) | Implementació executable i codi adaptador, no documentació homologada |
| [AGENTS.md](../../AGENTS.md) | Invariants de treball, fonts i regles de revalidació |

## Regles per a UC i UML

- Font preferent d'una UC revisada: `documentacio/04-casos-us/UC-XXX/` + codi i proves de l'SHA fixat; un fitxer en `07-uml-integrat` o `documentacio-pendent-validacio` no preval automàticament sobre això.
- Diferenciar **ORIGINAL**, **ACTUAL PRODUCCIÓ**, **DESENVOLUPAT** i **FINAL objectiu**. `main` no acredita desplegament.
- UML **pendent** continua pendent fins a contrast de rutes, serveis, persistència, errors, recuperació i dependències.
- No exigir un UML redundant quan no aporta cap traça; si un tipus no aplica, motivar-ho al dossier.
- Conservar PRs/commits i auditories com a fonts d'evidència, però evitar inserir reiteradament nous informes datats al document de referència final.
- El desenvolupament es pot completar abans de les proves ajornades; descriure **implementat pendent de verificació** i no **validat**.

## Després del primer E2E

Consolidar només el subconjunt d'UML i contractes de la versió amb fonts i hashes verificats, i separar les especificacions internes del manual de producte. No moure massivament la resta del catàleg.
