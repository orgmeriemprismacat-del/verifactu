> **CONTINUACIÓ DE 28/10/2026 — SUPERADA PARCIALMENT PER [la compleció de la implementació](2026-10-28-complecio-implementacio.md):** aquest document conserva el primer tall publicat a `11aa8c8d4873af73c5ee588b01356a23fe7a0ff9`. Després de l'encàrrec exprés de completar UC-128, les correccions tradicionals GRUP/PACK s'han implementat als mateixos fronts propietaris i s'ha corregit també el rebuig previ d'acceptació UC019 a CURS. La portada, proves i governança s'han revalidat i reunit selectivament a #1387. Les frases inferiors «no es toquen» i «pendent d'implementar al propietari» descriuen el primer tall, no la candidata de continuació. **Main encara no integra aquestes correccions; la certificació canònica continua pendent d'integració autoritzada.** Les proves natives i d'entorn ajornades no es donen per executades.

# UC-128 — Auditoria nova i consolidació de la confirmació fiscal (28/10/2026)

**Estat del lot:** correcció de codi i regressió preparades en branca; revisió estàtica executada; proves natives i d'entorn ajornades. **UC-128 global NO declarada acabada.** Aquesta auditoria parteix de les fonts actuals, no dona per fetes auditories anteriors i no autoritza merge, FTP, desplegament, migracions ni flags.

## 1. Tall, encàrrec i regles revalidades

- Repositori: `orgmeriemprismacat-del/verifactu`.
- `main` revisat: **`ebc252d5fbe687741405b14262c1feddb821b272`**, arbre **`60d4e64bfb154c302c0308201e93bf0f9b494949`**.
- `AGENTS.md`: blob `8ece6077a291e927a528219a3fc70a4564fadaef`.
- Encàrrec exprés de la responsable, 28/10/2026: auditar UC-128, consolidar codi i documentació quan sigui possible, respectar fronts oberts i proves ajornades, publicar commits/PR sense merge ni operacions d'entorn. Es tracta d'aplicar les regles existents; **no hi ha una nova decisió de fiscalitat, camps postals o activació**.
- Consultats `README.md`, `documentacio/README.md`, `web/README.md`, `sif/README.md`, `sif/config/ENVIRONMENTS.md`, registre de decisions, protocol i plantilla de PR.

Regles aplicades:

