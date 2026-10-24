# UC-015 · Auditoria selectiva i reparació del verificador de diners exactes (24/10/2026)

**Abast:** UC-015 Comprar PACK, subflux **verificació d'evidència després del processament Redsys**. No és una recertificació global.  
**Repositori:** `orgmeriemprismacat-del/verifactu`.  
**Main consultat:** `62755589d449ea8ba2ce49a43f37bf2987e4bd74` (24/10/2026, abans del canvi).  
**Blob previ:** `sif/src/Service/RedsysPackEvidenceVerifier.php@f6f768e4d9ea8bb686c507641fb78e3713b6790f`.  
**Branca de correcció:** `audit/uc015-pack-evidence-exact-decimals-20261024`. Cap merge, flag, DDL, FTP o desplegament.

## Autoritat i regles

Consultats `AGENTS.md`, `README.md`, `documentacio/README.md`, `sif/config/ENVIRONMENTS.md`, el registre canònic `00-control/01-governanca/registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, `DECISIONS-FRACCIONAMENT-2026-10-11.md`, `DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md` i `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md`.

- Imports exactes en cèntims, sense arrodoniment silenciós.
- La factura única general PACK/GRUP i un únic CHARGE amb múltiples receptors fiscals són regles **SUPERADES**; una transacció de pagament té un sol receptor. Vegeu DEC-UC088, i no reintegrar la regla antiga de #240.
- El verificador actual continua específic del cas històric **PACK íntegre / una factura**. Els seus predicats `single_invoice_allocation`, `invoice_paid`, `amount_matches_end_to_end` i el marcador legacy **no serveixen** com a prova de correcció de fraccions, rebut mixt o receptor segregat. El canvi present no amplia aquest contracte ni reinterpreta aquests checks.

## Recorregut observat a main i límit

1. **WEB**: catàleg/fitxa `web/Pack.php`, inscripció `web/InscripcioPack.php` i alta POST `web/ajax/enviarInscripcioPack.php`; identitat de petició, hash, lock, IDPAG i batch. El postcommit prepara missatgeria i URL PAY sense posar el bearer en un path HTTP nou.
2. **PAY**: `web/ajax/mostrar_pagina_pagament_grup_automatic.php` valida tokens, `web/inc/PackPaymentGate.php` rellegeix inscripcions; `web/pagina_confirmar_facturacio_pack.php` obté confirmació vinculada a l'abast, i `web/pagina_efectuar_pagament_grup_automatic.php` fa preparar la intenció SIF abans de mostrar Redsys, amb gates d'entorn i configuració.
3. **SIF/Redsys**: `RedsysPackPaymentIntentService`, notificació signada, `redsys_callback_queue`, `process-redsys-callback-queue.php` i `RedsysPackInvoiceService`. Ruta compartida condicionada per política; ruta legacy de factura completa amb guardes; persistència de factura/CHARGE/assignacions/fons i outbox segons la ruta. La projecció WEB/legacy i les notificacions són passos diferenciats que requereixen evidència postcommit.
4. **Retorn i verificació**: `web/respostaPagamentPack.php` és només consulta d'estat, mai prova de cobrament. `sif/scripts/verify-redsys-pack-evidence.php` i `RedsysPackEvidenceVerifier` comproven l'evidència persistent; no han de donar un fals PASS a un import subcèntim.

**Errors i recuperació:** POST/origen no vàlid 405/403; alta conflictuosa/idempotència incompatible 409; PAY sense clau/cutover/configuració 400/503 segons frontera; intents/recepcions contradictoris fail-closed; notificació/cua/ledger sense proves no són acceptació. El navegador no escriu cobraments; no es repeteix el CHARGE a partir del retorn. Aquests són punts de control observats, no proves HTTP/E2E executades.

## Defecte concret i reparació independent

Abans, `RedsysPackEvidenceVerifier::money()` feia `number_format((float)$value, 2)`, i `sumMoney()` acumulava `float`. Això permetia que evidències numèriques malformades, subcèntims o notació exponencial es normalitzessin/arrodo­nissin abans de comparar els checks; p. ex. `10.005` podia deixar d'expressar la precisió original. **No s'afirma que existeixi un cobrament real així**: és un defecte del contracte del verificador.

Ara el lector accepta exclusivament `string`/`int` del resultat PDO, reutilitza `DecimalAmount::cents/normalize/format`, suma cèntims enters, rebutja `float`, exponents, subcèntims, estructures inesperades i overflow. En un valor invàlid retorna `null`, fent fallar els checks que exigeixen totals congruents. **No canvia cap import persistent ni cap emissor.**

### Matriu de procedència selectiva

| Ruta | `main` (blob inicial) | `codi-drive` / `original` | Classificació i acció |
| --- | --- | --- | --- |
| `web/Pack.php` | `21be5926bca` | diferents | Adaptat/canònic; no copiar originals |
| `web/InscripcioPack.php` | `c284326a8d5` | diferents | Adaptat/canònic; no tocar |
| `web/ajax/enviarInscripcioPack.php` | `2a9199efa57` | diferents | Adaptat; propietat de #1138, no duplicar |
| `web/inc/PackPaymentGate.php` | `22abf17d149` | diferent | Adaptat; #1006, no duplicar |
| `web/inc/PackConfirmationToken.php` | `bd7b9e85e6f` | byte-idèntic a codi-drive | Ja consolidat |
| `web/templates/inscripcions/enviamentPack.php` | `c1c47c2b0e7` | byte-idèntic a codi-drive | Ja consolidat |
| `web/pagina_efectuar_pagament_grup_automatic.php` | `f0dcc8e9617` | diferents | Adaptat; coordinació amb #1006/#1099 |
| `web/realitzaPagamentGrupAutomatic.php` | `240bb671b7d` | diferents | Via V1 substituïda per custòdia/revisió; no ressuscitar escriptura antiga |
| `web/inc/PackBillingConfirmation.php` | `7ae552373cf` | absent | Canònic nou; #1006 en curs |
| `web/respostaPagamentPack.php` | `b7f6faee044` | absent | Canònic nou, retorn de consulta |
| `sif/src/Service/RedsysPackInvoiceService.php` | `4211b8e48a` | no cal promoció | Ja integrat parcial; precisió del fallback propietat #1154/#1099 |
| `sif/src/Service/RedsysPackEvidenceVerifier.php` | `f6f768e4d9e` | no cal promoció | **Adaptat en aquest lot**; sense altres owners actuals identificats |
| `sif/tests/run-uc015-pack-evidence-decimals-no-db.php` | absent | absent | **Nou test de regressió** |

Aquesta matriu acredita **presència i diferència de blobs**, no una equivalència funcional completa de tot el catàleg. Els altres PHP/JS/CSS i dependències transitives queden **pendents de determinar** en aquesta revisió parcial. No s'ha promocionat cap còpia antiga.

## Dependències i no solapament

- #102 i #508 **MERGED** (històric). #1006, #1138, #1154, #1161, #856, #976, #1051, #1099 **OPEN/DRAFT, NO MERGED** al tall revisat, amb SHAs a l'auditoria de PR. Les antigues #782, #954, #1003 estan tancades sense merge; no reviure-les com a implementació vigent.
- #1154 modifica `RedsysPackInvoiceService` (generació), **no aquest verificador**; no competir-hi.
- #1006/#856/#1099 són propietàries de fraccions, receptor, retorn i settlement compartit; no modificar fitxers seus. La reconciliació d'acceptació per múltiples factures requerirà **un altre contracte de verificador** o una extensió en el front integrador, no donar un PASS de la suite legacy com a certificat global.
- Dependències: `DecimalAmount` ja és a main; `PDO` i MySQL 8 per a les integracions; callbacks/worker UC-003 i postcommit UC-058; UC-088 per receptor; UC-016 només en frontera compartida.

## Verificacions

| Evidència | Estat | Observació |
| --- | --- | --- |
| Fitxers i blobs `main` / codi-drive / original | **PASS estàtic parcial** | Comparació de SHA de les rutes a la matriu |
| Semàntica de mètodes `money`/`sumMoney` | **REVISIÓ ESTÀTICA** | Substitució exacta d'una secció identificada en blob |
| Algorisme exacte de parsatge + dos mètodes de verificació reconstruïts localment | **19 PASS / 0 FAIL, PHP 8.4.24** | `php -l` correcte en reproducció aïllada; no és el runner del checkout ni prova de wire-up |
| Runner nou `php sif/tests/run-uc015-pack-evidence-decimals-no-db.php` | **NO EXECUTAT al checkout** | No es disposa de còpia local completa i idèntica del repositori privat en aquest entorn |
| Suite `php sif/tests/run-uc015-tests.php` | **NO EXECUTAT** | Demana BD/fixtures; respectar ajornament |
| MySQL, HTTP PAY-DEV, Redsys, SMTP, PDF/QR, AEAT | **NO EXECUTAT** | Acceptació d'entorn posterior i autorització separada |
| CI GitHub Actions | **NO acreditada** | L'estat de CI no es pot substituir per una inspecció estàtica |

## Pendents per tancar UC-015

Consolidar els fronts #1006/#1138/#1154/#1161/#856/#1099 sense solapaments; comprovar les regles vigents de receptor únic per pagament, cobertura fiscal, fraccions, idempotència/ACK, outbox i projecció després del commit; executar regressions natives sense BD i proves MySQL/HTTP en entorn aïllat quan correspongui. Després, acceptació preproducció de documents, correus, retorn i callback sense doble cobrament. **No declarar UC-015 implementada globalment ni desplegada per aquest lot.**
