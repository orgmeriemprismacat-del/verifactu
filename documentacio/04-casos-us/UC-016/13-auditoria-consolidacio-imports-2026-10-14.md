# UC-016 — Auditoria nova i consolidació acotada dels imports GRUP

**Tall revisat:** `main@78e6878c15b86092f80fc294c69df74a97a77d6c` (14/10/2026).  
**Abast:** facturar/cobrar un GRUP existent, confirmació PAY, construcció fiscal, bifurcació de settlement i recuperació. No és el tancament de tota l'alta comercial, UC-016a/b, assumpció escolar, desplegament ni E2E.  
**Estat:** codi i documentació d'aquest lot consolidats en branca; proves pures executades. UC-016 **NO TANCADA**. Cap merge, FTP, migració, activació o enviament real.

## 1. Regla vigent i antecedents

Consultats AGENTS, registre de decisions, protocol, README del repositori, WEB, SIF i documentació, `sif/config/ENVIRONMENTS.md`, plantilla de PR, fitxa UC-016 del 09/10 i dossier compartit UC-015/11 del 14/10. Les fotografies datades no acrediten l'estat actual dels entorns.

- [DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md): separar decisió, implementació, prova i desplegament.
- [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md): facturar la part no coberta del cobrament real; conservar brut i descomptes, cèntims exactes i titularitat dels fons.
- [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md): cobertura fiscal, un CHARGE per rebut i assignacions coherents. **La regla general de factura única per IDPAG queda SUPERADA PER aquesta decisió**; la factura comuna segueix sent una variant legítima. No s'infereix multi-receptor d'haver-hi N participants.
- [DEC-SIF-2026-10-12 — precisió monetària](../../06-compliment-aeat/decisio-precisio-monetaria-fiscal-2026-10-12.md): només imports d'entrada string decimal o enter; ni float, ni tercera decimal —encara que sigui zero—, ni notació científica, ni arrodoniment silenciós.

La [fitxa del 09/10](01-fitxa-tracabilitat-2026-10-09.md) es conserva sense modificar perquè **#858** ja en porta la reconciliació. Els seus estats antics «checkout només a codi-drive», «una factura sempre» i «ledger absent pel nom d'una classe antiga» no són conclusions d'aquesta revisió. Aquesta nota actualitza només el perímetre contrastat; no supera tot l'UML o tot el dossier històric.

L'assumpció de deute per una escola amb factures prèvies és el front #852 / UC-006. UC-016a/b són canvis de participants després d'emetre: els planificadors purs no acrediten un executor. Ni aquests pendents ni el multi-receptor invaliden automàticament el GRUP ordinari. No s'aprova cap exclusió comercial, nou criteri fiscal ni GO.

## 2. SHAs i fronts reservats

Main: `78e6878c15b86092f80fc294c69df74a97a77d6c`; arbre base `b67889ed369c932ac3bc1830112b423cca759050`.

