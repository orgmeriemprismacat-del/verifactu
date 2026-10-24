> **Nota de vigència, 16/10/2026:** [reauditoria de main@b33d94f7](02-reauditoria-main-2026-10-16.md). **SUPERADA PER aquest tall** la qualificació de #933/#900/#937/#938 i DEC-UC106 com a no integrades. Aquest document conserva evidències històriques; consultar la reauditoria per a pendents i proves actuals. UC-115 continua PAUSADA; cap GO operatiu ni desplegament.

# UC-106 — Auditoria i consolidació de reserva/inscripció abans de pagar

**Data:** 2026-10-15. **Tall immutable de `main`:** `6f72def5b5b638e0582733a174190da7717bd9c6`. **Abast:** UC-106 i les fronteres necessàries amb UC-107 (duplicats), UC-115 (capacitat), UC-112 (snapshot), UC-014/063 (TPV), UC-004 (factura emesa abans de cobrar) i UC-108 només quan comparteix el problema de concurrència. **Estat:** PARCIAL / NO-GO per a la promesa de plaça reservada; aquest dossier **no és una autorització per activar res**.

## 1. Regla aplicable i vigència

La reserva acadèmica/comercial abans de pagar no és un `CHARGE`, una factura ni un registre AEAT. Cal distingir **inscripció WEB**, **assignació durable d'`IDPAG`**, **oferta/operació comercial SIF**, **retenció real de capacitat** i **intenció Redsys**. Cap de les primeres quatre no es dedueix de la cinquena, ni a la inversa. Una factura prèvia explícitament sol·licitada és el recorregut UC-004, diferent d'UC-106.

Font funcional històrica: [fitxa UC-106](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-106.md) (blob `2dab8b760c234b59376f16e364656ad1ffa047bd`) i [UML UC-106](../../../documentacio-pendent-validacio/07-uml-integrat/uc-106-crear-reserva-abans-pagament.md) (blob `8c5e29912f62a1e66eefbd4bb61e6aa248d2fa1e`). La seva **regla de separació continua aplicant**, però els enunciats tècnics «no hi ha writer de commercial_operation» o «només existeix la intenció» són **SUPERATS, només quant a l'estat d'implementació, PER aquesta revalidació**: avui sí hi ha writers d'operació comercial en altres recorreguts; no hi ha acreditació d'una retenció real UC-106.

Governança: [AGENTS.md](../../../AGENTS.md), [registre de decisions](../../../00-control/01-governanca/registre-decisions.md), [protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md). `DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01` aprova consumir de forma persistent un número `IDPAG` abans del primer SMTP/INSERT; **no aprova reservar una plaça**. `DEC-FRAC-2026-10-11-01/02/03` impedeixen inferir diners, factura i descompte repetit a partir d'una matrícula. **PENDENT DE DECISIÓ**, sense ID fictici d'aprovació: durada de reserva, instant de consum de places, aforament per edició, expiració, alliberament/reobertura, overbooking/llista d'espera, actor autoritzat, tractament de cobrament tardà i reconciliació WEB–SIF. Sense aquestes regles, no introduir cap writer `capacity_reservation` ni alliberament automàtic.

## 2. Fonts i SHA de codi inspeccionats

| Peça al tall `main` | Blob SHA | Fet comprovat en revisió estàtica |
| --- | --- | --- |
| `web/ajax/enviarInscripcio.php` | `e07c92e348e414e16296e76194e1a8450722facd` | POST WEB: preu, `reserveIdPag()`, SMTP de recuperació pre-INSERT, INSERT `inscripcions`, correus posteriors; no writer de `capacity_reservation` |
| `web/ajax/inscripcioDuplicada.php` | `b023109f45ee7306273371e72f4312716e768fbd` | Consulta de possible duplicat, no `UNIQUE` ni reserva transaccional |
| `web/ConnexioBBDD_PreparedStatment.php` | `42776e8d4d7967203fdb254c3fdbac3ec254749d` | Reserva de **número** `IDPAG`, no de plaça |
| `web/MailSMTPComvive.php` | `a94b99f3219e5c91923721722d3acc64a2125c33` | Constructor que pot executar `send()`: frontera externa abans de l'INSERT |
| `web/Uc108AtomicEnrollment.php` | `37bb090c854dd3427bda6579e513a9531dae5b83` | Helper de lock/TX no connectat a aquesta alta CURS; no prova capacitat UC-106 |
| `web/ajax/enviarInscripcioPack.php` | `c01bf78c3c6fbf4e6fe3609220ab888b60bce050` | `IDPAG` compartit d'una compra amb múltiples inscripcions, no equival a una plaça |
| `sif/src/Service/CommercialOfferService.php` | `b863e5f4380e5a0b8537b9e29c1822e619d7e389` | Writer real de `commercial_operation`/`discount_validation`/`operational_event` idempotent; no reté plaça |
| `sif/src/Repository/CommercialOperationRepository.php` | `7899f61db1eac5074719925edbf2002a4990b0c1` | Inserció, bloqueig, vinculació d'intenció i estats comercials |
| `sif/src/Service/CoursePaymentCommercialStager.php` | `6a19b027e3e8c8adbd2a1078d35841676b1fae91` | Staging de **pagament** després d'una `inscripcions.ID` real; `capacity_snapshot_json=null` i `expires_at=null` en la creació revisada |
| `sif/src/Service/RedsysPaymentIntentService.php` | `a6cb0f4e8da1d1064336a1a7f35ee93e0f1983dd` | `DS_ORDER`, import/snapshot, idempotència i estat de la intenció TPV, no reserva acadèmica |
| `sif/src/Service/RedsysCoursePaymentIntentService.php` | `3f24c6a664bf9dd91bdc9b0fd298b096f77a3df4` | Valida context WEB per `IDPAG`, bloqueja origen i crea intenció amb TTL propi |
| `sif/public/api/redsys/course-intent.php` | `2628916530eb4f653702f71daacb7bb95e9dd9d0` | API de curs signada cap a la intenció TPV |
| `sif/public/api/redsys/callback.php` | `15bf0259ffab16f13c4c5ee31626a3db17a25e14` | Ingrés de callback i journal; no prova plaça confirmada |
| `sif/src/Service/RedsysCourseSettlementHandler.php` | `4e017c7c3ad8da5db3d1f7f2ae28358310894e74` | Liquidació de cobrament i cobertura fiscal de curs, fora de l'alta de reserva |
| `sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql` | veure el fitxer versionat | Declara `capacity_reservation`, `LOCK_VERSION`, `EXPIRES_AT`, estats i índex de recurs; **DDL ≠ capacitat reservada** |
| `sif/tests/Integration/CommercialOfferServiceTest.php` | base del canvi de regressió | Proves MySQL de creació/replay/conflicte comercial; no acrediten reserva UC-106 ni E2E WEB/PAY |

Les lectures corresponen a codi de GitHub per SHA, **no** a una inspecció del DocumentRoot, la BD del hosting ni un rastre de peticions real.

## 3. Traça de recorregut comprovat i límits

1. **Entrada i previsualització WEB:** `web/InscripcioCurs.php` renderitza formulari i modal de duplicat; `web/ajax/inscripcioDuplicada.php` consulta `inscripcions` per persona, curs, any i edició. És un avís no exclusiu: no hi ha prova aquí que dos POST simultanis siguin serialitzats per persona/edició. UC-107 governa el bloqueig definitiu.
2. **Alta WEB actual:** `POST web/ajax/enviarInscripcio.php` valida parts de preu al servidor (variants subjectes a flags i decisions UC-014), demana `reserveIdPag()` a la WEB i construeix enllaç `PrismaPayUrls::url('/pagament/')`. El lock persistent d'IDPAG s'allibera abans del primer SMTP segons la decisió vigent. El número pot quedar consumit encara que falli l'alta: no reutilitzar-lo fent `MAX(IDPAG)+1`.
3. **Efectes i persistència WEB:** construeix correus per secretaria/recuperació abans de l'INSERT (constructor `MailSMTPComvive` envia correu); posteriorment insereix una fila `inscripcions` i obté `ID`. El camí de promocions seleccionades usa transacció amb claim + snapshot; no convertir aquest guard parcial en transacció general de reserva. Altres correus i projeccions auxiliars succeeixen després de la inserció. La fila d'alta **no duu `UUID_CAPACITY_RESERVATION` ni acredita aforament**.
4. **Inici del pagament com a procés separat:** PAY/SIF `/api/redsys/course-intent.php` autentica la petició interna i delega a `RedsysCoursePaymentIntentService::createForPayCheckout`. Resol curs/inscripció des de BD legacy, immobilitza la informació de cobrament, stageja `commercial_operation` per l'esdeveniment de pagament i crea/reutilitza `redsys_payment_intent`; el TTL d'aquesta intenció, encara que sigui de 1.800 s per defecte de configuració, **no és cap termini acadèmic de plaça**.
5. **Pagament confirmat:** `/api/redsys/callback.php` valida la notificació i conserva evidència durable perquè el worker/handler corresponent decideixi cobrament i, quan pertoqui, emissió o imputació contra factura anterior. El handler de CURS exigeix correspondència amb la intenció; els documents fiscals, cua/QR/AEAT i notificacions de pagament són dependències posteriors, **no sortides produïdes per UC-106 en crear l'alta**. Per a PACK/GRUP no pressuposar cardinalitat 1:1 entre `IDPAG`, persona, factura o pagament.

