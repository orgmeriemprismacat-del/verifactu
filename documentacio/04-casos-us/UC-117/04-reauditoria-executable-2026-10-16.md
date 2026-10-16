> **Continuació posterior:** els FAIL temporals i de manifest i la qualificació general d'SMTP previ queden **SUPERADA PER** [la implementació i precisions del mateix dia](05-implementacio-preview-release-2026-10-16.md). El TOCTOU de main continua pendent d'integrar #967. Aquest document es conserva com a tall històric.

# UC-117 · Reauditoria executable i consolidació selectiva · 16/10/2026

## Tall i criteri

**UC-117 PARCIAL / NO-GO funcional.** Main consultat i reconsultat sense canvis: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
Fonts materialitzades selectivament des del connector GitHub; no checkout integral ni hosting.
Consultats AGENTS.md, README arrel/WEB/documentació, registre i protocol de decisions, plantilla de PR, fitxa UC-117 i UML històric, codi canònic i orígens, PR relacionades.
No s'ha pressupostat una auditoria anterior feta. Les conclusions següents provenen d'aquest tall i de les execucions indicades.

| Front | SHA revisat | Estat comprovat |
| --- | --- | --- |
| #943 · dossier UC-117 abans d'aquest lot | `db14789871ee1bb345844ec3120a856b94c435f0` | OPEN, no fusionada; aquest lot amplia la mateixa PR |
| #953 · preview trobades | `05c1c6d63a9de8eed5f6d9bf06c60136e50485fd` | OPEN, no fusionada |
| #957 · preview personal/JS | `b9b1e4a2700423392d7fc581858e26282668e3f7` | OPEN, no fusionada |
| #967 · claim atòmic | `d5070ab738d94c7520d22360aa591204bd31fde7` | OPEN, no fusionada |
| #963 · fallback AP | `ca179c0d8b96e835677a244196a9e8fadee17728` | OPEN; JS i PriceGuard compartits |
| #900 · alta WEB | `d8762642ca9a90bca0c7585c498009262a25bc6e` | MERGED; merge 8eed1ba7385305f3ef4fd46fa547468496c7bb2a |
| #933 · UC-106 WEB | `f284985181c2cd5d00cba7f4e06d1d33cc436f3f` | MERGED; merge ffcf93b7aabec563a81f426d4a4819367082cc41 |
| #938 · lector CURS | `099305954ab35dc9e659a0cb73fe16c02863f9d7` | MERGED; merge f3fb5bfca3583fc6964a29643a91b7830b34b5c3 |
| #878 · fronteres UC-111 | `7988c02f3adf5465aebc54a06b8defa8abfecb2c` | OPEN, no fusionada |

**SUPERADA PER aquest tall**, exclusivament per a vigència: les descripcions antigues de #900/#933/#938 com a feina encara no integrada i l'afirmació del primer dossier que no s'havia executat cap prova. Es preserven els documents i resultats històrics; no se'ls atribueix E2E.

## Regles vigents i límits

- DEC-GOV-2026-10-11-01: decisions versionades, estat documental separat d'implementació/prova/desplegament.
- Registre 02/06 i 08–12/06: el canal valida la promoció abans de factura; SIF conserva el resultat fiscal immutable, sense rellegir el catàleg promocional mutable.
- DEC-UC106-2026-10-16-01: matrícula impagada persistent, sense caducitat automàtica; un TTL Redsys no elimina matrícula ni restitueix automàticament el codi.
- DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01: duplicat acadèmic independent del cobrament. Respectar les proves d'entorn expressament diferides al final del desenvolupament.
- DEC-USOC-JASOM-SALDOS-2026-10-15-01: saldo promocional novell després del cobrament íntegre conciliat; no convertir-lo en saldo monetari ni exigir universalment un codi.
- DEC-UC014-ACTIVACIO-DEV-2026-10-15-01: preu autoritatiu DEV no implica bridge fiscal de promocions activat.

No es dedueix una regla universal d'ús únic de la família GIFT: trobades és reutilitzable, UNIQUE té marcador legacy, NOVICE té aplicacions parcials. El futur gestor genèric necessita contractes per família. No s'ha aprovat en aquest lot transferibilitat, acumulació, TTL, alliberament per pagament KO, anul·lació/reversió ni visibilitat del codi al PDF.

## Recorregut real contrastat

