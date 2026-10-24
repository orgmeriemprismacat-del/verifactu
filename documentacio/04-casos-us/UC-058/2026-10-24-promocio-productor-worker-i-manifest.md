# UC-058 · Productor, worker i manifest integrats (24/10/2026)

Base `main@d457e0cb8fccdbb707f8fe9794174b9dfd4d7923`; PR font #1221 `5307d5803e3f12e32498af8d522577d2a57af615`. Contrast byte-a-byte amb base antiga `38b9f05253c668960c848f3a91224ff63683ff0a`: els dos fitxers modificats no havien patit cap canvi a main des d'aquesta base, per la qual cosa es promocionen literalment els blocs actuals de #1221 sense eliminar canvis concurrents.

Productor `CoursePaymentNotificationService.php` `1203153a67ea95d7d502e8fe83210497f621d4fe`: replay de l'avís CURS conserva el snapshot immutable del rebut originari i la resta de camps es revaliden per idempotència. Worker `process-course-notification-outbox.php` `9c3c032568bccd3961509f6bd61c1d66c9476c72`: lot finit, dry-run sense SMTP, verificació SIF CHARGE abans i després de claim, revalidació de destinatari, stop davant l'ambigüitat de SMTP, SEND false sense reintent automàtic. Manté l'opt-in `SIF_NOTIFICATION_SMTP_ENABLED` i la separació de DEV/PRE/PROD.

Manifest PAY: `sifFiles` 982→984 (només els dos paths de l'inspector #1252); `webFiles`, `webRuntimeFiles` i totes les altres propietats no canvien. Es promocionen 5 tests específics ja presents a #1221, encara no executats en aquest HEAD.

**Límit:** no hi ha cap mail enviat, cron/scheduler executat, dades de BD manipulades, migració aplicada, flags activats, FTP ni execució de les proves PHP/SMTP/MySQL8/HTTP. La notificació CURS confirmada UC-058 **no és** el SAVE_SEND de notes/acord d'UC-002 (#1237). Les dependències econòmiques/worker Redsys d'UC-023 i UC-047 requereixen reconciliació i acceptació conjunta. Segueix NO-GO.
