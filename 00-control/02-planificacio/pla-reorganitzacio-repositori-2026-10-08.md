# Pla controlat de reorganització del repositori — 2026-10-08

## Avís de vigència — 14/10/2026

**Aquest és el pla i l'inventari datats del 08/10/2026, conservats com a evidència històrica; no és una ordre de migració pendent ni un mapa actualitzat de `main`.** En particular, el nom **`documentacio-sense-actualitzar/`** que apareix en les decisions, la matriu i les fases era una **proposta inicial superada**. La ruta **acordada i ja existent** per als documents històrics és [`documentacio-pendent-validacio/`](../../documentacio-pendent-validacio/README.md); la documentació revisada es consolida selectivament a [`documentacio/`](../../documentacio/README.md). **No executar un nou reanomenament massiu ni interpretar la proposta antiga com a decisió vigent.**

Els recomptes, destins candidats, riscos i fases que segueixen corresponen al tall original. Per a cada dossier o UC cal contrastar el codi i les decisions vigents, promoure només contingut revalidat i conservar els ponts d'enllaç i l'històric. La resta del text es manté sense reescriure per preservar la traça de la planificació del 08/10.

**Estat:** proposta auditable; cap trasllat executable autoritzat.
**Font:** arbre recursiu de `main` consultat el 2026-10-08 (7.848 entrades, 7.570 fitxers, 278 directoris; resposta no truncada).
**Principi:** `main` no equival a producció. El desplegament exigeix identificació independent de commit, entorn i evidència.

## Decisions vinculants
- `sif/` es conserva intacte: no es duplica, trasllada ni reconstrueix.
- `original/` serà una referència històrica immutable, preparada per la responsable. No s'hi fan modificacions.
- Els canvis dels canals residiran, després de la conciliació, a `web/`, `intranet/`, `intranet-alumne/` i `intranet-tutor/`.
- `documentacio/` històrica es preservarà íntegrament a `documentacio-sense-actualitzar/`; la nova `documentacio/` només contindrà contingut revisat.
- `00-control/` continua existint i s'ordena per funcions. `.github/` es manté amb dependències revisades.
- Les branques seran temporals, amb PR a `main`. TEST/PREPROD/PROD: registre de commit/release/desplegament; no branques permanents.

## Inventari de l'arbre
| Zona | Fitxers | Directoris | Destí |
| --- | ---: | ---: | --- |
| `codi-drive/` | 5906 | 204 | Conciliar; no moure en bloc |
| `sif/` | 989 | 52 | Intacte |
| `documentacio/` | 585 | 13 | Reanomenar en PR posterior amb comprovació d'enllaços |
| `00-control/` | 73 | 6 | Reordenar només després d'inventari de referències |
| `.github/` | 13 | 2 | Revisar rutes de workflows |
| Arrel | 4 | 0 | README i metadades |

### Desglossament de `codi-drive/`
| Carpeta | Fitxers | PHP | JS | Tractament inicial |
| --- | ---: | ---: | ---: | --- |
| `intranet-actual/` | 714 | 379 | 140 | Baseline candidata, no producció acreditada |
| `intranet-alumne-actual/` | 96 | 55 | 9 | Baseline candidata, dependència del campus |
| `intranet-collaboradors/` | 3517 | 466 | 23 | Tutors/col·laboradors; discriminar circuits i biblioteques |
| `intranet-nova-canvis-verifactu/` | 2 | 2 | 0 | Diferencial candidat, no aplicar cegament |
| `old-intranet/` | 760 | 576 | 22 | Històric; conservar |
| `pay-prisma-cat-canvis-verifactu/` | 38 | 37 | 1 | Conciliar amb `sif/`, no duplicar-lo |
| `web-actual/` | 780 | 495 | 107 | Baseline candidata, no producció acreditada |

La comparació per SHA de blobs detecta 295 grups amb contingut repetit (749 ubicacions totals en aquests grups); **no** implica que siguin redundàncies eliminables.

## Matriu preliminar d'ubicacions
| Origen | Destí candidat | Regla/gate |
| --- | --- | --- |
| `sif/**` | `sif/**` | Cap canvi |
| Codi facilitat per la responsable | `original/<aplicacio>/**` | Hash + data/origen + secrets revisats; immutable |
| `codi-drive/web-actual/**` | Referència de comparació amb `original/web/` i `web/` | Cap moviment fins a validar origen, rutes i canvis |
| `codi-drive/intranet-actual/**` | Referència de comparació amb `original/intranet/` i `intranet/` | Inclou dependències del workflow AO |
| `codi-drive/intranet-alumne-actual/**` | Referència per a `intranet-alumne/` | Validar inclusions externes i autenticació |
| `codi-drive/intranet-collaboradors/**` | Referència per a `intranet-tutor/` | Separar tutors, col·laboradors, tercers i històric |
| `codi-drive/old-intranet/**` | Històric de consulta | No promocionar automàticament a codi vigent |
| `codi-drive/intranet-nova-canvis-verifactu/**` | Pedaços candidats a `intranet/` | Diff semàntic + proves + PR |
| `codi-drive/pay-prisma-cat-canvis-verifactu/**` | Conciliació SIF/canals | No copiar a `sif/` sense auditoria funcional posterior |
| `documentacio/**` | `documentacio-sense-actualitzar/**` | Moviment preservant blobs, inventari, enllaços i historial Git |
| Nova documentació revisada | `documentacio/**` | Estat, fonts i traçabilitat explícits |
| `00-control/**` | `00-control/<categoria>/**` | Relocar per fases, reparar enllaços |
| `.github/**` | `.github/**` | Adaptar paths/scripts quan canviï codi |