| Tram / entrada | Consumidor i persistència | Errors i recuperació / límit |
| --- | --- | --- |
| `pagina_inscripcions.php` → `mostrarInscripcions.min.js` | Consulta previews WEB; el client presenta oferta i envia el context a l'alta | Preview no és autorització. #957 passa consulta personal a POST i invalida caché; #963 comparteix JS i s'ha de reconciliar sense substituir-lo en bloc |
| GET `ajax/obtenirCodisPromo.php?codi=...` | Lectura `trobades`, llista delimitada per comes i pipes | Main usa LIKE i separador afegit abans de validar caducitat. #953 match exacte/helper pur; encara en branca |
| GET personal `ajax/obtenirDadesPromo.php` a main | Lectura `promocions`, onze camps incloent DNI | Exposició de DNI a main; #957 resposta neutra, sense DNI, i POST. El document POST és declarat, no autenticació. Rate-limit/anti-enumeració no acreditats |
| POST `ajax/enviarInscripcio.php` | `CourseRegistrationPriceGuard` + `CourseRegistrationPromotionGuard`: base, titular, curs/hores/edició, mode, ús, dates; combinacions no aprovades rebutjades | Depèn d'activació del camí autoritatiu. Bridge fiscal no confirmat → bloqueig abans de l'alta promocional; no activar-lo aquí |
| Alta promocional | Transacció WEB: `claimUnique` → INSERT matrícula amb IDPAG → `insertPriceSnapshot` → commit; catch fa rollback de la transacció | UNIQUE marca USED=1 **abans del pagament**; MEETING no reclama un únic ús. No es prova consum SIF ni dret genèric. Main no rellegeix tota la regla sota lock; #967 ho corregeix en branca |
| Lector PAY/SIF | `LegacyCourseSnapshotRepository` llegeix `course_enrollment_pricing_snapshot` si el flag ho permet; compara IDPAG, net registrat, base−descompte i tipologia | No reconstrueix la reducció consultant `promocions`; 409 per incoherències. Absència de fila/taula pot retornar null per compatibilitat històrica: no acredita cap descompte; cal qualificar el doble gate WEB/SIF |
| Builder fiscal | `LegacyCourseInvoicePayloadBuilder`: resultat validat → línies i metadades de descompte; factura emesa immutable | Lectura estàtica del builder, sense emissió, PDF/QR ni AEAT en aquest lot. El text/codi visible continua requerint validació; no es crea cap registre fiscal de prova |
| Comunicacions d'alta | `MailSMTPComvive::__construct` invoca `send()`; hi ha construccions en el writer **abans** de començar la transacció promocional i altres després | Un claim fallit pot succeir després d'efectes SMTP. No hi ha outbox específica del codi genèric demostrada. Defecte a coordinar amb propietari del writer/#885; no s'implementa un competidor |
| Redsys KO/abandonament, pagament posterior | UC-106 conserva matrícula; UC-112/003 gestionen intent/callback | No s'ha trobat aquí una transició genèrica que reconcilïi USED amb pagament, alliberament i reversió. No alliberar automàticament ni crear segona alta |
| Drets GIFT i NOVICE | GIFT issuer després de factura/pagament, repository amb assertGift, GiftRedemptionService; NOVICE grant després de JASOM conciliat i aprovació, serveis d'aplicació/procedència particulars | Peces reals presents, no només disseny. No acrediten un gestor multi-tipus ni checkout NOVICE complet. Aquest lot no reaudita tots els subcircuits de UC-018/111/119 ni els declara funcionals |

## Procedència i classificació

SHA de blob Git (no SHA de desplegament):

| Fitxer | main | codi-drive/web-actual | original/web |
| --- | --- | --- | --- |
| `web/ajax/obtenirDadesPromo.php` | `be54e211f7f05af64d3de3232140925b7af00d61` | `be54e211f7f05af64d3de3232140925b7af00d61` | `be54e211f7f05af64d3de3232140925b7af00d61` |
| `web/ajax/obtenirCodisPromo.php` | `ef1bca7bc4c567a5c64de909a6338e138545d83d` | `89a7788773248f5b717df682ee159339ef5ad26a` | `89a7788773248f5b717df682ee159339ef5ad26a` |
| `web/ajax/enviarInscripcio.php` | `bdf5e99a683c0d89a1effe1ff4e4435807e0b052` | `8bbb14c764ca4e576ef5da61812e7a3775a5c970` | `2c730d9193ff36b698d341e329a8f77273e3f089` |
| `web/js1619773569/mostrarInscripcions.min.js` | `62beec20edb7009eecb86b5b1288e2287a032c94` | `b425a4bf8b80f14f54c3796cddaea906db20aac2` | `73368bf3e290dc273754bffdccb78462ff913f42` |
| `web/pagina_inscripcions.php` | `a06b1b6681b630e8329bf0ced16de50bbb11bf83` | `73ed63519d737145d24f42560e7a58f580d631d4` | `73ed63519d737145d24f42560e7a58f580d631d4` |

