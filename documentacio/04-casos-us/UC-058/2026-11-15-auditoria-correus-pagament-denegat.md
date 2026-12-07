# UC-058 · Pagament TPV denegat: auditoria de l'enviament (15/11/2026)

## Petició i decisió vigent

La responsable vol que un pagament **realment denegat pel banc** provoqui l'avís per correu com al circuit original. Ja està acordat a `DEC-UC058-LEGACY-SMTP-I-AVISOS-2026-11-10-01`; aquesta revisió no canvia l'acord ni implica cap autorització automàtica d'SMTP, desplegament o PROD.

La referència `codi-drive/pay-prisma-cat-canvis-verifactu/doit.php` mostra els correus originals al comprador, a Gestió i a Resguard. El callback SIF nou, en canvi, guarda el KO signat com `redsys_notifications.STATUS='ERROR'` sense `CHARGE` ni factura i **no envia SMTP** dins de la transacció bancària.

## Diagnosi del codi de main

- `CourseLegacyNoticeOutboxPlanner` prepara `COURSE_TPV_DENEGAT_COMPRADOR`, `COURSE_TPV_DENEGAT_GESTIO` i `COURSE_TPV_DENEGAT_RESGUARD` per a `SOURCE_TYPE='CURS'`. Cal signatura, intent congelat, import coherent, absència de CHARGE i tall temporal.
- `comvive-course-legacy-notice-plan.php` és **INSPECT** per defecte. Només encola si s'activa expressament `SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED=1`. No és un enviament SMTP.
- `comvive-course-legacy-notice-mail.php` necessita el seu **cron privat**, `SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED=1`, `SIF_NOTIFICATION_SMTP_ENABLED=1`, cutoff vàlid i destinatari QA. A DEV tots els destinataris originals es redirigeixen a `SIF_DEV_SMTP_TEST_RECIPIENT`.
- Amb aquests dos processos sense executar/configurar, la denegació queda a `redsys_notifications`, **però no hi ha garantia de correu**. L'estat `SENT` de l'outbox és imprescindible per afirmar que l'SMTP va acceptar el missatge; el lliurament final a la bústia es comprova també a QA.
- Ni PACK, ni GRUP, ni REGAL tenen els tres missatges de denegació equivalents dins d'aquest planificador CURS. PRE/PROD no estan autoritzats pel cron DEV-only.

**Defecte de classificació detectat:** el planificador acceptava genèricament tot `RESPONSE_CODE >= 100`, inclosos resultats transitoris `9997–9999` o 3DS `8210/8220`. La candidata restringeix tant l'encolament com la **revalidació immediata anterior a SMTP** als rebutjos terminals coneguts `0101–0299`, `9754` i `9915`. Aquesta regla prové del contracte de refusos finals ja delimitat a la PR #1774; no incorpora la seva funció de reintents de cobrament.

## Decisió final: worker independent per a CURS, PACK i GRUP — PR #1801

La responsable ha substituït la proposta postcallback: **no fer SMTP des de PHP-FPM**, ni tan sols amb `fastcgi_finish_request()`. El callback Redsys torna al codi canònic original de `main` i **no s'ha de modificar per enviar correus**.

El nou `sif/scripts/comvive-postpayment-denied-mail.php` té les dues etapes en una única tasca CLI: `RedsysDeniedPaymentNoticePlanner` reconcilia els intents bancaris definitius signats i persisteix tres avisos per `DS_ORDER`; després, el consumidor `PrivatePaymentNotificationWorker` reclama exclusivament els nou templates de denegació i registra l'acceptació SMTP. Les dues etapes tenen flags separats. Les notificacions CURS ja encolades amb les claus antigues es **reutilitzen**, mai es reemeten. El worker existent `comvive-course-legacy-notice-mail.php` queda acotat als avisos positius de CURS.