| PR | HEAD observat | Situació i frontera respectada |
| --- | --- | --- |
| #862 | `a876f93e44c43fbddb2c61458db3963ba12c49db` | Oberta/draft durant aquesta auditoria: productor outbox GRUP, worker i intent. No integrada; no duplicada. |
| #861 | `4f4e1a667b25cc95df469df938d6d3e3d5a1f507` | Oberta/draft: identitat del pagador abans de Redsys; guards/resolver compartits i dossier UC-015/11 reservats. |
| #858 | `a6332e656a874ba7ebbecdda4968b66717e61e97` | Oberta: fitxa UC-016 i antecedent de factura única. |
| #856 | `4a4dd6c4ee3f94cad7fee22b37b9b845ad2ec581` | Oberta/draft: frontera fiscal plural i consentiment; no és executor N-F1. |
| #852 | `14a38ecf90262b98bfeb741b242d854d535b1302` | Oberta/draft: escola; modifica `RedsysGroupInvoiceService`, `RedsysGroupPaymentIntentService`, `InvoiceService` i altres serveis. |
| #841 | `44a1080dcbdb0238cd1023fb88e239b68007f40c` | Oberta/draft: consumer SMTP; no acreditar GRUP fins a encaixar el contracte de #862. |
| #839 | `4ceea0efa037399eeabf02729420502fedf8e857` | Oberta/draft: ingress/callback, custòdia, worker i conciliació; no substituir per una implementació paral·lela. |
| #838 | `a34ace7af463409bf9fb43616672c80bd8edb37b` | Oberta/draft: writer durable de noves relacions `WEB.fact_rels`; diferent de migració històrica. |
| #835 | `c777c30b60cd96d2d0750f12d8b59c47ff38102a` | Oberta/draft: precisió CURS i mapper compartit; aquests fitxers no es modifiquen. |
| #849 | `dd1675702f0ce233bc35e9dd76d607c233e62835` | Oberta: test del JSON Redsys; no duplicat amb un segon canvi al client. |
| #798 | `364c79ad055ec082595aa347dd9527bcfe924b53` | Tancada **fusionada**, merge `b90ebe22ed7818168444737ad03e6225d4692259`: no presentar els seus guards de projecció com absents. |
| #271 | `9844c88b40909f9b4ae64872cf2a97f93e8a5461` | Tancada **sense fusió**: procedència, no paquet pendent d'integrar en bloc. |

S'han contrastat les llistes de fitxers de #835, #839, #852 i #862 per evitar solapaments del lot executable. `LegacyGroupInvoicePayloadBuilder.php` no hi figura. Les metadades i proves declarades per altres PR no es compten com proves executades aquí.

## 3. Recorregut contrastat: codi, no una afirmació d'E2E

| Tram | Entrada, consumidor i persistència observats | Error/recuperació i límit |
| --- | --- | --- |
| Vista | `web/PagamentGrupAutomatic.php::__mostrarPagamentTargeta()` usa `PrismaPayUrls::url('/efectPagGrupsAuto/')` i emet `GroupCheckoutToken` amb cutover GRUP. Llegeix inscripcions/responsable. | No es revalida aquí tot l'arbre de plantilles, JS i creadors d'IDPAG; navegador/CSRF i rutes físiques pendents. |
| PAY | `web/pagina_efectuar_pagament_grup_automatic.php` reidentifica G/P, exigeix GRUP habilitat, quantitat exacta i confirmació. `GroupBillingScopeReader` fixa participants/pendent; el client és `web/inc/SifRedsysGroupIntentClient.php`, **no** `web/SifRedsysGroupIntentClient.php`. | Token/import/confirmació/resposta SIF incorrectes bloquegen la preparació de Redsys. No confondre normalització de formulari amb permissivitat de la frontera fiscal. |
| API interna | `sif/public/api/redsys/group-intent.php`: POST, HMAC, rol PAYMENT_CHANNEL, cutover i `billing_confirmation` obligatòria. Construeix el servei amb repositori legacy, builder i stager canònics. | Retorna l'error amb `JsonResponse::fromThrowable`; propagació HTTP real no executada en aquest lot. |
| Snapshot i payload | `LegacyGroupSnapshotRepository` llegeix `inscripcions`, `respGrups`, `curs`. `A_PAGAR` arriba sense conversió a float dins del lector. `LegacyGroupInvoicePayloadBuilder` construeix línies, totals, receptor, any fiscal i relacions. | Aquesta PR valida els imports originals consumits pel builder abans que l'arrodoniment pugui amagar-ne la precisió. No demostra per si sola la presència de brut/descomptes en totes les dades d'origen. |
| Intenció i operació | `RedsysGroupPaymentIntentService` invoca el builder abans del staging; `GroupInvoiceCommercialStager` recupera/crea `commercial_operation`, parties i línies, i enllaços de cobertura. L'intent congela snapshot/DS_ORDER/estat pagat. | Conflictes de pendent, cobertura anterior o històric sense conciliació no donen via lliure a emetre. S'han llegit la creació d'intent i l'entrada del stager, no totes les seves dependències recursives. |
| Liquidació GRUP | `RedsysGroupInvoiceService` exigeix notificació VALIDATED. Via compatible: primera emissió sotmesa al guard corresponent o cobrament posterior sobre factura. Via shared autoritzada DEV/TEST: crida efectiva a `SharedReceiptWorkerBridge::settle()`. | La presència del bridge no és una prova de concurrència. El worker antic té una normalització monetària pendent descrita a §6 i reservada a altres fronts. |
| Liquidació shared | El bridge rellegeix `redsys_payment_intent`, prefereix `confirmed_billing` immutable i crida `InvoiceService::settleSharedConfirmedReceipt(..., 'ON_RECEIPT', ...)`; retorna identitat fiscal, assignacions i `shared_receipt_sync`. | La decisió de cobertura pot separar cobrament de factura prèvia i part nova. Executor fiscal transaccional, fons i carreres MySQL no executats aquí. Multi-receptor no acreditat per #856. |
| Recuperació WEB | `RedsysLegacySyncingProcessor` consumeix `shared_receipt_sync` amb `SharedReceiptLegacyProjectionService`; la via compatible usa `LegacySyncService::syncGroupPaymentProjection` i després `syncAfterSifSuccess`. Són crides **posteriors** al settlement SIF. | El flux deixa el treball reintentable si falla la projecció; la garantia de replay/idempotència sobre dades reals segueix pendent. No solucionar un error WEB emetent una altra factura. Writer durable de `WEB.fact_rels`: #838, encara branca. |
| Documents i avisos | El builder manté relacions GRUP/INSCRIPCIO i `visible_alumne=0`; la generació fiscal/PDF/QR/AEAT depèn del nucli compartit. El processor llegit no encola un avís GRUP en aquests retorns. | #862 incorpora el productor en branca; #841 ha d'encaixar-ne template/consumer. Ni correu lliurat, ni PDF disponible, ni autorització de lectura queden provats pels tests del builder. |

