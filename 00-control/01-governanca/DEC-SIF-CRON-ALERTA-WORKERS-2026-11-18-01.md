# DEC-SIF-CRON-ALERTA-WORKERS-2026-11-18-01 — avisos operatius dels crons

**Data:** 18/11/2026  
**Estat de decisió:** ACORDADA a petició expressa de la responsable («podem fer que si hi ha algun error en algun worker rebi un correu?»).  
**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT en branca candidata; proves offline afegides, execució de proves i SMTP real no verificats; no desplegat ni activat.  
**Àmbit:** PAY/SIF, treballs Comvive a sif/scripts/cron, logs privats i SMTP intern. No modifica facturació, Redsys, AEAT, cues ni destinataris dels correus de negoci.

## Necessitat i criteri

Quan un worker programat falla, deixa incidències per revisar o queda encallat, el responsable tècnic ha de poder rebre un correu amb l'estat i l'hora. L'absència de notificació no pot convertir automàticament en SENT cap resultat ni permetre reintents de negoci diferents dels acordats.

**Decisió tècnica:** supervisor independent cada 5 minuts (freqüència orientativa, programació manual a Comvive) que inspecciona exclusivament els JSON privats sanejats dels àlies scripts/cron. No afegim SMTP dins dels workers que emeten factures, processen Redsys o envien a AEAT: una errada de correu d'alerta no ha de canviar el seu exit code ni el seu estat fiscal/financer.

## Contracte

1. El supervisor només funciona per CLI i està OFF per defecte amb SIF_WORKER_ALERT_ENABLED=0. Requereix la bústia interna privada SIF_WORKER_ALERT_TO i els paràmetres SMTP existents o el perfil Secretaria aprovat DEV/PRE.
2. Informe amb **worker, entorn, moment, codi, estat i fitxer JSON**. Prohibit incloure NIF, DS_ORDER, UUID de factura, adreces d'alumnes, SMTP provider responses, XML AEAT, traces brutes, camins absoluts o secrets.
3. Avisa per fallada, revisió requerida, ítems rebutjats, incidències Redsys i STARTED encallat. Un cron amb flag expressament desactivat, en DRY_RUN o INSPECT_ONLY no és una fallada.
4. Llegeix els 13 àlies llegibles i les dues variants de Redsys (run i preflight). Si s'indica SIF_WORKER_ALERT_EXPECTED amb la cadència d'un cron real, també avisa si no genera informe o aquest és antic; no inferir que tot el codi del repositori està programat.
5. Un sol correu amb totes les incidències elegibles de l'execució. Deduplicació pel nom del worker, estat i codi, amb recordatori per defecte cada sis hores mentre persisteixi. Una execució sana neteja l'alerta activa; quan reaparegui, s'avisa de nou.
6. Registrar estat i últim resultat en fitxers privats amb escriptura atòmica i lock. Si el transport SMTP falla, no registrar la notificació com enviada i reintentar al cron següent. Un ACK SMTP no equival a lliurament a la bústia; no es promet exactament un correu davant d'un crash entre ACK i persistència.
7. El mateix SMTP pot dependre de web_dev/web_pre: si la BD del perfil o el transport cau, l'avís no es pot enviar. Tampoc s'identifica una fallada del mateix supervisor si Comvive no l'executa; per aquestes fallades cal consultar el resultat privat i els avisos externs de hosting.

## Alternatives descartades

- **SMTP al catch de cada motor:** obligaria a intervenir crons amb exit() i fluxos crítics, interferiria amb els seus guardrails i crearia riscos de múltiples correus.
- **Enviar correu per qualsevol BLOCKED:** generaria falsos positius per workers expressament deshabilitats.
- **Notificar cada minut el mateix error:** saturaria la bústia i empitjoraria la detecció d'incidències noves.

## Traçabilitat i verificacions

- Scanner / deduplicació: sif/src/Service/CronWorkerAlertMonitor.php.
- Llançador per Comvive: sif/scripts/cron/alertes-errors-workers.php.
- Prova sintètica sense serveis externs: sif/tests/cron-worker-alert-monitor-no-db.php.
- Instruccions de desplegament i variables: sif/scripts/cron/README.md.
- Pendent: lint i proves locals, pujada FTP, activació a Comvive, configuració destinatari, prova controlada d'una fallada, acceptació SMTP i recepció efectiva.

**No autoritza** cap enviament AEAT/SMTP de negoci ni habilita cap worker pausat.