| Cas original | Correu intern Gestió | Correu destinatari | Resguard | Complement |
| --- | --- | --- | --- | --- |
| CURS KO | `gestio@prisma.cat` | `inscription.CORREU` congelat | `resguard.gestio@formacio.prisma.cat` | Sense factura |
| PACK KO | `gestio@prisma.cat` | comprador validat en `items[].inscription.CORREU` | mateixa bústia Resguard | Sense factura |
| GRUP KO | `gestio@prisma.cat` | `responsible.CORREU` congelat | mateixa bústia Resguard | No enviar a tots els membres |

L'evidència signada exigeix `redsys_signed_callback_evidence.STATUS='CAPTURED'`, signatura i imports/ordre/terminal coincidents, sense `payment_transaction`, sense vincle fiscal de CURS i sense feina bancària pendent; no comptar `9998/9999`, 3DS intermedi o HTTP 503 com a denegació. El productor i el consumidor tornen a comprovar la prova bancària.

### Revisió dels correus POSITIUS originals — bretxes identificades

En els tres fitxers originals `original/web/realitzaPagamentAutomatic.php`, `realitzaPagamentPackAutomatic.php` i `realitzaPagamentGrupAutomatic.php`, el resultat **acceptat** enviava correu a Gestió, al comprador (o responsable) i al resguard. CURS també en comunicava un a Suport. Si una inscripció morosa quedava del tot liquidada, s'enviava un altre avís a `secretaria@prisma.cat`.

En el SIF actual, `comvive-postpayment-course-mail.php` genera la confirmació fiscal CURS i `CourseLegacyNoticePolicy` defineix els missatges interns CURS a Gestió/Suport i el condicional de Secretaria. `comvive-postpayment-receipt-mail.php` gestiona el comprador/responsable i la còpia Resguard per PACK/GRUP. **No s'ha acreditat en aquesta revisió un productor positiu equivalent per als correus interns a Gestió de PACK/GRUP ni l'avís de morositat liquidada d'aquests dos tipus**. S'han de revisar i recuperar en un increment específic del circuit positiu, sense tocar ara les plantilles de correu aprovades ni duplicar el rebut ni adjuntar PDFs a destinataris no fiscals. No declarar paritat positiva completa fins a aquesta validació.

El codi original de PACK conté diversos missatges de depuració de prova; no s'han de recuperar. Les instruccions de transferència i els enllaços de pagament dels correus KO originals no s'han copiat literalment perquè els IBAN, permisos i URL actuals han de ser verificats abans de poder-se mostrar en el nou circuit. Es conserva el curs/pack/grup, import, comanda, codi de denegació i contacte de suport informàtic.

### Configuració del nou worker a Comvive — NO activada

Comanda privada CLI proposada, amb execució **cada minut** després de validar la cadència disponible:

```bash
php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-postpayment-denied-mail.php > /dev/null
```

És una sola tasca per als tres tipus, no tres crons ni un cron per destinatari. En DEV, abans de permetre l'encolament:
- `SIF_ENV=development`, base `sif_dev`; posar una data de tall fiable a `SIF_COURSE_LEGACY_NOTICES_START_AT` després de les fonts originals, sense reactivar històrics ja comunicats
- `SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_DEV_ENABLED=1` per desar les notificacions (per defecte només inspecciona)
- `SIF_PAYMENT_DENIED_NOTICE_SMTP_DEV_ENABLED=1`, `SIF_NOTIFICATION_SMTP_ENABLED=1` i `SIF_DEV_SMTP_TEST_RECIPIENT` vàlid per habilitar SMTP real **només a QA**
- Perfil actiu únic `web_dev.params.autentificacioPagament` i política `WEB_DEV_SMTP_MODE` compatible; no revelar credencials ni eliminar els intents Redsys

La falta de flag, perfil, cron o banc signat **no s'ha d'informar com a correu enviat**. `SENT` a outbox significa ACK SMTP, però cal verificar també la recepció a QA. Davant `SENDING` ambigu no es repeteix automàticament. A PRE/PROD el cron DEV-only es bloqueja.

**Proves definides i pendents d'execució al checkout real:** `run-uc058-denied-payment-policy-no-db.php`, `run-uc058-denied-worker-contract-no-db.php`, `run-uc058-implementation-offline.php`, PHP lint, builder manifest, MySQL8, callbacks signats CURS/PACK/GRUP, una reentrada idempotent, monitor Comvive i correus a QA. La PR #1801 continua DRAFT/NO-GO de desplegament.

