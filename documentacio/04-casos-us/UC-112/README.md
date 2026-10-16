# UC-112 · Congelar oferta, places i fiscalitat abans del TPV — auditoria canònica parcial

> **NOU TALL MAIN · 17/10/2026 — [dossier 33](33-reauditoria-main-2026-10-17.md):** `main@62939a416fcce1029a1275879a18b01fcc55bc5b` ja conté **els vuit fitxers UC-112 al manifest PAY** (888 `sifFiles`, blob `ae24f6b95d7f18f3984fab3423a0aab5cda584a2`). Queden **SUPERADES PER aquest tall** les afirmacions antigues d'omissió del manifest als dossiers 27/32. Els guards de reús GRUP/PACK, relectura immutable del motor i SQL NULL genèric encara són exclusius de #976/#856/#852, no main. No confondre declaració de paquet amb builder, migració aplicada ni E2E. **UC-112 PARCIAL, no desplegada.**

> **CONTINUACIÓ IMPLEMENTADA 16/10/2026 — [dossier 32](32-replay-bancari-caducitat-i-dsorder-literals-2026-10-16.md).** Sobre main `8de7182483d30fae0b4a469e4826575542841a6d` segueixen pendents d'integrar els hunks UC-112 distribuïts en #976, #856 i #852. En els fronts propietaris s'han corregit: (1) replay de retirada després d'evidència bancària tardana i identitat completa del ledger, (2) `EXPIRES_AT` només compatible amb SQL NULL històric al reús, (3) `DS_ORDER` literal bancàriament vàlid per GRUP/PACK, (4) connexions al lookup de retirats verificats i manifest PAY. **19/19 contractes estàtics conformes llegint conjuntament els tres HEADs de propietaris; 3/19 a main**. Prova local acotada: **214 execucions PHP 8.4.24 PASS** sobre fragments extrets, sense servir de PASS de les classes completes, MySQL, bank, E2E, SMTP, PDF o AEAT. [Evidència JSON](../../05-proves-i-evidencies/UC-112/2026-10-16-replay-null-bankorder-offline.json). **SUPERADES PER dossier 32** només les afirmacions d'estat de codi o de controls anteriors incompatibles amb aquest tall; els seus SHA, decisions i històric es preserven. UC-112 **PARCIAL / NO-GO D'ENTORN**, sense merge, DDL, flags ni desplegament.



> **REVALIDACIÓ SOBRE EL MAIN POSTERIOR #1008 — 16/10/2026, main@1253b53091fbee6b62f107f80cffe83199d0d39b:** continua **3 PASS / 10 FAIL** estructurals UC-112: el manifest PAY ha canviat a blob a0317b3b3f541e8156ffa9c06f938b5543d73bbb però encara omet vuit fitxers, i els blobs GRUP/PACK mantenen els dos blockers. WEB/enviarInscripcio sí ha avançat (blob 1ed5040aa695d1c281ead8975a10d17ba2aa89f5): el SHA anterior del dossier és foto històrica, **SUPERADA PER dossier 27** només per aquest fitxer. [Evidència JSON](../../05-proves-i-evidencies/UC-112/2026-10-16-main-postmerge-gates-readonly.json). Sense merge ni proves d'entorn des d'aquest lot.



> **ESTAT CANÒNIC POSTMERGE · 16/10/2026, main@cbcb547c31967f43592a79a1cb36bfa18f8e5565 — [dossier 27](27-estat-main-i-bloquejos-postmerge-2026-10-16.md).**
> Les PR **#993, #998, #1001, #962 i #862 ja estan integrades a main**, no només en branques: lector de journal/recuperació CURS/USOC/GRUP/PACK, resultat fiscal del worker i productor d'outbox GRUP, respectivament. **SUPERADA PER aquesta revalidació** la descripció d'aquests cinc lots com a «integració pendent» als apartats històrics inferiors, **sense esborrar-ne el text, els SHA o els resultats datats**. El nou test de contracte read-only detecta 10 pendents estructurals (8 omissions del manifest PAY de #976, reconnexió GRUP amb #852/#976 i PACK amb #856); 3 comprovacions estàtiques conformes. La migració de retirada està preparada però NO aplicada, cap prova MySQL/Redsys/SMTP/AEAT/E2E ni desplegament acreditats. **UC-112 PARCIAL / NO-GO**. No fer merge global de #852/#856 ni reactivar codi fiscal legacy.


> **LECTOR CONSOLIDAT — 16/10/2026:** [dossier 26](26-lector-unic-journal-signat-2026-10-16.md). Resolució dins #993 del pendent real de quarantena/conflictes del journal, reutilitzada com un únic blob a #1001/#998. Conserva identitat literal, CURS/USOC, rellotge/fallback estricte i no presenta custòdia conflictiva com a CONFIRMED. **525 execucions UC-112 PASS** (175×3, PDO simulat); UC-063/106 separades al dossier. **SUPERADA PER** aquest tall qualsevol afirmació anterior d'estat complet només per intenció/notificació/cua, i l'equivalència de termini explícit buit amb NULL històric. Integració i entorns pendents; cap merge/desplegament/DDL/flags.

