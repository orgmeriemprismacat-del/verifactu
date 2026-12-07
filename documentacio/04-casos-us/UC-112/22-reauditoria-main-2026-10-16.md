# UC-112 · Reauditoria independent de main · 16/10/2026

**Baseline immutable:** `b33d94f703ebfa86b2d2e3a61f114433cc859b9c`.
**Resultat:** caducitat integrada i regressions offline verdes; UC global **PARCIAL**, verificació d'entorn pendent. No s'ha autoritzat ni executat merge, desplegament, FTP, migració, connexió a BD ni activació.

## Fonts i regla vigent

Revisats `AGENTS.md`, README arrel/documentació/SIF, plantilla de PR, registre canònic, protocol DEC-GOV-2026-10-11-01, decisions de fraccionament, dossiers UC-106/112/115 i PR relacionades. Recuperació selectiva de fitxers GitHub pel SHA immutable; **no és un checkout complet**. Els 68 blobs del manifest s'han contrastat byte a byte abans de les proves. No s'han substituït classes per reproduccions ni extret mètodes.

La intenció congela condicions comercials/fiscals i identitat bancària abans del TPV. Reutilitzar exigeix coherència d'identitat/snapshot/estat i venciment futur UTC quan existeix. El PAY de CURS exigeix venciment explícit; els callers interns històrics mantenen NULL. El snapshot no acredita per si sol consentiment fiscal plural, reserva de plaça ni cobrament.

**DEC-UC106-2026-10-16-01:** la inscripció amb ID/IDPAG persisteix sense pagament, encara que s'abandoni o caduqui el TPV. UC-115 queda **PAUSADA**; no és bloqueig universal de cursos ordinaris. Cap nou TTL comercial, baixa acadèmica automàtica o política de renovació aprovada en aquesta auditoria. **SUPERADA PER aquesta decisió** qualsevol nota històrica d'UC-112 que deixi pendent decidir si l'impagament fa caducar la matrícula. La renovació segura d'una ordre bloquejada i el tractament d'un ingrés tardà continuen requerint conciliació; no s'inventa un executor automàtic.

## Integració i fronts

| Peça | Estat comprovat | Referència exacta |
| --- | --- | --- |
| Genèric, callback exacte i caducitat | Integrada | #875, merge `46439fa7fc3927cc236812608a6ee2fd4a27fe32` |
| GRUP/PACK UTC | Integrada | #981, merge `070d8827d0d6353c3694fcaa6d0a2895b8756e6b`; confirmació #982 `c3480e175eb1b1015c6df021c577022576521187` |
| CURS/USOC i productor DS_ORDER/EUR/terminal | Integrada | #984, merge `2a9852a77d4fc60875759f567464c053610cf4eb`, head `cfca2d251ceac7c64413f82dc3ec06a651b4e6af` |
| #960 | Tancada sense merge propi | head `6cd21028fd1b7fd035997df1a6920db8c3d6a7f2`; contracte reconciliat per #984, no pendent de tornar-lo a copiar |
| Lector CURS/USOC i quotes | Integrats, sense certificació de dades | #938 i #985; no tocar el lector des d'aquesta UC |
| WEB matrícula / duplicats | Integrades les PR consultades | #933 i #937; això no prova concurrència ni completa tots els writers |
| Assumpció escolar #852 | Oberta | head `0ea489d3a2e9fb3e01a5a84c448eacc77bfa6506` |
| Consentiment fiscal plural #856 | Oberta | head `87fd02d5ba85e4db67459a2e6a4fd2c4fe4347a8` |
| Outbox GRUP #862 | Oberta | head `a876f93e44c43fbddb2c61458db3963ba12c49db` |
| Frontera worker #962 | Oberta | head `477a20406560a09c3128502e1ec09039702ba989` |

Les branques antigues han de preservar els guards integrats; no fusionar-ne versions senceres de serveis per obtenir només el delta temporal. REGAL continua aparcat. No s'afirma absència de tot el projecte per una peça que existeix només en branca.

## Recorregut estàtic revalidat

