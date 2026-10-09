# Auditoria inicial de reorganització — tall immutable de main

**Data:** 2026-10-08. **Commit examinat:** bf4ab5e61edb8a5059ecc902a20c504c29572e3f.
**Abast:** inspecció remota GitHub de l'arbre per SHA, documentació de governança, workflows, metadades de PR/CI, mostres dirigides de configuracions i comparació de blobs. **Estat:** auditoria estàtica inicial, NO homologació de producció ni escaneig exhaustiu de contingut de tots els fitxers.

## 1. Inventari verificat

Arbres Git recursius consultats amb truncated=false; els directoris de la taula són els subdirectoris interns, sense comptar la carpeta arrel indicada.

| Arrel | Fitxers | Subdirectoris | Situació |
|---|---:|---:|---|
| original/ | 8.242 | 440 | Baseline històrica aportada; immutable, **no tocar** |
| codi-drive/ | 5.911 | 203 | Còpies heterogènies; no desplegables com a bloc |
| sif/ | 1.012 | 51 | Nucli desenvolupat; **no tocar** |
| documentacio-pendent-validacio/ | 588 | 12 | Històric pendent de revalidació |
| 00-control/ | 117 | 14 | Governança i artefactes, reordenació parcial ja feta |
| .github/ | 13 | 1 | 11 workflows YAML i 2 README |
| intranet/ | 1 | 1 | CSS; no acredita aplicació integrada |
| web/ | 1 | 0 | .htaccess; no acredita aplicació integrada |
| documentacio/ | 1 | 0 | Fitxer de text buit; encara no conté documents validats |
| arrel (fitxers) | 5 | — | .gitignore, .gitattributes, README, LICENSE, CODE_OF_CONDUCT |
| **TOTAL** | **15.891** | **722** | 9 arrels de directoris addicionals |

Composició de les fonts principals:

| Conjunt | Fitxers |
|---|---:|
| original/intranet/ | 6.667 |
| original/web/ | 974 |
| original/intranet-tutor/ | 505 |
| original/intranet-alumne/ | 96 |
| codi-drive/intranet-actual/ | 714 |
| codi-drive/intranet-alumne-actual/ | 96 |
| codi-drive/intranet-collaboradors/ | 3.517 |
| codi-drive/intranet-nova-canvis-verifactu/ | 2 |
| codi-drive/old-intranet/ | 760 |
| codi-drive/pay-prisma-cat-canvis-verifactu/ | 38 |
| codi-drive/web-actual/ | 783 |

Estructura de sif/: config, database, public, resources, scripts, src, tests i tools. Dins la carpeta database/migrations hi ha 56 fitxers SQL al tall; no s'ha verificat el seu ordre d'aplicació als entorns. La documentació històrica inclou 145 fitxers a 06-fitxes-funcionals i 357 fitxers a 07-uml-integrat. **Aquest volum NO demostra cobertura ni correcció per UC.**

L'inventari anterior de control publicat durant el dia utilitza altres commits i recomptes; no s'han d'agregar dades de snapshots diferents. Per obtenir la llista exacta de TOTS els camins i SHA, la font reproduïble és l'arbre Git recursiu del commit anterior, no les estimacions dels README.

## 2. Comparació de còpies per camí relatiu + SHA

| Parella | Camins comuns | SHA idèntic | SHA diferent | Només original | Només codi-drive |
|---|---:|---:|---:|---:|---:|
| original/web vs codi-drive/web-actual | 551 | 480 | 71 | 423 | 232 |
| original/intranet vs codi-drive/intranet-actual | 463 | 426 | 37 | 6.204 | 251 |
| original/intranet-alumne vs codi-drive/intranet-alumne-actual | 96 | 96 | 0 | 0 | 0 |
| original/intranet-tutor vs codi-drive/intranet-collaboradors | 505 | 505 | 0 | 0 | 3.012 |

La similitud de blobs només prova igualtat de contingut en aquest commit: **no acredita producció, desplegament, qualitat, propietat ni equivalència operativa**. La comparació original/intranet inclou moltes biblioteques i fitxers que no són directament assimilables a la còpia parcial intranet-actual. No eliminar còpies ni duplicar a les carpetes de destí en aquesta fase.

## 3. Superfícies i dependències que bloquegen moviments

