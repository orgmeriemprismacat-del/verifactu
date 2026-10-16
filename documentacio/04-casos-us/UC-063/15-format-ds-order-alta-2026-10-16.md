# UC-063 · Alinear format DS_ORDER entre alta d'intent i custòdia signada — 16/10/2026

## Context i abast

**Font executable contrastada:** `main@ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1` (16/10/2026, 00:14:47 UTC). La PR #875 ja està fusionada (merge `46439fa7fc3927cc236812608a6ee2fd4a27fe32`). El seu callback valida el `DS_ORDER` exacte i el servei genèric ja evita intents caducats. #904 està fusionada i arregla el checkout de CURS.

**Incoherència encara present en main al tall:** `sif/src/Service/RedsysPaymentIntentService.php::dsOrder` només comprovava no-buit i longitud màxima **40**, però `RedsysSignedCallbackEvidenceRepository::archiveVerified` exigeix estrictament `^[0-9]{4}[A-Za-z0-9]{0,8}$`. Les UCs de CURS i REGAL també imposen aquest format, i el generador de la resta emet 12 dígits. Una petició interna genèrica podia persistir un `DS_ORDER` que la custòdia signada rebutjaria després del callback, sense cap possibilitat de liquidació automàtica. És una divergència d'invariants tècniques, **no una política funcional ni fiscal nova**.

## Contrast amb la documentació oficial de Redsys

