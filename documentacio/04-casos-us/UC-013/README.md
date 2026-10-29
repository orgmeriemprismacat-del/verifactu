# UC-013 — entrada al dossier i consolidació del 14/10/2026

> **Integració de codi autoritzada, 26/10/2026:** [candidata selectiva sobre main, conciliació i verificació](2026-10-26-integracio-main.md). EXEC-UC013-INTEGRACIO-2026-10-26-01 supera exclusivament la manca d'autorització de merge indicada en les fotografies anteriors. No autoritza desplegament o activació; PENDENT VALIDACIÓ FISCAL dels casos reals.

> **Recuperació de baixa reforçada, 26/10/2026:** [identitat acadèmica congelada, fallada després de Moodle i recuperació de la mateixa referència](2026-10-26-recuperacio-baixa.md). Consulta d’estat tipada i protecció contra respostes d’una altra operació/selecció. Sense desplegament.

> **Implementació del circuit vigent, 26/10/2026:** [matriu completa d’entrades, baixa acadèmica/canal canònic i comunicació del canvi](2026-10-26-implementacio-integral.md). Codi en branca, proves sintètiques i gates OFF; validació fiscal/d’entorn i desplegament separats.

> **Bateria completa USOC reconciliada, 26/10/2026:** [27 fallades resoltes, 292 PASS / 0 FAIL en 51 fitxers i runner complet a CI](2026-10-26-reconciliacio-bateria-completa.md). Fonts canòniques i fixtures vigents; sense canvis als controls productius ni desplegament.

> **Paquet PAY i recuperació d’emissió, 26/10/2026:** [nou dependències afegides al manifest, paquet aïllat i recuperació després del commit fiscal](2026-10-26-paquet-recuperacio-emissio.md). Diagnòstic ampliat separat dels PASS acotats; sense desplegament.

> **Rebut d’alumne i consumidor de notificacions, 26/10/2026:** [verificació fiscal/bancària específica USOC i text de la quota de 10 EUR](2026-10-26-notificacio-rebut-alumne.md). Proves locals amb transport inert, sense correus reals ni desplegament.

> **Tram fiscal a la intranet, 26/10/2026:** [aprovació humana per pagador, recuperació i execució del canvi de curs](2026-10-26-finalitzacio-fiscal-intranet.md). Font fiscal comprovada sota bloqueig; interfície oculta per defecte i gates independents. Proves locals acotades; sense desplegament.

