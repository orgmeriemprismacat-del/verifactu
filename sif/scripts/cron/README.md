# Crons de Comvive amb noms clars

## Estructura canònica de Comvive (2027-01-01)

Totes les rutes següents són relatives a `htdocs/scripts/cron/`. Els àlies plans anteriors es mantenen com a compatibilitat (no programar ambdós); els motors originals, flags, locks i cues segueixen intactes. Les rutes planes citades als apartats històrics continuen sent vàlides, però les noves tasques han d'emprar aquestes subcarpetes. No tocar els processos privats de migració en curs.

| Ruta | Ritme proposat / límit |
| --- | --- |
| `pagaments/pagaments-redsys-processar-cua.php` | 1 min, només amb autorització |
| `factures/factures-generar-pdf.php` | 1 min, només amb autorització |
| `factures/correus-factures-manuals.php` | 1 min, només amb autorització |
| `correus/correus-confirmacio-pagament-curs.php` | 1 min, només amb autorització |
| `correus/correus-confirmacio-pagament-regal.php` | 1 min, només amb autorització |
| `correus/correus-resguards-pack-grup.php` | 1 min, només amb autorització |
| `correus/correus-pagaments-denegats.php` | 5 min, només amb autorització |
| `correus/avisos-interns-curs-preparar-cua.php` | 1 min, només amb autorització |
| `correus/correus-avisos-interns-curs.php` | 1 min, només amb autorització |
| `correus/correus-descomptes-documentals.php` | 1 min, només amb autorització |
| `correus/correus-validacions-usoc.php` | 1 min, només amb autorització |
| `correus/correus-docent-novell.php` | 1 min, només amb autorització |
| `devolucions/devolucions-conciliar-cobraments.php` | Candidat; mantenir pausat |
| `devolucions/devolucions-conciliar-principal-regal.php` | Candidat; mantenir pausat |
| `devolucions/devolucions-acreditar-titularitat.php` | Candidat; mantenir pausat |
| `devolucions/devolucions-preparar-titularitat.php` | Candidat; mantenir pausat |
| `devolucions/devolucions-publicar-peticions.php` | Candidat; mantenir pausat |
| `supervisio/alertes-errors-workers.php` | 5 min, només amb autorització |
| `aeat/factures-enviar-registres-aeat.php` | Pausat en transitori; LOT20 exclusiu DEV |
| `aeat/factures-enviar-registres-aeat-lot20.php` | Pausat en transitori; LOT20 exclusiu DEV |
| `aeat/correus-incidencies-aeat.php` | Pausat en transitori; LOT20 exclusiu DEV |
| `proves/factures-manuals-preflight.php` | Puntual DEV |
| `proves/factures-manuals-qa-pura.php` | Puntual DEV |

**Ordre FTP:** primer `src/Service/CronLogFileNamer.php` i `scripts/comvive-postpayment-receipt-mail.php`, després les noves subcarpetes; canvi de ruta de la mateixa tasca només després de comprovar els fitxers complets. REGAL continua limitat al seu àlies exacte, pla o dins `correus/`. No activar flags ni crons, no esborrar els plans antics.

**Informes:** les rutes noves i planes compatibles comparteixen el mateix nom base a `private/logs/`, inclosos els variants Redsys `-preflight-last.json` i `-run-last.json`. El supervisor manté `cron-worker-alert-last.json`. FAC044 conserva els seus informes privats de titularitat/publicació, conciliació i cursors amb els noms i custòdia del motor original, sense crear informes nous ni moure els històrics. No modificar els monitors, el cutoff o els flags per fer el canvi de ruta. Els crons FAC044 continuen pendents de validació i autorització; les tasques AEAT i els diagnòstics continuen pausats.

Aquesta carpeta conté **àlies llegibles**, no workers duplicats. Els fitxers s'han de desplegar a `htdocs/scripts/cron/` (privat, fora de `htdocs/public/`). Vuit àlies invoquen el llançador antic sense canvis. Quatre àlies (descomptes, USOC, docent novell i PDF) invoquen un **nou llançador `comvive-batch-*.php`**, que executa un **nou motor `*-batch.php`** sense tocar l'antic. Els flags, controls de CLI, idempotència i **format dels informes JSON** es mantenen; quan s'executa el nom llegible, el fitxer JSON també té aquest nom, sense sobreescriure el log antic.

## Catàleg de treballs

