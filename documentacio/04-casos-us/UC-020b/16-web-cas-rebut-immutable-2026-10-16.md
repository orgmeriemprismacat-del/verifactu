# UC-020b — Writer WEB preparat: CAS transaccional i rebut immutable

**Data:** 16/10/2026. **Estat:** codi candidat en PR #973, **NO ACTIU / NO-GO** per dependències de pagament i decisions. Tall revisat `main@23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`.

## Objectiu acotat

Completar, a nivell de codi executable i provable sense entorn, la peça WEB que mancava entre `PRICE_PROJECTION/READY_FOR_WEB` del SIF i `SensitiveDiscountProjectionFinalizer`, sense tocar les PR propietàries #958/#972 (proves i revisió documental), #996 (pagaments) o l'alta WEB compartida. El servei no exposa cap endpoint ni autohabilita flags. Sense les tres closures autoritatives obligatòries i el DDL WEB **no s'ha d'instanciar des d'un canal real**.

## Fitxers i consumidors

- `sif/src/Service/SensitiveDiscountWebReceipt.php`: contracte de serialització canònica SHA-256 que permet llegir, revalidar i transformar una fila de rebut **consultada a WEB per un backend autoritzat** a l'array esperat pel finalitzador. El SHA verifica coherència; **no és signatura ni autenticació**. El consumidor ha de rellegir-lo en BD autenticada i verificar permís i context.
- `sif/src/Service/SensitiveDiscountWebProjectionWriter.php`: capa de domini privada; admet dues connexions PDO SIF i WEB, actor autenticat, requestId estable i proposta generada per `SensitiveDiscountProjectionPreflight`. Exigeix llistes explícites d'estats pendents i closures de permís per cas, cotització fresca i **fence de tots els escriptors econòmics, incloses vies que tractarien `TIPUS_DESC=0/1` després d'una denegació**. Qualsevol retorn diferent de `true` rebutja.
- `web/database/migrations/2026_10_16_uc020b_projection_receipt.sql`: DDL WEB additiu preparat, no executat. Taula privada InnoDB `uc020b_web_projection_receipt` amb clau primària `ID_INSC` i unicitat de validació, requestId i SHA, import antic/nou, tipus/estat final, contracte de proposta/consentiment i data UTC. **Cap nom, DNI, email, motiu privat, document, token ni URL.** No es crea un índex extern cap a SIF ni se'n simula atomicitat.
- `sif/tests/run-uc020b-web-projection-writer-fakepdo.php`: casos sobre CAS, replay, rebut, denegació/AP, fallada d'UPDATE, fallada d'INSERT, commit ambigu, motor MyISAM i divergències SIF/WEB. Test PDO simulat, no valida MySQL real.

## Recorregut executable del writer, encara desconnectat

1. Es comproven la sintaxi de proposta i ID, l'InnoDB real de `WEB.inscripcions` i `WEB.uc020b_web_projection_receipt`, i s'obre transacció SIF.
2. Ordre de bloqueig SIF: `commercial_operation` → `discount_validation` → `REVIEW` → `PRICE_PROJECTION` → `discount_evidence` amb `FOR UPDATE`. Cal una sola revisió, treball `READY_FOR_WEB` o `DONE`, prova `READY/RESTRICTED` i mateix hash, categoria/subjecte, revisió i autorització de cas. Preu amb `DecimalAmount` i comparació autoritativa congelada.
3. **Fence extern obligatori verificat abans del CAS**: totes les vies de cobrament han d'estar bloquejades des d'abans del primer UPDATE WEB fins després de la finalització SIF, tant per aprovat (5–8) com per denegat (nou tipus 0/1). Sense control coordinat persistent de #996, no es pot activar aquest writer. La simple consulta de `VALID_DESC` no prova el fence.
4. S'obre transacció WEB, `SELECT inscripcions FOR UPDATE` i cerca del rebut `FOR UPDATE`. Si no n'hi ha, cal l'estat inicial exacte (`VALID_DESC=0`, `TIPUS_DESC=5–8`, import original i producte/edició idèntics). `UPDATE inscripcions SET ... WHERE ...` té CAS de preu, tipus, estat, CURS i MES; exigeix una fila afectada.
5. En la **mateixa transacció WEB** s'obté `UTC_TIMESTAMP()` del servidor i es desa rebut immutable amb SHA-256 d'una representació estricta i canònica de IDs, proposta, reconfirmació, import, estat/tipus i timestamp. Un índex per inscripció impedeix un segon rebut silenciós, també amb requestId nou.
6. Reintent idèntic: rellegeix i torna a verificar el SHA real de la fila WEB; compara identitat, import, tipus i estat de `inscripcions`. No repeteix UPDATE ni INSERT. Reintents divergents o rebut adulterat: 409/reconciliació.
7. Es fa commit WEB i s'alliberen els locks SIF. Encara **NO** s'ha marcat REVIEW/DONE ni PRICE_PROJECTION/DONE i el resultat retorna `payment_enabled=false` i `status=WEB_APPLIED_AWAITING_SIF`. Només el finalitzador SIF amb el rebut reconsultat i fence verificat pot completar el journal, després d'un segon control.

## Fallades i recuperació

- Error d'UPDATE o d'INSERT rebut abans del commit WEB: rollback de **tots dos** dins la transacció WEB; es desfà també la transacció SIF.
- Fallada/timeout al commit WEB o fallada del commit SIF després d'haver-se confirmat WEB: resultat tipificat de conflicte/estat ambigu; **no** s'assumeix rollback WEB. Cal rellegir rebut i inscripció amb la mateixa requestId, mai repetir un CAS cegament. La policy pura `SensitiveDiscountProjectionRecoveryPolicy` continua classificant l'estat.
- Les dues bases no participen en una única transacció distribuïda. La coherència completa requereix rebut immutable a WEB, finalització idempotent SIF i un *payment fence* que sobrevisqui a les dues transaccions. El backend encara no disposa d'aquest fence global; les PR #958/#972/#996 no estan integrades.
- La classe no envia SMTP, no expedeix cap factura ni rectificativa, no retorna una URL i no autoritza Redsys. El valor d'èxit intern de WEB no és, per ell mateix, un GO de UC-020b.

## Estat de proves

PHP 8.4.24 CLI: **41/41 PASS** del runner WEB FakePDO, `php -l` dels dos serveis i runner **3 PASS**. Les deu bateries anteriors de la branca continuen **273/273 PASS**; el tall local total és **314/314 PASS, 0 FAIL**, **23/23 PHP lints PASS**. Els tres fitxers executables es compararan per SHA Git després de publicar.

**NO EXECUTAT:** MySQL 8/InnoDB amb dues connexions, índexs DDL creats al hosting, grants per la taula de rebuts, actor/CSRF/HMAC, webhook/portal, concurrència de dos processos reals, bloqueig d'intents en #996, falsos positius/negatius SMTP, pagaments, factura/QR, proves de privacitat amb documents reals o E2E. Les verificacions d'entorn són expressament ajornades.

**NO ACTIU:** cap endpoint nou connecta el writer, no s'han executat migrations, ni s'ha reobert el P05 503. Per declarar UC implementada falten productor real d'expedient/evidència, decisió de preus/rols, consumidor d'oferta/reconfirmació, payment fence provat, integració dels fronts compartits i proves coordinades.
