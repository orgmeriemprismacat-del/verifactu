# UC-112/37 · Paquet PAY/WEB reconciliat amb main sense merge ni release

**Tall:** 17/10/2026. Font canònica integrada: `main@e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. Branca propietària [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), **DRAFT**. **No** s'ha fusionat cap branca, creat un release FTP, aplicat DDL, activat flags, executat un cobrament ni desplegat res.

## Què s'ha implementat en codi, exactament

1. Commit [`8d603746d62ee4ea835a101c2a6b3a9d404673bc`](https://github.com/orgmeriemprismacat-del/verifactu/commit/8d603746d62ee4ea835a101c2a6b3a9d404673bc): 37 fitxers que **ja formaven part de main** però no existien a #976, incorporats mitjançant els seus blobs originals; `scripts/verify-redsys-callback-queue-health.php` substituït per la **versió actual de main** (`54eed805c12b96a0ea3f6350096c9a80ded28aee`); `web/inc/PrismaPayUrls.php` era ja idèntic i només faltava la declaració. Manifest `pay-domain-deployment.json` fixat al blob canònic `2b5ebe6a6fb9496efa2a26e19d610f451a74eb59`.
2. Commit [`f774964ffa801b2a1c53cb2b1807102458fd8399`](https://github.com/orgmeriemprismacat-del/verifactu/commit/f774964ffa801b2a1c53cb2b1807102458fd8399): quatre fitxers de configuració/build PAY actualitzats **amb blobs exactes de main**, i guia de release `RELEASE-WEB-PAY-DEV-2026-10-12.md` restaurada a la versió canònica. La guia anterior de #976 contenia **6 línies de marcadors Git de conflicte** (dos blocs `<<<<<<<`, `=======`, `>>>>>>>`), sense cap contingut propi que es perdés: main hi havia afegit una addenda de controls i havia resolt aquests marcadors. El builder nou comprova que la guia sigui real, UTF-8, interna, sense conflictes i copiada amb hash.
3. Commit [`1aea3a90b903bbb664fef62bfb8dc927887795f5`](https://github.com/orgmeriemprismacat-del/verifactu/commit/1aea3a90b903bbb664fef62bfb8dc927887795f5): test **del builder real** `web/tests/pay_domain_release_safety_test.cjs@c193ed143ede38a7964e92262924aa73917d0d04`, ja integrat a main, afegit intacte a #976. Exercita casos amb fonts sintètiques i inspectors simulats: guia, marcadors, hashes de còpia, comprovacions de dependències, absència de secrets, no sobreescriptura i process exit/terminació.
4. Workflow propietari `.github/workflows/uc112-pay-main-release-parity.yml` adaptat per executar aquest test sintètic, el gate de paritat i una verificació d'integritat de **45 blobs** abans d'acceptar paritat.
5. Evidència de procedència [JSON versionat](../../05-proves-i-evidencies/UC-112/2026-10-17-owner976-promoted-source-provenance.json): per cada una de les 39 entrades originalment absents més cinc fitxers de configuració/guia i el manifest, fixa path, SHA blob main i SHA candidat; **45/45 iguals**. Nou test `sif/tests/run-uc112-promoted-blobs-no-db.cjs@bcb95805e988c846df523ee62a803537d66e95ce` verifica que els blobs de `HEAD` i `origin/main` coincideixen amb aquestes versions revisades. Si main avança i algun blob divergeix, el test falla i obliga a revisar-lo; **no** actualitza fitxers automàticament.

Cap fitxer funcional de `original/` o `codi-drive/` ha estat copiat, i cap servei GRUP ni motor de retirada d'aquesta PR ha estat substituït. Les fonts procedents de main ja tenien els seus altres propietaris i aquests commits **no en creen versions competidores**.

## Proves i estat d'integració

**PASS — inspecció Git exacta del tree resultant** (owner `8d603746d62ee4ea835a101c2a6b3a9d404673bc`, abans d'afegir documentació i nous tests): manifest 900 `sifFiles`, 124 `webFiles`, 650 `webRuntimeFiles`, sense duplicats; **0 de 1.674 rutes del manifest sense font**. Les 39 rutes que mancaven respecte del main fixat hi són, i els 45 blobs de procedència ja s'han tornat a llegir i comparat al tree de #976. La dependència `pay-web-dependencies.json` conté 72 entrades úniques, i la guia ja no té marcadors Git. Aquesta prova només acredita arbre de codi, no reconstrucció dels bytes de release.

**EXECUTAT amb Node 22.16.0:** `node --check` del test nou de procedència i `node sif/tests/run-uc112-promoted-blobs-no-db.cjs --self-test` **9 PASS / 0 FAIL**, executant el fitxer exacte byte a byte del blob GitHub `bcb95805e988c846df523ee62a803537d66e95ce`. La prova sobre `HEAD` i `origin/main` al checkout físic queda **NO EXECUTAT** aquí, però hi ha verificació estàtica independent d'aquests mateixos blobs a través de l'API de GitHub.

**CODIFICAT PER EXECUTAR, NO EXECUTAT EN AQUESTA SESSIÓ:** `node web/tests/pay_domain_release_safety_test.cjs` amb el builder real copiat exactament de main i fixtures sintètiques; no convertir la presència de la suite o un workflow amb jobs sense passos en un PASS. Igualment, la construcció real `build-pay-dev-overlay.cjs --require-complete` sobre checkout sencer amb els inspectors i hashes d'artefactes continua pendent, independent del GO d'entorn.

**NO EXECUTAT / FASE POSTERIOR:** MySQL8 de dues sessions, conciliació bancària real, CLI administrativa `--apply`, signatura Redsys, worker/CHARGE, documents, notificacions SMTP, PDF/QR/AEAT, migracions, configuració, staging DEV/PRE/PROD, FTP i flags.

## Límits que encara són codi pendent, no tasques de hosting

- `main` **encara no conté** les millores de reús GRUP i replay de la propietària #976, PACK de #856 ni la regla de `EXPIRES_AT=NULL` històric estricte del creador genèric #852. **Branques implementades ≠ implementació integrada a main.**
- #976 només queda protegida respecte dels fitxers de main fixats; la candidata completa conté més canvis UC-016 i necessita reconciliació final amb altres fronts abans d'eventual merge autoritzat.
- #856 (multi-receptor F-01) i #852 (assumpció escolar F-03) tenen límits fiscals propis: aquesta consolidació de paquet **no habilita** aquests circuits.
- La matrícula impagada de DEC-UC106 es conserva, UC-115 continua PAUSADA, i DEC-UC112-RENEWAL exigeix comprovació bancària de tancament definitiu sense càrrec abans de renovar cap intenció.

**SUPERADA PER aquest dossier** la fotografia de 39 rutes i la guia en conflicte que constava a [UC-112/36](36-grup-locked-scope-i-release-main-parity-2026-10-17.md) **només per a la branca #976 a partir del commit de reconciliació**. No es declara cap paquet construït, E2E superat, UC-112 acabada o release desplegada.