| Fitxer nou (dins de `cron/`) | Què fa | Llançador que executa (dins de `scripts/`) | Abast i ritme |
| --- | --- | --- | --- |
| `pagaments-redsys-processar-cua.php` | Processa cobraments Redsys confirmats i reintents vençuts | `comvive-redsys-queue-cron.php` | DEV; per defecte PREFLIGHT; 10 per execució |
| `devolucions-conciliar-principal-regal.php` | Preautoritza principal íntegre del comprador REGAL i concilia rebuts externs parcials o íntegres; dret no utilitzat i rectificativa acreditada | `reconcile-fac044-gift-principal.php --cron` | DEV; gates FAC044 i fence existents, fins a 100 candidats; OFF, no programat |
| `aeat/factures-enviar-registres-aeat-lot20.php` | Nova prova AEAT TEST: **20 registres dins una sola petició SOAP**. Worker nou, separat i OFF per defecte | `comvive-aeat-batch20.php` | Només DEV amb dos flags, no validar a PROD |
| `aeat/factures-enviar-registres-aeat.php` | Envia els registres fiscals a l'AEAT segons l'entorn | `comvive-postpayment-aeat-worker.php` | DEV/TEST/PRE/PROD amb autorització; 1 per crida |
| `factures-generar-pdf.php` | Genera PDF de factures amb QR i custòdia immutable | `comvive-batch-postpayment-pdf.php` | DEV; fins a 10 per execució |
| `correus-confirmacio-pagament-curs.php` | Confirmació fiscal de pagament CURS | `comvive-postpayment-course-mail.php` | DEV QA; fins a 20 |
| `correus-confirmacio-pagament-regal.php` | Targeta privada i confirmació de compra REGAL | `comvive-postpayment-receipt-mail.php` (scope REGAL separat) | DEV QA/PRE/PROD autoritzat; fins a 20 |
| `correus-resguards-pack-grup.php` | Resguards i avisos de PACK/GRUP | `comvive-postpayment-receipt-mail.php` | DEV QA; fins a 20 |
| `correus-pagaments-denegats.php` | Prepara i envia avisos Redsys denegats | `comvive-postpayment-denied-mail.php` | DEV QA; fins a 20 |
| `avisos-interns-curs-preparar-cua.php` | Prepara avisos interns CURS; no envia correus | `comvive-course-legacy-notice-plan.php` | DEV; INSPECT per defecte |
| `correus-avisos-interns-curs.php` | Envia avisos interns CURS acceptats | `comvive-course-legacy-notice-mail.php` | DEV QA; fins a 20 |
| `correus-descomptes-documentals.php` | Correus de validació i preus de descomptes documentals | `comvive-batch-discount-evidence-notices.php` | DEV QA; fins a 20 |
| `correus-validacions-usoc.php` | Correus de resolució USOC a alumne i Secretaria | `comvive-batch-usoc-secretary-notifications.php` | DEV QA; fins a 20 |
| `correus-docent-novell.php` | Correus de promoció docent novell | `comvive-batch-novice-secretary-notifications.php` | DEV QA; fins a 20 |
| `aeat/correus-incidencies-aeat.php` | Correus d'incidències i resolucions AEAT | `comvive-aeat-incident-mail.php` | DEV/PRE/PROD amb autorització; en lots |

## JSON privat amb el nom del cron

Quan Comvive executa l'àlies exacte, a `htdocs/scripts/cron/`, `htdocs/scripts/cron/aeat/` o `htdocs/scripts/cron/proves/` segons el catàleg, es grava `htdocs/private/logs/<nom>-last.json`, amb el mateix esquema, registre de fase i proteccions que tenia el llançador anterior. Si s'executa directament el fitxer antic `htdocs/scripts/comvive-*.php`, es continua utilitzant el seu JSON antic. No s'hi migra, esborra ni copia informació històrica. Aquest canvi no activa cap cron, SMTP, PDF ni enviament AEAT.

| Cron amb nom llegible | JSON privat resultant |
| --- | --- |
| `factures-generar-pdf.php` | `factures-generar-pdf-last.json` |
| `correus-descomptes-documentals.php` | `correus-descomptes-documentals-last.json` |
| `correus-validacions-usoc.php` | `correus-validacions-usoc-last.json` |
| `correus-docent-novell.php` | `correus-docent-novell-last.json` |
| `aeat/factures-enviar-registres-aeat-lot20.php` | `factures-enviar-registres-aeat-lot20-last.json` |
| `aeat/factures-enviar-registres-aeat.php` | `factures-enviar-registres-aeat-last.json` (DEV i TEST/PRE/PROD) |
| `correus-confirmacio-pagament-curs.php` | `correus-confirmacio-pagament-curs-last.json` |
| `correus-resguards-pack-grup.php` | `correus-resguards-pack-grup-last.json` |
| `correus-confirmacio-pagament-regal.php` | `correus-confirmacio-pagament-regal-last.json` |
| `correus-pagaments-denegats.php` | `correus-pagaments-denegats-last.json` |
| `avisos-interns-curs-preparar-cua.php` | `avisos-interns-curs-preparar-cua-last.json` |
| `correus-avisos-interns-curs.php` | `correus-avisos-interns-curs-last.json` |
| `aeat/correus-incidencies-aeat.php` | `correus-incidencies-aeat-last.json` |
| `pagaments-redsys-processar-cua.php` | `pagaments-redsys-processar-cua-preflight-last.json` en mode PREFLIGHT o `pagaments-redsys-processar-cua-run-last.json` en mode RUN |

