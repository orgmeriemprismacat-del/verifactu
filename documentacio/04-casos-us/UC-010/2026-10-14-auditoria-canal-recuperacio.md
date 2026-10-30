# UC-010 — auditoria i consolidació de canal i recuperació, 14/10/2026

## 1. Encàrrec, base i límits

Encàrrec explícit de Meriem: auditoria nova UC-010 amb consolidació de codi i documentació, sense duplicar fronts ni fer merge, desplegament, FTP, migracions o activacions. Aquest lot revalida el recorregut de governança de versions; no audita altres UC senceres ni declara el sistema fiscal acabat.

Fonts: `AGENTS.md`, registre canònic i protocol `DEC-GOV-2026-10-11-01`, README arrel/documentacio/SIF/Intranet, plantilla PR, fitxa UC-010 (objectiu, actors, canals, precondicions i entrades/sortides), dossiers 09–13/10 i PR relacionades. Les correccions apliquen els contractes existents de confirmació, idempotència i canal canònic. **No introdueixen una decisió funcional/fiscal nova**, no canvien permisos, maker-checker, flags ni política de release.

| Referència | SHA / estat observat |
| --- | --- |
| main inicial i contrast posterior | `78e6878c15b86092f80fc294c69df74a97a77d6c` |
| Arbre base del lot | `b67889ed369c932ac3bc1830112b423cca759050` |
| #814 integrada el 13/10/2026 | merge `7008736953a67f96e3ed4699f65ad21dc483f954`; head `ffd2332efa8e74f5f5f0a3882fcbed6568e40c63` |
| Fonts de #814, no implementacions competidores | #320 `61186bb89038bda3b48a8bd6734c92350b100292`; #474 `ddd7e356e591a588ce464401b8aca7132cf40d5c` |
| Branca d'aquest increment | `audit/uc010-canal-recuperacio-20261014`; pare = main indicat; commit exacte a la PR |

Els serveis i hardening reconciliats de #814 existeixen a main. Les afirmacions antigues «només en branca» queden SUPERADES PER aquesta constatació, **no** per una suposada prova d'entorn. L'aplicació de les 12 migracions UC-010 i la d'UC-011 no s'ha verificat físicament. Les 88 proves del dossier del 13/10 no s'han reexecutat aquí.

## 2. Recorregut observat al codi

| Tram | Entrada, consumidor, persistència i errors |
| --- | --- |
| Entrada Intranet | `intranet/sif-verifactu.php`, botó `sif-open-versions`; `intranet/js/sif-verifactu.js` envia POST amb CSRF a `/ajax/sif/sifPanelLaunch.php`. Gate UC-008 compartit abans del bootstrap: 503 si no està habilitat en DEV. |
| Sessió i identitat | `inc/comprovarSessio.php` revalida credencial i rols contra WEB/INTRA; depèn de `ConnexioWeb`, `ConnexioIntranet`, `Usuari`, `Text` i dades/configuració locals. No s'ha provat un login real. El format criptogràfic legacy continua explícitament pendent de revisió, no es restaura ni certifica aquí. |
| Launch | POST-only; JSON, sessió, CSRF, actor i allowlist `incidents/versions`; errors 400/401/403/405/422 o 500 genèric. `SifPanelLaunchToken` exigeix URL HTTPS del mateix entorn, path signat, secret mínim i UUID nou. El navegador envia un formulari POST signat a PAY `/sif/versions/`. |
| Recepció PAY | `sif/public/sif/versions/index.php` usa `PanelLaunchAuthenticator`: HMAC, timestamp, UUID, actor/rols i claim anti-replay via `InternalApiRequestRepository`. `VersionPanelSession` rota sessió, genera CSRF i limita TTL; redirect 303. Una signatura no substitueix el permís read/manage. |
| Accions | `actions.php`: només POST, actor de sessió i CSRF abans de processar JSON; `logout` abans de connectar BD. `runtime/list/view/register_current/attach_declaration/preflight/activate` deleguen en `SifVersionService`. Errors de domini mapejats i 500 extern genèric. |
| Candidata | `registerCurrentRuntime`: obté runtime autoritatiu i complet; no accepta hashes editats al navegador. Replay per clau; escriu `sif_version` DRAFT i esdeveniments dins `TransactionRunner`. |
| Declaració | `attachDeclaration`: candidata DRAFT, storage privat fora de release, realpath/path traversal i hash físic SHA-256; torna a bloquejar/revalidar abans de `sif_declaration` APPROVED i esdeveniments. No és generació, pujada o enviament de PDF. |
| Preflight | Contrasta runtime/Git/manifest/config/esquema, singleton ACTIVE, declaració íntegra, backup UC-85 i maker-checker segons configuració. `RuntimeVersionInspector` usa el verificador de manifest, fingerprint i `MigrationRunner::inspect`, més comprovacions de metadades UC-010. |
| Activació | Preflight previ i relectura sota lock de `sif_version_state`, replay autoritatiu, DRAFT i coherència ACTIVE. Repositoris actualitzen estat/versionat i `sif_version_activation`; auditoria i `operational_event` són transaccionals. **No desplega codi.** |
| Recuperació | Reintents d'una mutació amb resultat ambigu conserven clau; un rebuig SIF explícit 4xx permet corregir l'entrada. Preflight fallit o obsolet no és GO. Logout requereix resposta confirmada per anunciar la sortida; la revocació real queda pendent de l'E2E. |