1. WEB conserva la matrícula. PAY envia confirmació a `sif/public/api/redsys/course-intent.php` (POST, HMAC, rol PAYMENT_CHANNEL); l'endpoint invoca `createForPayCheckout()` amb TTL configurat, per defecte 1800 segons. GRUP té `group-intent.php`; PACK es deriva al servei dedicat des de l'entrada genèrica. El navegador no confirma el cobrament.
2. El lector CURS exigeix IDPAG inequívoc i exclou TALLER. USOC separa `AFFILIATE_DISCOUNT` de `ENTITY_FINANCING`; el segon carrega les condicions WEB aprovades de la inscripció/edició. No es recalcula un conveni a partir d'un preu suggerit al navegador.
3. Els stagers CURS/PACK/GRUP/USOC materialitzen operació, parts i línies, preu i fiscalitat. CURS conté `CAPACITY_SNAPSHOT_JSON=null` i venciment comercial null: no prometre plaça reservada. La congelació de la intenció i la de l'operació comercial són persistències diferents.
4. `RedsysPaymentIntentService::create()` valida ordre bancària literal, EUR i terminal, snapshot especialitzat quan correspon i vigència. Llegeix una ordre existent o recupera exclusivament una col·lisió MySQL 23000/1062 amb relectura bloquejada. Reús divergent/no PENDING/caducat → conflicte. Els serveis especialitzats conserven també comprovacions d'operació, notificació, import i snapshot segons la variant.
5. `sif/public/api/redsys/callback.php` verifica la signatura, serialitza l'ordre amb el lock compartit amb el worker i custodia l'evidència signada abans del processament canònic. Claus retirades i evidència en revisió es posen en quarantena. `RedsysCallbackService` compara DS_ORDER literal, import/divisa/terminal; la primera autorització tardana/no PENDING queda REVIEW amb incidència i sense job. Una notificació ja validada conserva el replay; un duplicat no reconstrueix una cua absent.
6. `process-redsys-callback-queue.php` configura dispatcher, processadors i worker. El worker comprova propietat del claim i evidència bancària; el dispatcher consumeix el `SNAPSHOT_JSON` de la intenció del job. Els handlers `issueFromIntentSnapshot()` CURS/USOC usen aquesta instantània. La mera existència de mètodes alternatius `issueFromLegacy()` no demostra que el worker ordinari recalculi la compra.
7. `CommercialTaxSnapshotGuard` imposa coherència fiscal abans de numerar. Emissió/assignació, documents, AEAT, projecció WEB i notificacions corresponen als serveis de cada canal. `RedsysLegacySyncingProcessor` projecta després del commit SIF; errors deixen recuperació/reintents. Això s'ha traçat estàticament, **no s'ha executat cap liquidació, PDF, AEAT o correu**.

## Procedència i classificació

| Fitxer o conjunt necessari | Classificació | Contrast revalidat |
| --- | --- | --- |
| RedsysPaymentIntentService | Ja consolidat | blob `4c6af7971804e6a61b8742a035d6cc7db5e5b02a`; implementació SIF pròpia |
| RedsysCoursePaymentIntentService | Ja consolidat / adaptat | blob `feb885e16323a0910437b066a2b7553d997af254`, preserva #938/#984 |
| RedsysGroupPaymentIntentService | Ja consolidat / adaptat selectivament | blob `30e1145dc096758e534c42cfd90e0501403f7e94` |
| RedsysPackPaymentIntentService | Ja consolidat / adaptat selectivament | blob `fd3acea2b09ab81a5836b5e419685b688381cb32`; saldo preservat |
| Stagers, repositoris, callback, dispatcher i handlers | Ja consolidats parcialment | Blobs exactes al manifest; no equival a verificar tota la dependència funcional |
| `web/ajax/enviarInscripcio.php` | Adaptat | main `8a96f6801d6d110f7fa5eb6f85b8ab3627a69f02`; drive `8bbb14c764ca4e576ef5da61812e7a3775a5c970`; original `2c730d9193ff36b698d341e329a8f77273e3f089`. Preservar alta i IDPAG, sense reposar el writer original |
| `web/realitzaPagamentAutomatic.php` | Adaptat; via fiscal antiga substituïda en cutover | main `25dec43354acb7d369650c93e8800129b2ee87d4`; drive `ac648c72925675afa451a1c80a940a9ce0329171`; original `16400aaf2cd450391629a27af55cbbd1011a5bed`. Amb cutover/drain confirmats retorna 410; no importar INSERT legacy a factures |
| Guards i outbox de #852/#856/#862/#962 | Pendents de promoció/reconciliació pels seus fronts | No s'implementen de nou aquí |
| Reserva de places UC-115 | Ajornada; no promocionar | No garantia per aforament limitat; cursos ordinaris no bloquejats |
| Renovació automàtica postcaducitat | Pendent de determinar/decisió de recuperació | La denegació 409 existeix; no s'ha acreditat emissió segura d'ordre substitutiva ni resolució automàtica de REVIEW |

Els fitxers de `original/` i `codi-drive/` són referència immutable i no s'han modificat. Diferència de contingut no implica defecte. No s'ha identificat cap altre fitxer legacy necessari que sigui segur promocionar en aquest lot.

