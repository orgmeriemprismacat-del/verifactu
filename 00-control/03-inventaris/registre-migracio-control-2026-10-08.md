# Registre de classificació de 00-control — 2026-10-08

**Estat:** proposta de migració, no moviment executat. Aquest índex conserva les rutes antigues com a fonts canòniques fins a validar referències i executar un PR específic.

| Origen vigent | Categoria objectiu | Condició de trasllat |
|---|---|---|
| `00-control/estat-projecte.md` | `01-governanca/` | Identificar els enllaços entrants i mantenir-ne actualitzat l'índex |
| `00-control/registre-decisions.md` | `01-governanca/` | Preservar la cronologia i qualsevol referència externa |
| `00-control/bloquejos-fitxes-r2.md` | `01-governanca/` | Verificar correspondència amb els casos d'ús |
| `00-control/pla-de-treball.md` | `02-planificacio/` | Distingir pla viu i versions datades |
| `00-control/pla-mestre-verifactu-2026-12-31.md` | `02-planificacio/` | Distingir estimació i estat verificat |
| `00-control/inventari-fonts-pla-2026-09-15.md` | `03-inventaris/` | Referències del catàleg comprovades |
| `00-control/auditoria-auditories-2026-09-23/` | `04-auditories/` | Inventari de blobs i enllaços interns complet |
| `00-control/revisio-codi-drive-2026-09-25/` | `04-auditories/` | Actualitzar enllaços de `codi-drive/README.md` i altres consumidors |
| `00-control/checklist-completitud.md` | `05-qualitat-i-cobertura/` | Validar relacions amb UCs i evidències |
| `00-control/revisio-cobertura-pantalles-2026-10-04/` | `05-qualitat-i-cobertura/` | Identificar referències als JSON, Markdown i altres artefactes |
| `00-control/trello/` i `00-control/trello-import/` | `07-integracions/` | Verificar rutes dels scripts i la gestió de secrets |
| `00-control/guia-xat-pont.md`, `mapa-xats.md` i fitxers datats d'estat | `99-historic/` | Preservar les versions i diferenciar-les dels documents vius |

## Regles de seguretat per al trasllat

1. Comparar `path`, `blob SHA`, mida i total de fitxers abans i després.
2. Revisar enllaços relatius Markdown, rutes absolutes/relatives dels scripts i referències als workflows. La cerca per nom literal no cobreix rutes construïdes dinàmicament.
3. Modificar les referències afectades en el mateix PR del trasllat. Si un consumidor extern no es pot canviar, mantenir un document pont explícit.
4. No eliminar fitxers ni evidències i no moure scripts PHP d'integració amb aquesta fase documental.
5. Registrar la traçabilitat `origen → destinació → commit/PR → verificació` abans del merge.

## Dependències CI pendents

Els filtres `paths` de `sif-checks.yml` i dels workflows UC-009, UC-006/029, UC-010, UC-014 i UC-015 encara han de considerar la ruta històrica `documentacio-pendent-validacio/` quan correspongui. La ruta `documentacio/` futura no s'ha de perdre. La correcció parcial de `sif-checks.yml` es tramita al PR #254; cal una prova real del disparador abans d'integrar-lo.

Aquest registre no acredita producció ni equivalència entre `main` i cap entorn desplegat.
