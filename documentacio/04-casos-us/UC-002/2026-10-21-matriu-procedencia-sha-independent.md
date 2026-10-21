# UC-002 — Auditoria independent i matriu executable de procedència (21/10/2026)

**Abast:** registre manual sobre factura existent, modal de Consulta alumne, dependències estrictes UC-023/024/006 i recuperació d'errors. **Estat: PARCIAL / NO-GO**. Aquest increment no modifica cap writer, ni dades, ni entorns.

## SHA i governança

- Main: **8ad7eadac467e089cb1e672b240563f391288cc5** (21/10/2026).
- AGENTS.md blob 8ece6077a291e927a528219a3fc70a4564fadaef; registre-decisions.md blob 334080c60b6196afdd782317c412134e278f18b3; protocol blob cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da; DECISIONS-FRACCIONAMENT blob 1138901b8c50c0509c0cb8d7f348af2787dd7a06.
- [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903) HEAD c88afcfd20e218b9250c0d88f2f4c614721a8ae0, OPEN/DRAFT, 183 paths.
- [#929](https://github.com/orgmeriemprismacat-del/verifactu/pull/929) HEAD 0a0751fe1a68fd19e22f0f60b9903735510fc0ed, OPEN/DRAFT, 69 paths.
- Dependències obertes i separades: [#1167](https://github.com/orgmeriemprismacat-del/verifactu/pull/1167), [#1130](https://github.com/orgmeriemprismacat-del/verifactu/pull/1130), [#1016](https://github.com/orgmeriemprismacat-del/verifactu/pull/1016), [#1180](https://github.com/orgmeriemprismacat-del/verifactu/pull/1180), [#1185](https://github.com/orgmeriemprismacat-del/verifactu/pull/1185). [#657](https://github.com/orgmeriemprismacat-del/verifactu/pull/657) i [#821](https://github.com/orgmeriemprismacat-del/verifactu/pull/821) ja MERGED, sense que això tanqui la UC.

## Recorregut real i recuperació

1. A main, **intranet/alumnes-pagaments.php** (blob a8d690f9) i **intranet/ajax/alumnes/efectuarPagament.php** (blob d79af654) responen HTTP **503 incondicional abans de la mutació**. A #903 hi ha codi candidat de sessió/rol/CSRF, validació d'acció, ACK tipat, idempotència, recuperació i projecció; no està integrat ni usable mentre es manté el 503.
2. **sif/public/api/payments/register.php** (blob 0dad5dad), **PaymentService.php** (7688c469) i el ledger SIF aporten validació i transacció per a rebuts; el registre genèric rebutja REFUND (UC-006). La seva existència no acredita el POST d'Intranet E2E.
3. Els dos endpoints antics **guardarDadesPagament_ConsultaInformacio.php** i **guardarEnviarDadesPagament_ConsultaInformacio.php** són tombstones **HTTP 410** amb el blob 2baa1dd1, no vies a restaurar. El JS del modal antic només és a codi-drive en aquest main: #1130 el promociona i #1167 en protegeix save/save-send; cal composició i prova real de navegador.
4. Primera fracció sense factura i INSTALLMENT_PAYMENT: propietari #929/UC-023; evidència bancària/comptable duradora i emissor manual F1 atòmic pendents de comprovació conjunta. Reclamacions UC-024, compensacions UC-006, projecció WEB #946 i notificacions #969 mantenen contractes propis.
5. Timeout, excepció o ACK incomplet **després d'un possible dispatch** no acrediten rollback. La comanda conserva identitat fins a conciliació, sense duplicar cobraments; els tests focalitzats de #903 no equivalen a acceptació E2E.

## Classificació per fitxer (main fixat)

Les etiquetes són **procedència**, no completitud funcional. Diferència de codi-drive no vol dir error.

| Destí canònic | Estat a main | Font / propietari |
| --- | --- | --- |
| intranet/SifPaymentWorkspace.php | Ja consolidat com a blob | codi-drive SHA 06d00741 idèntic; #903/#1016 |
| intranet/alumnes-pagaments.php | Adaptat, HTTP 503 | codi-drive 70582a23 → main a8d690f9; #903 |
| intranet/ajax/alumnes/efectuarPagament.php | Adaptat, HTTP 503 | codi-drive c8494ae6 → main d79af654; #903 |
| intranet/js/alumnes-pagaments.js | Adaptat | codi-drive ae4c48f8 → main bb2e2f49; #903 |
| intranet/alumnes-mostrar-alumne.php | Adaptat amb altres UC | codi-drive 83d6165b → main 7c047b73; #1167/#1130 |
| intranet/js/alumnes-mostrar-alumne.js | Pendent de promoció | codi-drive e2c11a4d; #1130/#1167 |
| intranet/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php | Substituït per 410 | original 46d8277e → main 2baa1dd1 |
| intranet/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php | Substituït per 410 | original 627575a7 → main 2baa1dd1 |

Altres fitxers de ledger/atribució, outbox, documents i migracions queden **pendents de determinar** per a una integració conjunta; no extrapolar d'una classe existent. **SUPERADA PARCIALMENT** la fotografia de paths i PR dels dossiers UC-002 del 9 i 13/10, sense invalidar-ne l'històric ni altres evidències.

## Nou codi, proves i límits

- **scripts/audit/uc002-source-matrix.php**: inspector read-only que calcula SHA de blob Git de les vuit parelles origen/destí. Classifica ja consolidat, adaptat, pendent de promoció, substituït o pendent de determinar. Si canvia un blob, retorna pendent de determinar fins a nova revisió; mai declara que una diferència és errònia per si sola.
- **scripts/audit/uc002-source-matrix-test.php**: 99 assercions natives sobre estats, integritat SHA, absències esperades/inesperades, directoris, symlinks i informes. **SUPERADA PER aquesta ampliació** la cobertura inicial de 7 fixtures.
- Execució: php scripts/audit/uc002-source-matrix-test.php; php scripts/audit/uc002-source-matrix.php; php scripts/audit/uc002-source-matrix.php --verify-snapshot. Aquesta última opció només verifica la fotografia fixada, no l'aptitud funcional de desplegament.
- **PASS executat localment (PHP 8.4.24):** 2 lints, **99/99** assercions sintètiques i 3 comprovacions CLI de codis de sortida. Els dos blobs de codi publicats coincideixen amb el resultat de git hash-object local: a398855c14c31298dc317b1b0b8a40dcb179ff8d i 0fedfedc3e758278e92530df10d23d4a06ea9121.
- **NO EXECUTAT:** l'inspector sobre checkout complet; runners del HEAD actual #903; MySQL8/concurrència; HTTP/HMAC/sessió/ACL/CSRF; navegador/DOM; SMTP, Redsys, AEAT; DEV/PRE/PROD. L'entorn local no disposa de mbstring, pdo_mysql ni mysqli.
- **Estat de lliurament:** documentat i instrument de procedència implementat en branca, suite sintètica provada, UC global PARCIAL/NO-GO. El JSON sempre inclou runtime_acceptance=NO_GO; no és un gate de producció.

Cap canvi a original, codi-drive, fitxers propietaris d'altres fronts, registre de decisions, secrets, dades, SQL/DDL, flags, FTP o servidors. No es modifica la decisió DEC-UC088 d'un únic receptor fiscal per pagament. No s'autoritza merge ni desplegament.

## Tancament del lot de procedència — 21/10/2026

**SUPERADA PER aquest increment** la classificació original que podia comunicar «pendent de promoció» quan desapareixia un fitxer que ja havia d'existir al destí, o pinned_match=true amb aquest fitxer esperat absent. El nou contracte distingeix:
- absència **esperada a la baseline**: únic supòsit «pendent de promoció» (canonical_sha=null, policy=needs_promotion i font pinneada);
- absència inesperada, SHA desviat, directori, symlink o ruta insegura: **pendent de determinar** amb codi de causa, sense seguir enllaços ni promoure fitxers;
- coincidència exacta dels SHA fixats: només acredita procedència. El JSON conserva runtime_acceptance=NO_GO.

**Proves pròpies, reexecutades** en PHP CLI 8.4.24: 2 php -l PASS i 99/99 assercions sintètiques PASS. Verificació del CLI amb checkout fictici incomplet: --verify-snapshot retorna exit 1 amb snapshot_drift=8; execució informativa retorna exit 0 amb JSON i NO_GO; arrel inexistent retorna exit 2. Ni aquesta prova ni els SHA equivalen a una execució sobre el checkout complet o una transacció de cobrament.

**Estat d'aquest lot:** implementat i provat localment a la branca de #1214; merge pendent d'autorització. **UC-002 global PARCIAL / NO-GO**. Es mantenen intactes les PR propietàries de cobrament, primera fracció, modal, notificacions i projecció WEB.

## Verificació directa de blobs remots — 21/10/2026

S'ha llegit per API GitHub cada font i destí de les **8 parelles** contra el commit immutable main@8ad7eadac467e089cb1e672b240563f391288cc5, incloent la constatació explícita de l'absència del JS canònic de Consulta alumne. **8/8 parelles coincideixen** amb el SHA esperat (15 blobs presents validats i una absència esperada). Aquest control és independent de les 99 assercions PHP sintètiques. **No** s'ha executat l'inspector sobre un checkout complet ni s'ha validat cap entorn operatiu.

Per tant, la matriu està **completada i revalidada per procedència al SHA fixat**. Qualsevol main posterior exigeix nova lectura abans de conservar aquesta classificació. La integració de la UC-002 i la retirada del 503/410 no formen part d'aquest lot.


## Addenda de tancament — directoris intermedis, regressió i main avançat (21/10/2026)

**Defecte addicional reproduït en fixtures:** l'inspector distingia la falta del fitxer final, però no comprovava que existissin **tots els directoris intermedis**. Si la font d'origen era present però el checkout parcial no contenia la carpeta intranet/js/, podia donar EXPECTED_PROMOTION_GAP i pinned_match=true per a un JS canònic no present, sense poder assegurar que la carpeta final havia estat consultada. **SUPERADA PER aquesta correcció** l'afirmació genèrica anterior que tota absència esperada de fitxer ja estava coberta.

**Codi actualitzat:**
- scripts/audit/uc002-source-matrix.php: comprova cada component del camí sense seguir symlinks. Un directori intermedi absent causa CANONICAL_PARENT_ABSENT, un component que no és directori causa CANONICAL_PARENT_NOT_DIRECTORY, i un symlink continua causant CANONICAL_SYMLINK. Només l'absència del **fitxer final amb el directori pare real** pot ser EXPECTED_PROMOTION_GAP.
- scripts/audit/uc002-source-matrix-test.php: regressió addicional de carpeta absent, fitxer que suplanta una carpeta, carpeta symlink i absència final legítima. Tot amb arxius temporals sintètics, sense BD/HTTP.

**Proves executades sobre blobs PHP exactament iguals als publicats (PHP CLI 8.4.24):** dos php -l PASS, **111/111 assercions PASS** del runner local. Blobs Git: inspector 4a4fa1c87db9797e3cc60314a3895fa043e02c00, prova b937eed1494319ac93825a1e19a6965958d50ce6. Control real del CLI amb checkout incomplet sintètic: --verify-snapshot → exit 1, JSON snapshot_drift=8 i runtime_acceptance=NO_GO; mode informatiu → exit 0; arrel inexistent → exit 2. **SUPERADA PER aquesta addenda** la xifra anterior de 99/99 proves: és la mateixa suite ampliada, no s'han de sumar els dos totals.

**Verificació remota nova:** main@8d50a5822eb363e53344d78c0cb55428779c98e4 revisat després de quatre commits concurrents d'UC-087/088. **16/16 entrades de la matriu** contrastades directament per GitHub API (15 blobs exactes i una absència explícitament prevista); les vuit parelles mantenen els SHA fixats a l'anterior snapshot de main. Aquesta lectura de blobs **no és executar l'inspector sobre un checkout complet** ni equival a provar el flux de cobrament.

**Conclusions:** la branca #1214 té la matriu documentada, el codi de classificació corregit i les proves locals actualitzades. El seu resultat és exclusivament **PROCEDÈNCIA REVALIDADA / IMPLEMENTADA EN BRANCA**. La UC-002 funcional segueix **PARCIAL / NO-GO** i són pendents #903, #929, #1130/#1167, #946/#969, MySQL/HTTP/DOM i validacions d'entorn. Cap merge, DDL, FTP, flags, SMTP o activació fiscal.

## Addenda de coherència del manifest — 21/10/2026

**Defecte identificat i corregit dins #1214:** una parella de SHA podia coincidir exactament amb la fotografia, però el contracte de la fila (policy + SHA canònic) contradir-se. Abans, pinned_match es calculava sense exigir la coherència de la política. El resultat agregat snapshot_matches podia ser positiu amb una política errònia.

**Regla vigent de l'inspector:** needs_promotion exigeix canonical_sha=null; reviewed_exact exigeix SHA canònic igual al de la font; reviewed_adaptation i retired exigeixen SHA canònic present i diferent de la font. Una política desconeguda falla tancat. Els blobs poden coincidir amb els SHA registrats, però una incoherència retorna PINNED_POLICY_INCONSISTENT, estat pendent de determinar, pinned_match=false i mai GO.

**Canvis publicats a la mateixa branca propietària:**
- scripts/audit/uc002-source-matrix.php, blob 7f2b45453c4877d5b159e3bb053202af69771c19, commit 6fdcda89a688e92dff5be326e46d567d9cb52d12.
- scripts/audit/uc002-source-matrix-test.php, blob ffcc6ece1e5b493d8155baa9bcbd4dcdb1a6d039, commit eb5d4310e3cf3cf673252fd7fdf03b05523cc7f3; quatre escenaris nous de política, amb tres assercions cadascun.

**Evidència diferenciada:** sobre la versió anterior del mateix instrument constaven **111/111 assercions PHP PASS**. Sobre la nova lògica de coherència s'ha executat ara un arxiu PHP temporal, independent, amb els mateixos casos de decisió del match: **9/9 PASS i php -l PASS**. La suite canònica ampliada del HEAD nou **NO S'HA EXECUTAT íntegrament** en aquest tall; no es presenta 123/123 PASS sense execució real. La matriu del main@cf72f8b37c44f1ff9564b32d985e19d077ce3b31 s'ha contrastat per GitHub API: **16/16 camins amb SHA esperat o absència esperada**, sense modificar cap font.

**Límit de lliurament:** correcció IMPLEMENTADA i PUBLICADA, proves focals PROVADES i verificació estàtica de sources, sense certificar la suite integral del commit més nou ni cap host. El front global de cobrament continua UC-002 PARCIAL/NO-GO. No s'han modificat fonts originals, rutes retirades, escriptures fiscals, secrets ni bases de dades.
