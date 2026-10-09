# Lot 3 — Reconciliació de l'índex de rutes històric amb main

**Tall GitHub nou:** `bf4ab5e61edb8a5059ecc902a20c504c29572e3f` (09/10/2026).
**Font històrica:** `00-control/revisio-codi-drive-2026-09-25/rutes-i-crides.json`, que declara explícitament una resolució aproximada de literals, no una prova que les pàgines es carreguin. **La font de 25/09 NO constitueix inventari actual de codi.**

## 1. Resultat global de la conciliació

S'ha llegit tot l'índex històric: 212 entrades de rutes i **2.683 enllaços literals**. S'han comparat les seves rutes de destí normalitzades amb els fitxers de l'arbre Git actual de `codi-drive/` (`truncated=false`).

| Magnitud històrica / validació d'existència | Total |
|---|---:|
| Enllaços indexats a 25/09 | 2.683 |
| Destinació normalitzada concreta per l'índex | 1.163 |
| Destinació null (externa/dinàmica/no resolta a l'índex) | 1.520 |
| Destinacions històriques concretes no presents a main | 2 |
| Rutes/dispatchers històrics indexats | 212 |

**Important:** `destination=null` NO significa que l'enllaç estigui trencat; inclou possibles CDN, rutes externes, URL construïdes dinàmicament, etc. Aquest indicador no és un recompte de fallades. L'existència del fitxer tampoc demostra que l'enllaç s'executi correctament ni que existeixi a producció.

| Aplicació | Links històrics | Amb destí | Sense destí normalitzat | Destí històric absent a main |
|---|---:|---:|---:|---:|
| intranet-actual | 540 | 306 | 234 | 0 |
| intranet-alumne-actual | 28 | 0 | 28 | 0 |
| intranet-collaboradors | 938 | 102 | 836 | 0 |
| intranet-nova-canvis-verifactu | 2 | 0 | 2 | 0 |
| old-intranet | 330 | 106 | 224 | 0 |
| pay-prisma-cat-canvis-verifactu | 22 | 5 | 17 | 1 |
| web-actual | 823 | 644 | 179 | 1 |
| **Total** | **2.683** | **1.163** | **1.520** | **2** |

## 2. Anomalia històrica que no s'ha de confondre amb una fallada actual

Les dues rutes històriques absents són `web-actual/realitzaPagamentPackAutomatic.php` i `pay-prisma-cat-canvis-verifactu/realitzaPagamentPackAutomatic.php`; l'índex de 25/09 les associava a pàgines de pagament grup/pack. **Ara bé:** rellegides les línies 118–150 dels dos fitxers `pagina_efectuar_pagament_grup_automatic.php` de main, aquestes línies contenen validació de configuració del cutover GRUP/Redsys; el text de la crida de l'índex històric ja no és visible en aquest interval.

Conclusió: **l'índex s'ha quedat desfasat**. No podem atribuir a la versió actual la manca de l'endpoint sense reconstruir el flux complet de la pàgina, els rewrites i les redireccions. No crear endpoints, ni canviar `.htaccess`, ni afirmar que el pagament està trencat basant-se en l'índex històric.

## 3. Aplicació a les carpetes definitives

- `web/`: abans d'integrar un controlador, regenerar mapa de pàgines, AJAX, scripts, callbacks, imports i rewrites directament del codi del commit candidat; comparar amb `original/web/` i versió desplegada acreditada.
- `intranet/`: regenerar mapa d'apartats/rols/handlers, dependències del menú i mutacions; prioritzar UC-002 i reconciliar la proposta PR #242.
- `intranet-alumne/`: resoldre les dependències externes del campus, `config.php`, `isloggedin()` i el contracte d'inici de sessió.
- `intranet-tutor/`: delimitar tutors/col·laboradors i fitxers addicionals abans de promoure'n cap. La diferència de 3.012 fitxers respecte d'`original/intranet-tutor/` és una diferència de cobertura d'arbres, no una llista de 3.012 modificacions funcionals.
- `sif/`: conserva estructura i responsabilitats; aquesta auditoria no el modifica.
- `codi-drive/`: no es desplaça ni elimina; ús temporal de referència i compatibilitat amb la CI fins a retarget verificat.

## 4. Pla executable de reindexació (encara pendent)

1. Exportar per **commit immutable** l'arbre i el codi font que realment s'examinaran.
2. Recollir imports PHP/JS, URLs, `fetch`/AJAX, rewrites, cron/worker, classes d'autoload i interfícies entre aplicacions. Distingir literal estàtic de resolució dinàmica i d'enllaç extern.
3. Registrar per aresta `source_path`, línia, destinació candidata, `exists_in_commit`, requisit de runtime, categoria i fiabilitat de l'anàlisi.
4. Validar les rutes contra les còpies ORIGINAL i el desplegament **acreditat**, no contra `main` com si fos PROD.
5. Assignar UC/PR/proves/gate, i només aleshores fer petits canvis funcionals a les carpetes destinació per PR.

**Criteri d'acceptació d'aquest lot documental:** l'índex de 25/09 queda inventariat i etiquetat com a històric; cap destinació null o literal absent es converteix automàticament en incidència; no es mou cap executable ni es desplega res.
