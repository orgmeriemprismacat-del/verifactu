# DEC-DEV-MAIL-REDIRECT-2026-10-26-01 · DEV operatiu amb correu redirigit

**Estat:** ACORDADA EXPRESSAMENT per Meriem el 26/10/2026; reafirmació de l'acord operatiu anterior del 14/10, no una política pendent d'aprovació.

**Origen verificable:** en la continuació UC-049, després de preguntar per què estaven bloquejades la previsualització i l'SMTP, la responsable indica: «jo prefereixo que no estigui bloquejat i que el correu on s'enviin els missatges en dev siguin en el meu i ja esta i això ja ho haviem parlat».

## Regla aprovada

DEV ha de permetre provar les funcionalitats implementades i fer enviaments SMTP reals, redirigits exclusivament a la bústia personal de proves de Meriem. No enviar a alumnes, empreses ni altres destinataris originals, incloses còpies. La bústia es conserva a la configuració privada del hosting, no es publica al codi ni s'accepta des del navegador.

- PAY/SIF reutilitza `SIF_DEV_SMTP_TEST_RECIPIENT` i el transport existent. Amb `SIF_ENV=development` i una adreça de proves vàlida, la càrrega de configuració habilita l'SMTP de notificacions sense exigir un segon opt-in genèric. Un valor antic `SIF_NOTIFICATION_SMTP_ENABLED=0` no manté DEV bloquejat.
- El worker privat de notificacions fa enviament real redirigit per defecte a DEV. `--dry-run` continua sent una ordre explícita de no enviar. Les ordres de reintent i conciliació no es transformen en enviaments.
- La previsualització UC-049 està disponible a DEV sense requerir `SIF_UC049_PREVIEW_ENABLED=1`. Continua autenticada, amb rols i auditoria: desbloquejar DEV no vol dir fer públics els documents.
- WEB conserva el mecanisme existent `WEB_DEV_SMTP_MODE=redirect` i `WEB_DEV_SMTP_TEST_RECIPIENT` per a la mateixa bústia privada. No es crea un transport paral·lel ni es reimplementa la WEB dins SIF.
- Si falta l'adreça de proves o és invàlida, no hi ha fallback al destinatari original. És un error de configuració que s'ha de corregir, no una aprovació funcional pendent.
- TEST automatitzat, PRE i PROD mantenen els seus controls. Aquesta instrucció no autoritza cobraments Redsys, enviaments AEAT, supressió d'integritat fiscal ni un desplegament productiu.

## Relació amb decisions i documentació anteriors

**SUPERADA PARCIALMENT** la regla provisional dels dossiers UC-049 que exigia mantenir PREVIEW/SMTP sempre OFF també a DEV. Per a DEV, el criteri passa a ser funcionalitat disponible i SMTP real amb redirecció obligatòria. No es confon una funcionalitat encara no implementada amb una de bloquejada per un flag.

La comprovació del destinatari fiscal en producció, la integritat documental, l'autenticació i la idempotència es mantenen. No cal demanar una nova aprovació humana per cada correu de prova.

## Traçabilitat i lliurament

Implementació en la PR #1188: `sif/config/load-runtime-secrets.php`, `sif/scripts/run-payment-notifications.php` i `sif/public/api/notifications/uc049-preview.php`; regressions natives sense xarxa. Els workers existents que carreguen `config/sif.php` reutilitzen la configuració SMTP de DEV; el transport redirigit preexistent no se substitueix.

**Estats separats:** acord registrat en branca; modificació i proves de codi en aquesta PR. No equival a configuració aplicada al hosting, merge, desplegament ni missatge enviat. No s'ha canviat cap credencial SMTP ni destinatari productiu.
