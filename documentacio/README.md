# Documentació vigent del projecte VERI*FACTU / SIF

**Estat de l'espai:** estructura en ús i dossiers de diverses UC ja incorporats a `04-casos-us/`. El contingut es valida individualment; l'existència d'un dossier no acredita proves, integració completa ni desplegament. Aquest README no certifica com a vigent cap fitxa o diagrama històric.

La documentació històrica es conserva a [documentacio-pendent-validacio](../documentacio-pendent-validacio/README.md), que és la ruta acordada i ja existent a `main`. No fer un segon reanomenament; cal revisar-ne les referències, els enllaços i els workflows abans de retirar cap compatibilitat. No copiar ni reclassificar en bloc les fitxes antigues.

## Quatre perspectives obligatòries

| Perspectiva | Evidència exigida |
|---|---|
| ORIGINAL | Fitxer/ruta sota original/, commit i SHA de contingut; referència històrica, no necessàriament producció |
| ACTUAL PRODUCCIÓ | Versió i hash realment desplegats i comprovats en l'entorn corresponent |
| DESENVOLUPAT | Codi existent sota sif/ o canals, branca, commit, PR, estat de proves |
| FINAL | Objectiu acordat i justificat, sense atribuir-li desplegament |

Per cada afirmació distingim: **documentat**, **implementat**, **provat**, **evidenciat** i **desplegat**. Cap categoria implica automàticament les altres. Una prova de CI en estat failure o sense evidències no és prova superada. main no és sinònim de PROD.

## Organització objectiu

| Àmbit | Ruta de destinació (materialització progressiva) |
|---|---|
| Política documental i fonts | 00-governanca-documental/ |
| Arquitectura, fluxos i sistemes | 01-arquitectura-i-context/ |
| Bases de dades i migracions | 02-model-de-dades/ |
| HTTP, callbacks i integracions | 03-contractes-i-integracions/ |
| Fitxes, UML i traçabilitat | 04-casos-us/UC-XXX/ |
| Proves i evidències | 05-proves-i-evidencies/ |
| Compliment i versions AEAT | 06-compliment-aeat/ |
| Procediments operatius i versions desplegades | 07-operacio-i-desplegaments/ |

Les carpetes objectiu només s'han de materialitzar quan hi hagi contingut revisat i traçable, no amb fitxes inventades ni documents històrics copiats.

## Procediment transversal per a les UC

Cada UC s'audita i s'executa al seu xat, amb el [protocol canònic de revisió i reorganització](../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md). Aquest protocol exigeix recuperar auditoria/PR existents, comparar ORIGINAL/ACTUAL PRODUCCIÓ/DESENVOLUPAT/FINAL, revisar les dependències i completar els UML i les proves per pàgina i apartat; el xat de reorganització només coordina els canvis transversals.

La [instrucció reutilitzable per als xats](../00-control/04-auditories/instruccio-xat-uc-2026-10-09.md) evita crear indicacions divergents entre UC. Cap resultat parcial o codi fusionat es converteix automàticament en UC acabada o producció desplegada.

## Contracte mínim d'una UC

Fitxa funcional; mapa de pàgines/apartats; PHP i JS amb rutes, mètodes, línies i commit; bases de dades, taules, escriptures, migracions i permisos; classes ACTUAL/FINAL, seqüència ACTUAL/FINAL, activitats ACTUAL/FINAL **per pàgina o apartat**; matriu de traçabilitat; proves executades; evidència reproduïble; GAPs, criteris d'acceptació i decisió de tancament.

No confondre els UML del codi ORIGINAL amb el comportament ACTUAL PRODUCCIÓ sense comprovació del desplegament. La vista DESENVOLUPAT es fixa per SHA; la vista FINAL descriu el futur.

## Auditories parcials amb fonts contrastades

- [UC-002 · frontera de cobrament, estat ORIGINAL / main / PR #242 i pendents de PROD](04-casos-us/UC-002/00-auditoria-baseline-cobrament-2026-10-09.md). **Auditoria estàtica parcial:** no equival a fitxa funcional/UML final ni a funcionalitat provada o desplegada.


## Decisions AEAT contrastades

- [Exclusió funcional F3 — decisió DEC-AEAT-F3-2026-10-04](06-compliment-aeat/abast-tipus-factura-aeat.md): revisió del contracte SIF i de la política fiscal; sense afirmació de BD real verificada ni autorització de producció.
- [Matriu de superfícies F3 contrastades](06-compliment-aeat/matriu-superficies-f3-2026-10-10.md): propietat del codi, constructors, canals i decisió de trasllat, amb SHA de cada fitxer revisat.
- [Declaració interna F3 — esborrany pendent de signatura i contrast de dades](06-compliment-aeat/declaracio-interna-abast-f3-2026-10-10.md): document d'abast funcional, amb limitacions de la certificació històrica.
- [Expedient de proves i evidència F3](05-proves-i-evidencies/AEAT-F3/README.md): auditor CLI existent, controls CI històrics, discrepància de l'API/worker a main i verificacions pendents; PR #313/#324.

## Fonts de control i inici de l'auditoria

- [Auditoria inicial verificada de l'estructura i migració](../00-control/03-inventaris/auditoria-baseline-main-bf4ab5e-2026-10-08.md)
- [Governança i decisions](../00-control/README.md)
- [Nucli executable del SIF](../sif/README.md)
- [Còpies de contrast](../codi-drive/README.md)

**Restriccions vigents:** no editar original/, no moure/reconstruir sif/, no eliminar evidències, no moure codi executable sense mapa de dependències, no modificar directament main ni desplegar en aquesta reorganització.
