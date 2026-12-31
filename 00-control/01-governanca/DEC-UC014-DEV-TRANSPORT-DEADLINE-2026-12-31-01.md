# DEC-UC014-DEV-TRANSPORT-DEADLINE-2026-12-31-01 · Temps d'espera del checkout CURS PAY DEV

**Data:** 2026-12-31. **ACORDADA expressament** per la responsable en el xat del 31/12/2026: «Sí, integra-ho a main» a la proposta de 30 segons totals únicament PAY DEV, 5 segons de connexió, sense reintents automàtics ni flags.

## Evidència i causa limitada

En un checkout CURS nou de DEV, el journal HMAC conté la petició POST de les 01:15:14 CET, el client registra status=0 a les 01:15:24 i la intenció PENDING nova apareix a les 01:15:27. La referència i els identificadors operatius es mantenen fora d'aquesta fitxa pública. L'expiració canònica 00:45:14 UTC equival a 01:45:14 CET: no és una caducitat anterior a la creació. El client ha esgotat el límit de 10s abans que l'owner acabés; la fase SQL exacta encara no està acreditada. El servei pot esperar 8s pel lock de CURS i 10s pel lock de l'ordre Redsys, a més de lectures/transaccions. Això no demostra que un lock concret fos la causa.

## Correctiva

- Només `SIF_ENV=development` i origen HTTPS pinat `pay-dev.prisma.cat`: timeout total de 30s. Els 5s de connexió, TLS i validació exacta d'origen es mantenen. TEST, PRE, PROD i qualsevol altre host es mantenen en 10s.
- El client fa un únic POST HMAC. No hi ha reintent automàtic, canvi de DS_ORDER, renovació, desbloqueig d'ordres ni canvi d'estat. Si persisteix el timeout, resultat ambigu i conciliació de l'operació original. No es considera PENDING prova de pagament.
- Log privat del client amb errno cURL numèric, estat HTTP i durada; cap text cru d'error. Logs de resposta lenta DEV i del servidor després de l'HMAC autoritzat (durada acumulada a l'autenticació, connexió WEB, inici de creació i total). Només fases fixes, temps i request UUID.
- Manté DEC-UC014-PAY-INTENT-2026-10-12, DEC-PAY-CHECKOUT-WEB-READER-2026-12-30-01, DEC-FRAC i controls de revocació, OTP, idempotència, congelació i conciliació. Cap regla de negoci substituïda. No canvi al TTL (UTC), als flags, a la BD, callback o worker. No alça els límits dels locks ni modifica PRE/PROD. Alternativa descartada: reenviar a cegues, desactivar controls, ampliar tots els entorns o donar per acreditada una causa SQL.

## Evidència i desplegament

PHP WASM 8.5 lint dels fitxers PHP modificats PASS. La suite original de contracte requereix PHP CLI nadiu sense cURL; el WASM té cURL compilat. Execució offline amb còpies adaptades només en namespace per aïllar els dobles de cURL i conservar-ne les assercions: 83 PASS, 0 FAIL. No és una crida real, ni prova de MySQL o Redsys. Mirall WEB/PAY idèntic, hash manifest verificat. HTTP real després de desplegament: pendent.

FTP PAY DEV: `sif/private/checkout-release/SifRedsysCourseIntentClient.php`, `sif/private/checkout-release/release-manifest.json`, `sif/public/api/redsys/course-intent.php` als directoris homòlegs de htdocs. WEB canònic: `web/app/SifRedsysCourseIntentClient.php` si s'utilitza el client WEB en el desplegament corresponent. No pujar proves/documentació. Amb la mateixa matrícula, verificar abans l'ordre existent, vigència UTC i absència de notificacions/cobraments. No reprendre automàticament una ordre caducada o amb resultat bancari incert. Només verificar arribada al formulari Redsys sense efectuar pagament; conservar la mateixa ordre quan el contracte de reús l'autoritzi. Si és lent, correlacionar `UC014_SIF_INTENT_SLOW_RESPONSE` i `UC014_SIF_COURSE_INTENT_TIMING`; revisar causa SQL amb dades reals. NO GO d'acceptació global fins a validació runtime. Cap activació ni dades modificades durant la correctiva.

## Impacte INTRANET

Inventari consultat (AL-020, FAC-021): no canvia la generació, revocació, consulta de l'enllaç, ACL, contracte de l'Intranet ni la seva UI. Canvi només al transport intern de l'endpoint de pagament CURS, mantenint el propietari de l'operació. No s'actualitzen files funcionals sense canvi funcional.