Per Redsys es mantenen dos noms diferents, perquè PREFLIGHT és una inspecció sense cobrament i RUN és el processament real. No s'han de sobreescriure mútuament. El nom nou només s'activa si la tasca executa efectivament el fitxer exacte de la carpeta autoritzada del catàleg. No s'accepten paths arbitraris ni àlies amb enllaços simbòlics per escollir el nom del fitxer; en qualsevol altre cas es conserva l'antic.

## Canviar el nom al panell Comvive, sense duplicar tasques

1. Pujar per FTP la nova carpeta `cron/` a `htdocs/scripts/cron/` **i també** els quatre `comvive-batch-*.php` i quatre motors `*-batch.php` a `htdocs/scripts/`. Per obtenir els JSON amb noms llegibles, desplegar **junts** `src/Service/CronLogFileNamer.php` i les actualitzacions dels quatre registradors (`PostPaymentCronResultRecorder.php`, `AeatComviveWorkerResultRecorder.php`, `RedsysPreflightResultRecorder.php` i `RedsysQueueCronRunRecorder.php`), inclosos al manifest PAY. Mantenir a `htdocs/scripts/` tots els fitxers antics originals sense sobreescriure'ls.
2. **Editar la mateixa tasca existent** a Comvive i substituir només el fitxer seleccionat, passant d'`htdocs/scripts/comvive-...php` a `htdocs/scripts/cron/<nom-nou>.php`. Mantenir la seva freqüència i configuració actual.
3. No crear una segona tasca amb el nom nou si l'antiga ja està activa. Comprovar que queda **una única tasca per funció**. La idempotència ajuda a evitar duplicats, però no justifica executar dos crons per la mateixa cua.
4. Consultar el **JSON nou amb el mateix nom base que el cron** a `htdocs/private/logs/`. El JSON històric no es renomena ni se sobreescriu en canviar a la ruta llegible. Si un cron consta desactivat pels seus flags, el nom nou **no l'activa**.

**Si es vol tornar al funcionament antic**, tornar a seleccionar la ruta original `htdocs/scripts/comvive-*.php` en la mateixa tasca, sense reactivar-la en paral·lel. Les cues i els lliuraments ja confirmats no es reinicien; la idempotència és compartida.

**Els fitxers nous no s'executen automàticament per existir al servidor.** La PR #1904 deixa els dos noms disponibles però no canvia cap tasca al panell, cap flag, cap dada de BD ni cap enviament SMTP/AEAT real.

### Scripts que no s'han de confondre amb crons habituals

Els fitxers `*-preflight.php`, `*-inspect.php`, `*-diagnose.php`, `*-recovery.php` i altres `inspect-*.php` són utilitats puntuals de comprovació/recuperació: no afegir-les com a tasques periòdiques sense un procediment aprovat. Els `process-*.php` i `run-*.php` són els motors canònics; normalment Comvive ha de seleccionar el llançador corresponent, no el motor directament.

### Nou enviament AEAT en lot de 20: NO ACTIVAR ENCARA

La ruta `cron/aeat/factures-enviar-registres-aeat.php` conserva el worker d'**una sola factura**. La ruta **diferent** `cron/aeat/factures-enviar-registres-aeat-lot20.php` executa `comvive-aeat-batch20.php` → `run-aeat-batch20.php`. La capacitat és 20 si existeixen 20 registres elegibles. Amb menys elegibles envia el paquet parcial quan l'AEAT ho permet; si la resposta exigeix un temps superior a 60 segons no es promet una petició cada minut. [Procediment de preparació](../../../documentacio/07-operacio-i-desplegaments/AEAT-LOT20-DEV-2026-11-17.md). **No programar encara els dos cron en paral·lel.**


## Supervisor privat de fallades dels workers (candidat 18/11/2026)

