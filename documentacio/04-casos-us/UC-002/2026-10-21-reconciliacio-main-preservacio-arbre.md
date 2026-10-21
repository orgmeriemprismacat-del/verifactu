# UC-002 — Reconciliació estructural selectiva amb main (sense promoció)

**Data:** 21/10/2026. **Branca:** `fix/uc002-confirmed-workspace-projection-20261015` / PR #903. **Estat:** merge de `main` **cap a la candidata**, no al revés. La PR continua **OPEN/DRAFT** i la funcionalitat encara és NO-GO.

## SHA fixats i font de comparació

| Objecte | SHA |
| --- | --- |
| HEAD anterior de #903 | `a0c4c85c11b7505660415298ebfe76762a9d07d5` |
| main incorporat | `e97d239b3d015990aad70b7411b7ee55629d55ae` |
| Merge-base anterior | `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` |
| Arbre anterior #903 | `71ccaa09a7fb35d880cdaf625481b4d6f74c7f98` |
| Arbre main | `3d02e3474f3d70c1180811fffd740d9f503501bc` |
| Arbre conjunt verificat | `5e46db9180fd69754f31ab7b0b5ac3136262a3dc` |
| Merge commit en branca | `ad93b68e12620b89cb8ff7ad5379a988462112de` |

El commit de merge té **primer pare #903** i **segon pare main**, i s'ha mogut el ref només amb avanç ràpid `force=false` i `expected_sha` corresponent al HEAD anterior. No s'ha canviat el ref `main`.

## Procediment i prova efectiva de no pèrdua

1. S'han comparat main i candidata des del merge-base, identificant **157 rutes canviades a main** i **171 a #903**, amb **0 rutes comunes**. La PR contenia 159 `added` i 12 `modified`, cap eliminació o rename.
2. S'han llegit els arbres Git **recursius** dels dos commits des de GitHub, amb `truncated=false`. Arbre de main amb 21.139 entrades; arbre de #903 amb 21.172.
3. S'ha construït un arbre nou basat **exactament en l'arbre de main**, aplicant-hi els 171 blobs de #903 amb mode i SHA idèntics.
4. Abans de crear el commit, s'ha rellegit l'arbre resultant (`truncated=false`, **21.300 entrades**) i comprovat **171/171 SHAs de #903 idèntics** i **157/157 SHAs dels canvis de main idèntics**. No hi ha fitxers trepitjats ni absents en aquests conjunts.
5. S'ha verificat que `intranet/ajax/alumnes/efectuarPagament.php` conserva l'HTTP **503 abans de carregar dependències**. Els altres read handlers `mostrarModalInfoPag.php` i `uc002ModalConsulta.php` continuen 503; els dos GET mutadors antics continuen **410** (blobs `2baa1dd17eef3a195bd03bd4cc4998771526647d`).
6. Després de moure el ref, GitHub confirma #903 `ad93b68e...`, **105 commits ahead / 0 behind**, 171 paths respecte de main; PR encara `OPEN/DRAFT`, `merged=false`.

Aquest control demostra **conservació estructural del codi**, no que les dependències funcionin conjuntament. No s'han copiat fonts de `original/` o `codi-drive/`, ni s'han suprimit correccions o restriccions de seguretat.

## Encara NO-GO i proves exigides

La branch inclou el codi propi candidat de cobrament, ACK, recuperació, consultes, projecció postcommit, tests i documentació, però continua amb barreres explícites. No s'han executat `bash intranet/tests/run-uc002-tombstones.sh` complet, CI fiable, HTTP/HMAC/CSRF/sessió/ACL, MySQL8/dues sessions, E2E d'intranet/SIF/WEB, AEAT o SMTP sobre **l'arbre combinat**. Tampoc hi ha decisió per aixecar el 503.

Dependències pròpies d'altres PR: #929 (font bancària/comptable independent + emissor F1 manual atòmic en el fiscal owner), #1167/#1130 (modal original, notes i controls de GET), #969 (avisos CURS), #946 (journal/projecció) i la DEC-UC088 (un sol receptor fiscal per CHARGE; diferents destinataris exigeixen pagaments separats). La incorporació de main no considera integrada cap PR que només existeixi en branca.