> **CONTINUACIÓ GRUP/PACK — 16/10/2026:** [dossier 24](24-recuperacio-grup-pack-2026-10-16.md). Motor comú de retirada bancàriament verificada, primer rebut i fraccions posteriors, amb lectura fiscal real sota locks i preservació de factures/pagaments previs. Reconnexió del checkout als fronts #852/#856; #862 ha de preservar-la, #962 continua dependència del worker. **138 casos × 3 zones = 414 PASS PHP 8.3.6**, PDO simulat; 45 execucions addicionals dels reusos als candidats propietaris. **SUPERADA PER** aquest dossier la manca d'implementació GRUP/PACK indicada a 23; no els límits d'integració, fiscalitat plural, entorn o desplegament. UC global encara **PARCIAL**, implementació en branques, cap merge/DDL/flag/desplegament.

> **IMPLEMENTACIÓ CONTINUADA — 16/10/2026:** [estat i recuperació bancàriament verificada](23-estat-i-renovacio-verificada-2026-10-16.md), base `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Decisió expressa **DEC-UC112-RENEWAL-2026-10-16-01**: nou intent només després de comprovar el banc. En aquesta branca: status CURS caducat→REVIEW, productor d'ordre literal, retirada administrativa CURS/USOC i reconnexió al checkout amb matrícula/snapshot preservats. **336 execucions PHP 8.3 PASS**, PDO simulat; migració preparada/no aplicada. **#962 segueix oberta**, 73 comprovacions addicionals PASS; no integrada. GRUP/PACK, reoferta amb termes nous i entorns mantenen els pendents del dossier. **UC global PARCIAL, sense merge/desplegament/flags.** SUPERADA PER aquest apartat la manca d'implementació de recuperació del subconjunt CURS/USOC a les notes anteriors.

> **REAUDITORIA INDEPENDENT — 16/10/2026:** baseline `b33d94f703ebfa86b2d2e3a61f114433cc859b9c`. [Estat, recorregut, procedència i dependències revalidats](22-reauditoria-main-2026-10-16.md). **180/180 execucions UC-112 + 114/114 UC-063 PASS en PHP 8.3.6**, classes completes del repositori amb els seus dobles PDO; 52 lint PASS. La caducitat és integrada; #960 és tancada i reconciliada per #984. El defecte de resultat del bridge compartit s'ha reproduït i correspon a **#962 oberta**, sense implementació competidora. Matrícula persistent segons DEC-UC106; UC-115 PAUSADA. MySQL/Redsys/E2E/entorn pendents al final del desenvolupament. **PARCIAL / NO ACABADA.** Els apartats amb baselines antigues que segueixen es conserven com a històric: **SUPERADES PER** aquesta revalidació les seves afirmacions incompatibles d'integració, proves o dependències; no les decisions no substituïdes.

> **ESTAT ACTUAL A MAIN — 2026-10-16 · SUPERADA PER el merge #984:** `main@2a9852a77d4fc60875759f567464c053610cf4eb` ha integrat les tres rutes de caducitat estricta UTC de CURS/USOC, la validació literal de `DS_ORDER` al reús i el productor genèric compatible amb la custòdia de Redsys (`DS_ORDER`/EUR/terminal), amb regressions i fixtures. [PR #984](https://github.com/orgmeriemprismacat-del/verifactu/pull/984) fusionada. El runtime GRUP/PACK de #981/#982 queda intacte. Els 24 tests focalitzats CURS/USOC van superar **72/72 execucions amb PHP 8.4** sobre els mètodes exactes extrets de la classe amb dobles de prova; el contracte pur temporal/bancari, **25/25 PASS**. **No hi ha PASS de MySQL, suite de servei completa, GitHub CI, Redsys sandbox, DEV/PRE ni E2E.** UC-112 continua **PARCIAL / NO-GO d'entorn**. Vegeu [dossier de reintents CURS/USOC](21-curs-usoc-utc-pre-tpv-2026-10-16.md) i [evidència postmerge](../../05-proves-i-evidencies/UC-112/2026-10-16-postmerge-curs-usoc-dsorder.json). No s'ha fet FTP, DDL, migració, desplegament ni flag.


> **ESTAT POSTMERGE VERIFICAT — 16/10/2026:** la [PR #981](https://github.com/orgmeriemprismacat-del/verifactu/pull/981) ha estat **fusionada** a `main@070d8827d0d6353c3694fcaa6d0a2895b8756e6b`. Els guards de reús UTC GRUP (`30e1145dc096758e534c42cfd90e0501403f7e94`) i PACK (`fd3acea2b09ab81a5836b5e419685b688381cb32`) i totes les regressions UC-112 estan ara **INTEGRATS A MAIN**. La PR #935 s'ha tancat **SUPERADA PER #981**, sense merge duplicat. **108/108 PASS PHP 8.4 local**; CI GitHub `steps=[]`/no executat, MySQL/Redsys/E2E/entorn NO EXECUTAT. El codi d'expiració queda integrat, però **UC-112 global PARCIAL / NO-GO d'entorn**, no desplegada. Cap FTP/DDL/flags. Les notes anteriors «pendent de promoció» d'aquest dossier queden **SUPERADES PER** aquesta comprovació de `main`.


> **REVALIDACIÓ CANÒNICA (16/10/2026):** L'estat vigent de la consolidació selectiva de GRUP/PACK es descriu a [20-integracio-selectiva-grup-pack-2026-10-16.md](20-integracio-selectiva-grup-pack-2026-10-16.md). Les afirmacions antigues sobre una correcció encara absent de tot el projecte o regressions no executades queden **SUPERADES PER** l'evidència i el SHA més recent. El merge de codi no certifica MySQL, Redsys, entorn ni producció; UC-112 NO-GO E2E fins a obtenir aquesta evidència.


**Tall:** 2026-10-15 · **main** `6f72def5b5b638e0582733a174190da7717bd9c6`  
**Estat:** PARCIAL / NO-GO. Aquest dossier no acredita cap merge, desplegament, migració, activació de flags ni cobrament real.  
**Abast:** preparació comercial abans de Redsys, persistència de snapshot, intenció, callback i consum del snapshot necessari per a la factura. Els assentaments i fluxos específics de cada UC relacionada només es revisen com a dependències.

## Fonts, vigència i governança

- `AGENTS.md` blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`; `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md`; `registre-decisions.md`. Les decisions de branques no es tracten com a integrades.
- Fitxa històrica: [uc-112.md](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-112.md), blob `fa43118ff3429f44b6570987e99a317a7210298f` (`STRUCTURED_DRAFT_NEEDS_CASE_REVIEW`, `NOT_COMPLETE`).
- Dossier UML històric: [uc-112-congelar-snapshot-abans-tpv.md](../../../documentacio-pendent-validacio/07-uml-integrat/uc-112-congelar-snapshot-abans-tpv.md), blob `f78048720332750388ff58cfdb6e89268f899b70`.
- Política fiscal E1 de cursos PrisMa: [política acreditada](../../../documentacio-pendent-validacio/01-compliment-aeat/politica-fiscal-cursos-exempts-e1.md), blob `6982465726f9b51f1b1d2062600874f8117b4009`. Conservar `EXEMPT + E1` explicitats en els snapshots de serveis coberts; cap fallback fiscal nou.
- **SUPERADA PER aquesta revalidació parcial**, a la baseline indicada, la frase històrica segons la qual *el callback no tracta la caducitat*: actualment `RedsysCallbackService` sí que classifica la primera autorització tardana `REVIEW`, obre incidència i no encola el job.
- **SUPERADA PER aquesta revalidació parcial** la frase històrica segons la qual el creador genèric només valida un JSON no buit: en `CURS`, `PACK` i `REGAL` també delega en validacions especialitzades. **No** té validació homogènia de reserves/capacitat, receptor i versió en totes les variants.
- L'històric continua preservat, sense copiar-lo en bloc ni elevar propostes a decisions aprovades.

