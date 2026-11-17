# Revisió prèvia d'execució — PR #1904, workers per lots idempotents (17/11/2026)

**Referència:** [PR #1904](https://github.com/orgmeriemprismacat-del/verifactu/pull/1904), DEC-SIF-CRON-LOTS-IDEMPOTENTS-2026-11-17-01.  
**Estat:** revisió de codi i proves sintètiques amb els motors per lots; **fusió de codi autoritzada per preparar proves DEV**, però **NO GO per activar nous cron ni desplegar-los sense verificar les rutes, MySQL8, SMTP QA, custòdia PDF i Comvive**. No s'han tocat dades, bústies, cron reals, factures ni transport AEAT.

## Identitat exacta dels fitxers provats

Els quatre motors originals de la revisió anterior s'han traslladat **byte-idèntics** a fitxers nous amb sufix `-batch.php`. Aquests SHA-1 són dels motors de lots, no dels scripts antics. La separació dels llançadors i el canvi de rutes requereixen provar el contracte actualitzat abans del desplegament:

| Fitxer | Git blob SHA-1 | Resultat PHP 8.4 CLI |
| --- | --- | --- |
| `sif/scripts/process-discount-evidence-notices-batch.php` | `1abff9f28ac8b7f0dd6edb45b690764877ac55e8` | `php -l`: PASS |
| `sif/scripts/process-usoc-secretary-notifications-batch.php` | `ad49e3fa3a7c158d3f23862ae7ef12586ff7d502` | `php -l`: PASS |
| `sif/scripts/process-uc111-secretary-outbox-batch.php` | `25f152597c2455e2b0f14f534951244a6388623f` | `php -l`: PASS |
| `sif/scripts/run-document-worker-batch.php` | `bae06ad4e5186db3901f76f5ec9a005dddbf0a0e` | `php -l`: PASS |

## Proves locals executades (sense DB/SMTP/fiscal real)

**36 comprovacions funcionals sintètiques PASS**, executant els quatre CLI canònics amb PHP 8.4, un `PDO` i un transport SMTP de prova aïllats, estat de cua sintètic persistit en fitxer temporal i sense xarxa. El `claim/complete` del smoke és un *doble* i **NO substitueix** provar `NotificationOutboxDeliveryService` real amb MySQL/InnoDB. Resultats:

- Tres avisos documentals del mateix descompte en una execució; 3 claus diferents, un intent per avís, segon cron sense SMTP repetit.
- USOC alumne + Secretaria: dos avisos en la mateixa execució; segon cron sense duplicats.
- Docent novell: dos avisos en una execució; segon cron sense duplicats.
- Per als tres consumidors: 23 avisos → 20 en la primera execució, 3 en la segona, cap duplicat; UUID explícit d'USOC/UC111 → només 1.
- `--dry-run` d'USOC i UC116 → cap reclamació/SMTP.
- SMTP ambigu al primer avís: `SENDING` no es reenvia; el següent cron pot continuar amb un altre `PENDING`.
- SMTP ambigu al **segon** avís: primer `SENT`, segon `SENDING`, tercer `PENDING`; `processed=1` i estat d'error, sense fals èxit.
- Simulació de carrera entre selecció i `claim`: resposta `SENDING` no es compta com enviament ni com a cron correcte.
- USOC `PDO::ERRMODE_SILENT` + SQLSTATE `HY000`: no es confon amb cua buida.
- USOC UUID incorrecte de 36 caràcters: no es reclama, no es lliura ni es considera enviat.
- Restricció dels tres consumidors a DEV: amb `SIF_ENV=production`, s'aturen sense SMTP.
- PDF: tres jobs completats en una execució; 13 jobs → 10 + 3; un job fallit atura el lot, sense processar el següent.

**29 comprovacions estàtiques addicionals PASS**, comparant els fitxers de la branca en GitHub: gates CLI/DEV, revalidacions postclaim, política d'ACK, índexs de servei, límits i protecció AEAT `max(60, flow_wait_seconds)`.

## Problemes detectats i corregits dins #1904

1. `UC116/UC019/UC111`: un `claim` retornat amb `SENDING` podia informar `ok=true` i finalitzar amb codi 0; ara el resultat no confirmat es reporta com a error/revisió.
2. `UC019`: una fallada silenciosa de `fetchColumn()` podia produir `IDLE`; ara es valida que el statement existeix i que `errorCode() === '00000'`.
3. `UC019`: s'exigeix UUID amb format complet; ja no n'hi ha prou amb 36 caràcters. També es comprova explícitament `prepare()/execute()/fetch()` de la fila d'outbox per rebutjar errors PDO silenciosos abans de cap SMTP.
4. S'han afegit asserts als contractes no-DB del projecte i proves de SQLSTATE silenciós i UUID malformat al test hermètic preexistent.

## Protecció del camí antic i nou

Els quatre motors i els quatre llançadors antics tornen als blobs originals de `main`; no s'han modificat per implementar lots. La capa nova consta de quatre motors `*-batch.php`, quatre llançadors `comvive-batch-*.php` i quatre àlies de nom llegible, a més de vuit àlies que segueixen el llançador antic. El manifest PAY declara tots els fitxers nous, sense eliminar els antics. **La prova de migració i de les noves rutes és diferent del smoke de la implementació original**, i la verificació del hosting real continua pendent.

## CI GitHub i límits de confiança

En comprovar l'última PR s'han vist 21 workflows amb conclusió `failure`. Per als jobs inspeccionats (UC116, UC019, UC111, SIF i PDF), la llista de `steps` era **buida**, i el recuperador de logs ha retornat 404 `BlobNotFound`. No hi ha cap evidència que s'hagi executat efectivament PHP ni tests en aquests jobs; **no interpretar l'estat vermell com a resultat funcional de la PR, però tampoc com a PASS**. Cal verificar el motiu administratiu dels runners/compte.

**Riscos a verificar al hosting:** temps d'execució real (45 s és un límit *abans de començar* l'últim treball, no un timeout de procés), possible superposició de crons, límits del servidor SMTP, connexions WEB/SIF correctes, latència, permisos de custòdia PDF, i comptadors del JSON privat.

## GO/NO-GO operatiu

La fusió de la PR és una operació del repositori i **no és un GO de desplegament ni de transmissió**. Les tasques antigues continuen apuntant als seus fitxers originals; per provar la ruta de lots cal carregar els vuit fitxers nous i modificar explícitament la ruta d'una tasca, sense duplicar-la.

**NO GO de desplegament** fins fer aquestes verificacions amb còpies de seguretat i correus QA: `php -l` al PHP real Comvive; `php sif/tests/run-discount-notice-cron-offline.php`; `php sif/tests/run-notification-cron-batch-contract-no-db.php`; regressions UC111 i PDF; prova MySQL8 real amb múltiples destins PENDING i `SENDING` prèviament existent; cron Comvive de prova amb 2–3 missatges per descompte i inspecció de `notification_outbox`, `notification_delivery_attempt` i JSON privat. Mai reobrir `SENDING`/FAILED automàticament per fer passar la prova.