Nou fitxer **independent**: `htdocs/scripts/cron/alertes-errors-workers.php`. No substitueix cap dels 13 crons existents, no envia factures ni correus d'alumnes i no toca les cues. Llegeix els JSON sanitaris *-last.json de `htdocs/private/logs/` (només els àlies llegibles d'aquesta carpeta), detecta `BLOCKED_OR_FAILED`/`FAILED`/`BATCH_REVIEW`/`REVIEW_REQUIRED`, revisió i errors dins de resultats, incidències Redsys, sortides invàlides i `STARTED` que dura massa. Els flags `*_DISABLED`, els modes `DRY_RUN` i `INSPECT_ONLY` no són errors.

Configuració privada a `htdocs/private/config/runtime-secrets.ini` (mai a GitHub):

```ini
SIF_WORKER_ALERT_ENABLED=0
SIF_WORKER_ALERT_TO=adreca-interna-de-qa@exemple.cat
SIF_WORKER_ALERT_COOLDOWN_MINUTES=360
SIF_WORKER_ALERT_STALE_MINUTES=20
; Afegir NOMÉS els crons realment programats i el seu marge en minuts:
; SIF_WORKER_ALERT_EXPECTED=factures-generar-pdf:30,correus-pagaments-denegats:30,pagaments-redsys-processar-cua-run:10
```

- Primer pujar per FTP `sif/src/Service/CronWorkerAlertMonitor.php` i `sif/scripts/cron/alertes-errors-workers.php`. En un Comvive nou, programar **només** el supervisor amb el fitxer `htdocs/scripts/cron/alertes-errors-workers.php`, per exemple cada **5 minuts**. No duplicar els crons de negoci. Quan l'SMTP i la bústia estiguin preparats, canviar `SIF_WORKER_ALERT_ENABLED=1`.
- El destinatari `SIF_WORKER_ALERT_TO` ha de ser una adreça interna de supervisió, no una adreça d'alumne. En DEV el transport només envia a aquesta bústia QA configurada privadament. Els missatges contenen **nom, moment, estat, codi i nom del JSON**, sense NIF, correus d'usuaris, DS_ORDER, XML AEAT, excepcions literals ni credencials.
- Reutilitza `SIF_SMTP_HOST/USERNAME/PASSWORD/FROM_EMAIL` **quan tots quatre estan configurats**; alternativament, en DEV/PRE llegeix només el perfil Secretaria de `web_dev/web_pre.params` `autentificacioSecretaria`. En PROD cal SMTP privat `SIF_SMTP_*`. Si falten credencials o l'SMTP falla, no es marca l'avís com enviat; es torna a provar al cron següent. Si la mateixa connexió/BD SMTP cau, **cap correu pot sortir** fins a recuperar-la: veure `cron-worker-alert-last.json` i la consola de Comvive.
- Els resultats privats són `cron-worker-alert-last.json`, `cron-worker-alert-state.json` i `cron-worker-alert.lock`. **Una única notificació agrupada** per execució, deduplicació per worker/codi i recordatori cada 6 hores mentre persisteixi. La recuperació neteja l'estat: si reapareix l'error, es torna a avisar. El missatge `SENT` significa acceptació SMTP, no lliurament final a la bústia.
- `SIF_WORKER_ALERT_EXPECTED` és opcional i només pot citar noms dels reports del catàleg sense `-last.json`. Quan s'hi declara un cron (i només llavors), l'absència o antiguitat del seu informe també genera un avís. Per Redsys, triar el sufix `-run` o `-preflight` segons el mode real. **No** declarar alhora els dos emissors AEAT si només n'hi ha un actiu.
- Les fallades dels workers sense JSON actualitzat no es poden observar per defecte; per això cal configurar `EXPECTED` dels crons actius. El supervisor no pot avisar per correu si **ell mateix no s'executa** o no funciona l'SMTP: per aquest cas, calen els avisos externs de Comvive. Sense accés al panell, no queda cap tasca programada ni cap SMTP verificat.

Prova offline sense BD ni SMTP: `php sif/tests/cron-worker-alert-monitor-no-db.php`. La presència de codi o proves no equival a desplegament/activació. Vegeu [decisió de supervisió](../../../00-control/01-governanca/DEC-SIF-CRON-ALERTA-WORKERS-2026-11-18-01.md).


### REGAL (UC-017, candidat #2032)
Àlies privat separat, reutilitza el llançador i worker canònics. GIFT_PAYMENT_CONFIRMED, GIFT_PAYMENT_RESGUARD i GIFT_CARD_RESEND (reenviament autoritzat, amb flag de recuperació separat). No activar encara. Requereix SIF_POSTPAYMENT_GIFT_SMTP_ENABLED=1, SIF_REDSYS_GIFT_CUTOVER_ENABLED=1, SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED=1, SIF_NOTIFICATION_SMTP_ENABLED=1, política QA DEV o PRE/PROD autoritzada. PROD exigeix SIF_NOTIFICATION_ALLOW_PRODUCTION=1, esquema factures i perfil original únic vigent de gestio.params/autentificacioPagament; el cron genèric no consumeix REGAL nou en PROD. En DEV destinatari QA; PRE destinataris originals només amb SIF_NOTIFICATION_ALLOW_PRODUCTION=1. Les proves de fitxers, render, SMTP i drets són prerequisits. Configurar una sola tasca REGAL (proposta cada 5 minuts, lot 20) després d'autorització; no programar paral·lelament el CLI genèric per a REGAL. Afegir a SIF_WORKER_ALERT_EXPECTED només si realment programat. Sense activació o enviament real.