## Verificació read-only a `sif_dev`

```sql
SELECT i.DS_ORDER, i.SOURCE_TYPE, n.RESPONSE_CODE,
       n.STATUS AS ESTAT_REDSYS, n.SIGNATURE_VALID,
       o.TEMPLATE_CODE, o.STATUS AS ESTAT_CORREU, o.CREATED_AT AS CREAT_CORREU
FROM redsys_payment_intent AS i
JOIN redsys_notifications AS n
  ON n.DS_ORDER = i.DS_ORDER AND BINARY n.DS_ORDER = BINARY i.DS_ORDER
LEFT JOIN notification_outbox AS o
  ON o.CORRELATION_ID = CONCAT('REDSYS|', i.DS_ORDER)
 AND o.TEMPLATE_CODE IN (
   'COURSE_TPV_DENEGAT_COMPRADOR','COURSE_TPV_DENEGAT_GESTIO','COURSE_TPV_DENEGAT_RESGUARD',
   'PACK_TPV_DENEGAT_COMPRADOR','PACK_TPV_DENEGAT_GESTIO','PACK_TPV_DENEGAT_RESGUARD',
   'GROUP_TPV_DENEGAT_RESPONSABLE','GROUP_TPV_DENEGAT_GESTIO','GROUP_TPV_DENEGAT_RESGUARD'
 )
WHERE i.SOURCE_TYPE IN ('CURS','PACK','GRUP')
  AND n.STATUS = 'ERROR' AND n.SIGNATURE_VALID = 1
ORDER BY n.ID DESC, o.ID DESC LIMIT 30;
```

Interpretació: absència d'outbox → no preparat; `PENDING` → no enviat; `SENDING` → ambigu, conciliar sense repetir; `FAILED` → revisar abans de reintentar manualment; `SENT` → SMTP acceptat pel worker, no prova de recepció final. L'absència de files de Redsys signades no permet deduir una denegació de la pàgina KO del navegador.

## Activació de prova a Comvive (NO executada)

**Procediment vigent:** la secció «Configuració del nou worker a Comvive» d'aquest mateix dossier substitueix les instruccions antigues de dos crons CURS positius/negatius barrejats. No executar el planificador legacy com a emissor de denegacions: el worker `comvive-postpayment-denied-mail.php` n'és l'únic propietari. Abans d'activar l'SMTP QA, registrar el cutoff original, fer preflight del perfil i verificar la segregació de codis entre els workers.

## 16/11/2026 — Reparació de la plantilla original i redirecció QA

Després de provar el worker negatiu, la responsable ha detectat una regressió de presentació: els correus CURS i PACK/GRUP no tenien el disseny de l'original, s'ometia la **firma corporativa completa** i el correu CURS mostrava el rol «· COMPRADOR» a l'assumpte. La capçalera DEV de l'SMTP tampoc coincidia amb el format aprovat.

En la branca de correcció, `CourseLegacyNoticeComposer` i `RedsysDeniedPaymentNoticeComposer` utilitzen `OriginalPaymentMailTemplate::denied()`, que reaprofita la mateixa composició HTML i la mateixa firma que els correus positius de PrisMa: Departament de Formació, entitat, telèfons, web, cinc icones socials i nota RGPD/LOPD. Recupera la salutació, l'avís original de targeta denegada, el requadre amb l'operació, les alternatives de pagament, la indicació de pagament segur, la conservació del justificant i el comiat.

**Assumpte del comprador o responsable i Resguard:** `Pagament denegat - <codi> - <ordre>`, sense etiquetes tècniques de destinatari. **Gestió:** `Pagament TPV Denegat: <codi> | <ordre>`. En DEV, amb `SIF_DEV_SMTP_TEST_RECIPIENT` autoritzat, el correu comença dins del body per `Prova DEV · destinatari original previst: <email>`; el transport conserva `[DEV]` a l'assumpte, no envia a l'alumne real i no canvia la capçalera dels altres tipus de correu.

