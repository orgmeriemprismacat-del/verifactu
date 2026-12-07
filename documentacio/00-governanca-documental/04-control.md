# 04 · Documentació de control, governança i auditoria

**Finalitat:** saber per què s'ha pres una decisió, què s'ha revisat, qui té la responsabilitat d'una acció i quines evidències sustenten una conclusió. Aquesta documentació és **interna de projecte**.

## Font existent: `00-control/` (no moure)

| Secció | Funció |
| --- | --- |
| [01-governanca](../../00-control/01-governanca/) | Registre canònic de decisions aprovades i superades, responsables i polítiques |
| [02-planificacio](../../00-control/02-planificacio/) | Plans, prioritats i tasques aparcades |
| [03-inventaris](../../00-control/03-inventaris/) | Fonts, cobertura i matrius de reconciliació |
| [04-auditories](../../00-control/04-auditories/) | Fotografies datades, SHAs revisats, troballes i pendents |
| [05-qualitat-i-cobertura](../../00-control/05-qualitat-i-cobertura/) | Gates, checklists i cobertura |
| [06-desplegaments](../../00-control/06-desplegaments/) | Manifests i decisions de release, sense atribuir desplegament no verificat |
| [07-integracions](../../00-control/07-integracions/) | Índexs/traçabilitat amb Trello i altres eines |
| [99-historic](../../00-control/99-historic/) | Antecedents conservats sense reetiquetar-los com a actuals |

## Regles

- No lliurar massivament Markdown d'auditories, plans o reconciliacions de PR com a documentació de producte o de compliment fiscal.
- Els controls poden alimentar un **annex de traçabilitat** de release: ID de decisió, document canònic, commit, prova, evidència i aprovació.
- Conservar els reports datats i `SUPERADA PER`; no esborrar-los ni convertir-los en estat actual canviant el títol.
- L'autoritat del registre de decisions no es mou: [registre canònic](../../00-control/01-governanca/registre-decisions.md).
- Trello continua sent el seguiment de treball; no mantenir una segona còpia massiva ni contradictòria dins del lliurament.
