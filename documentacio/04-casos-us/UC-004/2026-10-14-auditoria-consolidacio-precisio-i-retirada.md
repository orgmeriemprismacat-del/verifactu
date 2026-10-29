# UC-004 — Auditoria nova i consolidació acotada del 14/10/2026

**Base revisada i reconsultada abans de publicar:** `78e6878c15b86092f80fc294c69df74a97a77d6c` (main), arbre `b67889ed369c932ac3bc1830112b423cca759050`.
**Estat:** correcció executable i documentació en branca; proves locals acotades; **UC NO ACABADA / NO-GO d'activació**. El commit d'aquest document identifica el candidat, no una integració a main.

Abast: selecció d'inscripcions, receptor entitat, preview/confirm d'una factura abans de cobrar, entrada retirada i continuïtat documental. UC-001/007 (consulta/ACL), UC-002/003 (cobrament posterior), UC-014 (cobertura CURS) i UC-019 (notificacions) només en la dependència indicada. No es reauditen totes aquestes UC ni s'extrapola el model d'aquesta selecció a tota compra PACK/GRUP.

## 1. Fonts, vigència i coordinació

Llegits AGENTS, registre de decisions (apartats pertinents), protocol DEC-GOV-2026-10-11-01, README general/SIF/documentació/intranet, instruccions de tests i d'entorns. La regla aplicada és [DEC-SIF-2026-10-12 — precisió monetària](../../06-compliment-aeat/decisio-precisio-monetaria-fiscal-2026-10-12.md): strings/enters, màxim dos decimals, sense arrodoniment fiscal previ. No s'aprova una decisió fiscal nova ni es modifica l'elegibilitat E1.

La PR #822 està **fusionada**: head `727fdab89f820796c3479daea627d61f4104cc33`, merge `fbc71c1bfe1163e832554ed49f8be50552ae08b2`, 13/10/2026 12:37:41Z. La pàgina, el JS i l'API documental específics existeixen a main; els bloquejos 503 també. El seu cos descriptiu anterior a la fusió no és l'estat actual de GitHub.

**SUPERADA PER aquesta revisió, només quant a presència del codi i estat d'integració:** la fotografia del 09/10 del README/fitxa i l'afirmació de candidata no fusionada del [dossier 13/10](2026-10-13-consolidacio-factures-consulta-documents-703-816.md). Es conserven íntegres els antecedents, les proves datades, les limitacions, l'UML històric i les verificacions ajornades. No es promociona tot l'històric com a vigent.

| Front o font | SHA observat | Tractament en aquest lot |
|---|---|---|
| #835, imports CURS/JORNADA | `c777c30b60cd96d2d0750f12d8b59c47ff38102a` | Oberta; revisada la llista de fitxers. No porta l'assembler UC-004; no se'n reimplementen stagers/builders. |
| #838, writer WEB.fact_rels | `a34ace7af463409bf9fb43616672c80bd8edb37b` | Oberta; `InvoiceRepository.php`, outbox/writer i workflow compartit no es toquen. |
| #852, assumpció escolar | `14a38ecf90262b98bfeb741b242d854d535b1302` | Oberta; propietària de canvis a `InvoiceService.php` i `SifInternalApiClient.php`; només lectura aquí. |
| #839, callbacks/conciliació | `4ceea0efa037399eeabf02729420502fedf8e857` → `4fd16eec209efaa1d5ca98eabf0c143e1ed0a0c5` | Segona llista de fitxers reconsultada; no inclou el tombstone intranet d'aquest lot. No tocar callback/worker ni manifest PAY. |
| #841, consumer de notificacions | `1e5bb334ba35e9a54aee317bce6fe7e9c8967f8b` → `44a1080dcbdb0238cd1023fb88e239b68007f40c` | Oberta; llista reconsultada. No prova per si mateixa productor/destinatari ni enviament UC-004. |
| #862, productor GRUP | `a876f93e44c43fbddb2c61458db3963ba12c49db` | Nova candidata detectada a la reconsulta; sense solapament amb els fitxers d'aquest lot. |
| #843 / #853 / #851 / #859 / #860 | PR obertes de governança/índexs | Es preserven AGENTS i els README globals; aquest lot actualitza només el dossier UC-004. |

