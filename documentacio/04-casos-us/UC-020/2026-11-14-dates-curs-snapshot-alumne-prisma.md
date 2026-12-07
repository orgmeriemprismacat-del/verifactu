# UC-020 / UC-058 · Absència de DATAF al snapshot CURS d'Alumne PrisMa (14/11/2026)

## Evidència de PAY-DEV
- Factures A2026/002932 i A2026/002933, totes dues de la matrícula ID=125339 i edició ANY=2026, MES=12, CURS=NEURO, grup A.
- A WEB DEV, la fila d'edició reportada té DATAI=2026-12-01 i DATAF=2027-01-12.
- A `sif_dev.redsys_payment_intent.SNAPSHOT_JSON.course` s'observen exactament les claus `NOM_CURS` i `DATAI`, sense `DATAF`; no és un valor JSON null.
- Causa en codi main reproduïble: `RedsysCoursePaymentIntentService` a `TIPUS_DESC=1` passa només `course_start_date` i `PrismaStudentCourseCheckoutService::stageAndCreateIntent` només congela `NOM_CURS` + `DATAI`. El lector WEB canònic `LegacyCourseSnapshotRepository::findCourse` ja obté `NOM_CURS, DATAI, DATAF, HORES, ID_PREU`.

## Correcció candidata separada
- El productor d'Alumne PrisMa passa `course_end_date`, `course_hours`, `course_price_id` i `enrollment_state` des del mateix context WEB autoritatiu, sense llegir les dades del navegador ni recalcular tarifes. Les dades d'estat són per a la redacció de campus, no per autoritzar cap cobrament.
- El builder els incorpora al snapshot congelat dels intents **nous** (inclòs `inscription.INSC CURS` per al text de campus). Un reintent del mateix DS_ORDER antic no hi afegeix claus: conserva la forma del snapshot preexistent i continua sotmès al comparador estricte d'idempotència.
- Proves d'integració ampliades per a matrícula completa, fraccionada i replay d'intent antic. Pendent executar amb PHP/MySQL8 reals.
- No es modifiquen snapshots, factures, registres AEAT, pagaments, hash ni outboxes existents. A2026/002932/33 han de seguir la solució de correu de PR #1759, amb text de campus prudent sense inventar dates històriques.
- No es canvien altres tipus de descompte. La data d'operació fiscal continua amb el seu contracte independent.

## Validació abans d'integrar
1. Executar `PrismaStudentCourseCheckoutServiceTest` i `RedsysCoursePaymentIntentPrismaStudentTest` amb MySQL8, inclosos full i fraccionat.
2. Comprovar que un intent nou Alumne PrisMa conté DATAI, DATAF, HORES i ID_PREU reals. No fer una compra real per verificar un test sintètic.
3. Verificar un replay d'antic DS_ORDER amb snapshot sense DATAF ni INSC CURS, sense modificar l'intent; després veure `notification_outbox` i el rebut SMTP QA de pagaments nous.
4. No desplegar ni integrar sense comprovar les comprovacions anteriors i la coincidència amb el runtime Comvive.