La [taula oficial de paràmetres de Redsys](https://pagosonline.redsys.es/desarrolladores-inicio/integrate-con-nosotros/parametros-de-entrada-y-salida/) defineix `DS_MERCHANT_ORDER` com a número de comanda **alfanumèric de fins a 12 posicions** i **recomana** que els primers quatre caràcters siguin numèrics per evitar incidències de liquidació; els caràcters restants s'han de limitar als ASCII `0-9A-Za-z`.

**Precisió important:** el requisit dels quatre dígits és una recomanació en la taula oficial actual, però el nostre **contracte intern vigent** el tracta com a invariant estricta de la custòdia `RedsysSignedCallbackEvidenceRepository`, del checkout CURS i de REGAL. Aquesta PR alinea el creador amb aquest subconjunt més restrictiu; **no afirma** que Redsys rebutgi necessàriament tota ordre externa que no comenci amb quatre dígits. Les ordres històriques, si n'hi hagués de diferents, continuen sota la política de verificació i conciliació legacy, no se'n fa cap alteració automàtica.

## Correcció a la branca d'UC-063

- En les **noves crides** de `RedsysPaymentIntentService::create`, validar abans de qualsevol lectura/INSERT que `DS_ORDER` té **entre 4 i 12 caràcters alfanumèrics ASCII, els primers quatre numèrics**. 422 si és invàlid.
- Exigir el valor **literal exacte** sense retallar espais del principi o final: ` 1234`, `1234 ` i `1234\t` són invàlids (422), no s'han de normalitzar silenciosament cap a una altra ordre signada. Només el valor totalment buit o en blanc conserva el missatge de camp obligatori. Regressions amb PDO simulat que exigeixen zero consultes i zero INSERT.
- No modificar cap registre històric, índex, col·lació, numeració, flag, Redsys actual, journal ni worker.
- Conservar íntegrament la idempotència/relectura amb `FOR UPDATE`, la igualtat exacta `DS_ORDER`, el control de caducitat i el contracte de retorn incorporats a main per #652 i #875.
- La validació prèvia de la intenció complementa el journal de #898; no s'autoritza cobrar automàticament cap callback que no supera la seva custòdia.

## Paritat EUR i terminal del contracte bancari

L'auditoria de la mateixa frontera ha identificat dues validacions genèriques massa permissives:
- `RedsysPaymentIntentService::currency()` acceptava qualsevol cadena de longitud 3 (inclosa `USD`), mentre `RedsysSignatureValidator::toSifPayload()` rebutja qualsevol `Ds_Currency` diferent de **978**, `RedsysSignedCallbackEvidenceRepository::archiveVerified()` només custodia `EUR`, i els canals CURS/PACK/GRUP/REGAL transmeten només `EUR`. **Corregit:** rebutjar qualsevol moneda que no sigui `EUR`, sense espais, amb 422 abans de tocar la BD.
- `RedsysPaymentIntentService::terminal()` només comprovava no-buit i fins a 20 caràcters, tot i que el TPV i els serveis específics CURS, PACK, GRUP i REGAL exigeixen terminal numèric de **1 a 3 dígits**. **Corregit:** `^[0-9]{1,3}# UC-063 · Alinear format DS_ORDER entre alta d'intent i custòdia signada — 16/10/2026

## Context i abast

**Font executable contrastada:** `main@ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1` (16/10/2026, 00:14:47 UTC). La PR #875 ja està fusionada (merge `46439fa7fc3927cc236812608a6ee2fd4a27fe32`). El seu callback valida el `DS_ORDER` exacte i el servei genèric ja evita intents caducats. #904 està fusionada i arregla el checkout de CURS.

**Incoherència encara present en main al tall:** `sif/src/Service/RedsysPaymentIntentService.php::dsOrder` només comprovava no-buit i longitud màxima **40**, però `RedsysSignedCallbackEvidenceRepository::archiveVerified` exigeix estrictament `^[0-9]{4}[A-Za-z0-9]{0,8}$`. Les UCs de CURS i REGAL també imposen aquest format, i el generador de la resta emet 12 dígits. Una petició interna genèrica podia persistir un `DS_ORDER` que la custòdia signada rebutjaria després del callback, sense cap possibilitat de liquidació automàtica. És una divergència d'invariants tècniques, **no una política funcional ni fiscal nova**.

## Contrast amb la documentació oficial de Redsys

La [taula oficial de paràmetres de Redsys](https://pagosonline.redsys.es/desarrolladores-inicio/integrate-con-nosotros/parametros-de-entrada-y-salida/) defineix `DS_MERCHANT_ORDER` com a número de comanda **alfanumèric de fins a 12 posicions** i **recomana** que els primers quatre caràcters siguin numèrics per evitar incidències de liquidació; els caràcters restants s'han de limitar als ASCII `0-9A-Za-z`.

**Precisió important:** el requisit dels quatre dígits és una recomanació en la taula oficial actual, però el nostre **contracte intern vigent** el tracta com a invariant estricta de la custòdia `RedsysSignedCallbackEvidenceRepository`, del checkout CURS i de REGAL. Aquesta PR alinea el creador amb aquest subconjunt més restrictiu; **no afirma** que Redsys rebutgi necessàriament tota ordre externa que no comenci amb quatre dígits. Les ordres històriques, si n'hi hagués de diferents, continuen sota la política de verificació i conciliació legacy, no se'n fa cap alteració automàtica.

## Correcció a la branca d'UC-063

- En les **noves crides** de `RedsysPaymentIntentService::create`, validar abans de qualsevol lectura/INSERT que `DS_ORDER` té **entre 4 i 12 caràcters alfanumèrics ASCII, els primers quatre numèrics**. 422 si és invàlid.
- Exigir el valor **literal exacte** sense retallar espais del principi o final: ` 1234`, `1234 ` i `1234\t` són invàlids (422), no s'han de normalitzar silenciosament cap a una altra ordre signada. Només el valor totalment buit o en blanc conserva el missatge de camp obligatori. Regressions amb PDO simulat que exigeixen zero consultes i zero INSERT.
- No modificar cap registre històric, índex, col·lació, numeració, flag, Redsys actual, journal ni worker.
- Conservar íntegrament la idempotència/relectura amb `FOR UPDATE`, la igualtat exacta `DS_ORDER`, el control de caducitat i el contracte de retorn incorporats a main per #652 i #875.
- La validació prèvia de la intenció complementa el journal de #898; no s'autoritza cobrar automàticament cap callback que no supera la seva custòdia.

, rebutjant quatre dígits, lletres i caràcters/espais afegits amb 422 abans de consultar/inserir.
- La [documentació oficial Redsys de paràmetres](https://pagosonline.redsys.es/desarrolladores-inicio/integrate-con-nosotros/parametros-de-entrada-y-salida/) descriu `DS_MERCHANT_TERMINAL` com **3/N** i la moneda numèrica ISO-4217, amb EUR **978**. Aquesta PR no crea operativa multi-divisa ni una decisió fiscal nova: imposa al productor les invariants ja vigents del consumidor fiscal.
- Regressions: tres mètodes nous al double de PDO (monedes ISO alternatives i terminis no aplicables, terminals alfanumèrics o massa llargs, vàlids `1`, `01`, `001`, `123`); els tests MySQL existents de moneda de quatre lletres i terminal de 21 dígits s'han actualitzat per provar **`USD` (tres lletres)** i **`1234` (quatre dígits)**. El test de canvi de moneda **emmagatzemada** a `USD` continua validant el conflicte 409 per discrepància material; no s'ha eliminat.
- Prova focalitzada nativa **PHP 8.4.24** del contracte pur `EUR`/terminal: **1.026/1.026 PASS**, script PHP lint PASS; no és execució del servei complet. Les suites versionades i MySQL encara no tenen PASS acreditat.

### Validar abans de llegir el ledger comercial de REGAL

Un tercer defecte de precedència era que `RedsysPaymentIntentService::create()` calculava la identitat signada a l'hora de construir `$intent`, **després** de `validateGiftSnapshot()`. La validació de REGAL ja pot efectuar un `SELECT COUNT(*)` sobre `commercial_operation`; per tant, les peticions amb `DS_ORDER`, moneda o terminal incorrectes no eren sempre rebutjades abans d'accedir a BD.

Ara, immediatament després dels guards de source/entorn i **abans** de validar el snapshot CURS/PACK/REGAL, es calculen `$dsOrder`, `$currency` i `$terminal` una vegada i es reutilitzen sense normalització posterior. La creació d'UUID i l'INSERT continuen en el mateix punt. Això no modifica el contracte dels registres o rebuts existents. Un test unitari amb `source_type=REGAL` prova els tres errors (ordre, EUR, terminal) amb un PDO simulat que rebutja qualsevol consulta al ledger de regal: s'exigeix **422 sense cap operació SQL**. La prova està escrita però encara no ha executat el servei en el head nou.

## Regressions i fixtures de MySQL

- Dos nous mètodes a `RedsysPaymentIntentRecoveryUnitTest`: descartar format invàlid abans de consultar o inserir, i acceptar els límits de 4 i 12 caràcters.
- `RedsysPaymentIntentTest`: substituïts 31 literals `ORDER...` per `0630...` conformes a Redsys, amb **casos idèntics excepte majúscules/minúscules** que continuen testant la col·lació case-insensitive i el rebuig del replay diferent. Els 7 tests MySQL centrals i la resta del fitxer mantenen la seva intenció original.
- `RedsysPackPaymentIntentServiceTest`: reemplaçada l'ordre `910PACKOUTBOXFAIL`, invàlida per al circuit signat, per `910000000090` en el test d'outbox.
- `RedsysAsyncFlowTest`: dues ordres fictícies ajustades, sense canviar les assercions del worker ni de concurrència.
- `RedsysCourseEndToEndSimulatedTest`: sis ordres E2E ajustades, inclosos els valors d'idempotència i les claus d'outbox esperades; es mantenen els casos de cobrament complet, fraccions i cèntims exactes.
- `RedsysCallbackTest`: disset identificadors de prova substituïts per ordres bancàries, incloses les rutes de callback desconegut, REVIEW, resposta KO i col·lisió. A més, els **tres escenaris de callback per intenció caducada** ja no creen una intenció amb data 2000 (prohibit pel guard integrat de #875): primer creen la intenció amb termini futur i després simulen el transcurs del temps mitjançant `UPDATE redsys_payment_intent SET EXPIRES_AT = ...` en la BD de proves. La semàntica del callback continua sent l'objectiu de cada test.
- `RedsysCallbackWorkerTest`: tretze ordres literals i el cas indexat de resultat invàlid substituïts per identificadors compatibles, sense canviar `claim`, `fencing`, revocació ni expectatives de facturació.
- `RedsysCoursePaymentStatusServiceTest`: nou ordres literals `STATUS...` substituïdes per identificadors vàlids, mantenint les transicions, consultes i identitats d'inscripció.
- `RedsysGiftPaymentStatusServiceTest`: cinc ordres `GIFTSTATUS...` fictícies adaptades al format del circuit signat, mantenint els estats i la traça de REGAL.
- `RedsysPackPaymentIntentServiceTest`: a més de l'outbox, les dues ordres dinàmiques `910PACKFRAC1/2` del test de fraccions compartides passen a `910000000101/102`, sense perdre'n la distinció.
- El test `RedsysGiftWorkerEndToEndTest` ja usava `770000000101` i no necessita canvis.
- **Execució PHP local focalitzada** sobre el patró: PHP 8.4.24, 8 formats vàlids acceptats + 10 invàlids rebutjats + 1.000 ordres generades + 2 ordres dinàmiques PACK = **1.020/1.020 PASS del patró**, inclòs lint del script local. No és execució de `RedsysPaymentIntentService` ni dels tests versionats.
- Els dos nous tests unitaris estan **escrits**, però no es pot afirmar que s'han executat com a suite; la instal·lació local no té checkout GitHub autenticat, `pdo_mysql` ni MySQL. GitHub Actions dels runs anteriors tenia `steps=null` i logs `BlobNotFound`; issue d'infraestructura #793.

## Fronts compartits i decisions

- #852 continua en draft i modifica el mateix `RedsysPaymentIntentService` per validar assumpció escolar; no s'ha copiat ni interferit en aquest guard. Integrar qualsevol delta de #852 selectivament amb el productor central ja protegit.
- #899 és propietària del precharge PACK/GRUP; aquesta branca no toca pagador, facturació ni cobrament.
- Respecta `AGENTS.md`, el registre de decisions i els criteris de fraccionament: múltiples `DS_ORDER` vàlids per inscripció són compatibles; no s'imposa una factura única ni es pressuposa cap GO fiscal.
- L'índex canònic UC-063 continua amb la PR documental específica #955; no modificar-lo simultàniament en aquesta branca.

## Revalidació de la branca actual i execució disponible

- `main` va avançar al commit `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` amb cinc fitxers exclusius d'UC-014, sense solapaments amb aquest delta. Reconciliat per merge de dos pares al commit `7fe22f2dd1f47d75e7988de434c9b6efb344ea26`, amb **zero commits per darrere** i sense restaurar codi antic. `main` no s'ha modificat per aquesta PR.
- Auditoria focalitzada sobre **115 valors literals de DS_ORDER** utilitzats en les crides de tests d'intencions/callbacks/worker/estat (8 fitxers): tots coincideixen amb el patró bancari després dels ajustos, amb els negatius previstos exclosos. L'índex dinàmic PACK s'ha verificat també amb PHP 8.4 natiu. Aquesta lectura no substitueix l'execució real d'aquests tests.
- [Run UC-063 #38834985678](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38834985678) a aquest merge i [SIF MySQL #38834985630](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38834985630): tots els jobs consultats amb `steps=null` i `runner_id=null`, classificats **NO EXECUTATS de forma observable**. Incidència ja oberta #793.
- La prova amb PHP 8.4.24 ha comprovat el patró de manera independent amb **1.020/1.020 casos PASS**, però **no** ha executat ni el servei real ni les proves versionades, perquè el checkout privat no està disponible per al PHP local i `pdo_mysql` no està instal·lat.

## Inventari de proves versionades al head revisat

Les dues classes del runner offline contenen **29 mètodes d'intenció i 7 de correlació del callback = 36 tests escrits**, dels quals **6 mètodes són nous** en aquesta PR (2 per ordre, 3 per moneda/terminal, 1 per bloqueig precoç del ledger REGAL). Aquest nombre correspon a les definicions `public function test...` als blobs de GitHub, **no** a proves executades ni superades en PHP8.2/8.4. Els runners MySQL especialitzats i la resta del SIF continuen pendents d'execució amb entorn propi.

## Estat

**DOCUMENTAT:** sí. **IMPLEMENTAT:** només en la branca d'aquesta PR, no a main. **PROVAT:** patró PHP 18/18 local, no classe/suite integrades. **VERIFICAT:** pendent (test offline, 7 casos MySQL de dues sessions sobre `sif_test*`, callbacks signats, journal/worker, E2E Redsys sandbox). **DESPLEGAT:** NO.

NO-GO per PRE/PROD, pagaments reals, FTP, migracions i flags. El criteri de fusió de codi requereix com a mínim revisió de compatibilitat de fixtures i reexecutar la suite offline sobre l'últim SHA quan hi hagi executor disponible.