### Rebut legacy V1: recorregut separat

`web/realitzaPagamentGrupAutomatic.php` ja és un adaptador de custòdia, no el mutador fiscal de `codi-drive`. Exigeix POST (405), configuració privada (503), verificació amb `GroupLegacyCallbackVerifier` (403 si rebutjada), i persistència d'evidència amb `GroupLegacyReviewInbox` (503 si falla). Un 200 reconeix la custòdia, **no** una factura, CHARGE, inscripció pagada ni canvi de pagador. No s'han cridat aquests endpoints ni enviat notificacions.

## 4. Comparació i classificació de fitxers del lot

La comparació és selectiva sobre les entrades i dependències llegides; **no és un inventari transitiu complet del release**. Els hashes diferents no es classifiquen com errors. `original/` i `codi-drive/` no es modifiquen; el contrast llegat necessari per a les decisions d'aquest lot s'ha resolt amb `codi-drive`, sense recuperar originals.

| Fitxer o conjunt explícit | Classificació | Contrast i actuació |
| --- | --- | --- |
| `sif/src/Service/LegacyGroupInvoicePayloadBuilder.php` | **Adaptat en aquest lot** | Baseline blob `16c453f0616c9617a439f1cf487f6a1b0259f8f2`; es corregeix l'arrodoniment, no es recupera l'emissor legacy. |
| `sif/src/Domain/DecimalAmount.php` | **Ja consolidat** | Blob `1cc97a4125df109da1f73664fc5b4e9bc3f22dd9`, reutilitzat sense modificar. La frontera fiscal afegeix el guard de tipus perquè aquest helper també admet floats legacy. |
| `sif/src/Service/FiscalYearResolver.php` | **Ja consolidat** | Blob `74970ea0cb520aefefc75c4e6d9ccca82ad98172`, conservat i executat als tests. |
| `sif/src/Exception/SifException.php` | **Ja consolidat** | Blob `666b776e462322f5112b52908a178e9a026cc979`, error de validació 422 conservat. |
| `web/PagamentGrupAutomatic.php` | **Adaptat a main** | Canon `b872b28974cddc3c6609f8f414ebb28f756a04b1`; codi-drive `36f0ad92ccf587dec0a110ab2d97939cc81dc803`: URL PAY per entorn + token, contra URL www fixa i sense token en el tram origen llegit. No sobreescriure. |
| `web/inc/SifRedsysGroupIntentClient.php` | **Adaptat a main** | Canon `ba70fa25507b522af8ca23d3588cc0d54af91c30`; codi-drive `bdebf2b329dd01e6265bf7f3c355517c4ac6ee81`: la signatura canònica rep confirmació fiscal, l'origen llegit no. |
| `web/GroupCheckoutToken.php`, `web/inc/GroupBillingScopeReader.php` | **Ja consolidats** | Llegits HMAC/TTL i reconstrucció de l'abast; no promocionar un formulari antic que els eludeixi. |
| `web/pagina_efectuar_pagament_grup_automatic.php` | **Adaptat a main / delta reservat** | Preservar contracte SIF i `RedsysExactMoney`; la #839 ja el modifica. No s'ha comparat tot el fitxer d'origen ni alterat aquesta ruta. |
| `web/realitzaPagamentGrupAutomatic.php` | **Substituït** | Canon `240bb671b7dc96ccc24c3a86f27506f48fc31796`: custòdia verificada. `codi-drive/web-actual/realitzaPagamentGrupAutomatic.php` conté l'antecedent GET, correu i escriptura fiscal; no es promociona ni se'n reprodueixen secrets. |
| `LegacyGroupSnapshotRepository`, `GroupInvoiceCommercialStager`, `RedsysGroupPaymentIntentService`, `RedsysGroupInvoiceService` | **Ja consolidats, revisió parcial / deltes reservats** | S'ha traçat l'encadenament real; això no tanca els normalitzadors restants, origen del descompte ni MySQL. Worker/intent reservats a #852/#862. |
| `SharedReceiptWorkerBridge`, `RedsysLegacySyncingProcessor` | **Ja consolidats** | Fitxers complets llegits; crides efectives de settlement i postcommit. Serveis invocats no revalidats tots recursivament. |
| Productor GRUP `GroupPaymentNotificationService` | **Pendent de promoció** | #862, candidat en branca, no absent de tota implementació. No reimplementat en aquest lot. |
| Writer durable `WEB.fact_rels`; fitxa UC-016 reconciliada | **Pendents de promoció** | Respectivament #838 i #858; no comptar-los integrats. |
| Alta comercial/IDPAG, tots els assets JS/plantilles i tancament de dependències del paquet | **Pendent de determinar** | No hi ha prova de release complet ni navegació en aquesta sessió. No s'afirma absència ni es copia en bloc codi no revalidat. |