Les metadades/llistes d'una PR no equivalen a auditoria del seu codi ni a proves executades. No es donen aquestes candidates per integrades. La coordinació és un tall temporal: reconsultar abans de fusionar.

## 2. Recorregut efectiu i cos preparat

| Tram | Lectura del codi al SHA de base | Límit o recuperació |
|---|---|---|
| Pàgina `intranet/alumnes-genera-factura-abans-pagar.php` | Retorna **503 incondicional abans de sessió/includes**. El cos posterior referencia assets i JS UC-004. | No hi ha pantalla operativa certificada ni s'ha retirat el return. |
| JS `intranet/js/alumnes-genera-factura-abans-pagar.js` | Inspeccionades línies 1–385: consulta `mostrarMain.php`, cerca d'inscripció, token/entitats, selecció, preview, confirm amb fingerprint i tractament 409/401/403; després d'emetre inicia seguiment del UUID. | És consumidor preparat, no un navegador executat. Polling complet, descàrrega i dependències de renderer no revalidats transitivament aquí. |
| Proxy `intranet/ajax/alumnes/sifFacturaAbansPagar.php` | **503 abans de tota dependència**. Cos posterior: POST, sessió, `Date.php`/`Intranet.php`, actor/CSRF, normalitzador i client HMAC. | No copiar el proxy més permissiu de codi-drive ni promoure el monòlit fiscal legacy per satisfer includes. |
| SIF `sif/public/api/factures/before-payment.php` | No té aquell return 503. POST, autenticació interna HMAC/ledger, rol autoritzat, validador UC004-V1, connexions WEB/INTRANET, preview/confirm. | Disponibilitat HTTP real, claus, paths signats i permisos no comprovats. |
| `InvoiceBeforePaymentHttpInputValidator` | IDs canònics únics, màxim 200, entitat positiva, observacions delimitades, fingerprint 64 hex. | Mètode/contracte invàlid abans de preparació. El runner d'input no s'ha executat aquí; falta mbstring. |
| Repositoris `InvoiceBeforePaymentSelectionRepository` i `InvoiceBeforePaymentBillingPartyRepository` | SELECT d'inscripcions/curs i entitat/responsable actiu; comprovació de files absents/ambigües i dades fiscals. | No hi ha escriptura legacy en aquests lectors. Les dues fonts no formen una instantània atòmica inter-BD demostrada. |
| Preparació + assembler + payload builder | Imports autoritatius d'`A_PAGAR`, pagament previ de `PAGAMENT`, mateixa edició/curs i receptor; relacions INSCRIPCIO/ORIGIN, clau estable per selecció/entitat; factura abans de cobrament sense `payment` inicial. | El nou rebuig monetari passa abans de generar el preview/fingerprint i abans d'emetre. La convenció legacy `PAGAMENT=null`→zero es conserva. |
| `InvoiceBeforePaymentCommandService` | Preview prepara i comprova claims; confirm torna a consultar les fonts i compara `hash_equals` abans d'invocar l'emissor. | 409 si fingerprint o cobertura incompatible. Un timeout no autoritza una clau diferent ni una factura nova. |
| `InvoiceService::createOrReuse` | Lectura dels trams 1–290 i 665–1300: transacció, locks per inscripció abans de coverage, reús idempotent abans de numeració; guard de factura/intents CURS, graf fiscal i claim UC-004. | Comprovat estàticament, no amb dues connexions MySQL. El reread de fonts del CommandService pot rebutjar un replay abans d'arribar al reús si han canviat. |
| Documents | `withPdfJob` es crida dins el tram transaccional de factura/auditoria; job PDF per UUID/versió. `InvoiceBeforePaymentService` separa `UC004_DOCUMENT_ADAPTER_FAILED` d'una factura ja confirmada. | Error del PDF no justifica reemissió. Worker/renderitzat/custòdia/restart real no executats. |
| API documental UC-004 | `sif/public/api/factures/before-payment-document.php` té **503 previ**. Cos preparat: HMAC/rol, factura abans de cobrament, status; download exigeix document de mateix UUID, PDF actual, política FULL i custòdia privada. | No confondre amb la descàrrega comuna UC-001. No s'amplia el seu client/allowlist. |
| Avisos i cobrament posterior | L'emissió registra auditoria/event operacional; això no acredita un correu enviat. El cobrament posterior correspon al mateix UUID a UC-002/003. | No s'ha demostrat aquí cap productor/consumer SMTP UC-004 complet ni E2E de cobrament. #841 no és prova d'aquesta cobertura. |