La data/hora de la prova només surt si procedeix dels paràmetres de notificació Redsys verificats per hash i comanda. No copiar els URL AES antics, IBAN històrics ni compromisos de temps de comprovació de transferències sense autoritat actual; s'ofereix instrucció per obtenir un enllaç de pagament vigent i dades de transferència a Secretaria. **Aquesta és una equivalència visual i funcional en els camps verificables, no una còpia literal dels tokens o números de compte obsolets.**

Regressions incorporades: `run-uc058-denied-original-mail-no-db.php`, `run-uc058-course-legacy-notice-composer-no-db.php` i `run-uc058-denied-worker-contract-no-db.php`, incloses al gate `run-uc058-implementation-offline.php`. Proves al servidor, entrega SMTP, desplegament FTP i acceptació visual a un client de correu **PENDENTS**. [Decisió](../../../00-control/01-governanca/DEC-UC058-CORREU-DENEGAT-PARITAT-ORIGINAL-2026-11-16-01.md).

## 16/11/2026 — Complement original aprovat: IBAN i enllaç real de reintent

La responsable ha revocat expressament la limitació anterior: l'assumpte no pot contenir exemples sintètics; s'ha de construir de les dades comercials originals congelades, amb el patró `Pagament denegat - <CURS real> - <DS_ORDER>` (CURS/GRUP). El `$codiCurs` del procés PACK original no estava inicialitzat; no es fabrica cap identificador en substitució.

La secció de transferència es recupera directament de les plantilles PAY existents `private/checkout-release/templates/dades/pagaments/missatgeTextManeresPagar{,2}.php`: **dos IBAN originals, noms dels beneficiaris, codi/mes o IDPAG del concepte i avís sobre la coincidència del beneficiari**. No crear una còpia divergents dels IBAN dins el servei SIF.

La URL per reprendre el pagament no és una recomanació textual: `RedsysDeniedPaymentRetryLink` en reconstrueix una després de validar la titularitat, saldo i revocacions a SIF i WEB, amb `keyEncriptar` original vigent. CURS: `https://pay-dev.prisma.cat/pagament/#<token AES/HMAC>`; PACK i GRUP: `https://pay-dev.prisma.cat/pagaments/#gp2.<token amb caducitat>`, utilitzant les classes actuals del checkout. Es reutilitza la mateixa URL dins el lot de correus d'una ordre i es manté estable en la doble comprovació pre/post claim; no es registra el token en DB ni logs.

**Limitacions de prova:** els comptes són literalment els de les plantilles originals; no s'ha confirmat la vigència bancària en aquesta revisió. Cap execució real del browser PAY-DEV, PDO MySQL8/SMTP o crons s'ha acreditat. [Decisió i abast](../../../00-control/01-governanca/DEC-UC058-KO-ASSUMPTE-IBANS-REINTENT-2026-11-16-02.md).

## Criteri de tancament

- Un refús bancari final i signat de CURS, PACK o GRUP, sense CHARGE/factura: tres avisos únics per DS_ORDER (comprador o responsable, Gestió i Resguard), QA `SENT` i prova de recepció.
- Un callback repetit o execució repetida del cron: cap duplicació.
- Resposta intermèdia `9998/9999`, resultat ambigu, signatura invàlida o comanda sense custòdia: cap correu «denegat».
- CURS/PACK/GRUP: **implementat en candidata, encara no validat amb MySQL8, Redsys i SMTP.** REGAL no forma part de l'abast.
- Sense resultat del hosting (flags, cron i SMTP) no es pot afirmar **ENVIAT**; la candidata no acredita l'activació ni l'E2E.

## Proves i estat

`sif/tests/run-uc058-course-legacy-notice-policy-no-db.php` i `run-uc058-course-legacy-notice-composer-no-db.php` contenen regressions de classificació. **Execució PHP nativa del HEAD, MySQL8, SMTP, FTP i E2E no acreditats en aquesta auditoria.** `original/` i `codi-drive/` romanen immutables.