| Peça necessària | Classificació del lot |
| --- | --- |
| Alta WEB, JS, pàgina | **Adaptats i integrats**: POST, dominis, autoritat de preu, gates, transacció i snapshot. Diferent de l'origen no vol dir incorrecte. No regressar a original GET o a l'UPDATE tardà sense condicions de codi-drive |
| Preview personal main | **Ja consolidat com a còpia legacy**, però defectuós en privacitat. **Substitució pendent #957**; no promocionar el mateix blob d'origen |
| Preview trobades main | **Adaptat parcialment**; **substitució pendent #953** |
| Guards i snapshot WEB/SIF | Codi nou sense equivalent directe a original. **Ja consolidat parcialment** a main; enduriment atòmic **en branca #967** |
| Helpers MeetingPromotionPreview/PersonalPromotionPreview | **Pendents d'integració**, amb dependències de release encara absents al manifest inspeccionat |
| `obtenirCorreusValidsPromo.php` / `obtenirCorreusPromoU.php` legacy | **Pendent de determinar / no promocionable en bloc**: no promoure scripts de campanya amb INSERTs, selecció antiga de mailing i codis previsibles amb #. El primer s'ha llegit; el segon només inventariat, **pendent de determinar** si cal recuperar alguna regla |
| Fitxa/UML UC-117 històrics | **Pendents de revalidació/promoció**, preservats. Referències a gestor universal no converteixen disseny en runtime |
| GIFT/NOVICE especialitzats | **Ja consolidats parcialment** a SIF; els estats i pendents propis no s'unifiquen artificialment |

## Codi consolidat en aquesta PR

S'afegeixen proves reproduïbles, sense tocar runtime propietat d'altres fronts:

1. `web/tests/uc117_guard_runtime_simulated_test.php`: crida el **guard complet real** amb doble mysqli, modes de preu, titular/àmbit, unicitat, engine, claim canviat i replay. No reimplementa el guard. El doble no avalua MySQL ni simula locks reals.
2. `sif/tests/uc117_frozen_discount_offline_test.php`: mètode real del lector amb PDO simulat; comprova snapshots UNIQUE/MEETING, integritat econòmica/IDPAG i rebuig de canvis, sense llegir catàleg mutable. Invocació directa del mètode privat: **no prova el flag ni el recorregut públic**.
3. `web/tests/uc117_preview_release_contract_test.cjs`: comprova existència, include i presència dels dos helpers a `webFiles`; cal executar-lo amb els candidats de preview combinats.
4. `web/tests/uc117_personal_timestamp_contract_test.php`: reproducció independent del preview personal amb TIMESTAMP d'una sessió MySQL UTC, rellotge fix i titular fictici.

Els runners que reprodueixen defectes tenen sortida 1 mentre el candidat sigui incomplet. No s'han connectat a CI com si fossin gates verds ni s'ha declarat tècnicament preparada una release amb FAIL.

## Proves executades en aquesta auditoria

PHP CLI **8.3.6**, Node **24.19.0**. Fonts selectives exactes contrastades per Git blob; no model copiat del guard.
El lector no tenia newline final a GitHub: s'ha preservat byte a byte abans del resultat definitiu.