**Absent/no acreditat en les rutes i serveis inspeccionats:** una entrada pública o interna que accepti `reserve(operation,resource,quantity,expiry)`, un writer de `capacity_reservation` connectat al POST, comprovació atòmica d'aforament per edició, confirmació/alliberament de plaça, scheduler d'expiracions, compensació WEB–SIF, saga de recuperació i avís d'expiració d'UC-106. Els serveis comercials integrats **no substitueixen** això.

### Errors i recuperació (estat real, no disseny confós amb implementació)

| Tall d'error | Efecte/recuperació que es pot afirmar |
| --- | --- |
| POST invàlid, preu canviat, modal duplicat | Diversos errors fan fallar tancat el POST o mostren avís; el modal separat no és lock de concurrència. No hi ha prova E2E d'absència universal de duplicats |
| `IDPAG` reservat i SMTP pre-INSERT fallit | Pot existir número consumit o comunicació externa sense inscripció; la política IDPAG **no retrocedeix** el comptador. Cal cercar per correlació abans de reintentar |
| INSERT o commit WEB fallit | El handler informa d'error; la transacció només cobreix explícitament el subconjunt de promocions. No generar cegament una segona inscripció |
| Alta WEB existent però intent PAY/SIF fallit | Conservar `ID_INSC`/`IDPAG` i revisar intenció segons `DS_ORDER`; no hi ha reserva de plaça o transacció WEB–SIF implícita |
| Reintent amb `DS_ORDER` diferent/mateixa clau canviada | El servei d'intencions aplica controls propis; **no** prova idempotència acadèmica de creació d'alta |
| Pagament tardà i plaça hipotèticament vençuda | No hi ha policy executada de l'aforament: preservar evidència del cobrament i derivar a incidència/reconciliació, sense crear plaça fictícia ni `REFUND` automàtic |

**Notificacions:** els SMTP del POST són comportament WEB històric/actual revisat; un `notification_outbox` de cobrament o de regal no és el productor d'avís de caducitat UC-106. **Documents:** només la factura fiscal posterior, si escau, té PDF/QR i custòdia SIF; una sol·licitud o `IDPAG` no és document fiscal. **Permisos:** el formulari públic no acredita per si mateix l'autorització d'un futur endpoint SIF de reserva; cal contracte HMAC/actor/rol o la frontera acordada, no fer-lo servir sense disseny.

## 4. Contrast amb `codi-drive` i `original`

| Fitxer funcional | SHA canònic / contrast | Classificació i acció |
| --- | --- | --- |
| `web/ajax/enviarInscripcio.php` | main `e07c92e348e414e16296e76194e1a8450722facd` / codi-drive `8bbb14c764ca4e576ef5da61812e7a3775a5c970` / original `2c730d9193ff36b698d341e329a8f77273e3f089` | **ADAPTAT**; conservar guard de preu, SMTP DEV, `IDPAG` persistent i snapshot de promocions. NO restaurar el POST antic ni crear writer de plaça sense política |
| `web/ajax/inscripcioDuplicada.php` | main i codi-drive `b023109f45ee7306273371e72f4312716e768fbd` / original `1fc459fbbf84cafddfe81165a1bd26c3f5256dc2` | **JA CONSOLIDAT** literal respecte codi-drive; pendent contracte definitiu de UC-107 sota concurrència, no copiar original |
| `web/ConnexioBBDD_PreparedStatment.php` | main `42776e8d4d7967203fdb254c3fdbac3ec254749d` / codi-drive `bd0b05e6bfabd748a024fb8ecc2b69720e6327d0` / original `ba083de0c6785f0de9d5764d8e0419e491a43ad0` | **ADAPTAT**; respectar `DEC-IDPAG-RESERVA-PERSISTENT`, no recuperar `MAX+1` |
| `web/MailSMTPComvive.php` | main `a94b99f3219e5c91923721722d3acc64a2125c33` / original `012059c0c2a08b19b1662c77a4097c76810ae7cd`; camí equivalent a `codi-drive` no localitzat en aquest contrast | **ADAPTAT respecte `original`; PENDENT DE DETERMINAR respecte `codi-drive`**. `main` incorpora els modes DEV `mock`/`sink`/`redirect`, indicadors de resultat `enviat()` i `obtenirError()`, absents en l'original. Preservar-los; `send()` continua sent un efecte extern, no una transacció conjunta amb l'INSERT |
| `sif/src/Service/CommercialOfferService.php` i `CoursePaymentCommercialStager.php` | main `b863e5f4380e5a0b8537b9e29c1822e619d7e389` / `6a19b027e3e8c8adbd2a1078d35841676b1fae91` | **JA CONSOLIDAT** com a writers comercials específics, **NO** com a UC-106 completa; substitueixen qualsevol inferència «només intenció» del text antic |
| `capacity_reservation` i executor acadèmic coordinat | DDL main, sense writer UC-106 acreditat | **PENDENT DE PROMOCIÓ/IMPLEMENTACIÓ**, bloquejat per decisió; no importar SQL/PHP antic no validat |
| Fitxa/UML històrics UC-106 | `2dab8b760c234b59376f16e364656ad1ffa047bd` / `8c5e29912f62a1e66eefbd4bb61e6aa248d2fa1e` | **SUBSTITUÏTS NOMÉS COM A FOTO D'IMPLEMENTACIÓ** per aquest dossier; es preserven com a fonts de regles i antecedents. Cap promoció documental en bloc |

«Diferent d'origen» no vol dir incorrecte: les adaptacions actuals han resolt necessitats posteriors. `codi-drive` i `original` són **només lectura**, no s'han editat.

### Contrast complementari de SMTP (16/10/2026)

Relectura directa de `web/MailSMTPComvive.php` a `main` (blob `a94b99f3219e5c91923721722d3acc64a2125c33`) i `original/web/MailSMTPComvive.php` (blob `012059c0c2a08b19b1662c77a4097c76810ae7cd`). L'original només exposa constructor; `main` afegeix `enviat()`/`obtenirError()` i controls `WEB_DEV_SMTP_MODE` amb `mock`, `sink` i `redirect`. Ambdues versions conserven `send()`: els efectes SMTP no poden considerar-se revertibles amb un rollback SQL. La ruta provada `codi-drive/web/MailSMTPComvive.php` no s'ha pogut llegir; això **no acredita absència** de còpia en altres ubicacions. Resultat: revisió estàtica PASS de les diferències enumerades; equivalència completa de `codi-drive` NO VERIFICADA; SMTP real NO EXECUTAT. No copiar l'original sobre `main`.

## 5. Proves i matriu d'acceptació

**Revisió estàtica realitzada:** lectura de les rutes/serveis/DDL i fitxes per SHA, comparació de contingut dels tres fitxers WEB anteriors; PASS per a la separació conceptual constatada. Això **no** equival a execució PHP/HTTP/MySQL.

**Regressió afegida en aquesta branca:** `sif/tests/Integration/CommercialOfferServiceTest.php::testCommercialOfferAloneHasNoCapacityReservationPaymentOrInvoice`. Sobre la BD MySQL de prova aïllada, ha de provar que crear una oferta deixa `capacity_reservation`, `payment_transaction` i `factura` buides; no pretén provar `UC-106.reserve()` ni reserva/expiració. **Execució i resultat:** el test s'ha publicat, però **PASS NO ACREDITAT**. Els workflows de la [PR #933](https://github.com/orgmeriemprismacat-del/verifactu/pull/933) sobre `63fa2170c42abf1a926d703c95a8a8723fb584c5` han acabat globalment en **FAILURE** (incloent `SIF PHP MySQL tests` i `SIF checks`): els jobs consultats no exposeixen passos (`steps=[]`) i l'endpoint de logs retorna `404 BlobNotFound`. **No és demostrable que aquesta prova concreta s'hagi executat, ni que la causa sigui el nou test**. Resultat d'aquest test: **NO EXECUTAT/NO VERIFICABLE**; resultat del gate de CI: **FAIL**, bloqueig de PR fins a diagnòstic amb logs o execució MySQL aïllada. No atribuir una fallada reproduïda sense evidència.

| ID | Escenari d'acceptació UC-106 | Estat al tall |
| --- | --- | --- |
| RE-106-01 | Alta WEB reintentada després de fallada de PAY sense segon ID_INSC | NO EXECUTAT; cal concurrència i recuperació |
| RE-106-02 | Intenció SIF disponible però reserva/alta no confirmada | NO EXECUTAT; cal incidència i reconciliació |
| RE-106-03 | PACK/GRUP multiinscripció, places per participant, un IDPAG de compra | NO EXECUTAT; depèn de UC-015/016/115 |
| RE-106-04 | Empresa amb factura preemesa i posterior TPV, no segona factura | NO EXECUTAT; UC-004/014 + cobertura fiscal |
| RE-106-05 | Callback després de caducar la reserva de plaça | NO EXECUTAT; no hi ha política/executor UC-115 |
| RE-106-06 | Dos POST concurrents mateixa persona/curs/edició | NO EXECUTAT; propietat UC-107; no confiar en AJAX |
| RE-106-07 | Expiració/alliberament/reobertura autoritzats i recuperables | BLOQUEJAT: decisió funcional i writer pendents |