**Conclusió:** divergència de codi amb main resolta al SHA fixat i contractes originals preservats; **funcionalitat global UC-002 encara PARCIAL/NO-GO**. Cap merge de #903 a main, cap DDL/migració, flags, FTP, cobrament, factura, SMTP ni desplegament.

## Segona reconciliació de main en el mateix torn

**Main avançat:** `a86f243558f586bfae411899a00cade77d7a977a` (5 commits nous respecte de `e97d239b...`; sis rutes, relacionades amb el consentiment de pagament per receptor UC-088). **HEAD de branca abans del segon merge:** `f1b8e81f60d489b7cbd531587a7c1251cae78889`.

- Comparació GitHub: **6 rutes noves a main**, **172 fitxers de la candidata**, **0 rutes coincidents**.
- Arbres complets recursius, tots amb `truncated=false`: candidata `136a5c68db5ed6e93f96c7aba2cc99ff84804f88`, main `9e1f5b0eaa9ee311f999a081ab1737ef70aa7040`, resultat `7931e3ea74c7ffc9f44b55e5e293b9051b1c586f`.
- Verificació abans del commit: **172/172 blobs de la candidata** i **6/6 blobs nous de main**, exactament els mateixos SHA. Arbre resultant de 21.306 entrades, no truncat.
- Commit amb dos pares `91c9782aba37f3c18ecc8f378afd0de69fd622f9`: primer pare `f1b8e81...`, segon pare `a86f243...`. Ref actualitzat mitjançant avanç ràpid protegit per `expected_sha`, sense `force`.
- Resultat verificat després de l'actualització: PR #903 **108 ahead / 0 behind / 172 paths**, `OPEN/DRAFT`, `merged=false`. **No** s'ha alterat main ni promogut codi de la PR a producció.
- La DEC-UC088 queda incorporada via main només en les peces ja efectivament fusionades. Les decisions i els codis de les PR encara obertes no es consideren integrats.

**La distinció GO/NO-GO del dossier es manté:** la preservació de blobs no executa tests MySQL/HTTP ni resol la font bancària/manual F1.


## Segona sincronització de main després del contracte d'ACK — 21/10/2026

- HEAD anterior de #903 `9f14ab7347b9fde9b1d0777eece2833348b1b63f`. Main de la segona sincronització `659f6d633f37f4b6ad07d196b7c41869fa020d3a`, relatiu al main incorporat abans `e97d239b3d015990aad70b7411b7ee55629d55ae`.
- GitHub compare: **12 fitxers nous o modificats a main** (especialment UC-088 receptor fiscal i intents PACK), **175 fitxers canviats a #903**, amb **0 coincidències de ruta**.
- Arbre anterior de #903 `f87fc59f284d2c4802ab745b83d7d0b3cbacefca`; main `e4a0853f917dfc1b175e65cb3981f42cd92ecbbf`; arbre combinat `d2a2eaf80fbe53a09a5cf4b7eee6e7d6a9365386`.
- Recerca recursiva d'arbres `truncated=false`, comparació de tots els SHA dels conjunts canviats: **175/175 blobs de la candidata idèntics**, **12/12 blobs de main idèntics**. Verificació de 503 abans del bootstrap de `efectuarPagament.php`.
- Commit de merge de dos pares `4ccc51de0a6eedb6a5388ccda878bee2f8594c42`: primer pare `9f14ab7...`, segon pare `659f6d6...`. Ref de #903 mogut en fast-forward amb `expected_sha`, `force=false`. `main` no s'ha escrit ni fusionat amb #903.
- Després de publicar, GitHub confirma **121 ahead / 0 behind**, 175 paths, PR **OPEN/DRAFT, merged=false**.

Aquesta reconciliació és **de codi i arbre**, no de funcionalitat. Els nous guards UC-088 de main només són integrats en el grau que realment estaven a main. El nou contracte del rebut d'UC-002, amb `uuid_factura` coincident, segueix implementat en branca; el test canònic de 17 casos ha requerit corregir la sintaxi d'una assert i queda **16 PHP funcionals PASS + verificacions del controlador separades**, no 17/17 de checkout. Les dependències #929, #1167/#1130, MySQL8/HTTP/E2E i GO continuen pendents; barreres 503/410 intactes.