**KO REGAL PROD:** preservar la política ja integrada a main, amb gates independents `SIF_GIFT_DENIED_NOTICE_ENQUEUE_PROD_ENABLED` i `SIF_GIFT_DENIED_NOTICE_SMTP_PROD_ENABLED`, cutoff i prova de recuperació separada. Vegeu [runbook KO](../../../documentacio/07-operacio-i-desplegaments/UC017-KO-REGAL-PROD-FLAGS-2026-12-08.md). El perfil OK productiu és estricte gestio; no ampliar la política KO ni reintroduir els flags antics. Lliurament fiscal separat #2039 queda sota política pròpia.


## Factura manual: supervisió i proves puntuals (24/12/2026)

- `htdocs/scripts/cron/correus-factures-manuals.php`: recurrent només quan autoritzat; informe `correus-factures-manuals-last.json`. Si queda programat, es pot incloure `correus-factures-manuals:15` a `SIF_WORKER_ALERT_EXPECTED`, amb marge segons la freqüència real.
- `htdocs/scripts/cron/proves/factures-manuals-preflight.php` i `htdocs/scripts/cron/proves/factures-manuals-qa-pura.php`: ubicació actual de les dues proves DEV. Executar puntualment, sense declarar-les com a freqüències esperades. El supervisor llegeix els informes `factures-manuals-preflight-last.json` i `factures-manuals-qa-pura-last.json` si existeixen.
- La QA pura carrega el runtime privat abans de validar `SIF_ENV`; manca de configuració o entorn no DEV bloquegen la prova. No crea connexions a BD, ni emet, ni envia correu. El preflight de només lectura conserva la seva política.
- Les tasques Comvive antigues que encara apuntin a `scripts/cron/factures-manuals-*.php` s'han d'editar (no duplicar) després de pujar els fitxers revisats. Cap flag, tasca o enviament s'activa per aquesta correcció.

Proves offline: `php sif/tests/cron-worker-alert-monitor-no-db.php`, `php sif/tests/run-cron-alias-report-names-no-db.php`, `php sif/tests/run-manual-pure-qa-bootstrap-no-db.php`. La validació de PHP natiu i del hosting és posterior al lliurament del codi.

## Reorganització AEAT — 24/12/2026

Els tres àlies fiscals es troben ara a `htdocs/scripts/cron/aeat/`. El manifest PAY declara les tres rutes noves i els àlies deleguen dos nivells enrere a `htdocs/scripts/`; es conserven els motors, els gates i els noms dels informes JSON privats. No s'ha de copiar el motor dins d'`aeat/` ni programar-lo per separat. Els noms antics de reports continuen reservats als llançadors directes i els àlies plans ja desplegats poden conservar el mateix nom de report mentre es reconcilia FTP.

**Mode transitori: els tres crons AEAT romanen pausats.** En revisar FTP i les tasques, editar la mateixa tasca pausada amb la ruta nova, mai crear-ne una de duplicada ni reactivar-la. No incloure-les a `SIF_WORKER_ALERT_EXPECTED` mentre estan pausades. No modificar els flags ni secrets. La reactivació fiscal i el backlog continuen pendents de #2119; LOT20 continua exclusiu DEV TEST, amb els mateixos gates. Deixar sense canvis les incidències fiscals, cues, hashes i logs privats.

## Incidència 4 — PRE/PROD transitori (2026-12-24)

Aquest apartat actualitza l'abast històric de les files anteriors. **Preparar fitxers no és autoritzar execució:** sense canviar cap flag, cap cron ni cap secret. Totes les rutes són relatives a `htdocs/scripts/cron/`; s'ha de mantenir una sola tasca per cua i domini. DEV continua amb QA. PRE usa exclusivament `sif_pre/web_pre/intra_pre`, PROD `factures/gestio/intranet_prisma`; PRE/PROD no redirigeixen al destinatari QA.