Mutacions observades: `VERSION_REGISTERED`, `DECLARATION_APPROVED`, `VERSION_ACTIVATED` a `sif_audit_event` i `operational_event`, amb impacte fiscal/econòmic NONE. **No hi ha emissió de factures, cua AEAT ni crida SMTP directa en aquest recorregut revisat.** No es promociona la implementació de correus UC-019 com si fos una dependència d'UC-010.

Aquesta és traça estàtica de consumidors reals, no una execució HTTP. No s'han auditat exhaustivament els cossos de tots els repositoris, tots els triggers ni les altres UC que els comparteixen.

## 3. Consolidació i procedència

Els SHA de la taula són **blobs de la base**, no el commit final del lot.

| Fitxer o superfície necessària | Classificació i contrast |
| --- | --- |
| `intranet/sif-verifactu.php` | **ADAPTAT / ja consolidat**. Canònic `0f66a1b015c9189459e80ef3677038339ccf4f2a`; font `a9c685846f6400be26d351dd24b15c20ff431ca6`. Conserva gate previ i retorn relatiu de sessió; no copiar la pàgina antiga. |
| `intranet/js/sif-verifactu.js` | **Ja consolidat per al tram launch UC-010**. Canònic `17fc401500ad96c636547168d5e2f430f7127276`; font `026de8c82f1aa47f87d9173263fa40a86d524877`. Contrastada la crida `versions` i formulari signat; no es declara equivalència completa del resum UC-008. |
| `intranet/ajax/sif/sifPanelLaunch.php` | **ADAPTAT / ja consolidat**. Canònic `cb0408b3bfdc539adaa8c8582eecd283e6ce84c4`; font `482a98e77402cdb9a45fc75c22410ecbc471ca26`. Mateix contracte de launch amb gate afegit abans de sessió. |
| `intranet/SifPanelLaunchToken.php` | **ADAPTAT / ja consolidat**. Canònic `69d9de368ee0aaa576abc360c503b7568e43c259`; font `7222d0b8da795d1fe6608b024327f084c74d0889`. Es preserven minimització de secret, host lligat a l'entorn i restricció de port. La versió antiga tenia fallback productiu. |
| Gate i bootstrap Intranet | **Ja consolidats com a dependències, entorn pendent**. Gate `f80cd6e3d36231613b0afdd021ba0f588cc6428b`; bootstrap `d5a14eb918583ba487a547574c0c5df4635c324a`. No es modifica cap dels dos. |
| `sif/public/sif/versions/index.php`, `actions.php` | **Ja consolidats**, blobs `d21e3df8d2290c46d06aeadfbf1d7fa782133083` i `4478026ef0dc525c8a9b26261f46f2744054f6a5`. Conservats. |
| `sif/public/sif/versions/app.js` | **ADAPTAT en aquest lot** sobre `9e09bb99c9f8bf9f5b129c277ed8a10ac5327048`; correcció incremental, no restauració de procedència. |
| Auth/session PAY | **Ja consolidats**, `PanelLaunchAuthenticator` `a794fe86c41fd37abfeb4ee9ca323d72a4d906ca`; `VersionPanelSession` `fe4cbc015bcca2f07c3830719b0801d017e49173`. E2E i anti-replay físic pendents. |
| Servei/inspector/migrador | **Ja consolidats**: `SifVersionService` `9343b53f753fa41925a60d71233ced9107a567a0`; `RuntimeVersionInspector` `215f1e674b4be258fd456a17a35c5f8e61298610`; `MigrationRunner` `799dc74b1effb122eb7dee15e5d78d4875a316dc`. No es reimplementa #814 ni es toca SQL. |
| `VersionPanelUiContractTest.php` | **ADAPTAT** sobre `be06a7e39959e47f177825bc3fd3e498c0e39eda`: quatre lectures apunten a `intranet/`, no `codi-drive`; es comprova el gate. Corregit també el literal `\$args`. |
| Dos runners nous | **Cobertura absent abans d'aquest lot**, ara proves canòniques pures PHP i Node. No acrediten una funcionalitat de negoci absent. |
| Assets comuns, host de retorn i release completa Intranet | **PENDENT DE DETERMINAR / qualificació amb el front Intranet**. Referències a JS/CSS compartits i sessió no converteixen la carpeta parcial en release. No es promociona el monòlit antic per omplir dependències. |
| `original/` | **PENDENT DE DETERMINAR quant a procedència històrica exhaustiva**. No necessari per recuperar els deltes d'aquest lot: les superfícies seleccionades ja són canòniques. Cap conclusió d'absència global. |
| Fitxa/UML històrics | **Conservats, no revalidats/promocionats en bloc**. El README vigent i aquest dossier delimiten el tall actual; l'antic README es conserva byte a byte. |