## Recorregut que existeix en main

1. **WEB / PAY:** els formularis i scripts de canal recullen producte/edició/participants i confirmació, amb helpers WEB↔PAY. Superfícies representatives: `web/ajax/enviarInscripcio.php`, `web/SifRedsysCourseIntentClient.php`, `web/pagina_efectuar_pagament_automatic.php`. La revisió no acredita paritat completa de totes les pantalles o del desplegament.
2. **API d'entrada SIF:** `sif/public/api/redsys/intents/create.php`, `course-intent.php`, `gift-intent.php`, `group-intent.php` i els adaptadors de canal. Les autoritzacions HMAC, drets de pagador/receptor i disponibilitat són precondicions diferenciades; una dada enviada pel navegador no és una dada fiscal aprovada.
3. **Preparació comercial:** `CoursePaymentCommercialStager`, `PackPaymentCommercialStager`, `GiftPurchaseCommercialStager`, `GroupInvoiceCommercialStager`, `UsocCommercialStager` i `PrismaStudentCourseCheckoutService` tenen cobertura especialitzada. Escriuen/reutilitzen `commercial_operation`, `commercial_operation_line` i parts amb preu i classificació fiscal; no demostra reserva de plaça universal. En diversos stagers `CAPACITY_SNAPSHOT_JSON = null` i `EXPIRES_AT = null` a l'operació comercial.
4. **Intenció:** `RedsysPaymentIntentService::create` serialitza `SNAPSHOT_JSON` a `redsys_payment_intent` amb `DS_ORDER`, import, divisa, terminal, origen i `EXPIRES_AT`; compara el mateix `DS_ORDER` amb snapshot i metadades canòniques. `CURS` / `PACK` / `REGAL` tenen validacions específiques. `GRUP` té un productor amb origen comercial compost i fraccionament: **no** es pot aplicar directament el validador de grup d'import total a una fracció sense adaptar el contracte.
5. **Redsys / entrada:** `sif/public/api/redsys/callback.php` → `RedsysCallbackService`. La signatura es valida a la frontera de recepció; la comparació de la intenció en main és import/divisa/terminal. Una primera autorització d'intenció no `PENDING` o vençuda es guarda com `REVIEW`, s'obre `REDSYS_CALLBACK_LATE_AUTHORIZED` i **no** s'encua com a validada. El check d'identitat exacta `DS_ORDER` està en la PR oberta #875, no a main en aquest tall.
6. **Consum i fiscalitat:** `redsys_notifications` / `redsys_callback_queue` → `RedsysCallbackWorker` / processadors específics → `InvoiceService` / `InvoiceRepository`, segons el circuit. `CommercialTaxSnapshotGuard` exigeix concordança del `TAX_SNAPSHOT_JSON` comercial amb les línies i totals fiscals de l'emissió, abans de numerar. La facturació emesa segueix la via fiscal SIF; un callback bancari vàlid no aprova plaça, receptor o inscripció per si sol.
7. **Resultat:** només després dels estats fiscals/econòmics que pertoquen es desencadenen assignacions, projecció al llegat, documents i notificacions dels serveis específics; no inferir correus/PDF/QR ni drets acadèmics de la creació de la intenció. Requereix comprovació E2E de `payment_transaction`, `payment_allocation`, `factura`, `factura_linia`, `factura_registres`, custòdia documental i outbox del canal.