## Proposta de `00-control/`
```text
00-control/
  README.md
  01-governanca/          # decisions, estat, riscos
  02-planificacio/        # pla, fases, estimacions
  03-inventaris/          # fonts, dependències, matrius
  04-auditories/          # informes datats; fotografies històriques
  05-qualitat-i-cobertura/# gates, checklists, estat de cobertura
  06-desplegaments/      # manifest TEST/PREPROD/PROD, release, rollback
  07-integracions/       # índexs i scripts Trello (sense tokens)
  99-historic/           # snapshots, context de xats
```
No traslladar automàticament fitxers amb enllaços entrants. Els resultats de prova/evidència d'un UC han de quedar a la documentació/proves del UC i `00-control` ha de contenir-ne l'índex i la decisió de gate, sense còpia duplicada.

## Documentació nova
```text
documentacio/
  README.md
  00-governanca-documental/
  01-arquitectura-i-context/
  02-model-de-dades/
  03-contractes-i-integracions/
  04-casos-us/UC-XXX/
  05-proves-i-evidencies/
  06-compliment-aeat/
  07-operacio-i-desplegaments/
```
Per UC: fitxa funcional, mapa de pàgines/apartats, codi PHP/JS i referències a commit, taules/consultes/migracions, classes-seqüència-activitats ACTUAL/FINAL, matriu de traçabilitat, proves i evidències. Registrar quatre perspectives diferents: ORIGINAL (`original/`), ACTUAL PRODUCCIÓ (desplegament acreditat), DESENVOLUPAT (GitHub ref + commit), FINAL (objectiu). Per a cada afirmació, etiquetar `documentat / implementat / provat / evidenciat / desplegat`; si falta evidència, marcar `pendent de verificar`.

## Dependències i riscos confirmats
- `.github/workflows/intranet-ao-checks.yml` observa `codi-drive/intranet-actual/**` i executa `sh codi-drive/intranet-actual/tests/run_ao_checks.sh`: el trasllat trencaria la ruta. Actualitzar en el mateix PR que mogui el codi i provar el workflow.
- Els README d'arrel i `codi-drive/` enllacen fitxers sota `documentacio/` i `00-control/`. Recalcular enllaços abans del rename.
- L'informe `00-control/revisio-codi-drive-2026-09-25/informe.md` indica dependències del campus de la intranet alumne, escriptures llegades en la candidata de pagament i discrepàncies entre versions d'intranet. És una evidència datada, no una comprovació de producció.
- `.gitignore` ja exclou diversos secrets, però els patrons no garanteixen que no n'existeixin de versionats o literals. Auditoria del Git history, patrons i configuració abans de nous imports.
- Hi ha migracions SQL a `sif/database/migrations/` amb prefixos numèrics repetits en dates semblants: inventariar ordre efectiu i migracions aplicades abans de tocar cap esquema.
- Les Actions no es consideren operatives sense una execució verificable. Validació local/manual més evidència i revisió de PR mentre duri la incidència.

## Fases i acceptació
1. **Baseline**: fixar SHA de `main`, llistar PR oberts, inventari per ruta/hash, escaneig de secrets, arxivar manifest. ACCEPTACIÓ: cap ruta sense classificació preliminar.
2. **Documentació sense moviment**: afegir aquest pla i els esquemes de manifest, fer PR documental. ACCEPTACIÓ: cap canvi a `sif/`, `original/` o binaris; cap workflow editat.
3. **Històric documental**: PR independent per rename preservant tots 585 fitxers, SHA, enllaços interns/externs i rutes de CI. ACCEPTACIÓ: cap pèrdua; informe d'enllaços.
4. **Nova documentació**: crear índexs nous i fer migració selectiva de documents després de revalidació. ACCEPTACIÓ: cap document antic convertit en vigent sense contrast.
5. **Control**: dividir `00-control/` per funcions en PR petits amb matriu old→new. ACCEPTACIÓ: referències actualitzades i snapshots preservats.
6. **Codi per aplicació**: comparar `original/`, `codi-drive/`, `main`, branques, i desplegament acreditat; portar només canvis desenvolupats verificats a carpetes definitives. ACCEPTACIÓ: includes, endpoints, JS, permisos, config, migracions i proves contrastats; rollback definit.
7. **Lliurament i entorns**: registrar release i SHA desplegat a TEST/PREPROD/PROD; verificació funcional i fiscal específica. ACCEPTACIÓ: acta de desplegament amb proves i evidència, no inferida de `main`.

## Bloquejos de seguretat
Cap secret al repositori ni manifest públic; dades personals anonimitzades. No esborrar evidències. No moure codi executable sense mapa de dependències ni proves. No modificar `main` directament. No desplegar.
