# VERI*FACTU / SIF PrisMa

**Conciliació entre servidors sense accés SSH:** [SQL de només lectura per a cada BD, 8 exportacions CSV i reconciliador Python provat localment](documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/README.md). Els 4 exports originals són DDL, no registres de negoci; no reutilitzar JOIN inter-BD si WEB, PAY i INTRANET són servidors diferents.

**Implementació dels tres circuits (11/10/2026):** [notificacions SIF→INTRANET, pla de ponts WEB i custòdia `factura_log`, amb estat exacte i proves pendents](documentacio/05-bases-de-dades/IMPLEMENTACIO-TRES-CIRCUITS-DEV-2026-10-11.md). Aquest codi és **en branca** i no certifica una execució E2E ni un desplegament.

**Revisió dels ponts amb PHP i diagnòstic de només lectura:** [auditoria WEB–SIF–INTRANET–GESTIÓ](documentacio/05-bases-de-dades/AUDITORIA-PONTS-PHP-4-BD-2026-10-11.md), [mapa detallat amb Mermaid](documentacio/05-bases-de-dades/MAPA_RELACIONS_4_BD_DEV_2026-10-11.md), [inventari de taules CSV](documentacio/05-bases-de-dades/inventari_taules_4bd_dev.csv), [inventari de FKs i ponts CSV](documentacio/05-bases-de-dades/inventari_relacions_4bd_dev.csv) i [SQL read-only de contrast](documentacio/05-bases-de-dades/diagnostics/2026_10_11_4bd_cross_db_preflight_readonly.sql). Encara no hi ha evidència de resultats MySQL d'aquestes consultes.

**Foto física de les quatre BDs DEV, 11/10/2026:** [mapa de relacions i discrepàncies](documentacio/05-bases-de-dades/MAPA-RELACIONS-4-BD-DEV-2026-10-11.md). `sif_dev` 90 taules, `web_dev` 67, `intra_dev` 17 i `gestio_dev` 13; aquest mapa distingeix FK reals i referències entre serveis.

**Catàleg complet PAY/SIF (89 taules declarades):** [diccionari funcional per taula, relacions i migracions](documentacio/05-bases-de-dades/DICCIONARI-FUNCIONAL-SIF-DEV-2026-10-11.md), complement dels annexos de columnes. Per a una `sif_dev` **buida**: [bootstrap SQL preparat, encara pendent de prova MySQL](sif/database/bootstrap/sif_dev_full_2026-10-11.sql).


> **Bases de dades (confirmació 10/10/2026):** [Mapa de bases de dades i entorns confirmats](documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md). PAY = `sif_dev`/`sif_test`/`sif_pre`/`factures`; WEB = `web_dev`/`web_pre`/`gestio`; INTRANET = `intra_dev`/`intra_pre`/`intranet_prisma`. WEB i INTRANET **no tenen un esquema TEST independent confirmat**. Aquesta informació és de nomenclatura, no acredita el desplegament ni la configuració efectiva.

Repositori tècnic i documental del projecte de centralització de facturació, cobrament i traçabilitat fiscal de PrisMa, amb el **SIF de `pay.prisma.cat`** com a nucli de confiança.

Aquest repositori ja no és només un “projecte pont” documental: conté **codi executable, model de dades, migracions, APIs, workers, proves, documentació funcional, UML, auditories, evidències i còpies legacy de contrast**.

> **Estat:** projecte en desenvolupament i auditoria. La presència de codi, una fitxa o una prova no implica desplegament a producció ni autorització de posada en marxa.

## Objectiu

El projecte busca substituir progressivament les escriptures fiscals i de cobrament disperses entre web, intranets i scripts legacy per una frontera centralitzada:

```text
web / ecommerce / intranet / portals
                 |
                 v
        adaptadors autenticats
                 |
                 v
        SIF · pay.prisma.cat
  factures · cobraments · Redsys
  documents · traça · incidències
                 |
                 v
          BD fiscal / AEAT
```

Principis: immutabilitat fiscal, rectificació en lloc d'edició destructiva, numeració central, cadena de hash, idempotència amb comparació de payload, cues i reintents, auditoria append-only i reconciliació amb sistemes legacy.

## Fonts de veritat

| Àmbit | Font principal |
| --- | --- |
| Codi SIF executable | `sif/` |
| Model físic | `sif/database/migrations/` |
| Proves executables | `sif/tests/` i workflows de `.github/` |
| Estat i decisions del projecte | `00-control/` |
| Documentació funcional i fiscal històrica pendent de validar | `documentacio-pendent-validacio/` |
| Fitxes funcionals UC | `documentacio-pendent-validacio/06-fitxes-funcionals/` (històric, pendent de revalidar) |
| UML i auditories UC | `documentacio-pendent-validacio/07-uml-integrat/` (històric, pendent de revalidar) |
| Evidències versionades | `documentacio-pendent-validacio/09-evidencies/` i `documentacio-pendent-validacio/09-proves-qa/` (històric) |
| Codi anterior per contrast | `codi-drive/` |
| Planificació de treball | Trello en directe; el repo només en conserva regles i mapes no sensibles |