Persistència inspeccionada a les crides: factura/graf fiscal i línies/relacions, seqüència/cadena, claim UC-004, auditoria i job documental. No es certifica el DDL físic ni el contingut de taules; no s'ha executat la migració `2026_09_29_000009_guard_uc004_inscription_coverage.sql` ni cap altra. AEAT és una dependència separada: ni cua enviada ni acceptació homologada demostrades en aquest lot.

## 3. Consolidació i procedència per peça

Els noms de classe de la taula són fitxers `.php` sota `sif/src/Service/`, llevat que s'indiqui una altra ruta. Els SHA són blobs **anteriors al canvi**, al main fixat.

| Fitxer o conjunt necessari | Classificació al tall / resultat d'aquest lot | Procedència i decisió |
|---|---|---|
| `InvoiceBeforePaymentServerPayloadAssembler` | **Ja consolidat; adaptat en aquest lot** | Blob `35b808f24dcd74948a10af263a43fa040633e739`. Corregit sense substituir tot el servei per una còpia antiga. |
| `sif/src/Domain/DecimalAmount.php` | **Ja consolidat; reutilitzat sense canvis** | `1cc97a4125df109da1f73664fc5b4e9bc3f22dd9`. El límit UC-004 rebutja floats abans de cridar el parser compartit. |
| `InvoiceBeforePaymentLegacyPreparationService` | **Ja consolidat; preservat** | `98446f661b394bd540aea54cb3a70f63ffd6ce2a`; relectura autoritativa. |
| `InvoiceBeforePaymentCommandService` | **Ja consolidat; preservat** | `169200baf8696d51069f5a38fe94477bea92450a`; fingerprint i confirm. |
| `InvoiceBeforePaymentPayloadBuilder` / `InvoiceBeforePaymentService` | **Ja consolidats; preservats** | Cap promoció legacy; emissió i error documental separats. Service `86d8dc45f51107e0d69893a00747ce3711907bad`. |
| Repositoris Selection / BillingParty | **Ja consolidats; preservats** | `94ac88033ede44567d1deed0c78e55812f087fc0` / `2a7f3bf6bc0ddd33c40f9ed0ecfc52861f63c937`; no writer nou. |
| `InvoiceService` | **Ja consolidat; dependència compartida** | `c3fa418373b14752b1ad90b1e86c2776dfcd6127`; propietat concurrent #852, no modificat. |
| `intranet/ajax/alumnes/sifFacturaAbansPagar.php` | **Adaptat i ja consolidat; inactiu** | Main `e68b876180456466fe96e76fa7bbcd866f3477d6`, codi-drive `11bd88665214e41d3aa16d03608e12311fe7c60c`. Main conserva validació estricta i límit 503. |
| `intranet/js/alumnes-genera-factura-abans-pagar.js` | **Adaptat i ja consolidat; revisió parcial** | Main `6cafed39bb47bfde319590709889b6d8a6bb5252`, codi-drive `b801e84a6629e676c3d324e3f38c147182fba266`. Ruta AJAX relativa/URL codificada i seguiment documental; no restaurar URL fixa de producció. |
| `intranet/alumnes-genera-factura-abans-pagar.php` | **Ja consolidat; inactiu** | `7dc0c10d71a42a4614e7d7112360ac4e05b73ada`. No s'interpreta existència com a tancament de dependències. |
| `sif/public/api/factures/before-payment-document.php` | **Ja consolidat; inactiu** | `02f6eff640212e99b839ecc19af67b51dd61c53a`. Pendent de verificació de canal/ACL/entorn, no de copiar #221. |
| `intranet/ajax/alumnes/generaFacturaElectronica_Factures.php` | **Pendent de promoció a main; promogut/adaptat en aquest lot** | GET del fitxer a main retorna 404. Origen codi-drive `2367046254fcd9049928264056094cf62b3b6c8a`, reconstruït i comprovat per hash; mateixa resposta 410, comentari revalidat i procedència afegida. Sense dependències. |
| `original/intranet/ajax/alumnes/generaFacturaElectronica_Factures.php` | **Substituït; preservar immutable** | `350ab3d75e2e81d22ee228fb47c5b44b65783d77`: POST amb emissor fiscal legacy. No és candidat a promoció. |
| `Date.php`, `Intranet.php`, renderer `mostrarMain.php`, cerca/token/entitats i transitives del canal | **Pendent de determinar/adaptar la composició completa** | Includes i consumidors identificats; no s'ha tancat ni provat el conjunt. No deduir que recuperar el writer original sigui la solució. No s'anomena absència global d'intranet. |
| `SifUc004DocumentClient.php` / `SifInternalDocumentClient.php` | **Consolidats segons #822; preservats** | Client específic separat del comú. Dossier d'integració consultat; no se'n repeteix tota l'auditoria transitiva en aquest lot. |

