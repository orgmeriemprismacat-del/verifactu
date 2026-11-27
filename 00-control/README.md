# Control del projecte VERI*FACTU / SIF


> **Bases de dades (confirmació 10/10/2026):** [Mapa físic de les bases de dades per entorn](../documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md). PAY = `sif_dev`/`sif_test`/`sif_pre`/`factures`; WEB = `web_dev`/`web_pre`/`gestio`; INTRANET = `intra_dev`/`intra_pre`/`intranet_prisma`. WEB i INTRANET **no tenen una BD TEST independent confirmada**. La nomenclatura no acredita connexions ni migracions desplegades.

Aquesta carpeta concentra la **memòria operativa i de governança** del projecte: estat, decisions, plans, auditories, estimacions i criteris de seguiment.

No és el lloc on es demostra que una funcionalitat està implementada: aquesta evidència correspon al codi, proves, CI i evidències versionades.

## Documents vius

- [Inventari viu de funcionalitats de la intranet de gestió](03-inventaris/inventari-funcional-intranet.md): paritat amb l'original, noves funcionalitats, estat de desenvolupament, gates, QA i DEV/PRE/PROD; actualització obligatòria amb cada PR funcional segons [la decisió](01-governanca/DEC-INTRA-INVENTARI-2026-11-27-01.md).

- [Registre viu de casos aparcats, descartats i sense implementació activa](02-planificacio/registre-casos-aparcats-i-descartats.md): decisions d'abast, PR preservades sense merge, controls legacy i criteris de represa. **UC-014a TALLER aparcat el 14/10/2026; no confondre amb una exclusió comercial permanent.**

- [Reconciliació de les 142 UC, decisions, treball integrat i casos fora del catàleg](03-inventaris/reconciliacio-uc-2026-10-12/README.md): fotografia històrica del 12/10/2026; inventari estructural, revisió semàntica i cobertura funcional parcials. Consultar la [nota de vigència del 13/10](04-auditories/2026-10-13-consolidacio-inventari-auditoria-768-773.md) abans de reutilitzar estats de PR.
- `estat-projecte.md`: resum viu de situació, avenços, riscos i pendents.
- [`01-governanca/registre-decisions.md`](01-governanca/registre-decisions.md): decisions preses, alternatives i motiu.
- [Política de preservació de `original/`](01-governanca/politica-preservacio-original-2026-10-09.md): controls preventius i límits mentre s'acaba la càrrega històrica.
- `checklist-completitud.md`: control transversal de completitud.
- [`inventari-fonts-pla-2026-09-15.md`](03-inventaris/inventari-fonts-pla-2026-09-15.md): inventari històric de fonts útil per rastrejar l'origen documental.
- [`07-integracions/trello/`](07-integracions/trello/README.md): regles de taxonomia, propietat i reconciliació amb els taulers en directe. `trello/` es conserva com a pont històric.

## Planificació

Els fitxers `pla-*.md`, estimacions i matrius de planificació són eines de treball. Quan hi hagi conflicte amb l'estat real del codi, CI o una decisió posterior, preval la font més recent i verificable.

## Protocol vigent de treball per cas d'ús

La revisió i reorganització funcional de cada UC es fa **dins del seu xat especialitzat**, no en un únic xat global. Les instruccions, el contracte de traçabilitat i els gates de merge es documenten a:

- [Protocol comú d'auditoria, reorganització, UML i lliurament per UC](04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md).
- [Instrucció reutilitzable per reprendre els xats d'UC](04-auditories/instruccio-xat-uc-2026-10-09.md).

Aquest xat global manté estructura, seguretat, components compartits i coherència entre PR. La situació individual de cada UC es comprova a `documentacio/04-casos-us/UC-XXX/` i al codi/PR que correspongui. **Main no equival a producció.**

## Auditories

Les carpetes i documents d'auditoria conserven:

- què es va revisar;
- sobre quin tall o data;
- quines troballes es van fer;
- quines accions van quedar pendents;
- i quina evidència sustentava la conclusió.

Una auditoria datada és una **fotografia històrica**, no un indicador automàtic de l'estat actual.

## Snapshots i històric

Fitxers amb sufix de data, com `*_2026-09-20.md`, s'han de llegir com a snapshots. Es conserven per traçabilitat, però no s'han d'editar per fingir que són l'estat actual.

Els documents `guia-xat-pont.md`, `mapa-xats.md` i `informacio-a-recuperar-del-xat-antic.md` expliquen una fase anterior de recuperació de coneixement. Són útils com a antecedent, però el projecte actual es governa pel repositori, els commits, les proves, la documentació viva i Trello.

## Trello

Trello és la font de treball en directe. Vegeu [`07-integracions/trello/README.md`](07-integracions/trello/README.md).

Regla de traçabilitat recomanada:

```text
UC / troballa
  -> targeta propietària
  -> commit / PR / fitxer
  -> prova
  -> evidència
  -> documentació actualitzada
```

No s'han de mantenir en aquest repositori còpies massives de targetes privades ni dades sensibles.

## Què hauria d'existir

Perquè el control sigui sostenible:

- cada auditoria important ha de deixar resultat i accions;
- cada canvi funcional rellevant ha de poder vincular-se a UC o paquet;
- les decisions que canvien arquitectura o criteris fiscals han de quedar al registre de decisions;
- els plans antics no s'han d'usar com a font de veritat sense revalidació;
- els README han d'indicar explícitament si una peça és **vigent, històrica, snapshot o evidència**.

## Reorganització de carpetes (2026-10-08)

La classificació per categories és progressiva: alguns documents ja tenen destí canònic a les subcarpetes, d'altres continuen a la ubicació anterior i alguns mantenen ponts de compatibilitat. Cal comprovar cada trasllat a l'inventari i validar enllaços i SHA abans d'actualitzar-ne les referències.

- [Registre de classificació i criteris de migració](03-inventaris/registre-migracio-control-2026-10-08.md).
- [Validació del reanomenament documental](03-inventaris/validacio-rename-documentacio-2026-10-08.md).
- [Pla de reorganització inicial](02-planificacio/pla-reorganitzacio-repositori-2026-10-08.md).

Les carpetes noves amb només README no indiquen encara que els documents estiguin traslladats.

## Migració pilot de documents

S'han reubicat els primers documents històrics i de planificació. Els documents complets es conserven al nou lloc; a les rutes antigues hi ha ponts d'enllaç. Vegeu [l'informe d'integritat del lot](03-inventaris/migracio-pilot-control-2026-10-08.md).

La [migració de governança i planificació](03-inventaris/migracio-governanca-planificacio-2026-10-08.md) documenta tres ubicacions canòniques addicionals, amb integritat per SHA i ponts d'enllaç.

## Lot de preservació històrica

Els fitxers de recuperació del xat antic, la checklist datada de setembre i l'inventari històric de fonts s'han reubicat mantenint un pont d'enllaç a les rutes originals. [Registre de migració i hashes](03-inventaris/migracio-historic-i-fonts-2026-10-08.md).

### Migració de la documentació Trello

Els 13 documents Markdown de Trello es consulten ara des de [`07-integracions/trello/`](07-integracions/trello/README.md). Els scripts de `trello-import/` encara no s'han traslladat. [Inventari SHA del lot](03-inventaris/migracio-trello-documental-2026-10-08.md).
