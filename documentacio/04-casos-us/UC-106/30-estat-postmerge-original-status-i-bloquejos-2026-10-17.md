# UC-106/30 · Consolidació després de #1082 i #1019: mecanisme original, estat bancari i NO-GO d'entorn

**Tall immutable revisat:** `main@8d903b28153c158827b72cdb220baea7fa833452` (17/10/2026). Sense migracions, flags, SMTP, FTP, cobrament o desplegament. La revisió de codi és separada de qualsevol validació física del hosting.

## Integracions reals a main (SHAs comprovats)

| PR | Integració | Abast propi |
| --- | --- | --- |
| [#1054](https://github.com/orgmeriemprismacat-del/verifactu/pull/1054) | `144ca013190ee80222461b051d64a0a5ffa791b0` | Shell Moodle modern DEV/PRE/TEST, separació dels JS legacy PROD, CSS/assets i guard bootstrap privat |
| [#1055](https://github.com/orgmeriemprismacat-del/verifactu/pull/1055) | `ddb0ec986ef6454883b0a17df6dc211b146ba8b5` | Preflight InnoDB propi UC107 del binding/reemissió V2 |
| [#1082](https://github.com/orgmeriemprismacat-del/verifactu/pull/1082) | `50a6bb36ba83bcb502d83543143d02de9527d5bb` | 401 principal denegat, 405 mètodes no GET abans de carregar Moodle i 503 per config/helper PHP absent o malmès, sense error fatal o bucle de login; dues suites offline + procedència original |
| [#1019](https://github.com/orgmeriemprismacat-del/verifactu/pull/1019) | `8d903b28153c158827b72cdb220baea7fa833452` | Lector CURS/USOC Redsys SELECT-only, endpoint intern HMAC/rol PAYMENT_CHANNEL, correspondència signatura/journal/notificació/cua, worker RESULT_JSON i UUID abans de CONFIRMED |

**Blobs principals actuals a main**, rellegits després de merge: `intranet-alumne/meus-cursos.php@a73fd9cd5b984e1cda7180056051615a300c7f65`, `sif/public/api/redsys/course-status.php@899a4792bc6b3bb5abe986a217b1a0d568fcba68`, `sif/src/Service/RedsysCoursePaymentStatusService.php@9382c59182d32a516ba325e37f96e893ac961d36`.

## Original: no s'ha d'inventar de nou l'algoritme històric

El flux `original/intranet-alumne/inc/comprovarSessio.php` obté `$USER->username` i `$USER->id` de Moodle; el monòlit `IntranetAlumne.php` consulta `WHERE i.USUARI = ?` fent servir el username desat a sessió. El writer `original/web/ajax/enviarInscripcio.php` construeix `USUARI` a partir dels dígits del document de matrícula. L'antic endpoint accepta IDPAG per GET i genera un token CBC sense una nova comprovació del titular dins la funció. **El funcionament històric de l'accés als cursos EXISTIA**, tot i que no prova de forma universal o auditable la parella actual `MOODLE_USER_ID ↔ ENROLLMENT_ID`. Contrast amb `codi-drive` i SHAs: [UC-106/29](29-contrast-identitat-original-i-vinculacio-2026-10-17.md). **SUPERADA PER UC-106/29** qualsevol afirmació antiga que no hi havia mecanisme d'identificació a l'original; no es restaura aquesta autorització dèbil com a fallback.

## Decisions realment pendents (del nou contracte, no del llegat)

**ACORDADES:** `DEC-UC106-2026-10-16-01` — inscripció/IDPAG persistents fins i tot en pagament ajornat/abandonat, sense caducitat acadèmica automàtica ni reserva de plaça; UC115 PAUSADA. `RAT-UC106-TRES-VIES-2026-10-16-01` — correu, Secretaria reautenticada i portal Moodle autenticat, sempre sobre la matrícula original.

**Proposta d'operació nova no aprovada:** `PROP-UC106-IDENTITAT-2026-10-17-01`. El lector modern a main exigeix prova `VERIFIED` per matrícula i principal Moodle estable. Falta concretar persones autoritzades, referència de prova opaca, custòdia, revocacions/reassignacions, gestió de correspondències ambigües i si cal invalidar immediatament el token PAY v1 encara vàlid durant el TTL. L'antic `USUARI = username` és una pista històrica per contrast, no autorització d'alta automàtica al nou binding. Cap proposta queda aprovada simplement perquè existeixi codi legacy.

**Pendent d'entorn, no una nova decisió funcional:** DDL `web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql` preparat però NO aplicat; grants InnoDB/SELECT, correspondències individuals verificades, sessions Moodle, WEB/INTRANET, configuració de dominis, SMTP, intents/callback Redsys, conciliació SIF/AEAT, concurrència i E2E encara NO ACREDITATS.

## Dependències de codi encara exclusives d'altres fronts

- [#996](https://github.com/orgmeriemprismacat-del/verifactu/pull/996) UC116: protecció de cobrament mentre es revisa documentació i oferta posterior a la denegació. **NO MERGED / DRAFT**; la seva descripció exigeix explícitament **no integrar-la sola**, ja que consumeix classes `UsocDeniedOfferCheckoutProof`/`Uc019DeniedWebOfferGuard` de la [#1060](https://github.com/orgmeriemprismacat-del/verifactu/pull/1060), també oberta, i una congelació de preu WEB de [#978](https://github.com/orgmeriemprismacat-del/verifactu/pull/978). Moure només el guard WEB/SIF de #996 sense dependències pot deixar un cobrament defectuós; coordinar des dels fronts propietaris, sense implementar alternativa a UC106.
- [#852](https://github.com/orgmeriemprismacat-del/verifactu/pull/852)/[#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976): `sif/src/Service/RedsysPaymentIntentService.php` és compartit. El creador genèric actual encara normalitza `DS_ORDER` mitjançant càsting a string i `IDPAG` amb `trim((string))` abans de validar: el lector estricte integrat per #1019 no constitueix una correcció d'aquest **productor**. No tocar-lo aquí per no competir amb els seus fronts.
- #1019 **JA NO és pendent d'integració**. Això supera els dossiers històrics d'UC106 i UC063 que el qualificaven de candidata, però **no supera** la manca de verificació bancària real.

## Proves executades versus ajornades

Per a #1082: prova PHP real amb dependències Moodle fictícies en entorn local — **25 assertions PHP + 146 assertions Python sobre subprocessos PHP = 171/171 PASS**, versió PHP 8.4, sense serveis ni dades reals. [Evidència SHA i sortides](../../05-proves-i-evidencies/UC-106/2026-10-17-shell-http-native-171-pass.json). Per a #1019: **10/10 casos PHP aïllats** reportats per la pròpia PR sobre un HEAD anterior; aquesta revisió ha executat **18/18 comprovacions V8 estàtiques** dels seus blobs runtime i de tests. No atribuir aquestes 18 comprovacions a l'execució PHP nativa. El workflow [UC063 run 38985071024](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38985071024) tenia tres jobs fallits amb **steps=[]**: no acredita CI verda ni proves PHP realment fallides. **NO EXECUTATS:** MySQL real, hosting, Moodle, SMTP, Redsys, pagaments/factures, E2E, proves finals ajornades d'UC107 i la suite completa combinada.

**Conclusió per estats:** regla funcional original IDENTIFICADA; UC106 shell i estat bancari LECTOR INTEGRATS A MAIN; proves offline parcials PASS; binding físic/identitats reals i els altres fronts documentals/genèrics NO VALIDADOS; **UC106 global PARCIAL/NO-GO d'operació**, no pas absent en codi. Cap merge d'altres fronts ni cap actuació d'entorn.
