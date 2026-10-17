> **RECONSULTA POSTERIOR DEL MAIN — 17/10/2026.** `main` avança de `89859625f94629c56d83649cf7c62358a962f22d` a `62939a416fcce1029a1275879a18b01fcc55bc5b` (#1041 PAY-DEV GRUP). Dins aquest delta, el canvi rellevant per la composició UC-117 és `sif/config/pay-domain-deployment.json`; els PHP directes d'UC-117 del tall anterior no consten modificats. **SUPERADA PARCIALMENT PER aquest advertiment** qualsevol suposició que es pugui aplicar en bloc el manifest d'una branca.
>
> - Manifest main `ae24f6b95d7f18f3984fab3423a0aab5cda584a2` (124 `webFiles`, 645 `webRuntimeFiles`).
> - #967 `cd658498236ed33fcc86aa3a545c1b289d084822` (123+643): **manca** `ajax/uc107ConfirmationRecoveryInternal.php` i els quatre helpers `inc/Uc107ConfirmationTokenV2.php`, `inc/Uc107ConfirmationRecovery.php`, `inc/Uc107RecoverySignedProtocol.php`, `inc/Uc107RecoveryPrivateClient.php`; **afegeix** els dos helpers UC-117 `inc/CoursePromotionClaimFingerprint.php` i `inc/MeetingPromotionPreview.php`. [Dependència notificada a #967](https://github.com/orgmeriemprismacat-del/verifactu/pull/967#issuecomment-6225955284).
> - #976 `7834898f0cffdb6eb969fd3b375addb4180ac0e6` (123+633): **manca** l'endpoint anterior i dotze dependències `webRuntimeFiles` del main, incloent `PersonalPromotionPreview.php`, `Uc106EnrollmentAttemptJournal.php`, `uc107-request.js` i components de mutex/rebut/recuperació UC107. [Dependència notificada a #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6225955799).
>
> **Acció necessària a la consolidació propietària:** reconciliar selectivament els arrays amb prova de fitxers físics i sense duplicats, mai restaurar en bloc el JSON antic. No s'ha fet merge, rebase, release ni activació.

# UC-117 — Continuació de consolidació i revalidació (17/10/2026)

**Conclusió:** UC **PARCIAL / NO-GO**, amb una regressió executable nova i detector del writer actualitzat. No és implementació del cicle universal ni validació d'entorn. **SUPERADA PARCIALMENT PER aquesta revalidació** la fotografia de SHA i l'àncora del test antic del dossier 06; es manté íntegrament la resta de l'històric.

## 1. Tall canònic i fronts propietaris

- `main` **`89859625f94629c56d83649cf7c62358a962f22d`** consultat el 17/10/2026 (180 commits després del primer `23d37db9` d'aquesta conversa). Els fitxers PHP de preview, claim i writer aquí citats tenen els blobs indicats a la taula següent; el manifest sí que ha avançat.
- **PR #943** és la branca pròpia d'auditoria, tests i documentació; no reimplementa les fonts de les altres PR.
- **PR #953** HEAD `05c1c6d63a9de8eed5f6d9bf06c60136e50485fd`: endpoint/helper de trobades, **OPEN/DRAFT**.
- **PR #967** HEAD `383ef92a52bc51736a30b34d1553966e1461134a`: claim `SELECT ... FOR UPDATE` i fingerprint, manifest, **OPEN/DRAFT**.
- **PR #978** HEAD `032ecdd1da3b988a6edafd258f003af86740ff96`: writer temporal, **OPEN/DRAFT**.
- **PR #957** CLOSED/UNMERGED, però el subrecorregut personal té blobs idèntics a `main`; no restaurar cap versió antiga de la seva branca.
- **#963/#976** comparteixen les superfícies JS/manifest. #900, #933, #938 i #1013 són canvis integrats i no s'han tractat com a branques pendents.

**Norma llegida:** `AGENTS.md` main blob `8ece6077a291e927a528219a3fc70a4564fadaef`; protocol `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md` i registre canònic revisats. El canvi present no aprova una política funcional/fiscal nova.

## 2. Procedència selectiva; diferent no significa incorrecte

| Fitxer | Main (blob) | Referència / branca | Estat / acció |
| --- | --- | --- | --- |
| `web/ajax/obtenirDadesPromo.php` | `38688a5f45cf` | `codi-drive/web-actual` = `original` `be54e211f7f0` | **JA CONSOLIDAT/ADAPTAT:** POST sense exposar DNI; no recuperar el GET antic |
| `web/inc/PersonalPromotionPreview.php` | `4920c1e78f60` | Cap equivalent legacy | **JA CONSOLIDAT**; veredicte temporal SQL |
| `web/ajax/obtenirCodisPromo.php` | `ef1bca7bc4c5` | `codi-drive/web-actual` = `original` `89a778877324`; #953 `c368bf203cb1` | **PENDENT PROMOCIÓ** de #953; main encara empra LIKE |
| `web/inc/MeetingPromotionPreview.php` | Absent | #953 `341fb0157417` | **PENDENT PROMOCIÓ**; helper només candidat |
| `web/ajax/enviarInscripcio.php` | `981782d94715` | `codi-drive/web-actual` `8bbb14c764ca`, `original` `2c730d9193ff`, #978 `0eb6bcfba681` | **ADAPTAT I PARCIAL**; dependència de #978 per la guarda de promocions pricing OFF |
| `web/inc/CourseRegistrationPromotionGuard.php` | `1fde33b90f89` | #967 `b47a87b4addf` | **PENDENT RECONCILIACIÓ** de lock, comprovació de regla i fingerprint |
| `sif/config/pay-domain-deployment.json` | `7f9f0398a404` | #967 `cd658498236e`; #976 també toca manifest | **RECONCILIACIÓ PENDENT**; main empaqueta personal, #967 afegeix trobades i fingerprint |

**Fitxer legacy deliberadament NO PROMOCIONAT:** `codi-drive/web-actual/ajax/obtenirCorreusValidsPromo.php` i `original/web/ajax/obtenirCorreusValidsPromo.php` són el mateix blob `4cd6843a9d9a55c353ceeba8bd255cb4f2f73270`. La ruta homòloga a `web/ajax/` és absent al main examinat. És un script històric de campanya novembre 2023 amb `INSERT INTO promocions`, any/data/percentatge/codi literals, lectures de mailing/DNI i cap comprovació visible d'autorització. **Classificació: SUBSTITUÏT/NO PROMOCIONAR**; reintroduir-lo vulneraria la prohibició de restaurar escriptures antigues. No confondre aquest generador amb un servei idempotent d'emissió UC-117. No s'ha executat.

No s'han alterat `original/` ni `codi-drive/`. Cap còpia massiva ni cap escriptura fiscal anterior ha estat recuperada.

## 3. Recorregut executable i excepcions

1. **UI WEB:** `mostrarInscripcions.min.js` fa POST del codi personal, curs, hores, edició i document declarat; el servidor llegeix únicament una fila i determina vigència amb `CURRENT_TIMESTAMP` de MySQL. El preview personal no autentica el titular, no reserva res i no habilita emissió SIF.
2. **Trobades:** el GET de main continua emprant `LIKE`; #953 prepara `SUBSTRING_INDEX(CURS_DESCOMPTE, '|', 1) = ?` i retorna només ofertes verificades, separades per comes sense fragments buits. El nou test executable del PHP real del candidat cobreix el contracte d'entrada/serialització amb connector simulat.
3. **Alta WEB:** UC106/107 conserva matrícula persistent, mutex/replay i la reserva d'IDPAG. En pricing autoritatiu es revalida preu i promoció al servidor; un preview no és autoritat. El claim `UNIQUE` s'escriu al commit de matrícula junt amb el snapshot, segons el model existent; no és acreditació de pagament. #967 aporta la revalidació sota lock encara en branca.
4. **BYPASS en pricing OFF:** amb `tipusDescompte=0` el writer main i el candidat #978 encara no rebutgen globalment `promocioAplicada` i `promocioATrobadaplicada` abans d'IDPAG. És un **FAIL estàtic verificat sobre les fonts**; no s'ha demostrat explotació real. La propietària #978 ha rebut [la regressió actualitzada](https://github.com/orgmeriemprismacat-del/verifactu/pull/978#issuecomment-6225899197). **No** s'ha creat implementació competidora.
5. **SIF i recuperació:** lectura immutable del snapshot/guard fiscal segons els seus flags i comprovacions; no E2E. Ni TPV KO, ni timeout, ni intent abandonat no causen `USED=0` automàtic. GIFT, NOVICE/JASOM i codis comercials tenen regles diferents; encara falta decidir el contracte transversal per família.

## 4. Codi i proves publicats a #943

- **NOU TEST executable:** `web/tests/uc117_meeting_preview_endpoint_simulated_test.php` (blob `1debe779d87a80cf93589acca7ba3e4bed17ff14`): **10/10 PASS** amb els dos blobs exactes de #953, PHP 8.4.24 i `php -n`. No modifica cap endpoint del front #953.
- **TEST REPARAT:** `web/tests/uc117_promo_pricing_off_static_contract_test.cjs` (blob `672a47888e422600d2b054c7f19551ff0a356ea2`): reconeix l'àncora actual del writer i exigeix que 409 aturi l'execució. **7/7 fixtures PASS**; candidat vulnerable **FAIL esperat**, candidat segur **PASS**. Els writers GitHub main/#978 mantenen **FAIL/GAP real**.
- **GATE DE MANIFEST AMPLIAT:** `web/tests/uc117_preview_release_contract_test.cjs` blob `199fab41f33aab847c309ecfc4173be3408762b0`, sense alterar manifests de #967/#976: manté els 2 previews, comprova fingerprint condicional, exclou el generador legacy i accepta un manifest base per impedir pèrdua accidental de dependències. Node 22.16: **15/15 PASS** en fixture additiva, i **FAIL esperat** per eliminació d'un helper UC107 o reintroducció del generador 2023. La comparació amb els manifests reals és estàtica; no hi ha paquet de release verificat.
- **Reexecució de main personal:** `27/27 PASS` test unitari pur sobre helper/test amb blobs Git verificats. Lint PHP dels cinc fitxers reconstruïts **PASS**, `node --check` **PASS**.
- [Evidència de proves d'aquest tall](../../05-proves-i-evidencies/UC-117/2026-10-17-continuacio-meeting-php-i-gate.md): ordres, delimitacions i fitxers exactes.

Els tests de trobades **no** es poden executar sobre #943 o main sols perquè el helper és exclusiu de #953; s'executen contra un overlay sintètic local de fonts exactes. El diagnòstic del writer sobre GitHub s'ha executat amb la mateixa lògica de comparació, **no** amb Node sobre el checkout real complet. Cap resultat d'aquesta taula equival a MySQL/HTTP/E2E.

## 5. Límits i pròxima consolidació

**Codi pendent dels seus propietaris:** #953 endpoint/helper de trobades; #967 guard atòmic, tests SQL i manifest; #978 rebuig fail-closed personal+meeting quan pricing OFF; reconciliació final de JS i manifest amb #963/#976 sense perdre millores de main. No fer GO mentre el bypass sigui vermell.

**Decisions pendents de negoci:** reserva vs consum del cupó `UNIQUE` en matrícula encara impagada, cancel·lació i restitució, transferibilitat, acumulació, import net zero i expiració per família. No s'ha creat TTL ni reversió automàtica incompatible amb UC106 ni s'han reactivat rutes legacy.

**Entorn posterior:** preflight de taules InnoDB, índexs de codis, `TIME_ZONE` MySQL, dades històriques/snapshots, autorització anti-enumeració, sessions de concurrència, navegador/cache i aïllament SMTP DEV; després WEB→PAY→SIF, Redsys, factura, PDF/QR i AEAT. Proves expressament ajornades d'UC107 es mantenen ajornades.

**Estat separat:** DOCUMENTAT en branca #943; TESTS EXECUTATS OFFLINE com s'indica; IMPLEMENTACIÓ runtime **PARCIAL entre main i branques**; VERIFICAT EN ENTORN **NO**; DESPLEGAT **NO**. Sense merge, FTP, migracions, flags ni trànsit de pagament.