| Àlies | Proposta de ritme un cop autoritzat | PRE transitori | PROD transitori |
|---|---|---|---|
| pagaments-redsys-processar-cua.php | 1 min (lot 10) | Nou mode PRE; PREFLIGHT per defecte | Nou mode PROD; PREFLIGHT per defecte |
| factures-generar-pdf.php | 1–5 min (lot 10) | Gate PDF existent | Nou gate PDF PROD, OFF |
| correus-confirmacio-pagament-curs.php | 5 min (lot 20) | Gate existent, perfil WEB PRE | Nou gate CURS PROD, OFF; SMTP privat existent |
| correus-confirmacio-pagament-regal.php | 5 min (lot 20) | Gates REGAL existents | Només l'àlies REGAL exacte i gates propis |
| correus-resguards-pack-grup.php | 5 min (lot 20) | Gates existents | NO-GO: perfil i abast PACK/GRUP no alliberats |
| correus-pagaments-denegats.php | 5 min (lot 20) | Gates i cutoff existents | Només REGAL KO autoritzat per la política existent; altres orígens NO-GO |
| avisos-interns-curs-preparar-cua.php | 5 min (lot 20) | Nou gate PRE; INSPECT si enqueue OFF | NO-GO: planner DEV/PRE |
| correus-avisos-interns-curs.php | 5 min (lot 20) | Gates existents + cutoff | NO-GO: política/worker DEV/PRE |
| correus-descomptes-documentals.php | 5 min (lot 20) | Gates existents | NO-GO: productor/worker DEV/PRE |
| correus-validacions-usoc.php | 5 min (lot 20) | Gates existents | NO-GO: productor/worker DEV/PRE |
| correus-docent-novell.php | 5 min (lot 20) | Gates existents | NO-GO: productor/worker DEV/PRE |
| correus-factures-manuals.php | 5 min (lot 20) | NO-GO: emissor i worker DEV-only | NO-GO: emissor i worker DEV-only |
| alertes-errors-workers.php | 5 min | Gate supervisor existent | Gate supervisor existent, SMTP privat |
| proves/factures-manuals-preflight.php | Puntual | DEV-only; no programar | DEV-only; no programar |
| proves/factures-manuals-qa-pura.php | Puntual | DEV-only; no programar | DEV-only; no programar |
| aeat/factures-enviar-registres-aeat.php | Pausat | Pausat | Pausat |
| aeat/factures-enviar-registres-aeat-lot20.php | Pausat | DEV TEST exclusiu | DEV TEST exclusiu |
| aeat/correus-incidencies-aeat.php | Pausat | Pausat | Pausat |

**Redsys:** `SIF_REDSYS_CRON_PRE_MODE` / `SIF_REDSYS_CRON_PROD_MODE` per defecte PREFLIGHT, flags `SIF_REDSYS_CRON_PRE_ENABLED` / `SIF_REDSYS_CRON_PROD_ENABLED` absents/0. RUN necessita el seu flag i, a PROD, `SIF_REDSYS_WORKER_ALLOW_PRODUCTION=1` i tots els gates d'origen del worker existent. Les BDs es contrasten amb SELECT DATABASE(), sense canviar cap estat abans del worker. La prova PREFLIGHT PROD pot reportar el gate de producció OFF, no s'ha d'activar per obtenir verd.

**PDF:** `SIF_POSTPAYMENT_PDF_PROD_ENABLED` absent/0. PRE conserva el gate existent. En mode transitori PRE/PROD només es renderitzen snapshots amb `fiscal_qr_enabled=false` explícit; si hi ha PDF pendents/retry/processing de la fase fiscal (o sense congelació vàlida) el batch queda bloquejat abans de reclamar feina. No modificar snapshots ni esborrar cues antigues. El renderitzador rep també el límit transitori com a defensa addicional. El motor és només PDF, mai cron QR separat.

**CURS:** `SIF_POSTPAYMENT_COURSE_SMTP_PROD_ENABLED` absent/0; exigeix els gates SMTP i destinatari existent de PROD i el worker canònic amb el seu control de PDF/custòdia i estat fiscal congelat. PRE conserva el perfil original WEB PRE. No fer convivir amb el sender genèric dels mateixos templates. **Planner PRE:** `SIF_COURSE_LEGACY_NOTICE_PLAN_PRE_ENABLED` absent/0; encara requereix cutoff i gate enqueue existent. No s'amplia PROD.

Les noves vies PRE/PROD Redsys, PROD PDF/CURS i planner PRE exigeixen `SIF_AEAT_ENABLED=0` i `SIF_FISCAL_QR_ENABLED=0` explícits (les vies PDF/CURS PRE preexistents mantenen el seu mode fiscal anterior). Els reports dels llançadors es marquen amb l'entorn real, no DEV per defecte amb entorn configurat. Les plantilles runtime només afegeixen nous gates a 0/PREFLIGHT; **no copiar cap plantilla sobre secrets reals**. La producció dels circuits NO-GO necessita revisar els productors, l'autorització, origen, recipients i idempotència de cada UC, no substituir el llançador per un worker genèric. Les proves de hosting, SMTP, FTP, Redsys i DB continuen pendents. No programar ni activar cap tasca per aquesta PR.

