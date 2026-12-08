# UC-017 · Correu KO REGAL a PROD (#2035)

Decisió 08/12/2026: preparar PROD per flags, no activar ni desplegar. Mateix cron privat de denegacions, mateix outbox, cutoff, evidència i ledger. PROD només REGAL (comprador i resguard), no CURS/PACK/GRUP. DEV/PRE preserven gates i redirecció QA. TEST/local no admesos.

Prerequisits: SIF_ENV=production, BD factures, lector WEB gestio o web segons tall aprovat, perfil SMTP original verificat, cutoff SIF_COURSE_LEGACY_NOTICES_START_AT aprovat, migracions i QA.
- SIF_GIFT_DENIED_NOTICE_ENABLED=1, SIF_REDSYS_GIFT_CUTOVER_ENABLED=1, SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED=1, SIF_NOTIFICATION_ALLOW_PRODUCTION=1: permeten scope REGAL; inspecció sense escriptura per defecte.
- SIF_GIFT_DENIED_NOTICE_ENQUEUE_PROD_ENABLED=1: encola exclusivament REGAL.
- SIF_GIFT_DENIED_NOTICE_SMTP_PROD_ENABLED=1 i SIF_NOTIFICATION_SMTP_ENABLED=1: autoritzen SMTP només amb els gates anteriors.
- Flags nous OFF a l'exemple PROD. No posar-los a 1 fins acceptació expressa. Aturar primer SMTP i després enqueue si cal suspendre.

El renderitzador i l'enllaç admeten pay.prisma.cat només en l'entorn correcte. La retirada real d'intents i l'OTP de checkout (#2038/#2137) no s'amplien en aquesta PR de notificacions; mentre no siguin autoritzats i verificats en PROD, el compositor manté el fallback de contacte, sense botó ni instruccions de transferència. No simular un reintent verificat. La transferència manual (#2086) manté la seva validació separada.

Regressions preparades al runner run-gift-denied-notice-no-db.php; no equivalen a proves executades. Pendent PHP/MySQL8/SMTP, verificació de configuració efectiva, cron, concurrència KO→retry→OK i callbacks tardans. Cap modificació de main, secrets, flags reals, DDL, hosting ni enviament.
