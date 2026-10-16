# UC-058 — Continuació d'implementació CURS: versió i dry-run

**16/10/2026.** Continuació autoritzada per Meriem («continuem fins a acabar d'implementar el cas d'ús»), sobre la mateixa candidata #969, pare `7722260c87af2392a00173c6e0fda1d36fa9325e`. Main contrastat: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Sense merge ni desplegament.

## Canvi executable

1. **UC058-VERSION:** el CLI rebutja estrictament qualsevol TEMPLATE_VERSION diferent de la versió suportada `v1` per a PENDING. El guard és anterior al guard d'entorn, connexió WEB, render, PHPMailer, claim i send. Una consulta SENT/SENDING/FAILED/CANCELLED continua abans del guard de versió, per poder observar missatges històrics sense SMTP ni reenviar-los.
2. **Dry-run explícit:** `php sif/scripts/process-course-notification-outbox.php UUID --dry-run` inspecciona la fila, verifica versió, resolució de destinatari i hash contra WEB, i executa els renderitzadors HTML/text. Retorna DRY_RUN_READY amb abast TEMPLATE_AND_RECIPIENT_ONLY, transport_verified=false, smtp_attempted=false, delivery_attempt_created=false i document_attached=false. No retorna correu, nom ni payload. No carrega PHPMailer ni demana credencials SMTP. No reclama, completa, escriu, envia ni canvia NEXT_ATTEMPT_AT.
3. S'accepten UUID i --dry-run en qualsevol ordre. Sense UUID s'inspecciona el següent PENDING del selector existent. Opcions desconegudes, duplicades i arguments sobrants fallen abans d'obrir la BD. La invocació antiga [UUID] conserva el comportament d'enviament, amb els guards candidats anteriors.
4. Local/TEST només poden travessar la inspecció PENDING amb --dry-run; l'enviament continua bloquejat. La lectura de BD segueix exigint configuració vàlida; dry-run no és un bypass d'identitat ni d'aïllament.
5. No s'ha canviat la plantilla v1, el contingut del saldo històric, la política del backlog ni la recuperació SENDING. No s'ha convertit el dry-run en una autorització de lliurament.

Aquests canvis materialitzen el contracte de versió immutable i una inspecció explícita sense efectes. No creen una nova regla fiscal/comercial. Fonts: AGENTS.md, DEC-GOV-2026-10-11-01, regla SMTP DEV DEC-UC014-REDSYS-EMAIL-WEB-2026-10-14-03 i PHPMailer propi DEC-UC014-PAY-PHPMAILER-2026-10-14-04.

## Recorregut i límits

CLI → SIF SELECT → consulta terminal o guard v1 → guard d'entorn d'enviament → WEB SELECT i hash → dry-run (render i sortida) o preflight DEV/SMTP → render complet → claim transaccional → send → complete.

- Error de versió, hash, configuració o render abans de claim: cap intent nou; PENDING roman intacte.
- Error SMTP després de claim: política SENDING ambigu preservada.
- DRY_RUN_READY només observa una instantània; no bloqueja la fila, no acredita venciment sota lock, CHARGE, PDF READY/SHA, acceptació SMTP ni estat futur.
- El CLI pot observar un UUID vàlid explícit diferent del primer del backlog. **No resol automàticament** el bloqueig per primer PENDING invàlid: política pendent.
- No adjunta PDF. No atribuir al consumidor CURS els guards documentals candidats de #902.

## Regressions preparades, no executades

`sif/tests/Contract/uc058-course-preclaim-pure.php` incorpora ordre consulta terminal → versió → entorn → WEB → inspecció → SMTP/claim/send i sortida dry-run anterior al transport.

`sif/tests/run-uc058-worker-preflight-pure.php` copia exactament el worker a una carpeta temporal privada, substitueix només autoload/config per dobles sintètics i executa el CLI en un procés PHP separat. No hereta variables ni secrets de SIF/WEB/SMTP. PDO es simula sense driver ni MySQL; el doble rebutja qualsevol SQL que no sigui SELECT. Claim i complete són sentinelles que fallen. PHPMailer no existeix dins la fixture: un dry-run correcte ha de finalitzar abans de buscar-lo. El directori temporal es retira en acabar.