## Estructura del repositori

- `sif/`: **nucli executable** del SIF: domini, serveis, repositoris, API, scripts, migracions i proves.
- `documentacio-pendent-validacio/`: documentació històrica conservada, encara no revalidada. Els dossiers revisats es publiquen progressivament a `documentacio/04-casos-us/UC-XXX/`, amb estat i evidències diferenciats.
- `00-control/`: estat del projecte, decisions, planificació, auditories i criteris de seguiment.
- `codi-drive/`: còpies de sistemes actuals/històrics per contrastar integració i migració; **no és el nou SIF desplegable**.
- `.github/`: automatització CI i controls del repositori.

## Estat: com s'ha de llegir

Per a qualsevol cas d'ús o component s'han de separar almenys cinc dimensions:

1. **Documentat** — hi ha requisit, fitxa o decisió.
2. **Implementat** — existeix codi executable integrat.
3. **Provat** — hi ha prova automatitzada o validació reproduïble.
4. **Evidenciat** — el resultat està vinculat a commit/CI/preproducció o evidència conservada.
5. **Desplegat** — s'ha aplicat a l'entorn corresponent.

No s'ha de deduir un estat dels altres. Una fitxa completa no prova implementació; una suite verda no acredita producció; un `GO` tècnic no és una autorització operativa.

## Casos d'ús i paquet documental objectiu

El catàleg manté **142 IDs/variants UC canònics**. Cada UC ha de poder traçar, quan aplica:

```text
UC-XXX
├── fitxa funcional
├── fitxa integrada / cas d'ús ACTUAL i FINAL
├── diagrama de classes ACTUAL / FINAL
├── diagrama de seqüència ACTUAL / FINAL
├── activitats ACTUAL / FINAL per pàgina o apartat
├── auditoria i matriu de traçabilitat
├── codi / migracions / API afectades
├── proves
└── evidències
```

L'objectiu no és fabricar diagrames perquè sí: cada peça ha de distingir **què existeix avui**, **què és el disseny final** i **què queda pendent**.

## Desenvolupament i proves

Punt d'entrada tècnic: [`sif/README.md`](sif/README.md).

Per a proves locals, migracions i preflight: [`sif/tests/README.md`](sif/tests/README.md).

Els resultats de CI i les evidències datades són fotografies d'un commit concret. Per decidir si un canvi es pot integrar o desplegar, cal contrastar sempre el **commit actual** amb els checks corresponents.

## Documentació

Documentació revisada per UC: [`documentacio/README.md`](documentacio/README.md). Documentació històrica pendent de validació: [`documentacio-pendent-validacio/README.md`](documentacio-pendent-validacio/README.md). La migració i validació són selectives; la presència d'un dossier a `documentacio/` no acredita per si sola el tancament de la UC.

Les carpetes `*_2026-..`, documents datats i snapshots es conserven com a història/evidència. No substitueixen els documents vius sense una indicació explícita.

## Control del projecte

Punt d'entrada: [`00-control/README.md`](00-control/README.md).

Trello és la font de treball en directe. Els README de control no han d'intentar congelar recomptes massius que queden obsolets: han de descriure taxonomia, propietat de les tasques, traçabilitat i criteris.

## Legacy

[`codi-drive/README.md`](codi-drive/README.md) documenta les còpies de web, intranets i altres sistemes. Aquestes còpies serveixen per entendre comportament actual, detectar mutacions que s'han de retirar i validar la transició al SIF.

**Legacy no és autoritat del disseny final** i no s'ha de desplegar des d'aquest directori.

## Criteri de tancament

Una peça no es considera completa només perquè existeixi. El tancament real exigeix, segons l'abast:

- requisit i decisions resoltes;
- codi integrat a `main`;
- model/migracions coherents;
- permisos i seguretat verificats;
- proves unitàries/integració/E2E pertinents;
- evidència vinculada al commit;
- documentació i UML actualitzats;
- preproducció quan sigui necessària;
- i, separadament, decisió formal de desplegament/activació.

## Històric del projecte pont

Els mecanismes antics de “xat pont”, recuperació de converses i snapshots es mantenen a `00-control/` com a **històric de gestió del coneixement**. Ja no defineixen la identitat principal del repositori.