## Defecte amb propietari existent: #962

`SharedReceiptWorkerBridge.php` (`2d6581202830ef60042a9deab9b46256796f6463`) retorna `status` com a matriu fiscal. `RedsysWorkerResultClassifier.php` (`925dee3e61c29d1b0be06280ae6da338add6d783`) el converteix a text; el CLI el crida després del worker. Contracte incompatible, **reproduït localment** amb el classificador canònic i un resultat sintètic amb la forma del bridge: `Array to string conversion` (convertida a excepció pel banc de prova). No s'ha executat el worker ni un cobrament per reproduir-lo.

La PR #962 ja corregeix aquesta frontera i la defensa contra receptors plurals explícits. **No modificar el bridge/classificador en una PR competidora.** Criteri de validació del propietari: resultat terminal textual PROCESSED, UUID fiscals/econòmics complets, reintent postcommit i projecció idempotent, prova integrada del worker. Els tests purs de #962 no equivalen a emissió N-F1/1 CHARGE. Aquesta dependència impedeix declarar verificat tot GRUP/PACK encara que la caducitat passi.

## Proves executades i canvis del lot

Evidència reproduïble: [JSON de fonts, ordres i stdout](../../05-proves-i-evidencies/UC-112/2026-10-16-reauditoria-main-php83.json).

| Prova | Resultat d'aquest tall |
| --- | --- |
| 13 genèriques + 7 GRUP + 8 PACK + 8 saldo + 24 CURS/USOC | **PASS: 60 casos × UTC/Madrid/Tokyo = 180 execucions**, PHP 8.3.6 |
| UC-063 offline + expiry probe | **PASS: (36 + 2) × 3 = 114 execucions**; hi ha solapament de requisits amb UC-112, no són 114 funcions noves |
| Sintaxi dels PHP canònics recuperats | **PASS: 52 fitxers**, no lint global del repositori |
| Reproducció forma status del bridge | **FAIL de contracte reproduït**, pendent del propietari #962 |
| CI #984, run 38850575930 | **NO EXECUTAT acreditat**: jobs 116810653490/116810653701 failure, sense steps/logs disponibles; no és PASS ni un FAIL demostrat del servei |
| MySQL, HTTP/HMAC real, Redsys signat, workers E2E, SMTP/PDF/AEAT, DEV/PRE | **NO EXECUTAT** |

Els tests executen classes completes originals; GRUP/PACK/CURS usen Reflection i ometen els constructors per provar els mètodes de reús, amb PDO simulat. El creador genèric usa el constructor i repositori reals amb el seu doble PDO. **SUPERADA PER aquesta evidència** la limitació històrica «només mètodes extrets» per als escenaris que ara s'han executat; no certifica `createForPayCheckout()` transaccional E2E.

Canvi tècnic propi: workflow UC-112 cobreix ara també els fitxers auxiliars que carreguen els runners i executa els 60 casos en les tres zones per cada PHP 8.2/8.4. Correcció de l'etiqueta antiga «36». No canvis a runtime fiscal o als fronts propietaris. PHP 8.2/8.4 d'aquesta proposta CI encara no acreditats localment.

## Configuració, dades i proves posteriors

Proves d'entorn **al final del desenvolupament**, respectant els ajornaments de UC-107 i USOC. Preparar abans: versions de l'esquema real i índexs/locks d'intents, journal/cua i operacions; UTC de PHP/MySQL; dominis WEB/PAY del mateix entorn; identitats HMAC i configuració Redsys sense exposar secrets; TTL i flags/cutovers/drain existents; tarifes i quotes USOC reals, només amb aplicació de migracions/configuració autoritzada. Un dump històric poblat no prova la sincronització de noves dades.

Acceptació posterior: doble transacció MySQL i col·lisions; mateix import/snapshot versus canvi de preu/descompte/receptor després de l'intent; callback OK/KO/tardà/duplicat/contradictori; persistència de matrícula quan caduca TPV; REVIEW i intervenció de conciliació; caiguda abans/després de commit i projecció/outbox; absència de doble CHARGE/factura/assignació/correu; documents, custòdia i AEAT quan correspongui. GRUP/PACK plurals no es donen per executables amb un guard o planner. No executar aquestes proves contra dades reals en aquesta auditoria.

**Estat final del lot:** DOCUMENTAT i codi de proves/CI preparat en branca; runtime temporal INTEGRAT prèviament; PROVAT offline als SHA indicats; VERIFICAT només dins d'aquesta cobertura; DESPLEGAT no acreditat. **UC-112 NO ACABADA.**