## 5. Correcció, prova executada i procedència

Defecte reproduït al **builder real de main**, no només en una classe simulada: `money()` acceptava `10.005`, `10.000`, `1e2` i floats, i els convertia amb `number_format((float)...)` abans del validador fiscal. Això esborra la precisió d'origen. És un defecte del contracte d'entrada; **no s'ha demostrat un cobrament bancari real incorrecte**.

El canvi reutilitza `DecimalAmount`, rebutja els tipus no admesos amb 422, suma i resta cèntims enters, controla overflow enter i valida el límit del parser a la capçalera. Conserva receptors confirmats, any fiscal del servidor, clau d'idempotència, relacions, línies i procedència de descomptes. La classificació EXEMPT/E1 preexistent no es modifica ni queda fiscalment homologada per aquest lot. Tampoc canvia la política de fraccionament, emissió o CHARGE.

S'han materialitzat **quatre blobs complets** i se n'ha verificat el SHA Git abans d'executar PHP. L'entorn és PHP 8.4.24 CLI, sense drivers PDO. No s'ha disposat d'un checkout complet del repositori.

Ordre del runner sense BD, sense bootstrap/configuració i sense xarxa:

```sh
php sif/tests/run-uc016-group-payload-money-no-db.php
```

| Comprovació pròpia | Resultat |
| --- | --- |
| Identitat dels 4 blobs originals | **PASS 4/4** |
| Mateix runner contra el builder original | **FAIL de regressió esperat: 152 PASS / 29 FAIL** |
| Runner contra el builder corregit | **PASS 181 / FAIL 0**, exit 0 |
| `php -l` dels 4 fonts i el runner | **PASS 5/5** |
| MySQL, migracions, callback/HTTP, navegador, SMTP, PDF/QR, AEAT i E2E | **NO EXECUTAT** |
| Suite SIF completa i CI del futur commit | **NO EXECUTAT en aquesta evidència local**; consultar GitHub separadament |