## 4. Defectes reproduïts i correcció

**UC004-MONEY-01.** L'assembler feia `is_numeric` + `number_format((float), 2)` abans de validar. Amb el blob exacte de main: `PAGAMENT='0.004'` i `'-0.004'` passaven com a zero; `A_PAGAR='100.005'` passava a `100.01`; `'100.000'`, `100.0` i `'1e2'` també s'acceptaven. Això contradiu DEC-SIF-2026-10-12 abans del validador fiscal central.

Correcció: tipus string/int estrictes, `DecimalAmount::normalize/cents/format`, suma en cèntims enters amb comprovació de rang i traducció d'entrada invàlida a 422. No canvia sèrie, tipus F1, E1, IDs, clau idempotent, relacions, cap pagament ni la seqüència fiscal. Imports vàlids mantenen el resultat.

**UC004-LEGACY-01.** El tombstone desenvolupat de codi-drive no tenia equivalent a la ruta canònica. Es promociona només el rebuig 410, no el mutador original. Aquest fitxer no habilita el canal SIF ni acredita que un servidor deixi de servir un overlay antic. No desplegar-lo aïlladament sense el tall coordinat i autoritzat.

**Dependències no duplicades.** El writer postcommit WEB.fact_rels de #838 continua en branca: els efectes a WEB de factures noves i la recuperació de caigudes són un gate d'aquell front. `InvoiceRepository.php` no es modifica aquí. Prova requerida: fallada WEB després de commit SIF, recuperació per outbox i mateix UUID sense segona factura. Això és independent de dades històriques ja migrades; les notes antigues de BD buida no demostren l'estat actual de dades. No s'ha consultat cap BD live.

## 5. Proves realment executades

PHP CLI **8.4.24**, 64 bits. Reconstrucció local **parcial** de blobs obtinguts via connector GitHub, comprovant `SHA1("blob " + mida + NUL + contingut)` contra els SHA retornats. No s'ha disposat d'un checkout complet ni de `pdo_mysql`, `mbstring` o MySQL. No s'han simulat extensions per presentar una suite com a executada.