## Errors, reintents i recuperació

| Escenari | Estat comprovat / límit |
| --- | --- |
| `snapshot` absent/buit | `422` en creador genèric; els validadors especialitzats imposen condicions addicionals |
| Mateix `DS_ORDER`, contingut/terminal/import divergent | `409` abans de retornar una intenció equivalent |
| Col·lisió SQL de clau duplicada | Només MySQL `23000/1062`: relectura `FOR UPDATE`, comprovació del vencedor; altres errors es propaguen |
| Estat d'intenció `REVIEW` o no `PENDING` | `409` per reutilització, sense tornar a obrir el pagament |
| **`PENDING` amb `EXPIRES_AT` passat o malformat en l'API genèrica** | **DEFECTE A MAIN / DEPENDÈNCIA #852**: la coincidència de camps permet tornar els termes d'una ordre vençuda, sense comprovació de vigència en el `create` genèric. La guarda de `createForPayCheckout` de CURS no és cobertura universal. No hi ha prova de càrrec real produït. |
| Primera autorització real després del venciment | Callback actual: `REVIEW` + incidència + no encolar; conservar l'evidència bancària |
| Callback contradictori i/o duplicat | Denegació / incidència quan pertoqui; replay no reenfila automàticament un job absent |
| Plaça alliberada, receptor no confirmat, nova ordre diferent | Dependències UC-106/107/115 i contractes específics; preservar cobrament extern real i derivar a reconciliació, mai reescriure factura emesa |
| Error després de commit / worker fallit | Revisar journal/cua i recuperació idempotent del processador; no repetir `CHARGE`, factura ni correu per recompte superficial |

## Matriu de fitxers i procedència

| Fitxer (blob al tall main) | Classificació | Contrast i límit |
| --- | --- | --- |
| `sif/src/Service/RedsysPaymentIntentService.php` (`a6cb0f4e8da1d1064336a1a7f35ee93e0f1983dd`) | **Ja consolidat parcialment; correcció pendent via #852** | Implementació SIF pròpia sense homòleg llegat 1:1. El gap de vigència està reproduït documentalment a #875; **no editar aquest fitxer des d'UC-112 mentre #852 el tingui en una PR oberta**. |
| `sif/src/Service/RedsysCallbackService.php` (`16705b43a1a1bb77999e1ac601057953b753d56f`) | **Ja consolidat parcialment; #875 en branca** | `REVIEW` per primer callback caducat ja a main; comparació exacta de `DS_ORDER` només a #875. |
| `sif/src/Service/CoursePaymentCommercialStager.php` (`6a19b027e3e8c8adbd2a1078d35841676b1fae91`) | **Ja consolidat parcialment** | `PRICE_SNAPSHOT_JSON`, `TAX_SNAPSHOT_JSON EXEMPT/E1`, però `CAPACITY_SNAPSHOT_JSON = null`. |
| `sif/src/Service/PackPaymentCommercialStager.php` (`9c372e6fd9a32cb8b8af12e8aeecef90b5502518`) | **Ja consolidat parcialment** | Preus/descomptes per línia; capacitat no universal; consentiment multireceptor a #856 (no a main). |
| `sif/src/Service/GiftPurchaseCommercialStager.php` (`e3220fb94ea6e0c728b2c1113760864e3c34b340`) | **Ja consolidat parcialment** | Oferta de regal i fiscalitat E1, capacitat nul·la; estat complet de dret REGAL necessita la UC específica. |
| `sif/src/Service/GroupInvoiceCommercialStager.php` (`e35702677880436af0f7cb648fc9c1f6c12be381`) | **Ja consolidat parcialment** | Límit entre factura prèvia i fracció de rebut, sense tractar GRUP ordinari com a assumpció escolar. |
| `sif/src/Service/UsocCommercialStager.php` (`6a6eecb067402e788a30de434f099fc65214da11`) | **Ja consolidat parcialment** | Pendent de reconciliar variants USOC amb decisions/codi de #900; no replicar-los. |
| `sif/src/Service/CommercialTaxSnapshotGuard.php` (`1c245f5bd3ca01473752c060672e9345daf93d32`) | **Ja consolidat** | Guarda fiscal pre-numeració; no és guarda de places o de receptor. |
| `web/realitzaPagamentAutomatic.php` (`25dec43354acb7d369650c93e8800129b2ee87d4`) | **Adaptat; codi llegat de callback substituït al tall SIF** | `codi-drive/web-actual/realitzaPagamentAutomatic.php` blob `ac648c72925675afa451a1c80a940a9ce0329171`; `original/web/realitzaPagamentAutomatic.php` blob `16400aaf2cd450391629a27af55cbbd1011a5bed`. Les mutacions de factura/pagament del codi original **no** es recuperen. |
| `web/ajax/enviarInscripcio.php` (`e07c92e348e414e16296e76194e1a8450722facd`) | **Adaptat parcialment** | `codi-drive/web-actual/ajax/enviarInscripcio.php` blob `8bbb14c764ca4e576ef5da61812e7a3775a5c970`; existeixen canvis WEB/PAY. Altres fronts #900 afecten aquest fitxer, no promocionar automàticament l'origen. |
| Reserva real, regla de vigència versionada homogènia i receptor per participant | **Pendent de determinar / decisió** | No inferir completesa a partir de stagers o d'un camp de taula. Fonts UC-106/107/115 i F-01 multireceptor. |

