# Crons de Comvive amb noms clars

Aquesta carpeta conté **àlies llegibles**, no workers duplicats. Els fitxers s'han de desplegar a `htdocs/scripts/cron/` (privat, fora de `htdocs/public/`). Vuit àlies invoquen el llançador antic sense canvis. Quatre àlies (descomptes, USOC, docent novell i PDF) invoquen un **nou llançador `comvive-batch-*.php`**, que executa un **nou motor `*-batch.php`** sense tocar l'antic. Els flags, controls de CLI, idempotència i **format dels informes JSON** es mantenen; quan s'executa el nom llegible, el fitxer JSON també té aquest nom, sense sobreescriure el log antic.

## Catàleg de treballs

| Fitxer nou (dins de `cron/`) | Què fa | Llançador que executa (dins de `scripts/`) | Abast i ritme |
| --- | --- | --- | --- |
| `pagaments-redsys-processar-cua.php` | Processa cobraments Redsys confirmats i reintents vençuts | `comvive-redsys-queue-cron.php` | DEV; per defecte PREFLIGHT; 10 per execució |
| `factures-enviar-registres-aeat-lot20.php` | Nova prova AEAT TEST: **20 registres dins una sola petició SOAP**. Worker nou, separat i OFF per defecte | `comvive-aeat-batch20.php` | Només DEV amb dos flags, no validar a PROD |
| `factures-enviar-registres-aeat.php` | Envia els registres fiscals a l'AEAT segons l'entorn | `comvive-postpayment-aeat-worker.php` | DEV/TEST/PRE/PROD amb autorització; 1 per crida |
| `factures-generar-pdf.php` | Genera PDF de factures amb QR i custòdia immutable | `comvive-batch-postpayment-pdf.php` | DEV; fins a 10 per execució |
| `correus-confirmacio-pagament-curs.php` | Confirmació fiscal de pagament CURS | `comvive-postpayment-course-mail.php` | DEV QA; fins a 20 |
| `correus-resguards-pack-grup.php` | Resguards i avisos de PACK/GRUP | `comvive-postpayment-receipt-mail.php` | DEV QA; fins a 20 |
| `correus-pagaments-denegats.php` | Prepara i envia avisos Redsys denegats | `comvive-postpayment-denied-mail.php` | DEV QA; fins a 20 |
| `avisos-interns-curs-preparar-cua.php` | Prepara avisos interns CURS; no envia correus | `comvive-course-legacy-notice-plan.php` | DEV; INSPECT per defecte |
| `correus-avisos-interns-curs.php` | Envia avisos interns CURS acceptats | `comvive-course-legacy-notice-mail.php` | DEV QA; fins a 20 |
| `correus-descomptes-documentals.php` | Correus de validació i preus de descomptes documentals | `comvive-batch-discount-evidence-notices.php` | DEV QA; fins a 20 |
| `correus-validacions-usoc.php` | Correus de resolució USOC a alumne i Secretaria | `comvive-batch-usoc-secretary-notifications.php` | DEV QA; fins a 20 |
| `correus-docent-novell.php` | Correus de promoció docent novell | `comvive-batch-novice-secretary-notifications.php` | DEV QA; fins a 20 |
| `correus-incidencies-aeat.php` | Correus d'incidències i resolucions AEAT | `comvive-aeat-incident-mail.php` | DEV/PRE/PROD amb autorització; en lots |

## JSON privat amb el nom del cron

Quan Comvive executa `htdocs/scripts/cron/<nom>.php`, es grava `htdocs/private/logs/<nom>-last.json`, amb el mateix esquema, registre de fase i proteccions que tenia el llançador anterior. Si s'executa directament el fitxer antic `htdocs/scripts/comvive-*.php`, es continua utilitzant el seu JSON antic. No s'hi migra, esborra ni copia informació històrica. Aquest canvi no activa cap cron, SMTP, PDF ni enviament AEAT.

| Cron amb nom llegible | JSON privat resultant |
| --- | --- |
| `factures-generar-pdf.php` | `factures-generar-pdf-last.json` |
| `correus-descomptes-documentals.php` | `correus-descomptes-documentals-last.json` |
| `correus-validacions-usoc.php` | `correus-validacions-usoc-last.json` |
| `correus-docent-novell.php` | `correus-docent-novell-last.json` |
| `factures-enviar-registres-aeat-lot20.php` | `factures-enviar-registres-aeat-lot20-last.json` |
| `factures-enviar-registres-aeat.php` | `factures-enviar-registres-aeat-last.json` (DEV i TEST/PRE/PROD) |
| `correus-confirmacio-pagament-curs.php` | `correus-confirmacio-pagament-curs-last.json` |
| `correus-resguards-pack-grup.php` | `correus-resguards-pack-grup-last.json` |
| `correus-pagaments-denegats.php` | `correus-pagaments-denegats-last.json` |
| `avisos-interns-curs-preparar-cua.php` | `avisos-interns-curs-preparar-cua-last.json` |
| `correus-avisos-interns-curs.php` | `correus-avisos-interns-curs-last.json` |
| `correus-incidencies-aeat.php` | `correus-incidencies-aeat-last.json` |
| `pagaments-redsys-processar-cua.php` | `pagaments-redsys-processar-cua-preflight-last.json` en mode PREFLIGHT o `pagaments-redsys-processar-cua-run-last.json` en mode RUN |

Per Redsys es mantenen dos noms diferents, perquè PREFLIGHT és una inspecció sense cobrament i RUN és el processament real. No s'han de sobreescriure mútuament. El nom nou només s'activa si la tasca executa efectivament el fitxer exacte d'`scripts/cron/`. No s'accepten paths arbitraris ni àlies amb enllaços simbòlics per escollir el nom del fitxer; en qualsevol altre cas es conserva l'antic.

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

La ruta antiga `cron/factures-enviar-registres-aeat.php` conserva el worker d'**una sola factura**. La nova ruta **diferent** `cron/factures-enviar-registres-aeat-lot20.php` executa `comvive-aeat-batch20.php` → `run-aeat-batch20.php`. La capacitat és 20 si existeixen 20 registres elegibles. Amb menys elegibles envia el paquet parcial quan l'AEAT ho permet; si la resposta exigeix un temps superior a 60 segons no es promet una petició cada minut. [Procediment de preparació](../../../documentacio/07-operacio-i-desplegaments/AEAT-LOT20-DEV-2026-11-17.md). **No programar encara els dos cron en paral·lel.**