Les proves d'entorn requereixen DDL físic verificat de WEB/SIF, aïllament de SMTP DEV, dades sintètiques, dues connexions MySQL, PAY-DEV/Redsys sandbox, observació de outbox/worker i documents, errors de xarxa programats, i comprovació dels locks/fact_rels. Prohibits aquí: imports/migracions, accions FTP, flags, merge i desplegament.

## 6. Dependències i titularitat dels canvis

- **Integrades a main, no qualificació UC-106:** [#886](https://github.com/orgmeriemprismacat-del/verifactu/pull/886) (IDPAG persistent) i [#888](https://github.com/orgmeriemprismacat-del/verifactu/pull/888) (preu i descomptes), amb els seus gates d'entorn pendents.
- **En branca, no integrar ni duplicar:** [#869](https://github.com/orgmeriemprismacat-del/verifactu/pull/869) i [#910](https://github.com/orgmeriemprismacat-del/verifactu/pull/910) són fronts UC-108 sobre confirmació/POST de tastets; no els presentar com a solució de matrícula ordinària. La resta de fixes de pagament/correus tenen propietaris UC-014/019.
- **Defectes a traslladar als fronts propietaris, no implementació competidora:** manca de guard transaccional universal de duplicat al POST CURS (`web/ajax/enviarInscripcio.php`; prova RE-106-06; UC-107); comportament d'incertesa SMTP pre-INSERT/INSERT (`web/ajax/enviarInscripcio.php`; RE-106-01; WEB/UC-014); cap writer de places/TTL (`capacity_reservation`; RE-106-05/07; UC-115).
- **Requeriment de decisió abans d'implementar:** com distingir sol·licitud d'inscripció, reserva de dret acadèmic i plaça efectivament bloquejada; policy per abandonament, limitacions d'aforament i cobrament tardà. No aprovar per deducció de la fitxa històrica.

## 7. Lliurament i límits

**DOCUMENTAT:** revalidació traçable en aquest dossier i el README UC-106. **IMPLEMENTAT A MAIN:** alta WEB, numeració IDPAG i staging/intent en processos diferenciats. **IMPLEMENTAT EN AQUESTA BRANCA:** regressió de separació sense alterar codi productiu. **UC-106 completa:** NO. **PROVAT EN ENTORN:** NO. **DESPLEGAT:** NO acreditat. Estat fins a decisions, connectivitat real i evidència: **NO-GO**.

Cap canvi a `original/`, `codi-drive/`, claus o secrets, emissió fiscal legacy, migracions, entorns, flags, deploy o merge.

## 8. Decisió funcional expressa — 16/10/2026 (DEC-UC106-2026-10-16-01)

**ACORDADA per la responsable, documentada en branca pendent d'integració.** Confirmació: «la UC-106 manté la inscripció sense pagament i sense caducitat automàtica. UC-115 queda pausada». Motiu: separar inscripció persistent, cobrament i control d'aforament. Alternatives descartades per aquesta UC: caducar automàticament la inscripció pendent, eliminar-la en fallar el TPV o obligar a pagar per crear-la.

**Regla:** després d'una alta vàlida, conservar inscripcions.ID i IDPAG sense cobrar; ni abandó ni venciment d'intenció Redsys suprimeixen automàticament la inscripció. El pagament posterior ha de reutilitzar la referència acadèmica i conciliar-se sense crear altra alta. No emetre factura ni CHARGE pel simple registre d'alta, excepte el circuit explícit de factura prèvia UC-004. No interpretar l'alta com a garantia de plaça. Les baixes manuals/administratives segueixen circuits diferents. UC-115 (aforament, reserva de plaça i caducitat de plaça) està PAUSADA i no bloqueja aquesta variant de UC-106. La caducitat tècnica d'una intenció Redsys, responsabilitat de UC-112, es manté independent.

**Contrast verificat de codi:** web/ajax/enviarInscripcio.php fa INSERT a inscripcions després de reservar IDPAG; aquest POST no evidencia un temporitzador que elimini automàticament la matrícula. La comprovació AJAX de web/ajax/inscripcioDuplicada.php no és un UNIQUE transaccional; el POST només obre transacció explícita per la variant promocional. Els SMTP pre-INSERT són efectes externs. Sense auditoria completa dels altres workers, no es pot afirmar encara que cap altre procés cancel·li una alta pendent.

**Regressions pendents i atribuïdes:** alta sense pagament, intenció caducada i matrícula persistent; reintent TPV sobre mateixa inscripció i un sol cobrament; doble POST concurrent (UC-107); fallada SMTP/INSERT i recuperació amb correlació (WEB/UC-014); revisió de cron/worker de baixes; factura prèvia versus pagament posterior (UC-004). No variar TTL Redsys ni implementar capacity_reservation per simular la regla. PROVAT: NO EXECUTAT; canvi de codi de producció en aquesta ampliació: cap; documentació publicada només en branca.

## 9. Revalidació directa del POST i límits de concurrència — 16/10/2026

Font: main web/ajax/enviarInscripcio.php, blob e07c92e348e414e16296e76194e1a8450722facd, i web/ajax/inscripcioDuplicada.php, blob b023109f45ee7306273371e72f4312716e768fbd. Aquesta inspecció és estàtica.

- Línies 670–695 del POST: es construeixen tres objectes MailSMTPComvive abans del persist de la matrícula; el constructor envia. Per tant, pot haver-hi correus emesos sense ID_INSC persistent si falla el posterior INSERT. El reintent ha de comprovar correlació i resultat abans de reenviar. Propietari: front WEB/UC-014 (no modificar aquí el mateix endpoint).
- Línies 782–832: beginTransaction() només s'activa si hasPromotion; INSERT a inscripcions a 794–813; commit condicionat a 820–823. La variant sense promoció no disposa en aquest tram d'una exclusió transaccional entre consulta de duplicats i INSERT. Un segon POST simultani pot inserir una altra fila si no hi ha un guard addicional demostrat. Propietari: UC-107, PR #937, amb prova RE-106-06 de dues connexions concurrents, mateix DNI/CURS/ANY/MES, comprovant un únic ID_INSC i resposta de reús/conflicte estable. No afegir un guard competidor a #933.
- Línies 824–832: error d'inserció respon 409 i avisa de consultar secretaria, però el número IDPAG consumit i correus pre-INSERT no són revertits; no reintentar automàticament un POST sense consultar fila existent. Prova: fallada forçada de SQL després d'IDPAG i recuperació operativa sense generar dues matrícules ni reenviar un correu incorrecte.
- Línia 841: el POST retorna el token d'ID_INSC ja inserit; línies 843–978 duen escriptures auxiliars i correus posteriors. Un error després d'aquest punt no ha de tractar-se com a absència d'inscripció. Cal separar tasques post-commit de l'alta acadèmica amb estat de lliurament recuperable; propietari WEB/UC-014/notificacions.
- inscripcioDuplicada.php fa SELECT limitat a DNI, CURS, ANY, MES i INSC CURS, sense lock ni transacció; és un avís de UI, no una garantia de base de dades. No modificar-lo com a substitut del guard del POST.

**Abast positiu UC-106:** preservar inscripció sense pagament ni caducitat automàtica i reutilitzar-la en reintents TPV. **Fora de l'abast actiu:** reserva de plaça UC-115, pausada. Aquestes troballes no acrediten cap cron de cancel·lació ni un test E2E. PASS estàtic per a les línies indicades; proves PHP/MySQL i fallades simulades NO EXECUTADES.

## 10. Correcció executiva UC-106 — unicitat d'origen del pagament (16/10/2026)

**Defecte de codi verificat abans del canvi:** el lector PAY/SIF de CURS `sif/src/Repository/LegacyCourseSnapshotRepository.php::findInscriptionByIdpag()` consultava `inscripcions` per `IDPAG` i estat elegible, i consumia **la primera fila retornada** sense comprovar si n'hi havia més. Amb dades duplicades o un `IDPAG` compartit per diverses inscripcions (p. ex. un context multiinscripció indegudament adreçat al checkout CURS individual), un SELECT sense ordre podia carregar la matrícula incorrecta. El risc és identitat acadèmica/receptor de la intenció, no caducitat de plaça.

**Correcció publicada:** commit [`762d4556`](https://github.com/orgmeriemprismacat-del/verifactu/commit/762d4556d6d54b4a2490971af09bf73ec2e6475a). La consulta ara rebutja totes les candidatures quan existeix una **altra inscripció elegible** amb el mateix IDPAG, mitjançant un `NOT EXISTS` correlacionat. Continua fent **un únic SELECT** i retornant un sol registre quan és inequívoc, preservant els consumers/spies existents i l'absència de cap escriptura. Canvia el missatge de 409 a «Course inscription missing or ambiguous for IDPAG». No crea, baixa, reserva, caduca, factura ni cobra.

**Procedència / preservació:** fitxer `main` recent blob `759ef726bd145659ccffc880d2f02915ea56491b`; base antiga de #933 `2cc89998d3232b512247f1665c471f26f59b73d5`. La primera proposta (`762d4556`, blob `3acc4a83`) transplantava tot el fitxer nou de `main`, però generava conflicte de merge amb els canvis independents de precisió monetària. **SUPERADA PER** reconciliació acotada `674fb2496a4d45321d75afce96cccd85c87935d9`, blob `06cdb4f2bfb550e9d1c205778849028de2807ce4`: la PR només canvia la consulta d'IDPAG i el missatge 409 respecte de la seva base històrica; les millores monetàries es mantenen intactes a `main` i es combinen sense conflicte segons el verificador GitHub `mergeable=true`. No s'ha fet cap merge ni desplegament. Classificació: **ADAPTACIÓ ACOTADA PENDENT D'INTEGRACIÓ**; no restaurar original/codi-drive.

**Proves afegides a la PR:** `sif/tests/Integration/Uc106UnpaidEnrollmentLookupTest.php` (commits `538b3b1f`, correcció de quoting `b9eae7e0`). Quatre casos MySQL sintètics amb taules **TEMPORARY** sobre `sif_test*`: matrícula encara impagada i relectura sobre mateix IDPAG/ID_INSC; dues inscripcions elegibles amb IDPAG compartit => 409; segona inscripció inactiva => la primera és única; IDPAG desconegut/invàlid => 409/422. No hi ha proves d'entorn executades, ni migració aplicada, ni credencial real.

**Execució efectuada en aquest tall:** comprovació separada en SQLite en memòria del **mateix predicat SQL**: 5/5 PASS (única impagada, duplicat elegible, segon registre inactiu, estat M i inexistent). Aquesta és una prova aïllada del predicat, **no** una execució dels fitxers PHP contra la BD MySQL de l'aplicació. PHP/MySQL/HTTP/SMTP/E2E: **NO EXECUTAT**; cap PASS d'aquests entorns acreditat.

**Comprovació WEB en paral·lel:** `web/PagamentCursAutomatic.php` ja comprova `num_rows()==1` i rebutja explícitament `num_rows()>1` amb excepció 1512 al constructor. **JA CONSOLIDAT** al consumidor WEB d'aquesta lectura; no duplicar la protecció ni modificar aquesta classe. El lector PAY/SIF tenia la comprovació absent i és l'únic productiu modificat en aquest lot.

**Limitacions pendents:** una inserció posterior a la lectura encara exigeix garanties atòmiques pròpies d'UC-107; dues altes diferents amb IDPAG distints no les detecta aquest guard. Una intenció Redsys caducada/REVIEW continua requerint conciliació segura (UC-112/014), mai la supressió de la matrícula. UC-115 continua PAUSADA. Abans de merge cal reconciliar aquesta branca amb els últims commits de main, repetir la suite MySQL i comprovar que els consumers de PACK/GRUP mantenen el seu checkout especialitzat.

## 11. Regressió local executable i contrast amb main — 16/10/2026

**Noves peces publicades a la PR #933:** `sif/tests/Unit/Uc106PersistentEnrollmentReadTest.php` (sis casos de lectura pura amb PDO spy, sense motor MySQL) i `sif/tests/run-uc106-persistent-enrollment-offline.php` (executor CLI sense secrets ni bases de dades). No s'ha canviat el codi productiu fora de la correcció d'IDPAG ambigu ja inclosa en aquesta PR.

**Evidència executable:** [Regressió offline UC-106](../../05-proves-i-evidencies/UC-106/2026-10-16-regressio-offline-matricula-persistent.md). La prova s'ha executat localment amb PHP 8.4.24 contra fitxers reproduïts fidelment de la PR i verificats amb `git hash-object`: **6 PASS / 0 FAIL**; `php -l` de classe, test i runner: PASS. Casos: alta impagada existent/relectura, IDPAG duplicat, segon registre inactiu, estat `M`, absent/invàlid, curs inexistent. Els doubles no executen SQL al servidor i només proven el contracte de lectura; les quatre regressions MySQL de `Uc106UnpaidEnrollmentLookupTest.php` segueixen **NO EXECUTADES**.

**Resultat de fusió virtual, no merge real:** `refs/pull/933/merge` retorna blob `3acc4a837aa66ed69fc1d0e42ba477a7bb0856ab` per `LegacyCourseSnapshotRepository.php`, amb el guard `NOT EXISTS` i la validació monetària `DecimalAmount` ja a `main`. Aquest blob virtual també ha estat reproduït per hash i passa els mateixos sis tests offline (6/6). La PR es manté draft; cal reconsultar estat i CI si `main` avança. **No s'ha efectuat cap merge, ni migració, ni FTP, ni desplegament.**

**Dependències actuals i no solapament:** la [PR #937](https://github.com/orgmeriemprismacat-del/verifactu/pull/937) de UC-107 conté en branca helpers de detecció de duplicats i mutex WEB, però aquests **no són a main ni acrediten encara la connexió efectiva del POST**. Conservar els treballs del seu propietari; no implementar aquí el mateix escriptor. La [PR #947](https://github.com/orgmeriemprismacat-del/verifactu/pull/947) de UC-014 ja és fusionada i endureix `web/PagamentCursAutomatic.php`, on la selecció de matrícula única ja era explícita. Caducitat d'intenció/conciliació i SMTP segueixen sota UC-112/014. UC-115 PAUSADA i fora dels gates d'aquest abast.

**Estat clar:** lectura PAY/SIF davant IDPAG ambigu: corregida en branca, prova sense DB PASS; matrícula sense pagament: regla aprovada, lector satisfà el contracte offline; persistència global, idempotència de l'alta, recuperació de pagament vençut i E2E real: **PENDENT DE VERIFICAR/IMPLEMENTAR** als fronts responsables. No declarar UC-106 completada amb aquests tests.

## 12. Enduriment de lector WEB i PAY per IDPAG compartit entre estats (16/10/2026)

**Motiu / risc:** l'IDPAG de la compra és persistent. El lector CURS individual no ha de redirigir un enllaç antic a una inscripció diferent només perquè l'antiga ja no tingui estat elegible. El guard anterior distingia altres registres elegibles; **SUPERADA PER** aquest guard *entre tots els estats* (no només 0/1/M). No inferir que dues matrícules amb el mateix IDPAG són necessàriament un error: PACK/GRUP poden compartir-lo legítimament i han d'utilitzar circuits diferenciats, i qualsevol reutilització històrica autoritzada necessita conciliació abans d'obrir el PAY de CURS individual.

### Fitxers i contrast de procedència

| Fitxer | Fonts comprovades | Classificació |
| --- | --- | --- |
| `sif/src/Repository/LegacyCourseSnapshotRepository.php` | branca blob `567c51bf7b68518bf5ee51673c1ceaf8b52052e7` / commit `882d13cba0da01706f55a8c7936a03ca94870ee7` | **ADAPTAT/PENDENT INTEGRACIÓ**: `NOT EXISTS` rebutja qualsevol segona fila amb IDPAG igual. L'operació és SELECT, sense alterar matrícula, import ni factura |
| `web/PagamentCursAutomatic.php` | main blob `7326ac783caaca9bb16f9ec34bb268d1e4bfd486` / branca `eea9f2e90757e18aa9e790454e20d8e73d362500` / codi-drive `28a14e4c864350b2281ecd0fc958c798b6d9b54e` / original `8d3191940ecbd5f4c3b271fe8ef713ef38caa15c` | **ADAPTAT, sense restaurar origen**. S'afegeix el mateix guard SQL al SELECT preparat de la pàgina WEB. El `num_rows()>1` preexistent només cobria múltiples elegibles. La resta de validacions recents de main es preserven via fusió virtual |
| `web/database/diagnostics/UC106_SHARED_IDPAG_READ_ONLY.sql` | nou a #933, commit `342897ee35d87a32d817c55e23ff403cbcb931e1` | **NOU / NOMÉS LECTURA**: recompte agregat per IDPAG compartit sense identificadors ni PII, sense DDL, DML ni migració |
| `web/tests/uc106_course_idpag_uniqueness_test.cjs` | nou a #933, blob `a4b7c74a642d2af5600102cf0ae15e5dd6a3b7f3` | **NOU / PROVA ESTRUCTURAL** del SELECT WEB i de la branca de duplicat, sense xarxa/DB |
| `sif/tests/Unit/Uc106PersistentEnrollmentReadTest.php` | blob actual `393bae1edac9dad4ea1ac654ea8d8dd161a8b34b` | **AMPLIAT** a 8 mètodes per matriculació antiga impagada, IDPAG compartit amb una inactiva i inactiva única |
| `sif/tests/Integration/Uc106UnpaidEnrollmentLookupTest.php` | blob actual `45e7a8af6cf6b5d29d95ba1157fd68257e42e6bd` | **AMPLIAT** a 6 mètodes MySQL sobre BD sintètica aïllada: NO EXECUTAT |

**Fusió virtual, NO merge:** `refs/pull/933/merge` per a `web/PagamentCursAutomatic.php` retorna blob `06239cf7605bfb7492a5d74c87584b0d4b6de5f9`, amb `NOT EXISTS` i el `bind_param("s", $idPag)` integrat a main per #947. En paral·lel el lector SIF conserva `DecimalAmount`. El guard dels dos consumidors és per lectura; no es modifica el POST de matrícula (fronts #900 i #937) ni cap callback/worker Redsys (fronts UC-014/112).

**Proves i estat actualitzat:**
- **PASS revisió estructural JS**: 14/14 condicions contra el fitxer WEB **real de GitHub** tant en branca com en fusió virtual. `node --check` de la prova nova: PASS; blob local idèntic al publicat a GitHub.
- **PASS SQLite en memòria**: sis escenaris del nou SELECT (únic pendent, dos elegibles, germà inactiu, estat M, inexistent i només inactiu); tres classes del diagnòstic agregat comprovades amb dades sintètiques. No són proves MySQL ni un desplegament.
- **NO EXECUTAT** sobre el codi d'aquest nou HEAD: els 8 tests PHP actualitzats, els 6 tests d'integració MySQL, concorrència de POST WEB, Redsys signat, SMTP, E2E DEV/PRE. El resultat històric de 6/6 PHP anterior al guard entre estats queda com a antecedent, **no com a PASS del nou HEAD**.
- L'IDPAG compartit entre matriculacions pot ser legítim en altres productes o processos. La pantalla CURS individual ha de fallar tancada i portar el cas a revisió, no triar arbitràriament una matrícula ni reservar plaça fictícia. El `num_rows()==0` de la pantalla pot conservar el missatge legacy de registre no disponible; UX específica d'incidència requereix verificació posterior.

**UC-115 continua PAUSADA.** No es toca `capacity_reservation`, no hi ha timeout acadèmic, baixa automàtica, nous efectes fiscals ni canvis d'esquema. El pagament posterior segueix subjecte a reintents segurs i conciliació d'intencions Redsys de les altres UC.


## 13. Recorregut WEB d'entrada i POST directe — revalidació 16/10/2026

**SUPERADA PARCIALMENT la fotografia de les seccions anteriors:** la protecció d'IDPAG ambigu no es limita als lectors PAY/SIF i a la vista \`PagamentCursAutomatic.php\`. Hi havia dues entrades WEB complementàries que podien decidir el cobrament a partir de la primera inscripció elegible, ignorant una altra fila inactiva amb el mateix IDPAG. Aquesta observació afecta **selecció i correlació**, no política d'aforament.

### Rutes i guardes revisades

| Entrada | Seqüència i verificació | Estat a #933 |
| --- | --- | --- |
| AJAX de visualització | \`web/ajax/mostrar_pagina_pagament_automatic.php\` → \`PayBrowserAccess::token()\` → \`LegacyPaymentToken::decode()\` → consulta de tipus d'inscripció → \`PagamentCursAutomatic\` o lector de TALLER | **ADAPTAT** amb \`NOT EXISTS\` de qualsevol altra inscripció que comparteixi IDPAG, \`mysqli_stmt::store_result()\` i \`num_rows !== 1\`, \`LIMIT 2\`, \`bind_param("s")\`. Error genèric, sense crear cobrament ni reconduir arbitràriament a TALLER. Commit \`0f76054b6d8f51978815947d5fff0a650cee3df5\`, blob \`f1625b199c13b688af8e9946b28ca786a34f285d\` |
| Formulari curs | \`web/PagamentCursAutomatic.php\` rellegeix curs/saldo per IDPAG i mostra les opcions disponibles, sense fer cap transacció de cobrament | **ADAPTAT**: rebutja qualsevol segon registre amb el mateix IDPAG, encara que sigui inactiu, i preserva al merge virtual el \`bind_param("s")\` de #947. També s'han retirat dues frases que prometien «reserva de la plaça», no acreditable amb UC-115 pausada. Commit \`f80d1497964b70956f6386d751c2c852b66a196e\` |
| POST directe anterior a Redsys | \`web/pagina_efectuar_pagament_automatic.php\` → \`CourseCheckoutPostGuard\` quan hi ha cutover → \`JasomNovicePaymentGate::assertCanPrepare()\` → retorn server-owned → intenció PAY/SIF o circuit legacy segons flags | **ADAPTAT** només \`web/inc/JasomNovicePaymentGate.php\`: guard \`NOT EXISTS\` sobre altres inscripcions de qualsevol estat, abans d'autoritzar import, JASOM o render Redsys, sense mutacions. Commit \`d353f25db0b655f7350490d520f3fe6ee3792261\`, blob \`e92d580c5f312649620f9b947c02b9f3b20a5be8\` |
| PAY/SIF | \`/api/redsys/course-intent.php\` signada → \`RedsysCoursePaymentIntentService\` → \`LegacyCourseSnapshotRepository::loadCourseContextByIdpag()\` → intent / outbox | **ADAPTAT** a la branca com a guard de lectura d'origen, sense tocar callback, import ni emissió. Blob de la combinació virtual \`afd48e9aff68c4fa8d9a017eacc255e3f2afaaa5\` que preserva \`DecimalAmount\` |

### Errors i recuperació

- IDPAG compartit o inexistent: l'AJAX i el POST fallen de forma controlada **abans de qualsevol Redsys nou**; el lector PAY/SIF també falla amb conflicte, sense decidir unilateralment quina inscripció queda vàlida. Cal revisió administrativa/conciliació del vincle, no una matrícula, intent, \`CHARGE\` o factura ficticis.
- IDPAG únic pendent de pagament: la matrícula persisteix i el lector conserva \`ID_INSC\`/IDPAG; no s'hi afegeix venciment acadèmic. La intenció TPV té caducitat pròpia, que pot bloquejar un nou checkout fins a reconciliació (UC-112/014).
- L'AJAX de selecció decideix també entre CURS i TALLER, però aquest canvi **només impedeix triar una fila arbitrària**. No s'ha implementat ni alterat el checkout de TALLER, ajornat en el seu front; PACK/GRUP continuen fent ús de rutes diferenciades.
- **Pendent sota titularitat UC-014/cutover:** \`web/realitzaPagamentAutomatic.php\`, callback legacy anterior a tall SIF, comprova \`num_rows !== 1\` només sobre inscripcions elegibles a les línies 126–134, però pot ignorar un germà inactiu, i manté escriptures de factura/inscripció legacy a les línies 330–380. **No s'ha modificat ni reactivat aquest callback**. Requereix prova de notificació Redsys signada en entorn i política de drenatge/cutover; no implementar una correcció competidora de les vies fiscals retirades. El callback retorna 410 amb els dos flags de cutover confirmats.

### Codi, proves i límits

El nou test \`web/tests/uc106_course_idpag_uniqueness_test.cjs\`, blob \`2ab5f75ad6c6d4fae5ff892a6949e05c33f0176a\`, incorpora **33 assercions** de contracte estàtic sobre pantalla, POST i selector AJAX. Les 23 primeres s'han contrastat amb JS en els fitxers exactes retornats per GitHub: **23/23 PASS**. **Les 33 assercions de l'arxiu Node no han estat executades encara com a script sobre una còpia íntegra**, i les verificacions SQL MySQL, HTTP, SMTP, Redsys i de concurrència de la UC continuen **NO EXECUTADES**. El merge virtual de GitHub inclou els quatre guards i preserva la precisió monetària i la vinculació de text dels IDs. Cap merge real.

**No s'han introduït migracions, canvis fiscals ni secrets.** UC-115 continua PAUSADA i no es dedueix reserva de plaça de l'alta ni del pagament.


## 14. Contracte de quatre lectors i proves executades (16/10/2026)

**SUPERADA PARCIALMENT la situació de proves que figurava als apartats 10–13.** La UC-106 té ara un únic criteri de lectura del pagament de curs: mai inferir la matrícula correcta a partir de la primera fila retornada per IDPAG si hi ha qualsevol altre registre amb aquell identificador, fins i tot inactiu. El control s'ha aplicat en branca a quatre punts: (1) AJAX selector de tipus, (2) pàgina de CURS, (3) POST directe JasomNovicePaymentGate, (4) lector PAY/SIF. Cap d'aquests guards és un escriptor de matrícula ni garanteix capacitat; un IDPAG compartit legítim de PACK/GRUP s'ha de gestionar per la ruta pròpia.

**Nous commits:** d353f25db0b655f7350490d520f3fe6ee3792261 (POST), f80d1497964b70956f6386d751c2c852b66a196e (missatges sense promesa de plaça), 152c1116c1590764ea617d5b18fce692490a0f1a (23 checks de vista/POST), 0f76054b6d8f51978815947d5fff0a650cee3df5 (selector AJAX) i 7882d25e87dbc8bb82b835d1e89d7268791dd796 (test estructural de 33 assercions). Les fonts inicials de WEB/POST/AJAX no havien estat modificades en aquella branca i el canvi és acotat a lectures, validació d'origen i text de la pàgina.

**Proves executades verificables:** PHP 8.4.24 driver-free **8 PASS/0 FAIL** en el blob real de branca del lector SIF 567c51bf... i novament **8 PASS/0 FAIL** en el blob de fusió virtual afd48e9a..., amb els blobs PHP/unit/runner verificats mitjançant git hash-object. Node.js v22.16.0 node --check del test estructural nou: **PASS** sobre el blob 2ab5f75.... Les 33 condicions estructurals de l'arxiu Node s'han executat en JS contra fonts exactes de GitHub: **33/33 PASS** en branca i **33/33 PASS** en refs/pull/933/merge. El test Node sencer encara no s'ha executat sobre un checkout íntegre; les assercions executades per separat són comprovacions estructurals, no E2E.

**Persistència funcional:** aquests PASS cobreixen la lectura d'una matrícula impagada, la relectura estable i l'absència de caducitat per la consulta; no afirmen res sobre un cron extern, la idempotència del POST ni una autorització bancària real. **NO EXECUTAT:** sis integracions MySQL, tests concurrents, SQL diagnòstic sobre WEB real, SMTP, Redsys sandbox, callback tardà, factura i notificacions. Les comprovacions ajornades expressament d'UC-014 continuen intactes. Cap merge, desplegament o activació de flags. UC-115 PAUSADA.

**Defecte a coordinar amb UC-014 sense duplicar-lo:** el callback legacy web/realitzaPagamentAutomatic.php (lector línies 126–134, escriptures legacy 330–380) encara pot identificar una sola inscripció elegible mentre existeix una altra inactiva amb el mateix IDPAG; requeriment de prova amb MerchantData + signatura Redsys, dos registres del mateix IDPAG i comprovació que el callback no aplica diners a una matrícula aliena. No tocar escriptures fiscals antigues ni assumir que el cutover estigui desplegat. La ruta retirada respon 410 quan els dos flags de tall i drenatge estan confirmats.

## 15. Selector CURS: estat M persistent sense ampliar TALLER (16/10/2026)

**Defecte confirmat:** el selector AJAX `web/ajax/mostrar_pagina_pagament_automatic.php` llegia només `INSC CURS=0/1`, mentre la pàgina `web/PagamentCursAutomatic.php`, el POST `JasomNovicePaymentGate` i PAY/SIF ja acceptaven `M`. Això impedia seleccionar el curs per a una matrícula en estat M encara elegible per al cobrament posterior. Les fonts `codi-drive/web-actual/ajax/mostrar_pagina_pagament_automatic.php` (blob `e2fec9acb36ca979cd75ea19cc2b81e97096a450`), `original/web/ajax/mostrar_pagina_pagament_automatic.php` (blob `00617fb9bcbb86e17308856da78ab25833f5add9`) i el `main` anterior (blob `2ead27e62289343674f6876dbf659700ff8e7343`) coincidien en el filtre 0/1: això és un antecedent, **no** una raó per conservar la inconsistència amb el contracte actual de CURS.

**Correcció acotada:** `5ea95daec45dbc1cb39b1dbc4946b47f28405c17` a `web/ajax/mostrar_pagina_pagament_automatic.php`. La consulta afegeix l'estat `M` només si `TIPUS_INSC <> 'T'` o és NULL, i manté els estats 0/1, el `NOT EXISTS` entre tots els estats, `bind_param('s')`, `LIMIT 2` i la verificació d'una fila. El comportament TALLER en estat M **no** s'amplia: UC-014a continua expressament ajornada. Cap mutació fiscal ni acadèmica. El filtre de pagament s'aplica al lector, no aprova cap caducitat o estat comercial nou.

**Prova afegida:** `web/tests/uc106_course_idpag_uniqueness_test.cjs` incorpora l'asserció M/CURS sense TALLER (commit `616fab0aebb999c42e762979188624054eb209bb`). Relectura del fitxer publicat a GitHub: 9/9 verificacions estructurals PASS de la consulta. Execució sintètica del predicat en SQLite en memòria: **9/9 PASS** (M CURS, M TALLER, M NULL legacy, 0 CURS, 0 TALLER, dos tipus de duplicats, inactiva sola i IDPAG inexistent). [Evidència completa](../../05-proves-i-evidencies/UC-106/2026-10-16-regressio-offline-matricula-persistent.md). **NO EXECUTAT:** Node complet sobre checkout íntegre, MySQL real, HTTP i Redsys/SMTP/E2E.

**Pendent extern:** la reproducció no qualifica els escriptors sota UC-107/#937 i #900; una intenció TPV vençuda encara requereix conciliació UC-112/014 abans de reobrir pagament. UC-115 continua pausada. Cap merge, FTP ni desplegament autoritzat.

## 16. Pagament posterior sense caducitat acadèmica — regressió executada (16/10/2026)

**Codi executable publicat en aquesta PR:** `web/tests/uc106_deferred_course_payment_policy_test.php` (blob `40820c8144a55871f37c37d8208f95f3616f1430`). Regressió independent del POST/worker que prova el servei **ja existent a main i a #933** `web/inc/JasomNovicePaymentGate.php` (blob `e92d580c5f312649620f9b947c02b9f3b20a5be8`). Els dos fitxers s'han contrastat exactament via `git hash-object`. **PHP CLI 8.4.24: 8/8 PASS, 0 FAIL; dos lints PASS.** [Sortida i abast](../../05-proves-i-evidencies/UC-106/2026-10-16-regressio-offline-matricula-persistent.md).

La prova de política pura valida la continuïtat de l'IDPAG/ID_INSC per una matrícula impagada antiga, reintents iguals sense mutació, fraccionament només autoritzat, rebuig de curs diferent, IDPAG no canònic, curs ja pagat i descomptes/JASOM encara no validats. **No acredita** cap consulta MySQL de `assertCanPrepare()`, token, transport PAY/SIF, nou intent TPV, captura real de diners, factura, ni que un procés extern no cancel·li matriculacions. No es modifica el codi productiu compartit amb UC-014 o UC-107; el nou test és exclusiu d'UC-106.

**Pendent funcional/evidència de recuperació:** a `main` `sif/src/Service/RedsysCoursePaymentStatusService.php` (blob `0e703aaba7572f0a1d069222be9166ce6a3cfe0f`) la lectura sense notificació retorna `PENDING` per l'estat de la intenció, sense inspeccionar `EXPIRES_AT`. En canvi `RedsysCoursePaymentIntentService::createForPayCheckout()` rebutja reús d'un intent vencut. Això pot mostrar al navegador un pagament encara pendent però no reobrible; **no** es pot concloure que la matrícula hagi caducat. Defecte + prova de frontera notificats a [UC-112 PR #935](https://github.com/orgmeriemprismacat-del/verifactu/pull/935) per no competir amb el seu gestor d'intencions/conciliació. No implementar reobertura de DS_ORDER ni esborrat d'alta a partir del temps.

**Coherència de comunicacions:** `web/ajax/enviarInscripcio.php` encara promet «reserva de la plaça» en el correu de novell abans de tenir garantia d'aforament (`main` blob `e07c92e348e414e16296e76194e1a8450722facd`, línies 602–610). Ja s'ha deixat a la [PR #900](https://github.com/orgmeriemprismacat-del/verifactu/pull/900) la incidència, criteri de reemplaçament i prova suggerida. És un altre front que modifica aquest writer; no sobreescriure'l en #933. UC-115 continua **PAUSADA**.

**Estat del tall:** DOCUMENTACIÓ I TEST PUBLICATS EN BRANCA; PHP PURE PASS; CI/SQL REAL/E2E NO ACREDITAT; UC-106 PARCIAL. Cap merge, desplegament, migració, FTP, flags ni activació de cron.

## 17. Revalidació de la no-caducitat: rutes de baixa i límits operatius (16/10/2026)

**Inventari exhaustiu de camins versionats:** consulta de l'arbre GitHub `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`, `recursive=1`, 18.683 blobs (resposta no truncada). Entre les rutes actives `web/`, `intranet/` i `sif/` no s'ha identificat per **nom de fitxer** un job de caducitat automàtica d'`inscripcions`. Això **NO** és una prova d'absència de scheduler intern amb nom genèric, tasca del hosting, procediment SQL o servei extern; tampoc s'ha llegit l'interior de tots els 2.834 blobs dels tres canals. No declarar la no-caducitat universal acreditada només amb aquest índex.

**Cancel·lació SIF comprovada (revisió estàtica):** `sif/public/api/enrollment-cancellations/manage.php` (blob `25bea9dd6b9e82e9da9c105e0222afe498317a8c`) només accepta POST autenticat amb `InternalApiAuthenticator`, comprova els rols `manage` i exigeix `request_id`, `actor_id` i `decision` en l'acció `execute`. El consumidor `sif/src/Service/EnrollmentCancellationExecutionService.php` (blob `f70d431148f03aec5ea97231431de3e955e8bb34`) rellegeix el cas pel `request_id`, compara l'actor, comprova snapshot econòmic/fiscal i valida una decisió. **Aquest circuit inspeccionat no és una caducitat automàtica per impagament**. No substituir-lo per un cron implícit ni afirmar que elimina una matrícula directament sense seguir-ne les postcondicions.

**Regla aprovada i límit:** DEC-UC106-2026-10-16-01 manté la inscripció sense pagament i sense caducitat automàtica, però no prohibeix una baixa manual formalment autoritzada. L'expiració de l'intent Redsys continua un fet tècnic diferent, sense eliminar automàticament l'alta. Per passar de **REVISIÓ ESTÀTICA** a **VERIFICAT**, cal inventari de tasques reals del hosting/cron, triggers/procediments efectius WEB i prova en DEV/PRE d'una inscripció antiga pendent que segueix consultable després del venciment de l'intent PAY. Tot això: **NO EXECUTAT** en aquest tall.

**Canvis productius d'aquest apartat:** cap. La prova de política pura publicada a la secció 16 segueix PASS; no implica inspecció d'entorn. UC-115 PAUSADA, sense aforament ni alliberament de places implementat.

## 18. Revalidació executiva de la lectura mysqli i la frontera CURS/TALLER (16/10/2026)

**Tall contrastat, sense pressuposar que l'auditoria estigui acabada:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`, PR [#933](https://github.com/orgmeriemprismacat-del/verifactu/pull/933) abans d'aquest lot `5195ef153c740f11fefaee140c8fb34770289112`; PR [#938](https://github.com/orgmeriemprismacat-del/verifactu/pull/938) `99f6b017f4c289d5d6b62e2228e2203abc815cf3` (**draft**, modificant el mateix lector SIF). Els commits de correcció UC106 d'aquest tall són [`f6a83f0`](https://github.com/orgmeriemprismacat-del/verifactu/commit/f6a83f0173a2bd06afdc6fb76deaac993cf50ea5), [`de362fa`](https://github.com/orgmeriemprismacat-del/verifactu/commit/de362fa32594325f4d4dd4885e10a381eed88850) i [`86370f3`](https://github.com/orgmeriemprismacat-del/verifactu/commit/86370f32dc1a9338724289f9a1de5d755bafdd77). **Cap d'aquests commits és a main.** Aquest apartat revalida, i quan escau **SUPERA PARCIALMENT**, els apartats 4, 10, 11 i 15 anteriors; no se suprimeixen com a evidència històrica.

### 18.1 Recorregut de codi i fallades comprovades

1. La inscripció es crea al writer WEB `web/ajax/enviarInscripcio.php` amb IDPAG obtingut del comptador WEB per `web/ConnexioBBDD_PreparedStatment.php`; SMTP anterior a l'INSERT i efectes posteriors al commit no constitueixen una transacció distribuïda. Sense pagament, `inscripcions.ID`/`IDPAG` han de persistir (DEC-UC106-2026-10-16-01). **No** s'ha modificat el writer, propietat de #900; doble POST i mutex pertanyen a UC-107/#937.
2. El selector WEB `web/ajax/mostrar_pagina_pagament_automatic.php` ja està corregit en #933 per exigir un sol IDPAG acadèmic, excloure qualsevol segona fila encara que inactiva, i permetre `INSC CURS=M` únicament per CURS no TALLER. Els estats 0/1 poden continuar pel selector TALLER històric. Un IDPAG ambigu falla tancat, no crea una inscripció alternativa.
3. **Defecte reproduïble estàtic de la vista CURS:** `web/PagamentCursAutomatic.php` rebia `mysqli_stmt` de `ConnexioBBDDSTMT::prepare()` i invocava `$stmt->num_rows()` en quatre punts; `mysqli_stmt` exposa `num_rows` com a **propietat**, no mètode. Aquest defecte era també al `main` revisat i feia inoperants les branques de comprovació de files. La correcció #933 usa `$stmt->num_rows` als quatre punts, manté `store_result()`, actualitza `bind_param("s", $idPag)` (ja corregit independentment a main) i elimina l'`echo $idPag` cru que persistia a la base antiga de la branca. El merge virtual havia incorporat algunes millores de main; no es restauren vies històriques.
4. **Tipus de matrícula:** `web/ajax/enviarInscripcioTaller.php` escriu explícitament `TIPUS_INSC='T'` a `inscripcions`. A `main`, tant `web/PagamentCursAutomatic.php` com el guard del POST `web/inc/JasomNovicePaymentGate.php` triaven 0/1/M i un IDPAG únic, però **no** comprovaven que no fos TALLER. En #933 ambdós fan ara `TIPUS_INSC IS NULL OR TIPUS_INSC <> 'T'` (admetent NULL històric). L'usuari que accedeixi directament al POST de CURS no pot utilitzar un IDPAG de TALLER únic només per ometre el selector AJAX. No s'ha reactivat TALLER M ni modificat `PagamentTallerAutomatic.php`; les seves condicions s'han de validar separadament amb el front del taller.
5. **Límit crític pendent:** `sif/src/Repository/LegacyCourseSnapshotRepository.php::findInscriptionByIdpag()` continua sense un filtre `TIPUS_INSC` en la branca #933 i en el canvi de #938. El consumidor `RedsysCoursePaymentIntentService` consulta aquest lector per CURS; confiar que no existeixi coincidència a `curs` no és un contracte explícit de tipus. **Sense tocar el mateix fitxer propietat de #938**, s'ha traslladat el defecte, el fitxer i la prova ([comentari a #938](https://github.com/orgmeriemprismacat-del/verifactu/pull/938#issuecomment-6206982111)). En reconciliar #933 + #938 cal preservar el `NOT EXISTS` d'IDPAG i també classificació USOC, precisió monetària i lectura de quotes d'aquella PR. Cal completar el fixture `sif/tests/Integration/Uc106UnpaidEnrollmentLookupTest.php` amb `TIPUS_INSC` i cas TALLER únic = 409, sense inferir capacitat ni IVA.

**Recuperació sense efectes nous:** una alta vàlida amb error SMTP posterior/SQL incert exigeix recuperar el resultat de la mateixa matrícula (UC107/#900), no crear-la cegament. Amb un checkout fallit es conserva `ID_INSC/IDPAG`; si la intenció Redsys expira, només expira la intenció i el servei de reintents l'ha de reconciliar (UC112/#935, UC014/#874), sense donar de baixa acadèmica ni generar nova factura. El callback signat, worker, imputació, QR/PDF/AEAT i notificacions de cobrament queden als seus circuits. La frase «reserva de la plaça» al correu del writer WEB segueix pendent de #900; no es promet aforament mentre UC115 estigui **PAUSADA**.

### 18.2 Comparació selectiva main / codi-drive / original / branques

| Fitxer o peça | Contrast de procedència i classificació actual | Estat real i acció |
| --- | --- | --- |
| `web/ajax/enviarInscripcio.php`, `web/ConnexioBBDD_PreparedStatment.php` | Main adaptat respecte codi-drive i original (apartat 4); IDPAG de seqüència i promocions actuals | **ADAPTAT JA A MAIN**; no tocar writer #900 ni restaurar `MAX(IDPAG)+1` |
| `web/ajax/inscripcioDuplicada.php` | Comparat a l'apartat 4; #937 prepara correcció de `num_rows` i precheck privat | **BASE INTEGRADA + ADAPTACIÓ EN BRANCA #937**; no confondre precheck amb lock POST |
| `web/ajax/mostrar_pagina_pagament_automatic.php` | Main blob `2ead27e62289343674f6876dbf659700ff8e7343`, codi-drive `e2fec9acb36ca979cd75ea19cc2b81e97096a450`, original `00617fb9bcbb86e17308856da78ab25833f5add9` | **ADAPTAT EN #933; PENDENT PROMOCIÓ**; source única i M només CURS |
| `web/PagamentCursAutomatic.php` | Main blob `7326ac783caaca9bb16f9ec34bb268d1e4bfd486`; codi-drive `28a14e4c864350b2281ecd0fc958c798b6d9b54e`, original `8d3191940ecbd5f4c3b271fe8ef713ef38caa15c`; tots sense nou guard de tipus | **ADAPTAT EN #933**, commit `f6a83f0`; guard d'IDPAG + tipus CURS, `num_rows` propietat, cap `echo` cru; no copiar originals |
| `web/inc/JasomNovicePaymentGate.php` | Component canònic de checkout actual, sense equivalent 1:1 antic acreditat; main blob `0923a78875ec33d4db8867884d75973123ecded4` | **ADAPTAT EN #933**, commit `de362fa`; POST CURS rebutja TIPUS_INSC T; no altera cobrament |
| `sif/src/Repository/LegacyCourseSnapshotRepository.php` | Lector SIF nou sense equivalent directe legacy; guard d'unicitat en #933, extensió USOC en #938 | **PENDENT DE RECONCILIACIÓ DE DUES PR**; no executar promoció d'un fitxer sencer ni declarar SIF cobert |
| `web/MailSMTPComvive.php` | Main adaptat respecte original; equivalència exacta codi-drive no comprovada (apartat 4) | **ADAPTAT / ORIGEN PENDENT DETERMINAR**; no modificar SMTP per aquest lot |
| `web/PagamentTallerAutomatic.php` | Main lector TALLER específic, no és destí de promoció automàtica UC106 CURS | **PENDENT REVISIÓ DEL SEU CIRCUIT**; no obrir TALLER M ni trasplantar guard sense propietari |
| `capacity_reservation`, UC115 i fitxa/UML originals | Fitxes històriques preservades; no existeix executor acadèmic acreditat dins aquesta UC | **UC115 PAUSADA**, no introduir writer, caducitat ni política de plaça |

Diferència respecte de l'original **no** equival a defecte. Les adaptacions de `main` de precisió i de seguretat es preserven; només les correccions noves i coordinades resten en branca.

### 18.3 Proves i postcondicions del nou tall

- **PASS — execució del test estructural exacte** `web/tests/uc106_course_idpag_uniqueness_test.cjs`, blob `c2cafdb3b2bb78888b4e56d732f2662126b97948`, en V8 amb `require('node:fs')` simulat que retorna les tres fonts exactes de GitHub: **39/39 assercions**; font WEB `3bb9fbf764b85d2d14ff53052fe03b339562d1e9`; guard POST `dc32241a09fa1151f700bf829ce205d3066af662`; selector `368c09bffa4c1e2bd1229f4675fcbf2cbd81d1b4`. És execució JS del contracte estructural, **NO** execució en Node CLI, HTTP o MySQL.
- **PASS HISTÒRIC, NO REPETIT EN AQUEST HEAD:** 8/8 PHP unitàries de lectura SIF i 8/8 PHP pures de pagament diferit, documentades a l'evidència precedent. La part SQL i de vista WEB modificada després no queda coberta per aquells PASS.
- **NO EXECUTAT:** PHP CLI sobre el nou HEAD, sis tests MySQL amb connexió de prova aïllada, query real per TIPUS_INSC T, SQL diagnòstic contra dades operatives, dues sessions MySQL de POST, tests Node CLI amb checkout íntegre, Apache/HTTP, SMTP, Redsys sandbox, worker, documents fiscals i E2E DEV/PRE.
- **FAIL (CI global, causa no acreditada):** 13 checks del commit previ `5195ef1` reportaren `failure` en 1-2 segons. Sense passos/logs de proves acreditats no classificar com a fallada reproduïda de l'UC; reconsultar els checks després de la publicació del nou HEAD.
- **Proves a afegir amb titularitat:** TALLER únic al lector SIF (amb #938), TALLER 0/1 versus CURS i esquema real en entorn, dos POST concurrents (UC107/#937 + #900), alta WEB post-SMTP/commit incert (UC014/#900), intenció expirada/REVIEW sense segona alta (UC112/#935 + UC014), preemissió fiscal UC004 i verificació de crons/triggers efectius. No incloure les proves de UC115 expressament pausades.

**Postcondició que encara no està acreditada:** una matrícula vàlida impagada continua viva i pagable més endavant per la mateixa `ID_INSC/IDPAG`, amb confirmació real d'un únic cobrament i fiscalitat correcta. El codi ajustat impedeix dos errors dels **lectors WEB**; **NO** demostra la recuperació de tot el circuit. **UC106 PARCIAL / NO-GO**. Cap merge, deploy, FTP, migració ni activació de flags.


## 19. Tall vigent · preparació tècnica coordinada (16/10/2026)

**SUPERADA PER aquest apartat la informació anterior d'estat, propietat del lector i proves vigents.** Es conserva l'històric amb les seves baselines. Codi verificat: #933 `7a90a1981af68eca5792842091bb9a9a6a864966`; main incorporat `c3480e175eb1b1015c6df021c577022576521187`. Sense merge ni desplegament per instrucció expressa.

### Delta i propietaris

| Peça | Responsable / estat |
| --- | --- |
| Selector AJAX, PagamentCursAutomatic i JasomNovicePaymentGate | #933: guards de lectura, tipus CURS, mysqli num_rows com a propietat i textos sense promesa de plaça. Preservats binding IDPAG string, imports en cèntims i formulari fraccionat ja integrats |
| LegacyCourseSnapshotRepository i tres regressions SIF UC106 | **#938 exclusivament**, HEAD `066cfdc35e3a04bf79cbbbd6cea623ffe24e13d6`: unicitat IDPAG entre tots els estats + exclusió TALLER + DecimalAmount + lectures USOC. Retirats del delta de #933 |
| enviarInscripcio/enviarInscripcioAfiliat i classificació WEB USOC | #900 `c0d48fb49dc6abadcfa1d24d4c45eba38b42b3bd`, oberta/draft; no trasplantar. També modifica registre-decisions.md: reconciliar les entrades additivament abans d'integrar, sense perdre DEC-UC106 |
| Precheck i mutex d'alta | #937 `33e6dff390c6f2bb7e84516b016a98441915d27a`, oberta/draft; #933 no modifica els seus fitxers |
| Confirmació fiscal, intenció, callback, worker i recuperació TPV | UC-014: codi de main preservat; prova de wiring existent executada, sense implementar un circuit paral·lel |

Contracte de propietat: [DEC-LECTOR-CURS-OWNER-2026-10-16-01 a #938](https://github.com/orgmeriemprismacat-del/verifactu/blob/066cfdc35e3a04bf79cbbbd6cea623ffe24e13d6/00-control/01-governanca/DEC-LECTOR-CURS-OWNER-2026-10-16-01.md). La consolidació SIF està publicada en branca, no a main. #935 està tancada sense merge; les correccions genèriques/PACK/GRUP d'UC-112 incorporades a main no acrediten tota la recuperació CURS.

### Proves executades en aquest tall

Node CLI v24.19.0, fonts de #933 recuperades de GitHub amb **18/18 hashes Git coincidents**, arbre local parcial:

1. `node web/tests/uc106_course_idpag_uniqueness_test.cjs`: PASS.
2. `node web/tests/uc106_academic_expiry_inventory_readonly_test.cjs`: PASS.
3. `node web/tests/uc014_billing_checkout_wiring_test.cjs`: PASS; comprova wiring, confirmació fiscal, formulari fraccionat, imports exactes, binding d'identitat i manifest de desplegament.

No són HTTP ni prova de funcionament PHP. PHP/MySQL no disponibles en aquest entorn: lint, pagament diferit PHP, regressions SIF traslladades, MySQL, concurrència, SMTP, Redsys sandbox i E2E **NO EXECUTATS** ara. El contracte Node compartit i els 8 casos SQLite de #938 són evidència del tall de coordinació precedent, no PASS PHP ni MySQL.

CI del codi `7a90a1981af68eca5792842091bb9a9a6a864966`: `SIF PHP MySQL tests` run `38847416873`, job `116800989020`, failure, sense passos retornats; logs 404 `BlobNotFound`. **CI verd no acreditat; causa de la fallada no demostrada**. No reetiquetar aquest FAIL com a PASS ni atribuir-lo al codi sense evidència.

### Preparació i criteri de tancament

La branca està reconciliada amb main (0 commits behind, sense conflictes al tall), amb el delta revisat, propietaris delimitats i proves disponibles executades. Es manté draft perquè #938 encara no està integrada i no hi ha validació PHP/MySQL/entorn ni CI verd acreditat. **Preparació de branca completada; gate d'integració encara pendent.** No declarar-la ready-to-merge ni la UC completada.

Pendents concrets: integrar/revalidar lector propietari #938 amb el main del moment; validar alta concurrent i recuperació amb #900/#937; verificar reintent TPV sense segona alta amb UC-014; inventari real de crons/triggers i prova posterior sobre la mateixa matrícula. UC-115 PAUSADA i fora d'aquests bloquejos. Cap duplicació de writers, callback ni fiscalitat; cap canvi de flags, DDL, BD real o hosting.


## 20. Integració coordinada de dependències · 16/10/2026

#933 ja integrada; #900 fusionada a `8eed1ba7385305f3ef4fd46fa547468496c7bb2a`; #937 a `3f0a7c7daca4612bd8aa94e808e7a4540bd28287`. Aquest lot #938 incorpora el lector PAY/SIF únic amb IDPAG/TALLER/DecimalAmount/USOC i les proves de lectura ampliades. [Evidència de candidats, execució PHP/Node i límits](../UC-019/2026-10-16-integracio-coordinada-938.md). SUPERADA PER aquest tall la qualificació d'aquests lots com a draft/no autoritzats a integrar quan l'estat terminal de la PR sigui merged. Es conserva l'històric; no s'ha desplegat res. Proves operatives diferides al final del desenvolupament; pendent connectar mutex als writers, cutover canònic de secretaria i validació funcional completa. UC106 PARCIAL / NO-GO operatiu.