**Diferent de `codi-drive/` o `original/` no implica defecte.** Són fonts de procedència, no destinacions de canvis. No s'ha escrit a cap de les dues.

## Separació main / branca / absent

- **main:** persistència de l'operació i intencions, validació d'import/descompte de canals coberts, callback signat, primer callback caducat a `REVIEW`, worker i fiscalitat `TAX_SNAPSHOT_JSON` fail-closed.
- **Branques obertes, no integrades:** #852 (també modifica `RedsysPaymentIntentService.php`; owner del fitxer), #875 (correlació exacta del callback + reproduïdor roig de caducitat), #885/#874 (WEB/CURS PAY), #856 (receptor fiscal PACK), #899 (pagador compartit PACK/GRUP) i #900 (USOC). No s'han promocionat ni duplicat.
- **Parcial/pendent:** control homogeni de places/capacitat, bloc de receptor definitiu per participant i política aprovada de TTL i acceptació/reoferta. No declarar una funcionalitat «absent de tot el projecte» sense revalidar les UC dependents.

## Correcció no competidora i proves

El defecte de `RedsysPaymentIntentService.php` es va contrastar amb el codi actual i el diagnòstic de #875. **Després de comprovar que #852 ja edita el mateix fitxer, es va retirar de la branca UC-112 l'intent inicial de corregir-lo**; l'arbre publicat de la branca no canvia cap servei compartit. La solució definitiva s'ha de reconciliar dins de #852 o per la coordinació explícita del seu owner, amb comparació després de merge contra `main`.

Es conserven com a **proves de regressió pendents de quedar verdes**, sense canviar codi fiscal ni crear una via alternativa:
- `sif/tests/Unit/Uc112RedsysIntentExpiryTest.php`: reús vençut/malformat, nova ordre vençuda, carrera `23000/1062`, `NULL` històric, ordre futura, divergència de snapshot i `REVIEW`.
- `php sif/tests/run-uc112-intent-expiry-offline.php`: executable independent, simulació PDO. **Esperat: algunes proves FAIL a main**, fins que el front propietari integri la guarda. No qualificar un resultat vermell com a PASS.
- #875: `sif/tests/run-uc063-expiry-probe.php`, diagnòstic preexistent de la mateixa frontera, pendent de revalidar quan es conciliï #852.

**Proves i evidència en aquest tall:** lectura estàtica de fitxers i blobs = revisió feta; execució de la suite PHP d'UC-112 i CI = NO EXECUTAT al moment d'aquest document; MySQL multi-sessió, Redsys signat, PRE/DEV, outbox i E2E = NO EXECUTAT. PHP CLI disponible a l'entorn de treball, sense controladors PDO de MySQL/SQLite; les proves driver-free no substitueixen aquests entorns.

## Decisions, dependències i gates

1. **PENDENT DE DECISIÓ (UC112-DEC-001):** moment exacte de reserva de plaça i preu; venciment/renovació; si una ordre vençuda i posteriorment cobrada exigeix incidència, disponibilitat, devolució o nova acceptació. No es crea política automàtica.
2. **DEPENDÈNCIA CODE OWNER #852:** evitar retornar un `PENDING` caducat via API genèrica, tant en primera lectura com en `INSERT` duplicat. Exigir també format UTC i venciment vàlid a noves ordres sense inventar caducitat obligatòria per `NULL` històrics.
3. **DEPENDÈNCIA #875:** comparar exactament `DS_ORDER` a callback; conservar journal i reintents, no duplicar el patch.
4. **DEPENDÈNCIES FUNCIONALS:** UC-063 intenció, UC-003/051/052 callback-cua, UC-106/107/115 reserva i deduplicació, UC-014 curs, UC-015 PACK, UC-016 GRUP, UC-017 REGAL, UC-019/023 USOC, UC-001 factura.
5. **Config i dades posteriors:** comprovar `SIF_ENV`, dominis WEB/PAY, cutovers només amb autorització, esquema real `redsys_payment_intent`, `commercial_operation`/línies/parts, `redsys_notifications`, `redsys_callback_queue`, timezones UTC, locks i claus úniques. Comparar el `SNAPSHOT_JSON` de cada productor amb el que consumeix el seu worker.
6. **Proves d'entorn per autoritzar:** PHP pur verd després de la correcció coordinada, MySQL 8 amb doble transacció, retorn Redsys signat i tardà/duplicat/KO, canvi de preu o plaça després de generar `DS_ORDER`, multicurs/variants, receptor i fiscalitat E1, reintents després de fallada, outbox i documentació fiscal. Cap GO implícit.