| Font | Regla que aquest lot conserva |
| --- | --- |
| [DEC-UC128-MINIM-2026-10-16-01](../../../00-control/01-governanca/DEC-UC128-MINIM-2026-10-16-01.md) | Dades reals del receptor i confirmació abans del snapshot; província ES no buida; normalització postal avançada ajornada; mai modificar fiscalitat ja congelada |
| [DEC-UC087-DADES-FACTURACIO-2026-10-16-01](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md) | País inicial ES modificable, identificació separada del país de domicili, receptor diferent de pagador/participant; IDOtro i criteris fiscals especials no s'activen |
| [DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01](../../../00-control/01-governanca/DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md) | Un receptor fiscal per pagament; compres del mateix IDPAG amb receptors diferents requereixen pagaments separats |
| [DEC-UC088-IMPLEMENTACIO-2026-10-27-01](../../../00-control/01-governanca/DEC-UC088-IMPLEMENTACIO-2026-10-27-01.md) | El checkout autenticat confirma la selecció/import; clau durable i recuperació de la mateixa petició; no afegir aprovació manual de Secretaria |
| [Issue #1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150) | Proves natives completes i d'entorn ajornades expressament fins a la fase postpujada; no importar PASS històrics a aquest HEAD |

## 2. Codi integrat, codi en branca i funcionalitat absent

**SUPERADA PARCIALMENT PER aquesta reauditoria** la fotografia dels dossiers UC128 del 18/10 que descriu PACK com a absent o només a #1006. Es conserva tot l'històric; l'actualització respon a integracions comprovades, no a una promoció massiva de documents antics.

| Peça | Estat real al tall revisat |
| --- | --- |
| CURS/GRUP/REGAL, adaptador d'identificació i política signada SIF | Integrats per #1160, merge `f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc`; millores posteriors de main preservades |
| Manifest WEB/PAY inicial UC087/128 | Integrat per #1166, merge `59ca8400f481ed4ab81b63da7b35fc209583ff14`; el manifest actual també conté el circuit nou |
| PACK confirmador/pantalla | Integrats selectivament per #1194, merge `bcfd8979c3c7f8a9a10d81f66076e7b21f823d04`; `PackBillingConfirmation.php` és exactament el blob de #1006, la pàgina té adaptacions posteriors |
| Retorn PACK | Integrat per #1202, merge `63f92dfe6c2729b8c673183febbf61f670a03aad` |
| F2 preconstruïda i text XML | Correcció de #945 integrada per #1197, merge `844e803ffcab6441009ae0c2c42e2b9fa94f2a93`; no és un pendent actual a reimplementar |
| PACK/GRUP per receptor, petició durable i liquidació | Integrats per #1349, merge `0250a89b0a23af2a9180bfdfd51030052afe4d4a`; l'alternativa #1346 està tancada sense merge i superada |
| Governança UC128 i comprovadors Python | Només en #1182; no s'importen ni es dupliquen aquí |
| Proves addicionals CSP/recuperació de #945 | Només en branca i pendents de revalidació sobre els formularis actuals; absència del test no significa absència de la funcionalitat |
| Normalitzador geogràfic, proveïdor postal i expedient de discrepàncies complet | No acreditats com a circuit executable en aquest recorregut; fase avançada ajornada expressament, no precondició universal nova |

SHAs de candidates llegides:

| PR | Estat | HEAD |
| --- | --- | --- |
| #945 | OPEN / DRAFT | `ce882f3f826b84686841c83fdaaac63c1d7ad331` |
| #1182 | OPEN / DRAFT | `a257e2723440552191de29efacba5ab47d498191` |
| #1006 | OPEN / DRAFT | `216f17599a2671ea12de5660270723475bafe95d` |
| #1370 | OPEN / DRAFT | `99f5d0fbd5ccedc6a0a23b599f5eaea64c1a0528` |
| #1372 | OPEN / DRAFT; integració selectiva posterior a main | `f08e1d72ec649066f18cc37935db5a17fc0d6e27` |
| #944 | OPEN / DRAFT, antecedent UC069 | `c6b2528cfc952f6c6159ee63ee2675364b9e9469` |
| #976 | OPEN / DRAFT, antecedent GRUP | `cc78ab8038091a57aabd55bfd0ee62a2570aa3f6` |
| #1099 | OPEN / DRAFT | `701d17a22eb9cf5f3315e412dcbe052151b95132` |
| #856 | OPEN / DRAFT; criteri antic multireceptor superat parcialment | `724f0f3c309756a14766cc084fdffc1be5190ce6` |
| #1349 | MERGED | `60f40ba50008cc0d04c0ca687d52ff8b61efdf36` |

Cap d'aquestes PR obertes es declara fusionada en bloc. La comparació fixada mostra #945 221 ahead/1250 behind, #1182 3 ahead/1243 behind i #1006 65 ahead/1243 behind: aquests números descriuen històries Git, no nombre de funcionalitats pendents.

## 3. Entrades, consumidors i límits reals

El router PAY publica una llista explícita a `sif/config/pay-web-routes.php`; els helpers WEB s'executen al runtime privat PAY. La captura fiscal no crida un proveïdor postal ni crea una factura per si sola.

| Entrada POST PAY | Captura i sessió | Consumidor posterior |
| --- | --- | --- |
| `/confirmarFacturacioAuto/` | `pagina_confirmar_facturacio_automatic.php` → `CourseBillingConfirmation` amb token/context autoritatiu, CSRF i nonce | `pagina_efectuar_pagament_automatic.php` → `requireConfirmed` → `SifRedsysCourseIntentClient::create` |
| `/confirmarFacturacioGrup/` | Pàgina GRUP → `GroupBillingConfirmation` o, amb gate UC088, pàgina compartida per receptor | Continuació tradicional GRUP → `SifRedsysGroupIntentClient`, o `/pagamentReceptor/` |
| `/confirmarFacturacioPack/` | Pàgina PACK → `PackBillingConfirmation` o, amb gate UC088, pàgina compartida per receptor | Continuació tradicional PACK → `SifPaymentIntentClient`, o `/pagamentReceptor/` |
| `/confirmarFacturacioRegal/` | Pàgina REGAL → `GiftBillingConfirmation` | `pagina_efectuar_pagament_regal_sif.php` → confirmació → client d'intent signat; la presència del codi no activa el producte pausat |
| `/pagamentReceptor/` | `pagina_pagament_receptor.php` exigeix el nonce de `RecipientScopedBillingConfirmation` | Preflight del gateway → `forLaunch` persisteix attempted → client SIF → retorn opac/consulta; només PENDING mostra el formulari bancari |

El nou tram compartit s'habilita únicament amb `SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=1` i entorn DEV/TEST, segons el guard existent. Aquest lot **no** modifica aquest valor, les plantilles ni els gates. Quan el nou circuit està habilitat, la continuació tradicional de pagament compartit es rebutja; no s'ha d'enviar el nonce nou al consumidor antic.

INTRANET és dependència de captura fiscal UC069: `sifFacturaAbansPagar.php` manté el 503; la via d'edició fiscal antiga `guardarDadesFactura_Factures.php` és un tombstone 410. No s'ha restaurat cap escriptura antiga ni s'han eliminat bloquejos operatius.

## 4. Validació, congelament, persistència i recuperació

1. La identitat comercial s'obté de token signat i scope del servidor; no de preus, receptor o saldo deduïts del navegador. El formulari recull receptor fiscal separat del pagador declarat i mostra resum escapat.
2. `CourseBillingConfirmation::normalize` i `CourseBillingConfirmationPolicy::normalize` mantenen la paritat de camps mínims: Unicode/XML vàlid, nom fiscal fins a 120 caràcters, país explícit, província significativa per ES, document classificat, CP i email segons el contracte operatiu existent. La política d'IDOtro no s'habilita. La validació de presència/format **no acredita existència postal ni comprovació censal**.
3. El consentiment PAY es conserva a la sessió privada `PRISMA_BILLING`, amb token/CSRF, abast, nonce i dades. Al circuit per receptor, el slot és família+IDPAG i la petició conté selecció, import, scope hash i `request_key` estable. Cap factura/cobrament/actualització postal s'executa en aquest pas.
4. `SifRecipientPaymentIntentClient` envia POST HMAC als endpoints `recipient-scope.php`, `recipient-intent.php` i `recipient-status.php`. `RecipientScopedCheckoutEndpoint` comprova HMAC/rol; `SharedRecipientPaymentIntentService` revalida les dades fiscals amb la política comuna abans de crear l'intent.
5. SIF rellegeix la família autoritativa, concilia saldos sota locks, vincula receptor de les línies i conserva `commercial_operation_line_recipient`, `shared_recipient_payment_request` i `redsys_payment_intent`. El replay compara clau i hash; no modifica el receptor congelat d'una ordre existent.
6. Callback signat i worker consumeixen l'intent. `RecipientScopedReceiptSettlementService` concentra factura quan pertoqui, CHARGE, assignacions, fons i resultat SETTLED en la mateixa transacció. Una contradicció no habilita una segona emissió o cobrament.
7. Els jobs documentals i l'outbox es registren coordinats amb la liquidació; `RecipientScopedReceiptNotificationService` exigeix transacció i comprova el snapshot de l'intent, receptor i assignacions. La captura UC128 no envia correu. PDF/QR, enviament i projecció postcommit es recuperen sobre les identitats existents; el seu èxit real no s'ha comprovat en aquest lot.

Errors observats a les fonts: 409 per consentiment/abast obsolet o POST malformat; 422 editable només per camps corregibles i adequadament tipats després d'autenticació; 403 per origen/autorització; 503 per dependència o configuració. Els missatges no incorporen secrets. La recuperació d'un intent iniciat conserva la petició original encara que es renovi el nonce de transport PAY.

## 5. Defecte corregit en aquest canvi

### Font i prova del defecte

- `web/pagina_confirmar_facturacio_receptor.php`, blob de main `7dd3a1e5dcd8d55748c44190495e85a25faba3df`: cridava `resume()` abans de validar el CSRF i l'acció. En una correcció, els camps de facturació/pagador no-string es rebutjaven abans de `confirm()`.
- `web/inc/RecipientScopedBillingConfirmation.php`, blob de main `2e7d3389232d6af550ca78421755d49e1db1c8ed`: `resume()` canviava nonce/token/expiració; la revocació del consentiment anterior només es produïa dins `confirm()`.
- Conseqüència de la traça: una correcció rebutjada abans del confirmador podia deixar el receptor anterior resumible, i un POST de correcció amb CSRF fals podia canviar el nonce de transport abans de rebutjar-se. **FAIL de contracte per inspecció de codi, no execució HTTP ni demostració de cobrament.**

### Correcció aplicada

La pàgina distingeix una correcció per la presència de `recipient_confirm` **o** `billing_csrf`; un marcador absent/malformat no cau a la via d'inicialització. Els camps es classifiquen sense convertir arrays a text ni reflectir-los al formulari.

`resumeForConfirmation()` autentica token, sessió i CSRF abans de cap mutació. Si el consentiment encara no s'ha utilitzat, el revoca **abans de consultar de nou el scope SIF**: una fallada de consulta o un canvi de saldo no conserva la confirmació antiga. Una correcció malformada acaba en 409, sense nonce nou. `confirm(..., inputValid)` conserva la mateixa defensa per a consumidors directes.

Si `attempted=true`, no s'eliminen dades, clau idempotent o identitats de l'intent. Una correcció amb CSRF fals o estructura malformada no els toca. Una represa vàlida retorna la petició original i només renova el nonce de transport. La via pública de recuperació fresca `resume(type, idpag, token)` continua disponible, inclosa la renovació d'un token legítim després d'una resposta perduda.

| Situació | Comportament de la candidata |
| --- | --- |
| Correcció amb CSRF fals | 409; confirmació i nonce anteriors intactes |
| Correcció autenticada no iniciada, camps vàlids | Revoca el consentiment anterior abans de lectura SIF; només una reconfirmació vàlida crea un nonce nou |
| Correcció autenticada no iniciada, camps o acció malformats | Revoca; 409; cap reflexió d'arrays ni nonce nou |
| Error SIF o scope canviat després de correcció autenticada | El consentiment anterior ja no es pot reprendre; cal nova confirmació vàlida |
| Petició ja iniciada, CSRF fals o estructura malformada | Rebuig sense mutar petició, nonce o request_key |
| Petició ja iniciada, represa vàlida | Mateixa petició, receptor, selecció, import i request_key; renovació del nonce de transport |
| Entrada fresca, sense marcador ni challenge de correcció | Recuperació existent; no es crea una segona petició per una resposta perduda |

```mermaid
flowchart TD
  A["POST de confirmació"] --> B{"CSRF i sessió vàlids?"}
  B -->|No| C["409 sense mutacions"]
  B -->|Sí| D{"Petició ja iniciada?"}
  D -->|Sí| E["Conservar petició original"]
  D -->|No| F["Revocar consentiment anterior"]
  F --> G{"Entrada i scope vàlids?"}
  G -->|No| H["Error sense nonce antic"]
  G -->|Sí| I["Crear nova confirmació"]
```

## 6. Propietat, pendents i fitxers no duplicats

S'han llegit les llistes de fitxers de 53 PR obertes rellevants o actualitzades des del 27/10 i els dos fitxers compartits en 13 HEAD relacionats. Cap delta obert identificat els modifica; les còpies presents són exactes a main. L'origen #1349 és MERGED. Cobertura acotada a aquestes cerques, no declaració sobre totes les PR històriques possibles.

En canvi, els formularis tradicionals GRUP/PACK tenen el defecte anàleg de guards previs al confirmador i són portats per altres fronts. Es documenta amb paths, blobs, passos i criteris d'acceptació a [#1386](https://github.com/orgmeriemprismacat-del/verifactu/issues/1386). No es toquen `pagina_confirmar_facturacio_grup.php`, `pagina_confirmar_facturacio_pack.php` ni els seus confirmadors. GRUP depèn de #1370/#1350/#1339/#1099, amb antecedent #945; PACK, de #1006.

La portada UC128 i els dossiers de governança són portats per #1182; la decisió mínima també té procedència a #945. Aquest lot publica una **addenda nova** amb els fets revalidats i deixa la incorporació a aquells documents al front propietari. No substitueix el seu checker ni els seus dossiers amb una segona implementació. La fotografia «PACK encara no integrat» i les referències locals a dossiers només presents en branca requereixen reconciliació documental al propietari.

## 7. Comparació canònica, codi-drive i original

L'[inventari de procedència](../../05-proves-i-evidencies/UC-128/2026-10-28-procedencia.json) identifica **42 paths**, amb blobs complets de les tres fonts quan existeixen, estat, manifest i límit de lectura.

| Classificació | Fitxers/grup i acció |
| --- | --- |
| Ja consolidat | Les cinc pàgines fiscals, cinc confirmadors, identificació i dependències noves són a main; no tenen homònim a codi-drive/original. No manca una promoció llegada per aquest motiu |
| Adaptat | Tokens, gates, connexió WEB i captura INTRA conserven configuració privada, autoritat SIF, sessions/IDPAG i camps explícits actuals. Diferir de l'origen és esperat |
| Adaptat en aquest lot | Només la pàgina compartida per receptor i el seu confirmador, a partir dels blobs de main indicats; cap font de codi-drive reintroduïda |
| Pendent de promoció/revalidació, altre front | `check-uc128-decision-register.py`, el seu test i workflow (#1182); proves de formulari/CSP i workflow mínim (#945). No signifiquen funcionalitat fiscal absent |
| Substituït | Edició fiscal INTRA antiga → 410. `ajax/buscar_poblacio.php` amb underscore no és el consumidor postal actual; no es promociona |
| Pendent de determinar, fora del lot fiscal | `ajax/buscarPoblacio.php` camelCase és suggeriment acadèmic existent, idèntic a les tres fonts; retorn HTML sense escaping de població detectat estàticament. Cap formulari fiscal revisat el consumeix; no s'amplia aquest lot amb la seva correcció |

Els tres mirrors WEB/SIF de catàleg, frontera d'identificació i excepció tenen blobs idèntics. Sobre `pay-domain-deployment.json@191a72fcebd2cc1257ab5bd2c2bc9bf11fd00738`, **32/32** dependències WEB seleccionades són a `webFiles ∪ webRuntimeFiles` i **5/5** polítiques SIF són a `sifFiles`. Les dues fonts corregides ja hi són; no cal canviar el manifest per aquest delta. És un subconjunt de dependències directes, **no** un certificat de clausura transitiva ni de paquet construït.

## 8. Verificació: estàtica, execució i entorn

L'evidència completa del lot queda a [2026-10-28-consolidacio.json](../../05-proves-i-evidencies/UC-128/2026-10-28-consolidacio.json). Els blobs dels fitxers corregits i del runner s'hi identifiquen sense utilitzar un SHA de commit autoreferencial.

| Comprovació | Resultat i límit |
| --- | --- |
| `node web/tests/uc087_uc128_three_checkout_static.cjs` | **30/30 PASS executats**, només contracte estàtic de fonts CURS/GRUP/REGAL; no prova el circuit compartit nou ni PHP |
| Relectura de fonts de la correcció, ordre d'autenticació/revocació/recuperació i revisió independent | **Revisió estàtica**; recompte i resultats exactes a l'evidència del lot |
| Blobs de fonts, inventari, manifest i propietat de PR | Comparació Git/contingut executada; no acredita ús al hosting |
| `web/tests/uc128_recipient_confirmation_recovery_test.php` | Runner nou amb sessions PHP aïllades i dades sintètiques; **ESCRIT / NO EXECUTAT**, ajornament respectat |
| PHP natiu, lint PHP, suites completes, navegador/HTTP, concurrència MySQL | **NO EXECUTAT / AJORNAT**; no s'ha instal·lat un runtime alternatiu per esquivar l'ajornament |
| Redsys, AEAT, PDF/QR, SMTP, DEV/PRE real i paquet de release | **NO EXECUTAT**; sense connexions ni operacions reals |
| Defecte tradicional GRUP/PACK #1386 | **FAIL de contracte estàtic pendent del propietari**; no queda resolt per la correcció del circuit compartit |

Els PASS històrics d'UC088/#1349 o de #945/#1182 pertanyen als seus commits; no es compten com a resultats d'aquest canvi.

## 9. Comprovacions posteriors i criteri de continuació

Quan es reprengui la fase autoritzada de #1150:

1. Fixar el commit real del paquet i comprovar els hashes de les dues fonts desplegades, el runtime privat WEB/PAY, el router i les tres dependències UC087. No inferir versió del hosting a partir de main.
2. Executar el runner nou amb `php web/tests/uc128_recipient_confirmation_recovery_test.php` i la regressió existent `php web/tests/uc088_recipient_checkout_test.php`; comprovar PHP/extensions i arxivar sortides. Els tests de frontera de classe no substitueixen la prova HTTP del parser.
3. Provar HTTP per PACK i GRUP: correcció amb camps absents/arrays, marcador absent/array, CSRF fals, dos IDPAG, error de lectura SIF després d'autenticar, scope canviat, petició iniciada i ACK perdut. No ha de ser possible reprendre el consentiment antic d'una correcció no iniciada.
4. Verificar que una petició ja iniciada conserva la mateixa `request_key`, receptor, selecció i import, sense DS_ORDER/factura/CHARGE nous. La resposta terminal obre consulta, no un altre formulari de cobrament.
5. Revalidar configuració efectiva de mateix entorn, cookies segures, claus privades de tokens/HMAC, expiració i esquema existent. La migració UC088 existent només s'aplicarà amb autorització separada; aquest lot no afegeix DDL.
6. Recuperar documents/notificacions sobre les identitats existents i mantenir els flags/503/410 segons la decisió operativa aplicable. Fiscalitat internacional, cens i postal avançat continuen amb els seus pendents específics.
7. Resoldre #1386 als fronts propietaris i reconciliar la portada/governança amb #1182 abans de declarar complet tot el recorregut UC128.

**Lliurament separat:** el codi d'aquest defecte i la seva documentació queden publicables en PR; la funcionalitat global, les dependències, les proves ajornades i el desplegament no queden certificats per haver acabat el dossier.
