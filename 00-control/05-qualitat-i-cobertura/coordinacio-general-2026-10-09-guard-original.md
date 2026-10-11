# Coordinació general — errors del guard d'original · 2026-10-09

**Propietari:** Codex GENERAL. **Branca:** `codex/guard-original-errors-2026-10-09`.
**Base de treball:** `c34e0aa4afe36370a044c60d92cbc1fdad0aa322`.
**Main recontrastat abans de publicar:** `e80177106`; cap canvi addicional als scripts del guard ni al seu workflow.
**Abast:** una correcció del control de repositori i les regressions corresponents. No modifica fitxers `original/`, codi de les UC, dades ni criteris fiscals.

## Coordinació i procedència

Aplicats el [protocol comú](../04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md), la [instrucció UC](../04-auditories/instruccio-xat-uc-2026-10-09.md) i la [política de preservació](../01-governanca/politica-preservacio-original-2026-10-09.md). Recuperats el registre anterior de [proves del guard](prova-guard-original-2026-10-09.md) i la [PR de CI de canals #308](https://github.com/orgmeriemprismacat-del/verifactu/pull/308).

Consultades les llistes completes de fitxers de 45 PR obertes a l'inici de la represa i les branques remotes. Cap PR consultada modifica aquests dos scripts o `original-immutability.yml`. La branca històrica `security/guard-original-new-secrets-2026-10-09` continua al remot; s'ha llegit i contrastat el codi real ja incorporat a main, sense importar de nou aquell lot. Refresc posterior de main sense canvis coincidents. Reutilitzat el worktree net després de publicar l'actualització de #308, però amb una **branca nova des de main**, sense dependència de #308.

Segona consulta abans de publicar: 54 PR obertes; inspeccionades les llistes de les 10 PR noves respecte de la primera consulta, també sense coincidències amb els fitxers d'aquest lot.

## Defecte reproduït: SEC-ORIGINAL-GIT-ERROR

A la base, el guard llegeix el resultat de Git amb:

```bash
done < <(git diff --name-status -z --no-renames "$base" "$head" -- 'original/')
```

Una fallada de la substitució de procés no es propaga al bucle. Amb dos commits vàlids, si `git diff` retorna error sense dades, el bucle veu zero canvis i el script imprimeix `OK`, retornant 0. Un diff interromput també podria produir una llista incompleta.

**Reproducció local abans de corregir:** funció Git de prova que delega `cat-file` al binari real però fa que `diff` retorni **42**; s'invoca el guard amb `HEAD HEAD`. Resultat observat: **guard exit 0** i `OK: cap original preexistent alterat; 0 fitxer(s) nous.` La reproducció no altera cap original ni provoca corrupció real del repositori.

## Canvi implementat

- El guard desa el diff en un fitxer temporal creat amb `mktemp` i comprova que Git hagi acabat amb èxit **abans de llegir cap registre**.
- Si no pot preparar el temporal o Git falla, retorna **2**, amb diagnòstic de comparació no verificada. No imprimeix `OK` ni dona per acceptada una sortida parcial.
- Manté el protocol de sortida: **0** = comparació vàlida/permesa; **1** = canvi prohibit per política; **2** = ús o comparació no verificables.
- Conserva registres NUL, `--no-renames`, altes provisionals i bloqueig de noms sensibles. `--no-ext-diff` evita executar un diff extern configurat.
- El temporal del guard s'elimina amb `trap`; les proves només esborren repositoris temporals després de resoldre'n la ruta absoluta i comprovar el prefix dins del directori temporal.
- Les proves comparen el **codi exacte**; abans una fallada arbitrària també es podia comptar com a rebuig correcte.
- El workflow executa les regressions abans de comprovar el diff de la PR/push i s'activa també quan canvia el fitxer de tests. Checkout sense persistir credencials i timeout de 5 minuts.

## Proves executades

Entorn: Windows + Git Bash 5.3.9, repositoris Git temporals amb fitxers ficticis, cap servei extern. Fitxers de treball exactes del lot.

```bash
bash -n .github/scripts/check-original-immutability.sh
bash -n .github/scripts/test-original-immutability.sh
bash .github/scripts/test-original-immutability.sh
bash .github/scripts/check-original-immutability.sh HEAD HEAD
actionlint -shellcheck= -pyflakes= .github/workflows/original-immutability.yml
git diff --check
```

| Escenari | Codi esperat i observat |
|---|---|
| Alta PHP, canvi extern, cap canvi | 0 (3 casos) |
| Modificació, eliminació, client secret, credencials, clau privada, .env | 1 (6 casos) |
| Reanomenament d'original, canvi de mode executable | 1 (2 casos) |
| Git diff falla sense dades, Git diff escriu una alta parcial i falla | 2 (2 casos) |
| Base inexistent, head inexistent, argument absent | 2 (3 casos) |

**16/16 escenaris correctes.** En els dos errors de diff també es comprova que no s'hagi imprès cap alta acceptada. Syntax Bash i actionlint 1.7.12 sense errors; ShellCheck/pyflakes no executats.

Repetida la reproducció original després de corregir: `git diff` injectat retorna 42 → **guard exit 2**, diagnòstic de comparació fallida i cap `OK`. Comparació real `HEAD HEAD` → **0**, sense canvis d'original.

## Avanços i dependències dels altres lots

- **#308 actualitzada**, HEAD `30aeebe82d5b911fc970cd16f70dbfef57319dab`, base `c34e0aa4a`: incorpora el runner de transport UC-108. **96 comprovacions locals**, 15 PHP i 3 JS sense errors; Node 22.17.1, PHP 8.4.22. Els runs nous acaben en failure; [run 37888914441](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37888914441), job `113685145680`, `steps=null`.
- **UC-111/#290:** executat el verificador sobre els fitxers complets. Confirma estàticament mutació legacy → SMTP → SIF, `NO_GO_CONFIRMED`, `safe_for_cutover=false`; `--require-safe` retorna 1. No comptar-ho com a prova funcional superada ni activar el handler.
- **Nous canvis a main durant el lot:** `14428b633` afegeix frontera backend pura UC-108 i `e80177106` incorpora guard inert UC-012 amb CSRF compartit; `d0bb549aa` documenta SQL/SMTP d'UC-002. No s'han auditat ni provat dins d'aquest lot del guard. Ampliació de la CI de canals sobre aquests nous runners: següent treball independent.
- **Bloqueig de compte Actions:** la sessió anterior va acreditar per anotació de GitHub pagaments fallits o límit de despesa insuficient. Els errors remots sense steps no són regressions funcionals provades. No s'han canviat límits, pla ni mètodes de pagament.
- **Producció/enforcement:** no s'ha desplegat ni modificat protecció de branques. Una prova local del guard no garanteix que GitHub el faci obligatori; la política vigent continua advertint aquest límit.

## Estat i continuïtat

| Dimensió | Estat del lot |
|---|---|
| DOCUMENTAT | Defecte, reproducció, canvi, propietat i límits |
| IMPLEMENTAT | Guard, regressions i workflow en branca pròpia |
| PROVAT | 16/16 escenaris locals; errors de Git abans/després; Bash/actionlint |
| VERIFICAT | Comportament local del guard; execució remota pendent |
| DESPLEGAT | No; no s'ha integrat aquest lot a main |
| PENDENT | Revisió de PR i execució Actions quan es resolgui el compte; protecció obligatòria no acreditada |

Següent lot general: actualitzar #308 amb els runners nous UC-108/012, contrastant els helpers d'autorització/CSRF comuns i mantenint separats els scripts de diagnòstic NO-GO. Reconsultar main i les PR abans de començar; no recuperar candidates funcionals antigues en bloc.