Les còpies de `codi-drive` són **substituïdes com a destinació runtime** per les canòniques; continuen sent referència de procedència. Una diferència respecte de l'origen no és un defecte. **Cap fitxer pendent de promoció identificat en el lot acotat del llançador**; això no tanca la consolidació de tota la Intranet.

## 4. Defectes reproduïts i solució

`app.js` acceptava JSON amb `ok` absent o no booleà perquè només rebutjava `ok === false`. La interfície podia anunciar èxit i perdre la clau de replay. Ara només accepta objecte no-array amb `ok === true`. Només un rebuig explícit `ok === false` trasllada l'estat HTTP al tractament 4xx; respostes ambigües, xarxa i 5xx conserven la clau.

El submit de preflight no capturava errors: un 503 podia deixar el GO anterior visible. Ara invalida resultat i avís anteriors, captura errors, comprova la forma del preflight i invalida respostes tardanes per canvi de versió, canvi de backup o nova petició. Un `ok: "false"` o un `ok: true` contradictori amb `failed` no és GO. El servidor continua repetint les comprovacions en activar.

El logout amagava l'error i redirigia igualment. Ara només redirigeix amb resposta confirmada i deixa l'error visible en cas contrari. Es conserva el missatge de declaració confirmada després de refrescar el detall.

El test d'Intranet inspeccionava només snapshots de `codi-drive`, no el canal executable. Ara comprova les rutes canòniques i el gate. Una altra asserció interpolava `$args` en comptes de cercar-lo literalment: reproduïda la variable indefinida i corregit l'escapat. **La reproducció d'aquest literal és aïllada; no implica haver executat el mètode complet d'E2E ni la suite completa PHP.**

## 5. Proves executades i evidència

Entorn local aïllat: PHP **8.4.24**, Node **v22.16.0**. Reconstrucció selectiva dels fitxers llegits, no checkout complet. Els blobs base utilitzats per les proves s'han comprovat amb hash Git. Fixtures sintètiques; el token HMAC no surt del procés. El runner PHP no carrega el bootstrap d'aplicació, no obre BD i no habilita flags.