## Continuació incidència 4 — promoció de consumidors PRE/PROD (2026-12-24)

Aquest apartat **supera només les restriccions de llançador/consumidor NO-GO de la matriu anterior**. No allibera automàticament cap emissor econòmic o terminal de negoci. No es canvien flags efectius, cap tasca de Comvive, BD, SMTP, FTP, AEAT o QR.

| Àlies pendent anterior | PRE | PROD (sempre OFF) | Dependència addicional |
|---|---|---|---|
| correus-factures-manuals.php | Nou SIF_CRON_MANUAL_MAIL_PRE_ENABLED | MANUAL_MAIL | F1 independent i directa amb reserva/auditoria del mateix entorn, PDF immutable; terminal vinculat conserva TERMINAL_RELEASED=false |
| correus-resguards-pack-grup.php | existent | PACK_GROUP_MAIL | scope exclusiu, prova destinatari i documents; exclòs del genèric quan el gate de cutover és actiu |
| correus-pagaments-denegats.php | existent | DENIED_MAIL | SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_PROD_ENABLED; cutoff, link revocació; REGAL té els seus gates independents |
| avisos-interns-curs-preparar-cua.php | existent | LEGACY_COURSE_MAIL | cutoff i SIF_COURSE_LEGACY_NOTICE_ENQUEUE_PROD_ENABLED, INSPECT si enqueue OFF |
| correus-avisos-interns-curs.php | existent | LEGACY_COURSE_MAIL | mateix cutoff, desduplicació arxiu amb confirmació fiscal |
| correus-descomptes-documentals.php | existent | DISCOUNT_MAIL | outbox compromès i verificació de font |
| correus-validacions-usoc.php | existent | USOC_MAIL | SIF_UC019_PAYMENT_HANDOFF_PROD_ENABLED; secret propi, codec privat i ruta PROD |
| correus-docent-novell.php | existent | NOVICE_MAIL | decisió durable, destinatari i font verificats |

Per cada valor de la columna PROD caldran **ambdós** `SIF_CRON_<SCOPE>_PROD_ENABLED=1` i `SIF_CRON_<SCOPE>_PROD_LEGACY_DRAIN_CONFIRMED=1`, autorització SMTP global i `SIF_AEAT_ENABLED=0` / `SIF_FISCAL_QR_ENABLED=0` explícits. Els nous valors de les plantilles són tots **0**, sense secrets nous actius. El drain exigeix verificar que el sender anterior no competeixi; no copiar la plantilla sobre el runtime. Cap permís d'una línia obre una altra. REGAL OK/KO conserva els seus gates anteriors i no rep autorització per la nova línia DENIED. Els nous perfils PROD només llegeixen `gestio.params` amb el perfil original i únic de Pagament o Secretaria; la BD SIF ha de ser `factures`. PRE usa els seus esquemes i destinataris originals, DEV conserva QA.

USOC: el codec privat de PAY té context PROD propi, conserva els tokens DEV/PRE anteriors i no autoritza cobraments. Les rutes de redempció, fonts de decisió i secrets del hosting requereixen acceptació E2E abans de cutover. Els crons consumeixen únicament outbox compromès; si no hi ha productor alliberat en un entorn, quedaran IDLE o bloquejats per la seva autorització de negoci. **No** canviar TERMINAL_RELEASED, els permisos dels emissors, ni reconstruir outbox que falta. No fer proves amb dades, diners o SMTP reals. Els dos crons QA manual continuen puntuals només DEV i els tres AEAT continuen pausats. Ritmes anteriors i una tasca per cua/domini.

Prova de política sense BD: `php sif/tests/run-cron-mail-production-scopes-no-db.php`. Proves PHP, MySQL, SMTP, rutes privades de PAY i desplegament pendents; una fusió de codi no implica GO.


### FAC044 · Conciliació de cobraments sense assignar (DEV, candidat)

`devolucions-conciliar-cobraments.php` invoca el propietari privat `reconcile-fac044-unallocated.php --cron`. Processa fins a 100 rebuts per execució i conserva un cursor privat sota lock. Requereix el cens READ aprovat `private/fac044-intake/unallocated-review-grants.json`, permisos privats, i els gates DEV existents de FAC044. Sense gates respon DISABLED. No programa aquest cron, no retorna diners, no emet factures, no substitueix el consumidor d'intake INTRA. Provar primer `--preview` en DEV. NO GO operatiu fins a QA física i aprovació del propietari. Vegeu [decisió](../../../00-control/01-governanca/DEC-INTRA-FAC044-UNALLOCATED-OWNER-2026-12-26-01.md).