Els 181 casos inclouen 128 vectors deterministes amb oracle enter, imports límit, descompte derivat d'un cèntim, quantitats invàlides als camps/àlies consumits, i preservació de receptor/any/relacions/replay de payload. El replay de payload **no** equival a replay concurrent de cobrament.

Evidència: [resultats JSON i pins](../../05-proves-i-evidencies/uc016-money-2026-10-14/resultats.json). El workflow focalitzat `uc016-group-payload-money.yml` només executa lint i aquest runner; no crea BD ni crida cap proveïdor.

## 6. Pendents concrets, sense implementar vies competidores

1. **Normalitzador del worker reservat:** `RedsysGroupInvoiceService::amount()` encara fa `number_format((float)$notification['IMPORT'], 2, '.', '')`, tant a main com al HEAD #852 llegit (blob `196810b0ddd77da81cfdfb552fb0f6e7fefa9184`). Aïllament PHP de l'expressió: `10.005→10.01`, `10.000→10.00`, `1e2→100.00`, float `10.0→10.00`. Aquesta prova no executa el worker ni demostra que una notificació DB vàlida contingui aquests valors. Cal endurir el contracte i provar rebuig abans d'efectes al front propietari #852/#862, preservant els seus guards i outbox. No modificat aquí.
2. **Altres conversions i descomptes d'origen:** `LegacyGroupSnapshotRepository::money()` normalitza `payment.amount` amb float. El SELECT d'inscripcions llegit no carrega `IMPORT_BASE`/`DESC_IMPORT`; el builder només conserva desglossament si el snapshot el proporciona. Cal revalidar la font autoritativa i les variants amb descompte, sense inventar brut, percentatge o una política comercial. No declarats resolts per la precisió del builder.
3. **Dependències de cobrament:** #861 per identitat de pagador; #839 per journal/conciliació; #838 per relacions WEB noves; #862 + #841 per productor/consumer d'avisos. Verificar l'ordre d'integració, especialment els fitxers worker/intent compartits per #852 i #862.
4. **Multi-receptor i postemissió:** #856 no materialitza N-F1/CHARGE compartit; seguiment #679. Assumpció escolar i altes/baixes es validen separadament, no com a bloqueig automàtic de tots els grups.
5. **Documentació:** integrar la reconciliació #858 sense eliminar l'antecedent; continuar l'UML, l'alta comercial i les dependències transitives no inspeccionades. L'existència d'aquest informe no completa aquestes tasques.

## 7. Configuració, dades i proves posteriors

No s'ha inspeccionat ni modificat cap BD live. Les notes antigues de BD buida o migració pendent no s'extrapolen al dump poblat del 13/10: migració històrica i writer de dades noves són qüestions diferents.

Per a una validació d'entorn autoritzada, comprovar parelles WEB/PAY/SIF, DSN real, permisos, claus HMAC privades, host PAY esperat, ingress Redsys, fonts decimals del snapshot, cobertura fiscal, participants i atribució dels fons. Cap valor secret es versiona. PAY continua dins `sif/`, no es crea un segon nucli `pay/`.

Mantenir les verificacions d'entorn ajornades (#699, #712 i les que pertoquin) i tots els flags sense canvis. Quan s'autoritzi reprendre-les: F1 prèvia 200 amb cobraments 80+120; fraccions 50+40 sense cobertura prèvia; mixt 50 amb 30 a factura anterior i 20 a nova; dues connexions/replay; fallada WEB després del commit; outbox/SMTP separat; autorització i disponibilitat real de documents. Aquests són **criteris pendents**, no resultats.

**Conclusió:** correcció monetària del constructor implementada i provada en branca; recorregut parcialment revalidat amb límits explícits. No autoritza desplegament i no declara acabada UC-016.