| Prova | Base | Candidat | Abast |
|---|---|---|---|
| Sis reproduccions monetàries dirigides | **FAIL**: accepta les sis entrades anteriors | **PASS**: sis errors 422 | Assembler real, no DB. |
| `InvoiceBeforePaymentServerPayloadAssemblerMoneyTest` | **7/13 PASS, 6 FAIL**, exit 1 | **13/13 PASS**, exit 0 | Mètodes de test, no recompte inflat d'assertions. Inclou imports exactes, subcèntims, floats, rang, segon participant, idempotència/relacions i guards previs. |
| `DecimalAmountTest` existent, sense canvis | No repetit separat a base | **2/2 PASS** | Parser compartit real, blob `9c330b7f016ac47fd60a2b17d866484b686ae62d`. |
| Tombstone canònic, GET/POST simulats en processos CLI | Fitxer absent | **2/2 PASS** | 410, JSON fix, cap dependència inclosa ni sessió creada. No és transport HTTP real. |
| `php -l` | — | **10/10 PASS** | Cinc PHP publicats i cinc dependències/tests existents reconstruïts. No lint global del repositori. |
| Suite SIF completa, input runner, P06 complet, navegador/HMAC, MySQL/dues connexions, PDF/QR/custòdia, AEAT, SMTP i entorns | **NO EXECUTAT** | **NO EXECUTAT** | No es reutilitzen els 208 checks històrics de #822 com a PASS d'aquesta branca. |

[Evidència estructurada i hashes locals](../../05-proves-i-evidencies/uc004-consolidacio-2026-10-14/resultats.json).

Ordres dels nous runners, des d'un checkout del candidat:

```sh
php sif/tests/run-uc004-money-precision-no-db.php
php intranet/tests/test-uc004-retired-endpoint.php
```

La classe Unit nova també entra al descobriment existent de `sif/tests/run-tests.php`. **No executar aquest runner complet contra una BD compartida:** el bootstrap és destructiu. Cap workflow compartit, configuració ni flag s'ha canviat. La CI remota s'ha de consultar sobre el commit publicat; els PASS locals no són CI PASS.

## 6. Pendents separats i acceptació posterior

**Codi/canal:** completar composició autenticada de pantalla/proxies/renderer i transitives; no retirar 503 simplement per haver integrat #822 o aquest fix. Revalidar cerca/token/entitats, límits FULL/MINIMAL i client documental amb UC-001/007. Revalidar cobrament UC-002/003 i cobertura CURS amb factura prèvia, intents oberts, conflictes i replays. #715/#724/#736 es mantenen com a seguiment referenciat pel dossier anterior, no com a feina declarada resolta aquí.

**Decisions:** aquest lot no modifica la classificació EXEMPT/E1 existent ni certifica l'elegibilitat de totes les operacions. Tampoc imposa factura única a tot PACK/GRUP, confon receptor amb pagador o reobre F3/R2/R5. Notificació exigible, destinatari i moment UC-004 s'han d'acreditar en el seu contracte, sense inferir-los de l'email d'una entitat.

**Configuració/dades/entorns:** correspondència real INTRANET→PAY, secrets privats HMAC i paths signats, rols/CSRF/ledger, esquema i permisos de SELECT WEB/INTRANET i escriptura SIF, DecimalAmount present al paquet runtime, DDL/claims/backfill net i fixtures aïllades. La nomenclatura d'ENVIRONMENTS no acredita connexions ni dades actuals. No s'han activat flags ni aplicat migracions.

**Proves de tancament:** preview→confirm amb canvi de preu/receptor; doble confirmació concurrent i rollback sense consumir numeració; factura ja coberta/intents CURS; timeout després de commit i reús del mateix UUID; job PDF fallit i recuperat sense reemissió; consulta/descàrrega pròpia vs aliena; cobrament posterior imputat a la factura prèvia; indisponibilitat WEB i replay del writer de #838; notificació sense duplicació, quan el contracte estigui acreditat. Mesurar dades persistides, no només respostes HTTP.

**Ajornament respectat:** el PDF crash de #696 continua **BLOQUEJAT / NO EXECUTAT** segons el dossier del 13/10. Primer release/config DEV completa; després, només amb autorització, TEST exclusiu buit `sif_test_pdf_crash`, sense workers i amb token/custòdia privats. No executar `sif/tools/pdf-crash-http-test.php` en DEV compartit, PRE ni PROD. Tampoc s'ha executat el loopback HMAC ajornat.

Aquest lliurament conté codi i proves, no només un informe. **No conté merge, FTP, desplegament, migració, activació ni acceptació final d'UC-004.**