| Prova | Resultat |
| --- | --- |
| Mateixa suite Node nova contra blob original `9e09bb9…` | **FAIL reproduït: 9 PASS / 16 FAIL** |
| `node --test sif/tests/uc010-version-panel-recovery.test.cjs` contra patch | **25 PASS / 0 FAIL** |
| `php sif/tests/run-uc010-channel-pure.php` | **12 PASS / 0 FAIL** |
| Literal PHP `$args`, aïllat amb warnings com excepció | Abans **FAIL**; després **PASS**; fora del recompte 37 |
| Sintaxi PHP dels 7 fitxers locals del perímetre | **PASS** |
| `node --check` app, test Node i JS canònic Intranet | **PASS** |
| Resta de `VersionPanelUiContractTest`, suite MySQL UC-010, altres suites SIF | **NO EXECUTAT** |
| MySQL 8, concurrència real, migracions, preflight físic, HTTP/navegador real, CI i hosting | **NO EXECUTAT en aquest tall de prova local** |

[Evidència resumida extreta dels logs executats](../../05-proves-i-evidencies/uc010-canal-recuperacio-2026-10-14.log). Els runners nous són reproduïbles des de l'arrel. Per reproduir el defecte Node es pot apuntar `UC010_PANEL_APP_SOURCE` a una còpia verificada del blob base; no apunta mai a un endpoint remot.

No s'ha executat `sif/tests/run-uc010-tests.php`: invoca `TestDatabase::fresh()`. La instrucció d'aquesta auditoria prohibeix migracions. Cap resultat històric MySQL/CI s'ha traslladat com a PASS actual.

## 6. Altres fronts, pendents i acceptació

Llistes completes de paths contrastades de #835, #837, #838, #839, #841, #843, #852, #856, #860 i #861: cap dels fitxers modificats d'aquest lot hi apareix al tall. Es mantenen fora: pagaments, Redsys, fact_rels, SMTP, PACK/GRUP, configuració, migrador i governança transversal. #843/#860 tenen canvis transversals en branca; no es pressuposen incorporats a AGENTS/main. Cal tornar a contrastar abans d'una futura integració perquè el repositori és actiu. Aquesta comprovació no descobreix treball privat encara no publicat.

**Pendents de codi/qualificació:** disponibilitat completa del canal Intranet i assets, homologació del gate compartit per TEST/PRE, retorns a Intranet segons entorn (hi ha URLs productives fixes a index/logout, no s'inventa un hostname nou), integració CI de les proves noves i regressions compartides. El helper JSON d'Intranet continua amb el contracte antic; només s'ha revalidat aquí el seu tram de launch, no el resum UC-008 sencer. Els repositoris, triggers i política de revocació de sessió no queden certificats només per aquestes proves.

**Configuració/dades posteriors:** autorització explícita per a qualsevol activació; URL/path versions coherents, claus HMAC fora del repo, rols efectius, TTL, revision de release i manifest físic, storage privat de declaració amb bytes/hash i permisos, evidència UC-85 de backup/restauració i política maker-checker acordada. Comprovar identitat exacta de BD, servidor, ledgers de migracions/seeds i esquema físic, sense deduir-los dels fitxers SQL. No s'han importat ni migrat dades.

**Migracions i recuperació:** #814 no elimina el risc de DDL parcial. El lock de `MigrationRunner` no atura writers externs ni fa atòmic el DROP/UPDATE/CREATE de la 000011. El protocol històric, quiescència, backup/restore i verificació posterior continuen obligatoris abans de qualsevol aplicació autoritzada.

**Proves d'entorn posteriors:** suite MySQL en BD descartable explícitament autoritzada; lock/replay amb connexions concurrents; login real i rols read/manage; HMAC invàlid/expirat/repetit, CSRF i TTL/logout; errors de manifest/esquema/declaració/backup; prova de resposta perduda i replay sense duplicats; navegació per entorn i evidència del release. Es conserven ajornades: no s'han activat flags ni executat l'E2E mutador per obtenir un PASS artificial.

**Estat del lot:** DOCUMENTAT i IMPLEMENTAT en branca; PROVAT localment 37 casos + literal i sintaxi; VERIFICAT només integritat de les fonts i resultats acotats; DESPLEGAT no. **Estat UC-010: PARCIAL / pendent validació transaccional i d'entorn / NO-GO operatiu.** Una PR publicada no tanca la UC ni autoritza merge o activació.
