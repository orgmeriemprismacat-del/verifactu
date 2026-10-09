# Comparació SHA dels arbres originals i les còpies de contrast — 2026-10-09

**Tall immutable:** `main@681b350ad9e2c165c4b3839e09ed63b0b2df3a52`.

**Tipus d'evidència:** inventari de blobs Git, no auditoria semàntica ni prova d'execució. Els subarbres consultats per SHA varen respondre `truncated=false`. Cap fitxer s'ha copiat ni reanomenat.

## Resultats

| Aplicació | Comparació | Blobs originals | Blobs candidat | SHA igual | SHA diferent, mateixa ruta | Només original | Només candidat |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Web/ecommerce | `original/web/` ↔ `codi-drive/web-actual/` | 974 | 784 | 480 | 71 | 423 | 233 |
| Intranet principal | `original/intranet/` ↔ `codi-drive/intranet-actual/` | 6667 | 714 | 426 | 37 | 6204 | 251 |
| Intranet alumne | `original/intranet-alumne/` ↔ `codi-drive/intranet-alumne-actual/` | — | — | **Arbre complet igual** | 0 | 0 | 0 |
| Tutors/col·laboradors | `original/intranet-tutor/` ↔ `codi-drive/intranet-collaboradors/` | 505 | 3517 | 505 | 0 | 0 | 3012 |

**Regla de comparació:** es consulten els arbres Git recursius per SHA, s'indexen els `blob` per ruta relativa i es comparen els SHA. Per tant, `SHA igual` equival a contingut Git idèntic, però **no** acredita que sigui el codi realment desplegat. S'exclouen els objectes de tipus `tree` dels totals de fitxers.

## SHAs d'arbre de referència

| Aplicació | Original | Candidat a codi-drive |
| --- | --- | --- |
| Web | `4bd2dc8eaa0733f1133e058c7a8586c8868c19f3` | `25ca93294021a46bfb5e8013d408717826b120ed` |
| Intranet | `dc78d2c788eb596bd6032cab63927e933f2d16f9` | `441bb3d20d055d32c86e811a9ddbda1f90ab87f4` |
| Alumne | `b96dc32ec679c01a72e352af34a72ad17fc7f247` | `b96dc32ec679c01a72e352af34a72ad17fc7f247` |
| Tutor | `c85e872467ecc4fc0ccc645428b22a7b03ef47cc` | `d70533d5bbe50ccc6c7f2913106d7f13be233446` |

## Matriu operativa de candidats

La [matriu per ruta i blob SHA de codi candidat](matriu-candidats-codi-php-js-css-2026-10-09.jsonl) conté **546 rutes** PHP/JS/CSS/.htaccess canviades o exclusives de les còpies candidates: web **71 modificades + 143 només candidates**, intranet **37 + 248**, tutors **0 + 47**. Només conté camins i hashes; no inclou continguts, documents ni imatges.

S'han deixat fora de la matriu, expressament, **269 rutes de codi exclusives de l'original web** i **5.962 de l'original intranet**. Aquest volum de codi exclusiu de l'original intranet impedeix considerar la candidata un reemplaçament complet. Cal revisar cobertura d'aplicació i dependències abans de moure res.

## Classificació inicial

- **Alumne:** `codi-drive/intranet-alumne-actual/` no és un diferencial del codi original al tall. No duplicar-lo a `intranet-alumne/`. Necessita una implementació nova contrastada i dependències executables abans d'afegir res.
- **Tutor:** la còpia candidata és un superconjunt per ruta/SHA dels 505 blobs originals, amb 3.012 elements addicionals. La major part dels elements addicionals són documents; no interpretar-los com 3.012 canvis de codi.
- **Web:** 71 diferències sobre rutes comunes (59 PHP, 11 JS i 1 `.htaccess`) i 233 rutes només candidates. D'aquestes últimes, 123 són PHP i 20 JS. **Candidats a revisió**, no a importació indiscriminada.
- **Intranet:** 37 diferències sobre rutes comunes (28 PHP, 9 JS) i 251 rutes només candidates (151 PHP, 60 JS, 37 CSS i altres fitxers). L'original inclou un volum molt superior d'adjunts i altres elements que han de romandre a l'origen.
- **SIF:** fora de l'abast, intacte.

## Alerta de seguretat — tractament restringit

S'han detectat **noms** compatibles amb fitxers de configuració de credencials, adjunts i documents potencialment personals dins dels arbres històrics. No se n'ha obert ni publicat el contingut en aquesta auditoria. Els noms, les dades de persones i els secrets no es reprodueixen en aquest informe.

**Accions obligatòries abans de promocionar codi o redistribuir el repositori:** escaneig controlat de secrets, revisió de permisos d'accés i contingut personal, retirada segura de còpies innecessàries si escau, valoració de rotació/revocació de credencials potencialment exposades i política de preservació legal de les evidències. Afegir una regla a `.gitignore` no elimina res que ja està versionat.

## Portes d'acceptació pendents

1. Identificar el commit desplegat a PROD de cadascuna de les quatre aplicacions; no inferir-lo de `main`.
2. Per les rutes PHP/JS candidates, fer diff semàntic: entrada HTTP, dependències `require/include`, classes, JS i plantilles, permisos, SQL, mutacions i crides SIF/Redsys.
3. Separar els arxius privats, imatges, resguards i còpies datades del codi necessari per executar cada canal.
4. Registrar per UC `ORIGINAL / ACTUAL PRODUCCIÓ / DESENVOLUPAT / FINAL` amb estats `DOCUMENTAT / IMPLEMENTAT / VERIFICAT / PENDENT` i evidència de prova.
5. Únicament després, preparar els canvis funcionals per `web/`, `intranet/`, `intranet-alumne/` o `intranet-tutor/` en PRs petits. Sense copiar bases de codi senceres ni modificar `sif/`.

## Reproducció de l'inventari

Per cada parell d'arbres de la taula anterior: GET `/repos/orgmeriemprismacat-del/verifactu/git/trees/<TREE_SHA>?recursive=1`; filtrar objectes `type=blob`; indexar per `path`; comparar `sha` a la intersecció de paths i comptar les dues diferències de conjunts. Per a alumne, la identitat dels SHA d'arbre ja prova la identitat de tot el subarbre.

**Conclusió:** comparació de bytes verificada; funcionalitat, dependències, secrets, producció i aptitud per trasllat encara no verificats.