## Revalidació de main després del guard d'ACK de factura (21/10/2026)

**SUPERAT PARCIALMENT el tall anterior de reconciliació**, conservat a dalt com a històric. `main` ha avançat de `a148f983bf7693ed1784b4f8af1153b3bc184c3a` a `e831b3544c0802efbe96eec27be4b3f73d692acb`, amb 9 commits nous que modifiquen 6 rutes pròpies de l'UC-087/088, sense solapament de rutes amb els 180 fitxers candidats de #903.

Recomposta la candidata sobre l'arbre Git de main `759c85abb1568d8d42e17f202ae566080c19f578`; overlay dels **180 blobs** de #903 (`76b193fa0f047d8891b8da846066afc247dac686`) i verificació del resultat `dc3fab2f369cb3284a12da99a9fa3e2303dbfe1f`. Els tres arbres recursius retornen `truncated=false`; **180/180 blobs de #903 i 6/6 fitxers del darrer main amb SHA idèntic**, sense col·lisions. Es conserven els blocs 503/410, inclòs `efectuarPagament.php@39439e04db86a64c38bc51810c258aa8f03816ac`.

Commit amb **dos pares** `1415151b603f594bce2e56ba5c9049262df3a8d7`: pare 1 `2bf75fa92e26e02af86b15197e4d5e41f969a790` (UC-002 amb paritat del guard de factura), pare 2 `e831b3544c0802efbe96eec27be4b3f73d692acb` (main); actualització de ref amb `expected_sha` i `force=false`. GitHub confirma **138 commits ahead / 0 behind, 180 fitxers**, PR OPEN/DRAFT i `merged=false`; no s'ha actualitzat main.

Aquest control de l'arbre no substitueix execució funcional després de la integració. El nou SIF/WEB amb dades reals, cobrament MANUAL F1, HMAC/CSRF/rols, Node/PHP natius amb checkout complet i MySQL8 de dues sessions **encara no s'han validat**. #929 continua sense atestació bancària real i emissor MANUAL fiscal canònic; #1167/#1130 i altres fronts no estan integrats. **UC-002 PARCIAL / NO-GO**, cap desplegament.

## Segon tall de reconciliació (21/10/2026)

Després de la primera incorporació a #903, `main` ha avançat fins a `8ad7eadac467e089cb1e672b240563f391288cc5`. La comparació des de la primera baseline `e97d239b3d015990aad70b7411b7ee55629d55ae` ha identificat **33 paths nous/modificats a main**, contra **183 paths de la PR** al segon tall: **0 solapaments**.

**SHA de l'operació:**

- HEAD previ #903: `66a06e65a0249ad3577293496917529c5a49f408`.
- Arbre previ #903: `447033f9def67674d3f8f2cd8cf35097c6f44da4`.
- Arbre de main incorporat: `7392427fed1ae0c3064867784b3bdb559a9ab1c5`.
- Arbre combinat: `c2f1095ee72fbb40b6560e0e8623ed1d9fd575b8`.
- Commit de merge **dins de la branca #903**: `41fe63f7e990be006d2bc96861fc8090f9f4461e` (pares ordenats: HEAD anterior, main).

**Validacions realitzades:** els tres arbres Git recursius han retornat `truncated=false`, i l'arbre combinat preserva SHA exactes de **183/183 blobs UC-002 i 33/33 blobs del nou main**. El `503` del controlador anterior al bootstrap continua intacte. GitHub confirma després del `update_ref` ràpid amb `expected_sha`: **155 commits ahead / 0 behind**, **183 fitxers**, #903 `OPEN/DRAFT` i no merged; `main` no ha estat modificat.

Aquest **segon** merge cap a la candidata torna a ser exclusivament estructural. No s'han executat proves MySQL8, navegador/HTTP/HMAC/CSRF, automatitzacions de CI ni desplegament sobre el nou arbre compost. Cal repetir-les abans de revisar GO i no aixecar 503/410. #929, #1167/#1130 i altres dependències pendents continuen sense ser part de `main` per aquesta operació.