- .github/workflows/intranet-ao-checks.yml: observa codi-drive/intranet-actual/** i executa explícitament codi-drive/intranet-actual/tests/run_ao_checks.sh.
- .github/workflows/sif-checks.yml: observa molts endpoints, PHP i JS de codi-drive/intranet-actual, codi-drive/web-actual i codi-drive/pay-prisma-cat-canvis-verifactu; també observa documentacio/ i documentacio-pendent-validacio/.
- .github/workflows/uc-009-audit.yml, uc006-sif-checks.yml, uc010-sif-checks.yml, uc014-sif-checks.yml, uc015-sif-checks.yml: contenen rutes literals de la documentació antiga i/o de codi-drive; alguns executen php -l / node --check sobre les còpies.
- Els 11 workflows requereixen inventari de filtres, ordres, rutes i jobs; no s'ha d'equiparar un watcher correcte amb una prova superada.
- codi-drive/intranet-alumne-actual/index.php depèn d'un context de campus extern a la còpia segons l'auditoria 2026-09-25. No es pot moure com una aplicació aïllada.
- Els informes 2026-09-25 descriuen escriptures llegades de factures, assignació IDPAG, circuits Redsys i diferències entre candidates. Revalidar per commit i UC abans de convertir-les en adaptadors.
- El README de codi-drive conté encara un enllaç històric cap a documentacio/04-estat-final/ que ja no correspon a la ubicació actual. Els documents de 00-control inclouen ponts de redirecció i referències datades; cal distingir-los.

**Dependències encara pendents de cobertura exhaustiva:** includes i require construïts dinàmicament; URLs AJAX/JS, .htaccess i rutes relatives; autoloaders/vendor; configuracions carregades fora de Git; cron/FTP/worker; secrets i certificats; versions PHP/MySQL per entorn; migracions realment aplicades; consumidors externs dels enllaços Markdown. Cap moviment executable sense inventari d'aquests punts.

## 4. Seguretat i desplegament

**ALERTA PRIORITÀRIA.** S'ha comprovat, sense publicar-ne el contingut, que dos fitxers JSON versionats sota original/intranet/fitxers/auth/client_secret_*.json tenen un camp client_secret no buit. Cal avaluar-ne la vigència i gestionar la revocació/rotació fora d'aquest PR. No modificar original/ ni eliminar evidència aquí. Git privat no és un gestor de secrets; .gitignore NO elimina fitxers ja versionats ni els blobs de l'historial.

.gitignore ignora .env*, runtime-secrets.ini, alguns certificats/claus i paràmetres de connexió PHP; NO cobreix totes les convencions de secrets ni substitueix una auditoria de tot l'historial. No es pot certificar absència d'altres secrets. La correcció, si cal, exigeix procés específic, autorització, preservació forense i rotació de credencials; cap reescriptura d'història en aquest lot.

Consulta de GitHub Actions a aquest tall: diverses execucions recents de main, incloent SIF PHP MySQL tests i UCs, conclouen en failure. L'API de jobs consultada no ha aportat passos executats; **causa encara no confirmada**, proves NO acreditades. La consulta de releases retorna una llista buida. No s'ha obtingut acreditació de TEST/PREPROD/PROD; main no és producció.

## 5. Classificació i matriu antiga → nova

| Origen | Tipus | Ubicació objectiu / tractament | Condició |
|---|---|---|---|
| original/** | ORIGINAL històric | original/**, intacte | Cap edició ni còpia |
| sif/** | DESENVOLUPAT nucli | sif/**, intacte | Cap edició ni reconstrucció |
| codi-drive/web-actual/** | còpia de contrast | conservar; eventuals diffs validats a web/** | Comparar original + producció acreditada + commits |
| codi-drive/intranet-actual/** | còpia de contrast i fonts en CI | conservar; canvis comprovats a intranet/** | Includes, roles, endpoints, tests, watchers |
| codi-drive/intranet-alumne-actual/** | còpia legacy | conservar; canvis comprovats a intranet-alumne/** | Dependència campus/autenticació |
| codi-drive/intranet-collaboradors/** | còpia tutors/col·laboradors | conservar; canvis comprovats a intranet-tutor/** | Delimitar tutors, tercers i perímetre fiscal |
| codi-drive/old-intranet/** | històric | conservar a codi-drive/** | No promocionar automàticament |
| codi-drive/intranet-nova-canvis-verifactu/** | candidata | comparar i portar diffs a intranet/** | No copiar en bloc |
| codi-drive/pay-prisma-cat-canvis-verifactu/** | candidata d'integració | contrastar amb sif/ i canals | No duplicar el nucli SIF |
| documentacio-pendent-validacio/** | històric no validat | conservar documentacio-pendent-validacio/** | No fer un segon rename; revisar enllaços, workflows i referències amb evidència |
| documentacio/** | futura font documental vigent | documentacio/** | Només contingut contrastat, amb fonts |
| 00-control/** | governança, control i auditoria | 00-control/<categoria>/** | Ja hi ha divisió parcial; només migracions justificades amb ponts |
| .github/** | automatització | .github/** | Canvis posteriors amb evidència de triggers |
| web/.htaccess, intranet/css/** | candidats encara sense classificació final | preservar fins a comparar | No acreditar-los com a integració final |

**Rename històric:** s'ha comprovat documentalment que entre els commits f5d97555... i 3990da96... un lot de 583 fitxers va passar de documentacio/ a documentacio-pendent-validacio/ sense diferències de SHA per camí relatiu. Actualment hi ha 588 fitxers en aquesta carpeta. No canviar de nou el nom sense corregir els consumidors de les rutes en un PR separat. Els 583 blobs verificats no certifiquen tots els canvis posteriors.

## 6. Taxonomia de control: adoptar i completar l'existent

00-control/ ja inclou les categories 01-governanca, 02-planificacio, 03-inventaris, 04-auditories, 05-qualitat-i-cobertura, 06-desplegaments, 07-integracions i 99-historic. Mantenir aquesta estructura, NO crear una segona arrel de control. Els primers lots de trasllat ja han deixat documents pont i SHA; els índexs de classificació antics tenen textos ara parcialment obsolets, que s'han de revisar de manera controlada.

- 01-governanca: estat, decisions, riscos, criteris GO/NO-GO.
- 02-planificacio: roadmap, dependències, estimacions.
- 03-inventaris: rutes, SHA, titulars, duplicats, dependències, matriu de migració.
- 04-auditories: fotografies datades i troballes; índex a informes UC.
- 05-qualitat-i-cobertura: matrius UC, gates, QA, comprovacions.
- 06-desplegaments: manifests i evidències TEST/PREPROD/PROD per SHA (sense dades sensibles).
- 07-integracions: catàleg Trello/extern; scripts amb tractament propi.
- 99-historic: snapshots i documents obsolets preservats.

**Regla d'unicitat:** informes tècnics UC, UML, proves i captures a documentacio/ (o a la ubicació de proves executable corresponent); 00-control/ apunta a l'evidència i governa l'estat, no la replica.

## 7. Nou contracte documental per UC

Nou arbre proposat, sense traslladar automàticament documents antics:

- documentacio/00-governanca-documental/
- documentacio/01-arquitectura-i-context/
- documentacio/02-model-de-dades/
- documentacio/03-contractes-i-integracions/
- documentacio/04-casos-us/UC-XXX/
- documentacio/05-proves-i-evidencies/
- documentacio/06-compliment-aeat/
- documentacio/07-operacio-i-desplegaments/

Per UC-XXX: fitxa funcional; fitxers PHP/JS i funcions amb ruta/ref/SHA; pàgines i apartats; endpoints, GET/POST, autorització, dades i migracions; classes, seqüència i activitats ACTUAL/FINAL per pàgina o apartat; contractes; proves; evidències; deutes i traçabilitat UC→codi→PR→prova→entorn.

Perspectives independents: ORIGINAL (original/ i SHA); ACTUAL PRODUCCIÓ (SHA i evidència real del servidor); DESENVOLUPAT (branca i commit); FINAL (disseny objectiu). Estat separat: documentat, implementat, provat, evidenciat, desplegat. Si no hi ha prova, indicar NO VERIFICAT; mai deduir producció de main.

## 8. Execució per fases i criteris d'acceptació

**F0. Congelar referència de lectura.** Registrar arbre, SHA, recompte i PR oberts. *Acceptació:* tall reproduïble sense canvis a aplicacions ni repositori de producció.

**F1. Seguretat (bloqueig prioritari).** Inventari de secrets per Git actual/històric, titular, validesa, rotació i accés; no exposar valors a documents. *Acceptació:* informe de riscos i mitigació aprovada sense modificar original/ en aquesta fase.

**F2. Control/documentació vigent.** Un README net a documentacio/ i un inventari auditat. *Acceptació:* PR només documental, cap codi, scripts, tests, YAML o snapshots editat; revisió humana.

**F3. Històric de documentació.** Preservar `documentacio-pendent-validacio/` com a destí històric ja integrat; inventariar els consumidors, corregir les referències antigues per PRs acotades i comparar blobs SHA quan hi hagi moviments justificats. *Acceptació:* cap alteració de l'històric, 0 referències trencades conegudes i CI equivalent (o gate manual amb limitació explícita).

**F4. 00-control.** Completar classificació per lots; no tocar scripts fins a proves de ruta. *Acceptació:* cada moved file amb SHA/origen/destí/PR, pont i índex ajustat; no duplicats canònics.

**F5. Codi per canals.** Compare ORIGINAL vs còpia vs DESENVOLUPAT vs PROD acreditada; inventari de dependències, secrets, SQL, tests, callbacks, UI i rollback. *Acceptació:* PR per UC/adaptador amb proves i contractes; cap moviment massiu. sif/ intacte.

**F6. Entorns.** Registrar manifest: entorn, release/tag, commit, hash d'artefacte, configuració no sensible, migracions, verificacions, actor, data, reversió. *Acceptació:* evidència signada/revisada per TEST/PREPROD/PROD i criteri GO; cap desplegament automàtic per merge.

## 9. Pendents explícits (no simulats)

No s'han llegit ni validat exhaustivament tots els 15.891 fitxers, tots els includes dinàmics, tota la història de secrets, totes les migracions ni el contingut funcional dels 142 UC; no s'ha acreditat cap desplegament. Cal completar el CSV/JSON reproduïble de paths+SHA local o des de l'API paginada, inventariar exposicions i validar els PR abans d'executar trasllats. Aquest document no substitueix una auditoria de codi ni l'avaluació de compliment AEAT.
