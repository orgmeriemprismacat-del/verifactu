# DEC-INTRA-FAC036-DEMO-FINAL-2026-12-28-01 · Repàs final imprescindible de factura manual

**Data:** 28/12/2026. **Decisió:** correcció de bloquejos de la demo del 29/12, sense ampliar abast fiscal, sense DDL ni flags. Manté el mode transitori, prioritzant els recorreguts ordinaris dels acords previs FAC-036, UC023, [OTP](DEC-INTRA-FAC036-PAY-INVITACIO-OTP-2026-12-28-01.md) i cron de correu manual.

## Causes comprovades i decisió

- FAC-012: en el cobrament posterior independent, el validor de format canònic rebutjava entrades habituals (30 o 30,5). Normalitzar només l'entrada humana fins a dos decimals, sense arrodonir ni acceptar formats ambigus, i preservar la validació estricta de les dades SIF, imports positius i límit del saldo. Mateix control per transferència i nova invitació TPV.
- FAC-010/011/012: l'acció de copiar invitació independent depenia de Clipboard i no oferia alternativa fiable. Mateix fallback de còpia manual de l'enllaç original complet (sense regenerar-lo ni substituir-lo amb la URL posterior) que CURS.
- FAC-008: la pantalla de resultat de rectificativa no tenia la mateixa consulta d'estat del document que la resta d'emissions. Incorporar lectura d'estat amb poll acotat i actualització manual: només sobre resultat ja emès, vinculat a actor, original, decisió i UUID rectificatiu a la sessió; PAY retorna el context acreditat i el resultat ha de coincidir exactament. Sense tornar a preparar, reservar, emetre, enviar correu o cobrar; ni reobrir l'ordre. No introduir endpoint PAY nou ni canviar ACL/CSRF. La sessió de lectura caduca als 30 minuts.
- FAC-036: regressió de contracte de prova encara esperava l'antiga crida sense import de firstOperationReview; adaptar l'assert al contracte vigent, no relaxar validació de TPV ni notificacions tardanes.

## Validació local

17 suites Node i 14 suites PHP WASM (sense BD), lint dels fitxers PHP i JS modificats: PASS. Inclou verificació del nou contracte, formats/imports rebutjats, fallada Clipboard, identitat exacta de resultat rectificatiu, aïllament actor i caducitat, TPV pendent/denegat/múltiple, invitació OTP, paritat i diagnòstic de cron. No s'han efectuat proves amb cobraments, correus reals ni emissió de factures a DEV. HTTP, MySQL, SMTP, TPV/OTP, PDF efectiu, acceptació visual, FTP i CI completa: NV.

## Desplegament i diagnòstic DEV

Fitxers de runtime INTRA d'aquesta correcció: `public/js/facturacio-crear-factura-manual.js`, `app/ManualWorkspaceRectificationSession.php`, `app/ajax/facturacio/facturaManual.php`. Desplegar-los conjuntament amb les dependències del main; conservar els canvis PAY de la invitació OTP i el cron vigent. No es requereixen migracions noves.

L'informe DEV facilitat `correus-factures-manuals-last.json` (21:11 UTC) indica BLOCKED / MANUAL_SMTP_SETUP_FAILED / worker_result null. El literal genèric no existeix al launcher vigent de main: distingir un cron/fitxer antic o informe obsolet d'un problema de configuració (composer/PHPMailer, connexió WEB, perfil SMTP, TLS, transport). Desplegar/coherència de `sif/scripts/cron/correus-factures-manuals.php` i `sif/scripts/comvive-manual-invoice-mail.php`, serveis privats i dependències, i revisar un informe nou amb el codi específic, sense tornar a emetre ni modificar a mà l'outbox. No es pot acreditar l'enviament en absència d'ACK SMTP real.

Comprovar recorreguts ordinaris CURS/PACK/GRUP/USOC, independent, pagada/pendent, fraccions, posterior, rectificativa, vista/descàrrega PDF i notificació. Continuen ajornades combinacions multifiscals excepcionals, particions incompatibles complexes i regularització de diners històrics ja consumits. No canviar criteris econòmics per evitar una revisió fiscal real.