Casos escrits: versions v2, buida, null, enter, booleà i v1 amb espais; v1 travessa el guard; quatre estats terminals amb versió històrica; dry-run DEV/TEST/local sense SMTP; hash incorrecte; enviament TEST bloquejat; argument desconegut. Verifica codis de sortida, JSON i traça de connexions/SELECT, sense atribuir efectes a un resultat genèric ERROR.

**NO EXECUTAT:** runner nou, runner de replay, contracte PHP, lint PHP, MySQL, SMTP, concurrència, PDF, Redsys, AEAT i E2E. Es conserva l'ajornament exprés registrat a la candidata. Les comprovacions textuals JS/V8 i de diff es documenten separadament i no són una execució PHP.

## Consolidació, procedència i dependències

| Fitxer | Situació |
| --- | --- |
| sif/scripts/process-course-notification-outbox.php | Adaptat en aquesta mateixa #969: guard v1, opció dry-run i parseig CLI; no consumidor alternatiu |
| sif/tests/Contract/uc058-course-preclaim-pure.php | Adaptat per als dos camins |
| sif/tests/run-uc058-worker-preflight-pure.php | Nou runner aïllat; no nou fitxer runtime ni dependència de manifest |
| sif/scripts/README.md | Ús i límits documentats |
| Dossier UC-058 i README | Vigència actualitzada conservant història |

**SUPERADA PER aquesta continuació:** la troballa UC058-VERSION de la reauditoria ac7ca979 deixa de ser «sense correcció candidata»: ara està IMPLEMENTADA EN #969, encara NO PROVADA ni integrada. L'antiga manca d'inspecció dry-run queda superada només per l'opció explícita; no pel doble opt-in PRE/PROD ni per un mode segur per defecte.

Els paths dels fronts #902, #862, #882 i #946 s'han consultat de nou: cap coincideix amb els paths d'aquest lot. No s'han tocat composer/transport suplementaris, manifest compartit, productor GRUP ni processor compartit. Original i codi-drive continuen intactes.

#969 continua basada en una història anterior a main; no s'ha fet merge/rebase/force-push ni s'han incorporat 247 commits aliens. Les dues versions del worker i el servei CURS ja s'havien contrastat amb main en la reauditoria anterior; la compatibilitat de tota la candidata encara requereix reconciliació de branca i proves. Aquesta limitació no desapareix amb els canvis d'avui.

## Què falta per al cas d'ús complet

- Validar la semàntica d'un correu amb saldo històric congelat quan hi ha cobraments posteriors.
- Acordar política de recuperació del PENDING invàlid sense marcar-lo SENT/FAILED ni alterar la data per iniciativa del worker.
- Consolidar propietat del productor GRUP #862/#882 i transport suplementari #902; resoldre finestra postcommit de notificació REGAL amb el seu front.
- Traçar altres plantilles/canals, permisos i operacions del panell abans de declarar cobertura UC-058 global.
- Reconciliar la candidata amb main, executar les proves ajornades i després validar configuració, dades sintètiques aïllades, QA SMTP, locks/concurrència i E2E.
- Cap valor d'entorn ni dada real s'ha modificat. Main no equival a hosting; les notes històriques de BD buida no justifiquen reinicialització.

**Estat:** implementació CURS reforçada en branca; UC-058 global PARCIAL. Pendent de decisions, integració autoritzada i validació d'entorn. Cap merge, FTP, deploy, migració o activació de flags.

## Comprovació executada en aquesta continuació

JS/V8 sobre el text que es publica: **PASS** de l'ordre consulta terminal → guard de versió → guard d'entorn → WEB → dry-run → SMTP → claim → send; una sola crida send i un sol claim; branca dry-run amb sortida anterior al transport i sense claim/complete/send. Contrast dels sis paths contra les llistes remotes completes de #902/#862/#882/#946: **PASS, cap solapament**. No és lint ni execució PHP.