**Tancament d'aquest lot:** dossier i regressions preparats a la branca UC-112; correcció de vigència **bloquejada per solapament de fitxer amb #852**; UC-112 **NO ACABADA**.


## Revalidació de coordinació · 16/10/2026

**main comprovat:** `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. El servei canònic `RedsysPaymentIntentService.php` continua amb blob `a6cb0f4e8da1d1064336a1a7f35ee93e0f1983dd` i **encara no incorpora** la guarda de caducitat.

**Canvi d'estat de la dependència:** #875 ja conté, en branca i NO en main, la correcció productiva concreta: `assertUnexpiredExistingIntent` abans del reús normal i després del duplicat MySQL 1062; `assertValidNewExpiry` abans de l'INSERT. Caducitat no buida: data UTC estricta `Y-m-d H:i:s` i futur; `NULL` històric no caduca de forma inventada. Això **SUPERa la descripció històrica** «correcció absent del projecte / assignada exclusivament a #852», però NO declara integrada la correcció. El patch #852 al mateix servei aplica el `GroupSchoolPayerTakeoverGuard` i s'ha de preservar: reconciliar selectivament amb #875 sense restaurar cap via antiga.

**Tests UC-112 ajustats en aquesta PR:** els asserts del missatge de reús caducat es corresponen ara amb el text real de #875 (`expired and requires reconciliation`), mantenint els codis 409/422 i la resta d'invariants. Això és una **adaptació del test**, no una prova PASS ni una certificació de la correcció. Cal executar `php sif/tests/run-uc112-intent-expiry-offline.php` després de reconciliar branques, i contrastar amb el runner UC-063 de #875 i els consumidors de #852.

**Estat de comprovacions de la revalidació:** lectura de main i patches #852/#875 = PASS estàtic; publicació del test ajustat = FET; PHP lint/unitàries, MySQL, Redsys, E2E DEV/PRE, documents i notificacions = NO EXECUTAT. La branca UC-112 continua sense merge i la UC resta PARCIAL/NO-GO. Les dues darreres incorporacions de main encara necessiten reconciliació abans de merge.


## Nova revalidació de main · 16/10/2026 01:52 Europe/Madrid

**main verificat:** `ec5b776ce2a7c9146a2577744c2adc0c705aa092`. **SUPERADA PER aquest apartat** la nota anterior que descrivia la correcció #875 exclusivament en branca: la PR #875 ha estat **fusionada a main**, commit `46439fa7fc3927cc236812608a6ee2fd4a27fe32`. El servei de producció al repositori `sif/src/Service/RedsysPaymentIntentService.php` té ara blob `4093537bfbc757ba503a2fcd16ba0f6ec28ec658` i incorpora `assertUnexpiredExistingIntent`, `assertValidNewExpiry` i validació de timestamp UTC. Això tanca el **gap de codi específic de caducitat a main**, no les proves ni el desplegament.

**UC-112 #935:** les 9 proves preparades i el dossier són encara aportacions d'aquesta branca; la comparació amb main retornava **ahead 6 / behind 8** abans d'aquest annex. No confondre manca de merge de #935 amb manca d'integració de la correcció #875. La PR #852 comparteix el servei Redsys amb un guard escolar addicional: verificar que la futura integració de #852 no substitueixi el blob correctiu de main. L'assert d'error de UC-112 ja s'ha ajustat al missatge de #875.

**Proves:** inspecció de blob i presència dels mètodes = PASS estàtic. Execució de PHP (runner UC-112), suites MySQL/CI i E2E = NO EXECUTAT en aquesta revalidació. **NO-GO global** fins a decisions de capacitat/receptor (UC-106/107/115), proves i verificació d'entorn. No s'ha fet merge, desplegament ni activació.


## Consolidació de regressions i abast · 16/10/2026 (continuació)

**Baseline de codi revisat:** `main@ec5b776ce2a7c9146a2577744c2adc0c705aa092`; servei de caducitat blob `4093537bfbc757ba503a2fcd16ba0f6ec28ec658` integrat per #875. La PR #852 continua oberta, i la seva futura integració ha de preservar la correcció #875 sense substituir el servei sencer.

**Codi/test d'aquest lot a #935:** `Uc112RedsysIntentExpiryTest.php` amplia de 9 a **13** els casos driver-free. A més de les negacions prèvies, comprova positivament alta nova amb data futura, alta amb `NULL` històric, idempotència del guanyador concurrent amb venciment vàlid, i prohibició de reutilitzar `DS_ORDER` amb diferències de majúscules/minúscules. El PDO simulat permet ara INSERT satisfactori en els dos casos positius. Fitxer de producció no modificat.

**CI selectiva publicada:** `.github/workflows/uc112-intent-expiry-offline.yml`, matriu PHP 8.2/8.4, només lint i `php sif/tests/run-uc112-intent-expiry-offline.php`, sense BD, targetes, Redsys ni secrets. GitHub ha creat el run **38827494504** per al commit `ca5c7cf8a69f49b98d9b37ed9b782bd9b8b900ac`, amb jobs `116738252638` (PHP 8.4) i `116738252874` (PHP 8.2). Ambdós figuren `failure` però **cap té cap step registrat** (`steps=[]`): classificar `CI_BLOCKED / NO TEST EXECUTION EVIDENCE`, **no FAIL del codi** ni PASS dels 13 tests.

**Execució local, estrictament aïllada:** PHP 8.4.24 ha passat el lint d'una reproducció literal de l'expressió `futureUtcExpiry()` i **6 comprovacions de calendari/format** (passat, data impossible, futur, ISO amb T/Z, separador diferent, espai final). Aquest és un PASS de l'expressió aïllada; no equival a executar `RedsysPaymentIntentService`, els 13 tests d'UC-112, PDO real ni els workers. El repositori privat no era disponible com a checkout local i no s'ha obtingut evidència de CI executable.

**Regla d'abast de places — SUPERADA PER la decisió específica UC-115 del 16/10:** els cursos ordinaris sense aforament limitat **no queden bloquejats** per la manca d'un servei universal `capacity_reservation`; UC-115 està ajornada/no bloquejant per a aquests circuits, segons `documentacio/04-casos-us/UC-115/README.md` de main. No afirmar ni simular una plaça reservada quan no existeixi un ledger autoritatiu. Per a una jornada/taller realment limitat, la garantia de plaça continua sent **NO-GO** fins que s'implementi i es validi UC-115. Aquesta delimitació no resol els altres requisits d'UC-112: snapshot comercial/fiscal, receptor correcte, idempotència, recuperació i proves per variant. El registre general de decisions de main encara no té una entrada independent UC-115: contrastar governança de la PR #931 abans d'elevar aquesta política a nova decisió transversal.

**Estat final d'aquest lot:** 13 regressions preparades (execució de suite = **NO EXECUTAT**), 6 comprovacions PHP d'expressió aïllada **PASS**, GitHub Actions **BLOQUEJAT SENSE STEPS**, servei de caducitat **INTEGRAT a main** i validacions de receptors/variants encara pendents. #935 continua en branca; **sense merge, desplegament, BD, FTP ni flags**. UC-112 roman **PARCIAL**: NO-GO per evidència completa, però UC-115 ajornada no és bloqueig universal de les compres ordinàries.


## Revalidació de les regressions genèriques · 16/10/2026

**SUPERADA PER aquest resultat** l'indicador anterior «13 proves NO EXECUTAT»: el runner real `sif/tests/run-uc112-intent-expiry-offline.php` s'ha executat sobre la classe completa `RedsysPaymentIntentService.php` de main (blob `4093537bfbc757ba503a2fcd16ba0f6ec28ec658`) i els tests exactes de #935 (blob `edec0e8acb517297f04a4e4d5196cdb1c2e0c50c`). PHP 8.4.24, 13 PASS / 0 FAIL amb `date.timezone=UTC`, `Europe/Madrid` i `Asia/Tokyo`; lint dels 9 PHP del muntatge = PASS. S'ha fet servir un doble de prova per a `CourseIntentSnapshotValidator` que no s'invoca perquè aquests casos utilitzen origen GRUP. Vegeu `documentacio/05-proves-i-evidencies/UC-112/2026-10-16-generic-intent-offline-pass.json` (evidència versionada). Sense MySQL real ni Redsys, i Actions continua bloquejat abans d'executar passos. Els 2 FAIL separats de `RedsysGroupPaymentIntentService::reuseIntent()` persisteixen a main; propietat #852/#862 i evidència GRUP independent. #960 és una dependència oberta per al format `DS_ORDER`; REGAL #837 continua aparcat, sense cutover. **UC-112 PARCIAL, NO-GO entorn; cap merge/desplegament/BD/flags.**


## Ampliació específica PACK i compatibilitat de fronts · 16/10/2026

**PACK:** s'han publicat a aquesta branca 8 regressions i el runner manual de `RedsysPackPaymentIntentService::existingIntentResult()`. Execució PHP 8.4.24 contra classe completa de main (blob `188bfcb1ee149020ea357bf22d44d1a75ca15f13`), amb PDO fals i lector de notificacions aïllat: **6 PASS / 2 FAIL** (data impossible i timezone). Una còpia temporal amb el guard UTC estricte dona **8 PASS / 0 FAIL**. El hunk del front propietari **#856** i el patch UTC s'apliquen successivament sense conflictes; no s'ha alterat el runtime d'#856 ni main. [Dossier PACK](12-pack-reuse-expiry-2026-10-16.md) i [evidència](../../05-proves-i-evidencies/UC-112/2026-10-16-pack-reuse-expiry-offline.json).

**GRUP, prova integrada només en còpia temporal:** els hunks propietaris #852 i #862 i el guard UTC es combinen amb `git apply --check` PASS; **13/13 genèriques + 7/7 GRUP = 20/20 PASS**, i lint 12/12. **No s'han executat** la guarda escolar ni l'outbox perquè es proven només els mètodes d'expiració/identitat; la classe `GroupPaymentNotificationService` encara és exclusiva de #862, no de main. [Evidència combinada](../../05-proves-i-evidencies/UC-112/2026-10-16-group-combined-dryrun.json). Aquesta dada **SUPERADA PER** qualsevol descripció anterior segons la qual la compatibilitat textual dels dos hunks GRUP no estava comprovada; en cap cas acredita checkout E2E ni GO.

**Abast preservat:** REGAL #837 segueix aparcat; UC-115 està ajornada i no bloqueja cursos ordinaris sense aforament; #960 té pendent el contracte transversal `DS_ORDER`, sense duplicar el seu codi. Els deltes productius continuen als fronts #852/#862/#856. UC-112 **PARCIAL / NO-GO d'entorn**, sense merge, desplegament, migracions ni flags.


## Reparació efectuada als fronts propietaris · 16/10/2026

**SUPERADA PER aquest tall** la descripció anterior «GRUP 5 PASS/2 FAIL i PACK 6 PASS/2 FAIL, sense codi runtime corregit»: aquells eren els resultats **històrics de main**, que encara no ha rebut aquests patches. Ara el codi de producció està corregit **en les PR propietàries**, sense duplicar fitxers a #935 ni fusionar-los a main.

- **#852 GRUP:** `RedsysGroupPaymentIntentService::reuseIntent()` interpreta `EXPIRES_AT` com a UTC estricte, amb calendari exacte. També s'ha reconciliat `RedsysPaymentIntentService` de #852 amb les millores #875 ja integrades a main **sense perdre `GroupSchoolPayerTakeoverGuard`**, i s'han restituït les sis dades autoritatives de la resposta PAY en reintents. Blobs verificats: GRUP `aac2aaf2b8dcd40d9f71cce0b47f0fe592f6f53d`; genèric `0e8c023d9e58e8111c06d609c121c505f6790d36`. [Dossier en branca #852](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/f03-school-assumption-atomic-guard-20261014/documentacio/04-casos-us/UC-112/13-guard-caducitat-GRUP-pr852-2026-10-16.md).
- **#856 PACK:** mateix control UTC estricte al reús i preservació de les restriccions fiscals multireceptor de #856. S'ha restaurat `PackSharedProjectedBalanceGuard::assertMatches` (ja present a main), promovent **la classe i els seus vuit tests byte a byte des de main** a la branca antiga, més un runner de només lectura. Blob servei PACK `52026958cc6abf18fa700fb06b5d6ecad875ad71`; classe `982ffaebaf545ec13df23f7b747e3150da4e3b65`. [Dossier en branca #856](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/f01-multirecipient-fiscal-boundary-20261014/documentacio/04-casos-us/UC-112/14-guard-caducitat-PACK-pr856-2026-10-16.md).
- **#935:** actualitzades les fixtures del creador genèric per incloure `IDPAG=42` i `SELECT DATABASE()` simulat de #852; els reusos positius GRUP i PACK ara també afirmen els termes PAY complets. Les ordres sintètiques compleixen el patró bancari de #960, que segueix en una PR diferent. No s'ha incorporat el guard real d'assumpció escolar a aquestes proves amb PDO simulat.

**Proves PHP 8.4.24 sobre els blobs de les branques, verificats amb `git hash-object`:** 13 creador genèric + 7 reús GRUP + 8 reús PACK + 8 balance guard PACK = **36 escenaris diferents**. Executats en **UTC, Europe/Madrid i Asia/Tokyo: 108 PASS / 0 FAIL**, i lint PHP sense errors. [Manifest estructurat de les correccions](../../05-proves-i-evidencies/UC-112/2026-10-16-correccions-owners-grup-pack.json). El 8/8 del balance guard és test pur; el reús GRUP/PACK s'invoca per Reflection, amb PDO o auxiliars de lectura simulats.

**Dependències bloquejants abans d'integrar:** #862 continua tocant el mateix servei GRUP amb l'outbox i **no conté encara** la correcció de #852; el seu owner ha de preservar-la en una reconciliació posterior. #960 regula `DS_ORDER` i continua com a front independent, sense duplicar el patch. Les branques #852 i #856 van diverses centenes de commits per darrere de main: **no fusionar-les en bloc**, ni interpretar `mergeable` com una validació de runtime. Les proves CI GitHub sense passos executats continuen `CI_BLOCKED`.

**Estat UC-112:** reparacions **IMPLEMENTADES I PROVADES OFFLINE EN BRANQUES**, **NO INTEGRADES A MAIN** per als dos reusos especialitzats; MySQL, Redsys, worker/cobrament, fiscalitat/documents/outbox, DEV/PRE i deploy no executats. **PARCIAL / NO-GO d'entorn.** UC-115 sense aforament limitat no bloqueja P1 ordinari; REGAL #837 resta aparcat. Sense merge, FTP, DDL, dades reals, secrets ni activació de flags.
