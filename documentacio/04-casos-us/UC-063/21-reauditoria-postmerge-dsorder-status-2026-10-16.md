# UC-063/21 · Reauditoria postmerge i identitat literal a la consulta d'estat

> **AMPLIADA / SUPERADA PARCIALMENT PER [22 · Identitat de la notificació signada i IDPAG](22-consulta-estat-identitat-notificacio-2026-10-16.md)** únicament pel que fa als nous guards del lector i als resultats d'aquest lot. Es conserva la resta del diagnòstic, de la procedència i dels SHAs històrics d'aquest document. No inferir cap merge/GO de la nova addenda.

**Data:** 16/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`. **Base de lectura/creació de branca:** `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`. **Abast acotat:** alta/reús d'intenció Redsys d'ecommerce, callback com a frontera, consulta de resultat CURS/USOC_ALUMNE i dependències estrictament necessàries. **No** s'ha fusionat cap PR, desplegat, executat SQL, activat flags ni operat diners.

## Estat reconciliat; no traslladar fotografies històriques

- **A main (integrat, no implica desplegat):** recuperació de col·lisió `23000/1062` i lectura `FOR UPDATE` (#652); comparació exacta de DS_ORDER i caducitat (#875); journal signat i recuperació d'ingress (#898/#901); tall WEB/PAY (#904); contracte DS_ORDER/EUR/terminal i UTC (#984); lector CURS/USOC, quarantena i fallback temporal (#993/#998/#1001); outbox GRUP i bridge worker parcial als seus fronts (#862/#962). Les tres últimes PR de lector **ja estan fusionades**, contra el text històric d'UC-063/19-20.
- **Tancat sense merge perquè ha estat substituït:** #960 **SUPERADA PER #984** quant a la validació de DS_ORDER/EUR/terminal.
- **En altres branques, sense assumir integració:** #955 és propietària exclusiva de `documentacio/04-casos-us/UC-063/README.md`; #874/#885 de clients i retorn CURS, #852 de supòsits escolars, #856 de fiscalitat PACK plural, #976 de GRUP/manifest PAY, #994 del resultat terminal del worker, #1002 del retorn GRUP i #1010 de gates postmerge UC-112. No s'ha copiat el seu codi ni s'ha presentat com a funcionalitat absent.
- **Límit del tancament:** una intenció `PENDING` no és un pagament `CONFIRMED`, ni factura, document, disponibilitat acadèmica o correu. El GO exigeix altres UC i comprovació d'entorn; no es dedueix d'una classe existent ni d'una PR fusionada.

**Regles vigents consultades:** `AGENTS.md`, `00-control/01-governanca/registre-decisions.md`, protocol DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-01..06, DEC-UC112-RENEWAL-2026-10-16-01. Un intent antic no es renova pel simple silenci del banc: nou intent només amb evidència traçable d'impagament i tancament bancari definitiu. No es toca UC-115 PAUSADA ni el circuit REGAL aparcat.

## Recorregut real verificat estàticament

1. **Entrada PAY:** `web/pagina_efectuar_pagament_automatic.php` valida activació/drenatge, host, gateway, situació comercial, confirmació fiscal i import en cèntims abans de mostrar el formulari. `web/SifRedsysCourseIntentClient.php` envia POST HMAC servidor a servidor a `/api/redsys/course-intent.php`. Errors d'origen, token, signatura, import o resposta: tall abans de preparar TPV; no generar una segona matrícula.
2. **Creador:** l'API exigeix rol `PAYMENT_CHANNEL`. `RedsysCoursePaymentIntentService::createForPayCheckout` revalida sobre dades autoritatives WEB/SIF, lock de font, `CURS` o `USOC_ALUMNE`, snapshot, caducitat i fracció. `RedsysPaymentIntentService::create` verifica DS_ORDER bancari, EUR, terminal, import i snapshot; consulta/insereix `redsys_payment_intent`, retorna el mateix intent equivalent vigent i bloqueja ús discordant/vençut amb 409/422. En carrera, recupera només duplicat MySQL 1062 mitjançant lectura bloquejant i equivalència completa. No escriu `payment_transaction` ni `factura`.
3. **Formulari i retorn:** PAY utilitza ordre/import retornats del SIF i firma HMAC_SHA512_V2. `PayCourseReturnContext` manté DS_ORDER i IDPAG en sessió privada; l'URL només porta selector opac, no dades fiscals ni identificador bancari. `web/ajax/consultar_estat_pagament_curs.php` fa consulta GET de lectura després de validar sessió/origen; `PayCourseStatusClient` crida POST HMAC `/api/redsys/course-status.php`. El retorn OK/KO del navegador **mai** confirma un cobrament ni acredita un PDF.
4. **Rebut bancari:** `/api/redsys/callback.php` verifica signatura/merchant, serialitza per ordre i preserva `redsys_signed_callback_evidence` abans del callback canònic. `RedsysCallbackService` correlaciona ordre literal/import/EUR/terminal; crea/consulta `redsys_notifications` i `redsys_callback_queue`. Rebuig, intent caducat, ordre contradictòria o evidència en quarantena → REVIEW/ERROR/incidència, sense liquidació fictícia. Worker UC-003/052, CHARGE, factura, assignacions, documents, SMTP, projecció WEB i AEAT són passos dependents, **no executats en aquest lot**.
5. **Consulta d'estat:** `RedsysCoursePaymentStatusService::status` només accepta la identitat exacta (DS_ORDER, IDPAG, CURS/USOC_ALUMNE), llegeix notificació, cua i metadades mínimes del journal signat amb SELECT. Evidència múltiple, malmesa o quarantinada → REVIEW; KO signat coherent → REJECTED; callback VALIDATED amb job pendent → PROCESSING; només job complet amb UUID de factura i pagament → CONFIRMED. PENDING caducat/no coherent → REVIEW. Fallada de BD es propaga, no es converteix en confirmació ni en PENDING. `CONFIRMED` és el resultat **d'aquest intent**, no de tota la inscripció USOC.

## Defecte addicional propi corregit en aquesta branca

**Abans, a main:** `sif/public/api/redsys/course-status.php` (blob `9e8a9d407f96b2384739d606585f8bdfb23510c2`) feia `trim((string) ($payload['ds_order'] ?? ''))`. Per tant, fins i tot després d'autenticar una petició HMAC, un identificador literal no canònic com `" 1234"` es convertia en `"1234"` abans del guard d'identitat. El lector SIF ja compara bytes de DS_ORDER, però l'entrada n'alterava la identitat. La reproducció de la normalització és PHP pur; **no** s'ha demostrat explotació HTTP ni divulgació de dades a producció.

**Ara, en branca:** l'endpoint passa el valor JSON sense convertir-lo a `RedsysCoursePaymentStatusService::assertLiteralOrder`, que només admet cadena ASCII alfanumèrica de 4–40 bytes i conserva exactament el valor. Entrada no literal o fora de format → 422 abans de consultar intenció. El propi mètode `status` invoca la mateixa regla. Es conserva l'amplitud **històrica de lectura 4–40**; la **creació** de noves ordres resta sotmesa al patró bancari de 4–12 caràcters amb quatre primers dígits. No es normalitzen les ordres històriques ni es toca la idempotència, la cua, el journal, el worker ni la fiscalitat.

## Matriu de procedència i classificació per fitxer

| Fitxer o família | Blob/contrast concret | Classificació i resolució |
| --- | --- | --- |
| `web/pagina_efectuar_pagament_automatic.php` | main `361cfe89ca969c24c8742a84da45db31609c5d6e`, drive `a3a5620864a31368edae63c0cd378f57c8ea87aa`, original `8f3487a2ecd45ba5852d6b84c693a486262fbbd0` | **Ja adaptat a main**. L'original construïa Redsys des de POST, floats, callback/retorns WWW i HMAC V1; no promocionar-lo. |
| `web/SifRedsysCourseIntentClient.php` | main `5d448ab6b97cc2a29b5bbb4fba683176072099b6`, drive `81b6a19ce97c2f03a161fc4fe894abb2c1cc044b` | **Ja adaptat en el recorregut llegit**: HMAC, confirmació de facturació i resposta literal; #874/#885 conserven la revisió pròpia, sense doble canvi. |
| `web/inc/PayCourseReturnContext.php`, `web/inc/PayCourseStatusClient.php` | main `3700c1695a65050cced7ec53770cad2d5863bf30` / `ff2e36a6e631677ce808e4e848260a8aed09bab0`; drive `CoursePaymentReturnStatus.php@efa16a7043b4316d33282789663982d3f38bd2ec` i client `@52f4f207051ca36ac604758c0b446c87933a0f38` | **Ja consolidats / drive substituït**: el drive exposava `order` i `idPag` en URL. No restaurar-lo ni competir amb #885. |
| Intenció genèrica, wrapper CURS/USOC i repositori | main `RedsysPaymentIntentService@4c6af7971804e6a61b8742a035d6cc7db5e5b02a`; `RedsysCoursePaymentIntentService@120b9152edd9351a20370314e3f23589eb877171`; repositori `@735edecb4cd2247693c1fd6e1a6786937d054204` | **Ja consolidats** en l'abast de creació/reús i races simulades; MySQL real pendent. No tocar propietat #852/#976. |
| Callback i journal | main `RedsysCallbackService@fbbbe4430615c08f9d7e659bae877c82e54a1221`, `RedsysSignedCallbackEvidenceRepository@b96637a22f49f4252aff313ed9676ae888a46671` | **Ja consolidats** com a fronteres de recepció; liquidació real sota dependències, #994 controla worker. |
| `sif/src/Service/RedsysCoursePaymentStatusService.php` | main `eb6c9b1e026c8592686b0b07f5cf101bdb2359b6` → candidat `b9d9c6c58c022c4b02cd6cba5af2c9229b7741ec` | **Adaptat** amb guard literal reutilitzable; lector de journal/estats preservat. |
| `sif/public/api/redsys/course-status.php` | main `9e8a9d407f96b2384739d606585f8bdfb23510c2` → candidat `1f49dcc88db9d6e693bd6dfb1bd3ac4e87962457` | **Adaptat** sense normalització HMAC DS_ORDER; ruta, rol i resposta preservats. |
| `sif/tests/run-uc063-course-status-request-no-db.php` i workflow UC-063 | nous/actualitzats; test `b2164bf07cf222dbd743082ef8b6184c0f65becd`; workflow `76f4b47e121d2fa9e64ca65778de4c1a5be60c05` | **Nou + adaptat**. La bateria nova s'afegeix al matrix offline sense canviar/eliminar el job MySQL existent. |
| `documentacio/04-casos-us/UC-063/README.md` | main `e650c9e125dd6dbbdd6f8bbaf7b71ae9b2722044`, propietària #955 | **Pendent de promoció/documentació al front #955**: cap canvi competidor. Cal indicar #875/#993/#998/#1001 integrades, #960 SUPERADA PER #984 i incorporar enllaç a /21. |
| `sif/config/pay-domain-deployment.json` i dependències worker/GRUP | #976/#994/#1010 | **Pendent de determinar/altres propietaris**. Manifest PAY amb omissions conegudes, proves d'entorn/packaging necessàries; no convertir-ho en un nou hunk incompatible d'UC-063. |

No s'ha escrit ni a `original/` ni a `codi-drive/`, i cap diferència de procedència per si sola s'ha tractat com a defecte.

## Evidència i qualificació de proves

| Tipus | Resultat | Abast verificat |
| --- | --- | --- |
| Revisió estàtica sobre blobs reals de GitHub d'aquesta branca | **PASS 14/14** | Tipus estricte, bytes intactes, compatibilitat de lectura, ordre HMAC→rol→parse, wiring endpoint/servei i workflow. |
| PHP local 8.4.24, muntatge reduït del guard + fragments de ruta/servei | **PASS 28/28**, `php -l` **3/3 PASS** | 5 literals acceptats, 16 refusats amb 422 i 7 controls d'estructura. Script de test **byte-idèntic** al blob publicat `b2164bf07...` (`git hash-object` local); els altres PHP utilitzats **són extraccions/reproduccions, no els fitxers complets remots**. |
| Resultats històrics UC-063 de #993/#1001 | **372 PASS en 3 zones** al SHA anterior documentat | Proves PDO simulades d'estat i journal; **no reexecutades** sobre aquesta branca i no atribuïdes al nou head. |
| Execució PHP de l'endpoint/servei **complets** i runners complets del checkout | **NO EXECUTAT** | No hi ha checkout complet al runtime local; no certificar lint del fitxer remot ni suite GitHub com a PASS. |
| MySQL 8/dues sessions, HTTP/HMAC real, Redsys signat, callback+worker, import/factura, PDF/QR/SMTP/AEAT, WEB/PAY E2E, preproducció | **NO EXECUTAT / ajornament respectat** | PHP local no disposa de `pdo_mysql` i no hi ha autorització per mutar dades ni operar entorns. |
| Actions | **PENDENT DE VERIFICAR al SHA nou** | La incidència històrica #793 descriu jobs `steps=null`; no confondre CI_BLOCKED amb FAIL/PASS de negoci. |

## Pendents estrictament distingits

**Codi propi:** el delta localitzat del DS_ORDER a l'endpoint està publicat **en branca**, no integrat a main. No s'ha detectat un segon buit propi demostrable després del contrast dirigit; això **no** acredita totes les dependències transitives de pantalles/entorns.

**Altres fronts:** #955 ha d'actualitzar l'índex sense esborrar els textos antics ni repetir la implementació; #976/#994/#1010 han de resoldre composició PAY/worker i els gates pendents; #852/#856/#1002 i canals UC-014/015/016/019 mantenen les seves decisions i proves, sense GO implícit. El conjunt de proves d'acceptació UC63-T01..T17 s'ha de contrastar amb evidència de cada flux, no només tests purs.

**Configuració i entorn:** claus/actors HMAC i rol PAYMENT_CHANNEL, DBs PAY i WEB realment separades, permís SELECT del journal, caducitat UTC, gateway sandbox per entorn, flag de cutover/drenatge només amb autorització, manifests de publicació, verificació bancària real per retirada d'intencions, MySQL races i conciliació de callback. Cap credencial, migració, rollback econòmic o activació s'ha executat.

**Estat per dimensions:** DOCUMENTAT en aquesta branca; IMPLEMENTAT en aquesta branca per al delta i a main per al nucli antic; PROVAT només a nivell de contractes purs/estàtics indicats; VERIFICAT E2E **NO**; DESPLEGAT **NO ACREDITAT**. **UC-063 NO ES DECLARA ACABADA.** Els dossiers 17/18/19/20 es conserven com a evidència datada; les seves afirmacions «encara en branca» sobre #993/#998/#1001 estan **SUPERADES PER la integració posterior a main**, no és una desautorització de les proves històriques.