> **Checkout i callback connectats, 26/10/2026:** [confirmació fiscal, signatura HTTP real local, worker CLI i projecció separada dels 10 EUR de l'alumne](2026-10-26-checkout-callback.md). Corregits dos replays JSON a MySQL; provada la conciliació completa d'entitat. Sense TPV real ni desplegament.

> **Tram acadèmic i Moodle implementat, 26/10/2026:** [adaptació del codi original, reserva idempotent, Moodle nou/antic, API signada i continuació fiscal](2026-10-26-academic-moodle.md). Provat amb quatre bases MySQL sintètiques; aquesta nota supera el pendent de codi acadèmic anterior. Sense activació o desplegament.

> **Regressions i preflight canònic, 26/10/2026:** [compatibilitat MySQL 8.4, baixa, validació i comprovadors actuals](2026-10-26-regressions-preflight.md). 63 proves específiques recuperades/verificades, sense afeblir validacions. Suite global i E2E de canals pendents; sense activació ni desplegament.

> **Bloqueig resolt i execució backend, 26/10/2026:** [recuperació de 110 migracions, UC-074/UC-005, handoff verificat, fons per pagador i proves finals](2026-10-26-desbloqueig-execucio.md). La suite general ja es pot executar però no és verda; s'hi separa el diagnòstic dels PASS acotats. Sense desplegament ni activació.

> **Continuació de canvi de curs 26/10/2026:** [preparació, tarifa de conveni al servidor, status propi, HTTP/HMAC i concurrència MySQL](2026-10-26-preparacio-canvi-curs.md). Execució fiscal/handoff encara pendents; suite global bloquejada per una migració preexistent incompatible.

> **Continuació local 26/10/2026:** [canal de finançament Intranet, precisió de cobrament/CLI, proves i pendents](2026-10-26-continuacio-financament-intranet.md). Dos proxies i JS canònics implementats; el client signat ja era present. SUPERADA PER aquesta nota la descripció d'absència d'aquests paths al tall antic. UC global encara oberta; canvi de curs, integració i validació fiscal pendents. Sense desplegament.

**Estat: auditoria parcial amb correccions executables; UC NO TANCADA.**
Tall nou, no reutilització d'una auditoria anterior. No s'ha completat el rastreig transitiu de tots els canals ni una execució E2E. Cap autorització de merge, desplegament, FTP, migració de BD o activació de flags.

## 1. Baseline, governança i vigència

`main` llegit i reconsultat abans de publicar: **78e6878c15b86092f80fc294c69df74a97a77d6c**. Arbre: `b67889ed369c932ac3bc1830112b423cca759050`.

Consultats AGENTS, les entrades pertinents del registre de decisions, el protocol, README de projecte/SIF/documentació, la matriu P1 i la plantilla de PR. Regles aplicables:

- [DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md): decisions explícites; separar documentat, implementat, provat, verificat i desplegat.
- [DEC-SIF-2026-10-12](../../06-compliment-aeat/decisio-precisio-monetaria-fiscal-2026-10-12.md): imports exactes com a strings/enters, màxim dues decimals; no ocultar subcèntims o floats abans del validador fiscal.
- [DEC-FRAC-2026-10-11-04/05](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md): curs personalitzat USOC (10 EUR alumne, resta entitat) diferent del descompte d'afiliació; procedència de fons separada i devolució econòmica diferent de rectificació fiscal. Els imports 75/25 dels tests són fixtures de tipus/idempotència, no una aprovació de preus.

**SUPERADA PER aquesta revalidació, exclusivament quant a integració:** la lectura de [la fitxa històrica](01-fitxa-funcional-tracabilitat.md) i [la consolidació del 13/10](2026-10-13-consolidacio-canvi-curs-223-475.md) que presenta #824/#827 com a feina encara no integrada. Les metadades de GitHub indiquen:

| PR | Head revisat | Merge existent, NO fet en aquest lot |
|---|---|---|
| #824 | `66e60fd347dc8190dc18315b6b5cf505e39357f4` | `d619fc2798acc1c7f5d3587a9f06c7b6df1bb61f` |
| #827 | `fe0dddc75e8551f3e6e43755273f3da35b996396` | `205c94ae9ff7200d25e93c69b3500d067d96f124` |

Es conserven els antecedents. Aquesta substitució **no** revalida en bloc l'UML, les proves històriques ni els deltes guardats com `.txt`. #826 continua obert i identifica wiring/constructors/API/legacy/checkpoints pendents. Una font tancada administrativament no és funcionalitat descartada ni absorbida íntegrament.

## 2. Correccions d'aquest lot

**C-013-01 — frontera d'emissió d'entitat.** `UsocEntityInvoiceService::positiveMoney` arrodonia inputs com `120.001`, acceptava floats/notació científica i podia transformar `0.001` en `0.00`; `positiveInt` truncava identificadors fraccionaris. Ara exigeix imports strings/enters amb `DecimalAmount`, quota positiva i IDs enters positius sense pèrdua ni overflow. Error **422 abans de tocar el repositori**. Es preserven constructors, staging comercial, transaccions, clau idempotent i `payment_registered=false`.

**C-013-02 — identitat econòmica del replay.** `UsocFinancingCaseRepository::assertSameStudentCase` comparava els imports després de `number_format((float)...)`: un payload diferent podia semblar el mateix. Ara contrasta els cèntims exactes de les dues quotes i rebutja imports malformats amb **409**. No es canvia cap SQL ni cap estat: el replay de la mateixa factura continua preservant PARTIAL, PAID, REVIEW_REQUIRED i la correlació original.

No s'ha modificat `DecimalAmount`: el seu suport històric de floats **no és** acceptable a la nova frontera d'emissió i es rebutja explícitament abans de cridar-lo. No s'ha canviat la política de quotes zero ni la qualificació fiscal E1.

## 3. Recorregut comprovat per lectura de codi

### API interna i entitat

`POST /api/usoc/manage.php` → lectura del body → `InternalApiAuthenticator` HMAC → rols USOC → acció. La revisió cobreix tot el fitxer de l'API, inclosa la fàbrica final; l'autenticador compartit no s'ha reauditat internament en aquest lot.

`issue_entity_invoice` injecta actor/correlació del context autenticat, no del navegador, i crida:

`UsocEntityInvoiceService` → validació exacta → `requireForEntityInvoice` → `LegacyUsocSnapshotRepository::loadByIdpag` → `UsocStudentInvoiceLinkRepository::assertMatches` → `LegacyUsocInvoicePayloadBuilder::buildEntityPayload` → `UsocCommercialStager::stageEntity` → `InvoiceService::issueInvoice` → `recordEntityInvoice`.

El servei no registra un cobrament d'entitat. `InvoiceService` es construeix amb `TransactionRunner`, validadors, seqüència, `InvoiceRepository` i `PaymentRepository`. Les implementacions compartides d'emissió, documents i fons són dependències, **no una prova d'execució aportada per aquest lot**. La transacció local de staging i el registre del cas posterior a emissió es preserven; el recovery després d'una caiguda entre aquests passos requereix prova d'integració, no es declara atòmic globalment.

`register_entity_payment` → `UsocEntityPaymentService` → cerca per UUID de factura entitat → `ManualPaymentService::registerByUuid` → `UsocCaseReconciler`. Si la conciliació falla després de registrar el pagament, retorna `reconciliation_pending=true`; no repeteix el cobrament en aquell catch. La recuperació funcional ha de reprendre `reconcile`, no inventar un segon pagament.

`UsocCaseReconciler` consulta `factura.ESTAT_COBRAMENT/TOTAL` i actualitza `usoc_financing_case`. Ja compara imports en cèntims. Valida l'import de l'alumne fins i tot si falta la factura d'entitat. `PENDING_ENTITY_INVOICE`, `ENTITY_INVOICED`, `ENTITY_PARTIAL`, `FINANCING_RECONCILED` i `REVIEW_REQUIRED` no són intercanviables.

### Alumne i entrada WEB/PAY

`RedsysUsocInvoiceService` implementa `RedsysIntentHandler`, `sourceType=USOC_ALUMNE`. S'han llegit els dos entrypoints del servei: snapshot d'intent i notificació VALIDATED. Construeix payload alumne, staging comercial, vinculació de l'intent amb IDPAG/import/moneda, payload de notificació validada, emissió i `recordStudentInvoice`; retorna `entity_invoice_pending` amb billing explícit requerit.

**Límit important:** no s'ha acreditat en aquesta auditoria el recorregut complet formulari WEB → confirmació PAY → productor d'intent → dispatcher/worker → aquest handler. La presència del servei no prova que totes les variants públiques l'invoquin correctament. Tampoc s'ha fet l'E2E de retorn abans del callback, KO, reload, expiració o replay. Els floats encara visibles al servei d'alumne i a la part revisada del builder són deute de codi separat del fix d'entitat; no es declaren corregits.

### Intranet i procedència

La font `codi-drive/intranet-actual/ajax/alumnes/usocFinancament.php` sí que s'ha llegit íntegra: flag, POST, sessió, origen, CSRF, actor i permisos; ofereix view, lifecycle_plan, reconcile, emissió i cobrament d'entitat. Depèn de `LegacyUsocContext`, autoritzacions, actor i `SifInternalUsocClient`. La font encara arrodoneix imports abans de l'API: no es pot promoure literalment com a frontera exacta.

Les consultes dels paths canònics `intranet/ajax/alumnes/usocFinancament.php` i `intranet/SifInternalUsocClient.php` retornen **404 al SHA fixat**. Això prova l'absència d'aquests dos paths, no la inexistència universal d'una via alternativa. `LegacyUsocContext` font requereix `inc/comprovarSessio.php`, `Intranet.php`, autorització i objectes de sessió serialitzats; aquestes dependències no s'han tancat transitivament. No es promociona un endpoint aparentment complet amb dependències incompletes, ni la classe monolítica legacy amb escriptures fiscals antigues.

### Baixa, rectificació, documents i notificacions

L'API té `lifecycle_guard`, `lifecycle_plan`, `execute_cancellation`, proposta fiscal, status i inspecció de recuperació. L'execució exigeix scope específic; RECTIFY requereix a més habilitació UC-005 i `InternalRectificationScopeResolver`, amb `RectificationCommandService`, guard de decisió fiscal, auditories i `DocumentJobRepository`. Status/inspecció comproven propietat d'actor. **Lectura del wiring, no prova del motor complet ni del document resultant.** No s'ha executat ni reauditat íntegrament cada checkpoint de l'executor/inspector.

No hi ha acció d'execució de canvi de curs en aquest `manage.php`; guard/plan no equivalen a commit. #826 conserva el treball de connexió i recuperació de #827, amb dependències #702/#706/#746. No s'ha implantat una via competidora.

No s'ha acreditat productor/consumer complet de notificacions USOC, ni PDF/QR/AEAT per una factura d'aquest lot. #841 és un consumer SMTP en branca i la seva descripció exclou els productors USOC pendents: no és una solució integrada de notificació UC-013.

## 4. Inventari acotat i classificació

Tots els hashes d'aquesta taula són **blobs al baseline**, no SHA de commits. Les classificacions no impliquen desplegament ni validació de tot el fitxer quan s'indica lectura parcial.

| Fitxer / família necessària | Classificació | Evidència i límit |
|---|---|---|
| `sif/src/Service/UsocEntityInvoiceService.php` | **Adaptat en aquest lot** | `6e3594543b6db0ada7a6350d6e4ecec1c320da68` → `3540d3c6b6b07a946bd12ee947683355e14cd3d0`; només normalitzadors/import. |
| `sif/src/Repository/UsocFinancingCaseRepository.php` | **Adaptat en aquest lot** | `851844df4cbaca6464e2fadec8e1af705f9cd931` → `68704f841a76e132a80b879a5626dcc863cbd3f1`; només import/comparació de replay; SQL i checkpoints conservats. |
| `sif/src/Domain/DecimalAmount.php` | **Ja consolidat, reutilitzat** | `1cc97a4125df109da1f73664fc5b4e9bc3f22dd9`; no modificat. |
| `sif/public/api/usoc/manage.php` | **Ja consolidat; recorregut parcial respecte la UC** | `928d15b4a27e34406383692455db291822413d56`; fitxer llegit sencer; l'API no incorpora per si sola els consumidors. |
| `sif/src/Service/UsocEntityPaymentService.php` | **Ja consolidat** | `cb94d576b3c6cbf69576447d48c9dbdf30b92dc5`; lectura completa, execució de cobrament NO. |
| `sif/src/Service/UsocCaseReconciler.php` | **Ja consolidat** | `908ac8f738d4f47d4989837e0c0c0930b2057f49`; lectura completa, conciliació MySQL NO. |
| `sif/src/Service/RedsysUsocInvoiceService.php` | **Ja consolidat, adaptació monetària pendent** | `c7d981eeaac44e5a55aa4f285f2be849029d6f98`; lectura completa, caller/worker no tancats. |
| `sif/src/Service/LegacyUsocInvoicePayloadBuilder.php` | **Ja consolidat; resta pendent de determinar** | `5392c5072e15dc3d42c6ffa98ad1dd613aa43eda`; llegides línies 1–320. Es preserva separació cofinançament/descompte i confirmació fiscal. |
| `codi-drive/intranet-actual/ajax/alumnes/usocFinancament.php` → `intranet/ajax/alumnes/usocFinancament.php` | **Pendent de promoció amb adaptació** | Font `a5cf948502f6d6dc0aa82924dde8b91ea1e4be41`; destí 404. Corregir parseig pre-API i tancar dependències abans de promoure. |
| `codi-drive/intranet-actual/LegacyUsocContext.php` | **Pendent de determinar/promoció** | Font `357740f77202b57a7888b896b2085ee2d047cb3c`; llegida completa; sessió/monòlit no revalidats. |
| `intranet/SifInternalUsocClient.php` i fonts transitives | **Pendent de determinar** | Destí 404; client referenciat pel proxy, contingut de la font no llegit en aquest lot. |
| Fitxa antiga i consolidació 13/10 | **Substituït només l'estat d'integració #824/#827** | Històric conservat i enllaçat; no promoció automàtica d'UML ni dels `.txt`. |
| Entrades WEB, JS/AJAX, dispatcher, documents i notificacions no inspeccionats íntegrament | **Pendent de determinar** | No classificar com absents ni complets a partir d'un dossier. |

`original/` s'ha localitzat per arbre (`88256cafd8caa77869db0f1d8ff15809bf6543a0`), però **no** s'ha comparat exhaustivament el contingut històric. El canvi adapta primitives SIF actuals, no restaura un fitxer legacy. `codi-drive/` (`162bed8e8165308b0efb216d61ef85427d1901dd`) i `original/` no es modifiquen. Inventari acotat, no manifest complet de publicació.

## 5. Altres fronts: defecte, fitxer, prova i dependència

S'han consultat les PR obertes i les llistes de fitxers de #835/#838/#839/#841/#852; els dos PHP modificats no hi apareixen. No es canvien els fitxers compartits següents:

| Front només en branca al tall | Fitxers / obligació de prova pertinent a UC-013 |
|---|---|
| #835 `c777c30b60cd96d2d0750f12d8b59c47ff38102a` | `LegacyCourseSnapshotRepository`, intent/constructor CURS, `FiscalMapper`: comprovar entrada USOC i cèntims exactes sense sobreescriure el front de fraccions. |
| #838 `a34ace7af463409bf9fb43616672c80bd8edb37b` | `InvoiceRepository`, outbox i writer `fact_rels`: simular fallada WEB després del commit SIF i reprendre sense F1 nova. La migració històrica WEB informada com a feta no es reobre. |
| #839 `4ceea0efa037399eeabf02729420502fedf8e857` | Callback, `RedsysCallbackWorker`, custòdia i conciliació: replay, contradicció, ordre revocada i dues sessions; no declarar-lo integrat. |
| #841 `1e5bb334ba35e9a54aee317bce6fe7e9c8967f8b` | Consumer SMTP: cal productor USOC i contracte d'entrega; provar pending/SMTP KO sense cobrar ni facturar de nou. No duplicar el worker. |
| #852 `14a38ecf90262b98bfeb741b242d854d535b1302` | `InvoiceService` i guards compartits: contrastar compatibilitat, sense estendre UC-013 al procés excepcional d'assumpció escolar. |

Els heads són els consultats, no una promesa d'immobilitat de les branques. La regla fiscal específica per caller i el wiring de canvi continuen pendents en els seguiments existents. No s'obren implementacions paral·leles ni es tanquen issues a partir d'aquest audit parcial.

## 6. Proves executades i límits

[Evidència detallada, hashes i sortides reals](../../05-proves-i-evidencies/uc013-2026-10-14/resultats.json).

```sh
php sif/tests/run-uc013-entity-input-no-db.php
```

PHP **8.4.24 CLI**, sense `pdo_mysql`, `mbstring` ni servidor MySQL disponible. Materialitzats vuit blobs exactes de main (verificats amb hash d'objecte Git); no és un checkout complet. Els tests invoquen les classes reals, no una reimplementació dels càlculs.

| Comprovació | Resultat |
|---|---|
| Runner nou contra els dos PHP originals de main | **FAIL esperat: 10 PASS / 11 FAIL**, exit 1; reproducció dels defectes. |
| Mateix runner amb els dos fixes | **PASS: 21/21 mètodes**, exit 0; inclou 2 tests existents de DecimalAmount. |
| `php -l` de l'extracte complet executat | **PASS: 11/11 PHP**. |
| Reintent mateixa factura, estat/correlació conservats, cap escriptura al PDO fixture | **PASS dins la bateria anterior**; NO prova de locks/commit MySQL. |
| Suite SIF completa, HMAC/HTTP/sessió/CSRF real, MySQL, navegador, Redsys, SMTP, PDF/QR/AEAT | **NO EXECUTAT** en aquest lot. |
| CI del commit publicat | A consultar separadament; els PASS locals no són CI PASS. |

La fixture de frontera d'emissió deixa els col·laboradors sense inicialitzar: si el codi intenta accedir al repositori en comptes de rebutjar l'input, obté Error i la prova falla. La fixture de replay només admet SELECT del repositori real; no és una BD i no prova l'aïllament de `FOR UPDATE`.

## 7. Pendents separats i criteri de tancament

**A — Codi, decisions i dependències.** Tancar l'entrada pública i la promoció transitiva d'intranet; eliminar conversions monetàries als altres productors sense perdre cofinançament/afiliació; revalidar idempotència i recovery entre emissió i cas; connectar canvi USOC segons #826; completar productor/notificació USOC i contrastar documents, fons i `fact_rels`; resoldre les qualificacions fiscals per caller. No són tots simples pendents d'entorn. Aquesta auditoria no ha revalidat totes les pàgines/UML ni tots els helpers del builder.

**B — Configuració, dades i proves posteriors.** Parella WEB/PAY del mateix entorn, HMAC/rols/CSRF, flags sense activació implícita, snapshots i dades USOC, ponts i duplicats. Executar posteriorment MySQL aïllat, interrupció després d'emetre/registrar pagament, concurrència i replays; després HTTP/navegador/Redsys/SMTP i PDF/QR/AEAT amb evidència autoritzada. No executar migracions de BD com a part d'aquest canvi ni repetir la migració històrica de `WEB.fact_rels` per notes antigues.

**DOCUMENTAT:** aquest dossier acotat. **IMPLEMENTAT:** dos fixes i regressions en la branca del lot, no integrats a main per aquesta tasca. **PROVAT:** només la bateria local descrita. **VERIFICAT:** bytes i perímetre del canvi. **DESPLEGAT:** no. UC-013 continua oberta; els pendents de la intranet completa no s'extrapolen a totes les altres variants P1.