## Correus de factures manuals — diagnòstic 28/12/2026

El llançador únic recurrent és `scripts/cron/correus-factures-manuals.php`
(lot 20); l'informe habitual és `private/logs/correus-factures-manuals-last.json`,
i l'històric CLI directe conserva `manual-invoice-mail-last.json`. Ambdós
comparteixen lock privat i consumidor UC058; no executar el genèric per a les
mateixes notificacions. S'identifiquen gates, connexions, custòdia, perfil i
PHPMailer/TLS abans de qualsevol claim. Els pendents de PDF/conciliació es
posposen; les indisponibilitats temporals pre-claim no es converteixen en
enviaments fallits; cap SENDING es reintenta automàticament. El report agrega
pendents elegibles, gates, espera PDF/conciliació/preparació, fallades i
enviaments acceptats. No és prova de recepció a la bústia. Consultar
[runbook](../../../documentacio/07-operacio-i-desplegaments/FAC036-CRON-CORREU-DEV-2026-12-28.md).
No programar, canviar flags o reactivar avisos per aquesta revisió.

## Diagnòstic PAY PROD transitori (2027-01-01)

- Una sola tasca `scripts/cron/pagaments/pagaments-redsys-processar-cua.php`: el report
  `private/logs/pagaments-redsys-processar-cua-bootstrap-last.json` distingeix l'arrencada
  de la preflight i del RUN, sense secrets. El llançador antic conserva
  `redsys-bootstrap-last.json`. Els reports RUN/PREFLIGHT es mantenen separats.
- Si no hi ha factura ni cobrament local, comprovar primer la notificació signada,
  l'intent i la cua; PDF i correus són posteriors. No repetir el pagament ni
  reconstruir cobraments a partir del retorn del navegador.
- El supervisor usa el perfil original `WEB.params/autentificacioSecretaria` via
  `WorkerSmtpProfile` i `MailConfig`, no un compte global SMTP. El seu JSON indica
  si falla la lectura del perfil, la construcció del transport o el lliurament.
  Els informes QA de DEV copiats a PROD no generen alertes si no estan a EXPECTED.
- Els bloquejos de correu intern CURS indiquen ara la porta de PROD exacta;
  els permisos, cutoff, drain, AEAT/QR i idempotència es mantenen. No copiar
  ni activar cap flag. Els fitxers QA són puntuals de DEV, no tasques de PROD.

### Continuació: compte WEB compartit + fence qualificat

Els crons Redsys i de correu revisats obren una sessió WEB separada i verificada
com a només lectura quan el compte compartit de PROD està autoritzat i el mode
transitori és coherent. El worker Redsys conserva les dues sessions de projecció
amb SQL restringit i admet el fence qualificat simultàniament. La combinació amb
credencials d'escriptors dedicats, mitja qualificació, UC047 OFF o mode fiscal actiu
continua bloquejada. No canviar els flags actuals per aquest canvi.
Els gates SMTP globals i per circuit, els drains, els cutoffs i els ACK es mantenen;
un informe IDLE o BLOCKED no acredita el lliurament ni la creació de factura.


### PAY PROD transitori: UC047 opcional (01/01/2027)

Després de desplegar la via expressament aprovada, l'operadora pot posar només `SIF_UC047_WEB_WRITE_ENABLED="0"` mentre conserva els flags `SIF_REDSYS_SHARED_WEB_ACCOUNT_PROD_ENABLED="1"`, `SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED="1"` i `SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED="1"`. No tocar la resta del runtime. El RUN/PREFLIGHT no prepara SQL de les sis taules de journal UC047 quan OFF; el resum legacy té sessió separada i validació. ON conserva les precomprovacions d'esquema. No cal DDL per a la via OFF, no repetir el cobrament ni la migració. El cron existent reclama la notificació validada segons els seus gates. Verificar registres reals, PDF i correus separadament.

## Compatibilitat transitòria de factures SIF (02/01/2027)

Els mateixos crons `pagaments/pagaments-redsys-processar-cua.php` i
`factures/factures-generar-pdf.php` incorporen una lane postcommit independent
per recuperar les factures natives absents a GESTIÓ i WEB. Cap cron nou ni
activació. Vegeu [contracte i runbook](../../../documentacio/07-operacio-i-desplegaments/SIF-COMPAT-FACTURES-TRANSITORI-2027-01-02.md).