| Prova | Resultat executat |
| --- | --- |
| Guard main: `php -n web/tests/uc117_guard_runtime_simulated_test.php [root-main]` | **13 PASS / 7 FAIL**. Un únic defecte TOCTOU en set variants de camp; el claim accepta regla canviada |
| Mateix runner amb guard complet i fingerprint #967 | **20 PASS / 0 FAIL**; no equival a concurrència MySQL |
| `php sif/tests/uc117_frozen_discount_offline_test.php` | **15 checks PASS**, PDO simulat |
| Test monetari/preu existent main | **33 checks PASS** |
| Test pur MeetingPromotionPreview #953 | **10 checks PASS**, blobs 341fb01574170b2dfed72e61010948508168ccde / b5a375bbc18cfa182fb4fd785f5899e9275ce9ce |
| Test pur PersonalPromotionPreview #957 | **21 checks PASS**, blobs c020d784ef0fa2598b574490fd4c7d0b3feab2ce / 8f918e9ff26e41144152b1bc8dc1fa3ca9d09e56 |
| Contrate release, overlay sintètic main + endpoints/helpers #953/#957 | **4 PASS / 2 FAIL**: manquen els dos helpers a webFiles. No és paquet generat ni branca integrada |
| Contracte UTC amb helper #957 | **FAIL**: DATAI UTC 16/10 11:30 és futur a 10:00 UTC, però el parser Madrid l'accepta. Dada de sessió simulada, no s'ha observat el fus del hosting |
| PHP lint dels dos guards, helpers/tests dels previews i dos tests nous PHP inicials | **8/8 PASS**; el test UTC afegeix un altre lint PASS: **9/9 en total** |
| Sintaxi Node del contracte release | **PASS** |

**FAIL a resoldre pels fronts propietaris:**
- **#967 / CourseRegistrationPromotionGuard.php:** TOCTOU reproduït a main i superat sobre el seu guard en branca. Integració i MySQL pendents, no segona implementació.
- **#957 / PersonalPromotionPreview.php + obtenirDadesPromo.php:** desacord TIMESTAMP UTC/Madrid. La consulta encara no transmet veredicte temporal de BD. Test versionat, cap patch competidor.
- **#953/#957 + #967 / sif/config/pay-domain-deployment.json:** helpers absents al manifest. #967 ja hi treballa per al seu fingerprint; reconciliar una única actualització que inclogui tots tres helpers. Aquest lot no modifica el manifest.
- **#885 / enviarInscripcio.php + MailSMTPComvive.php:** efectes SMTP previs al claim i recuperació postcommit no durable; revisió estàtica, sense correus enviats.

## Funcionalitat absent, decisions i gates posteriors

**Pendent de codi/contracte:** gestor general d'emissió/reserva/consum/anul·lació/reversió multi-tipus autenticat, traça append-only i recuperació durable. Els serveis particulars GIFT/NOVICE no s'han de substituir. Per UNIQUE cal reconciliar consum comercial amb matrícula persistent, replay i resultat de pagament; no confondre aquest buit amb un simple flag d'entorn.

**Pendent de decisió:** consum al commit WEB o postpagament, tractament d'impagament/cancel·lació, multiús, transferibilitat, acumulació i restitució per família; qualificació fiscal/visibilitat del codi on no estigui acordada. No s'han inventat regles.

**NO EXECUTAT / entorn:** MySQL 8, índex/unicitat i engines físics, dues sessions/locks, navegador i caché, endpoint HTTP natiu amb MySQL, autenticació/rate-limit/logs, callback i reintents Redsys, pagament posterior, SMTP/outbox, factura/PDF/QR/AEAT, PRE i E2E. Es respecta l'ajornament exprés d'UC-107; els casos compartits s'han de fer al final del desenvolupament. No s'han executat tampoc les diagnòstiques de BD de #956/#967.

Abans de provar en entorn: validar WEB-DEV→PAY-DEV, credencials separades, clock/fus de sessió, índex de codi i taules InnoDB, migració de snapshot existent sense presumir que s'ha aplicat, coherència dels dos gates promocionals i SMTP a mock/sink/redirect. No s'ha modificat cap flag ni dada real.

**Lliurament:** proves i dossier a la mateixa PR #943, preservant el primer contrast. Runtime d'altres fronts intacte; original/codi-drive intactes. **Sense merge, desplegament, FTP, migracions, activacions o emissió fiscal. La UC no queda acabada.**

## Evidència de publicació i CI

Commit de proves publicat a #943: `63d49534420037058fbd4d99af3a8e2b8b5a6016`. Els quatre blobs de test publicats coincideixen amb els locals executats (manifest a l'evidència JSON). PR OPEN/DRAFT; sense merge.

Al commit de proves s'han consultat **10 workflows FAILED i els seus 11 jobs**: tots els jobs retornen `steps=[]`. No s'ha observat cap pas de test executat. **CI: NO EXECUTAT / NO VERIFICABLE**, sense atribuir aquestes conclusions d'infraestructura als FAIL funcionals reproduïts localment. La comprovació CI es refereix a aquest SHA, no anticipa l'estat d'un commit documental posterior.
