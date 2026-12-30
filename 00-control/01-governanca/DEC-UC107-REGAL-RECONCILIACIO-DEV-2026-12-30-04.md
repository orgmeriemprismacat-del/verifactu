# DEC-UC107-REGAL-RECONCILIACIO-DEV-2026-12-30-04

Data: 2026-12-30. Estat: correcció candidata de codi; acceptació HTTP/MySQL DEV pendent.

## Evidència i decisió

La consulta compartida de REGAL comparava codis textuals entre params, curs i informacio sense una col·lació comuna; a DEV el catàleg retornava MySQL 1267. Fixar explícitament utf8mb4_unicode_ci als operands textuals (mateix criteri a la còpia privada PAY), sense alterar DDL o dades. Els paràmetres vigents comparen data i hora completes.

La clau legacy activa compartida pot ser curta (vegeu l'acord de paritat UC020B). Per a REGAL mantenir GCM v2, separació de propòsit, clau única de params vigent i DB real verificada. La compatibilitat de clau curta està limitada a development/web_dev sense activació fiscal, OTP, recuperació, revocació ni cutover REGAL; no s'aplica al CBC antic ni a PRE/PROD. HKDF separa el domini, però no augmenta l'entropia de la clau original: aquesta compatibilitat no és qualificació de seguretat de producció. Preflight dels dos propòsits abans de reservar. El worker de pagament denegat usa el mateix codec i conserva les precondicions sobre pagament i intent signat.

Per a UC107 CURS/USOC, només el procés que ha creat un STARTED nou i que encara no ha iniciat cap SMTP ni transacció de matrícula pot retirar-lo sota el mutex acadèmic, amb proves de DB real, absència de matrícula, d'un altre rebut actiu i de token. Conservar el registre UC106 i l'IDPAG reservat; mai reciclar-lo. Un error posterior, reintent antic o efecte incert continua requerint conciliació. Retornar CURS_REQUEST_RETIRED quan correspongui.

## Desplegament i proves

Pujar els fitxers modificats de web/app i web/public/ajax a WEB DEV; a PAY DEV sincronitzar els fitxers de sif/private/checkout-release al directori privat configurat i el manifest, i sif/src/Service/RedsysDeniedPaymentRetryLink.php. No cal DDL, canvi de flag ni reiniciar seqüències. No pujar tests, documentació o SQL al document root.

PHP 8.3 WASM: sintaxi dels 17 fitxers PHP de runtime i test de regressió uc107_regal_recovery_20261230.php PASS (criptografia de fixture i contractes de paritat/manifest). No DB, SMTP o TPV real. Revalidar a DEV el catàleg REGAL i enllaços nous de pagament/confirmació, els reintents CURS/USOC preefecte, CURS/PACK/GRUP/TALLER/USOC i l'absència de duplicats. Les files històriques existents no han estat modificades: requereixen correlació privada UC106/107, correu i PAY, segons web/database/diagnostics/UC107_DEV_PAYMENT_LINK_RECONCILE.sql; no inferir absència de correu a partir d'una data, estat o excepció genèrica.
