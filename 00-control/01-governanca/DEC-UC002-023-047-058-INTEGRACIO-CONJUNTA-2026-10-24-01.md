# DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01 — paquet funcional únic

**Data:** 24/10/2026  
**Estat:** ACORDADA — criteri de consolidació i delimitació de completitud.  
**Origen:** instrucció expressa de la responsable: «la UC-002, UC-023, UC-047, UC-058 van unides i per això les hem treballat conjuntament; les hauríem de tenir implementades totalment».  
**Abast:** UC-002 (cobrament existent, modal i notes), UC-023 (fraccions i primera F1), UC-047 (projecció SIF→WEB, versió i recuperació), UC-058 (notificacions i rebuts confirmats).

## Regla aprovada

Aquestes quatre UC s'han de revisar i consolidar com **un únic recorregut funcional**, no quatre blocs declarats «acabats» aïlladament. Cada part conserva el seu propietari i historial; el tancament **d'implementació conjunta** requereix que el codi dels productors, consumidors, models, migracions i dependències necessàries **estigui integrat a main, connectat i revisat**. Una PR draft, una peça només staging o una classe sense consumidor no es compta com a integració del recorregut complet.

La **completitud del desenvolupament** i la **validació d'entorn / activació / desplegament** són estats independents. Les proves MySQL8, HTTP, SMTP, banca i E2E ja ajornades a #1239 no es presenten com a superades; les barreres 503/410 i flags OFF es mantenen fins a autorització expressa. Tampoc no es marca «implementat completament» mentre falti code wiring objectiu o una decisió funcional requerida.

## Ordre de consum i de recuperació

1. Entrada WEB/INTRANET i factura existent o primera fracció → autorització fiscal i receptor validats.
2. Cobrament únic i idempotent a SIF o primera F1+CHARGE atòmics (UC-002/UC-023); TPV ordinari continua WEB→PAY/Redsys, i «Passar pagaments» és excepció per transferència o incidència supervisada.
3. Després del COMMIT SIF, sincronització versionada cap a WEB (UC-047), amb estat PENDING/REVIEW quan falla, sense repetir CHARGE ni F1.
4. Amb rebut fiscal i cobrament confirmats, outbox/rebut tipificat UC-058 i recuperació d'incidències; SMTP ambigu no autoritza reenviament automàtic.
5. El SAVE_SEND d'**observacions i acord de fraccionament** continua sent una notificació diferent dels rebuts monetaris UC-058, amb alumne + Secretaria i resolució `getauthSecretaria()` al front de la pantalla Intranet (#1237); no reutilitzar el correu de rebut.

## Evidència exacta revisada al 24/10

**Main observat abans d'aquesta decisió:** `0ff5fe8e1d36296b3ac44ae55acf857618e2ec38`. Selectivament fusionades #1249 (release fences), #1250 (càrrega condicional guard UC-023), #1251 (SQL SELECT-only), #1252 (inspector privat UC-058) i #1253 (guard primera fracció genèrica). **Aquestes cinc PR no tanquen el conjunt.**

**Pendents d'integració o implementació, sense equiparar branques amb main:**
- **UC-002:** candidata #1218 draft; mantenir Consulta alumne segura, writer de notes 503 i MAIL HOLD. Les 24 suites no executades en el nou checkout.
- **UC-023:** #1235 (primera F1 manual + CHARGE), #1238 (revisió humana) i #1233 (formulari «Passar pagaments» i dades de facturació) encara tenen dependències d'integració. `ManualFirstFractionCanonicalIssuer.php`, `ManualFirstFractionApprovedSettlement.php` i `ManualBankHumanReviewActionGateway.php` no són a main en aquest tall.
- **UC-047:** #946 conserva `LegacySummaryProjectionJournal.php`, `LegacySummaryRecoveryService.php` i escriptor WEB separat fora de main; el worker `process-redsys-callback-queue.php` de main encara no rep el sisè `summaryWriterDb` propi de #976.
- **UC-058:** #1221 manté productor/worker CURS fora de la integració final; l'inspector read-only és a main per #1252. Diferenciar aquest circuit del rebut manual/avís d'acord UC-002.

## Alternatives descartades i límits

No donar «100% implementat» perquè existeixen totes les PR, ni fusionar cegament #1218/#1235/#946/#1221 o #976 sobre main divergents. No crear un segon writer SIF, un segon motor de notificacions ni un nou autoritzador de banc. Respectar `DEC-FRAC-2026-10-11-01/05`, `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01`, `DEC-UC023-CANAL-WEB-PRINCIPAL-2026-10-23-01` i les decisions SAVE_SEND de 23/10.

**Traçabilitat:** [UC-002 #1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218), [UC-023 #1235](https://github.com/orgmeriemprismacat-del/verifactu/pull/1235), [UC-023 banc #1238](https://github.com/orgmeriemprismacat-del/verifactu/pull/1238), [UC-047 #946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946), [UC-058 #1221](https://github.com/orgmeriemprismacat-del/verifactu/pull/1221), [validació ajornada #1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239), [SAVE_SEND #1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237).

**Estat de lliurament d'aquesta decisió:** DOCUMENTAT. El paquet conjunt continua **IMPLEMENTACIÓ PARCIAL INTEGRADA + CODI ADDICIONAL EN BRANQUES**; PROVAT E2E / VERIFICAT EN ENTORN / DESPLEGAT: NO ACREDITAT. PENDENT VALIDACIÓ FISCAL dels casos especials de receptor i primera F1.
