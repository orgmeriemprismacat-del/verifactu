# UC-036 · Descàrrega/consulta fiscal signada i identificador documental

> **ESTAT 18/10/2026: CODI CANDIDAT, NO MAIN.** La frontera del document i el parser `DocumentDownloadId` de la PR propietària [#923](https://github.com/orgmeriemprismacat-del/verifactu/pull/923) estan promoguts **selectivament** a `integration/uc087-uc078-secure-download-20261018`, sense modificar la PR d'origen. PDF/QR/custòdia ja són codi a main per #1170, i el lector #939; **IDOtro OFF**, sense aprovar formats XML/PNG addicionals per al destinatari.

El contracte és **POST només**, 128 KiB màxim abans de config/SQL/HMAC, autenticació HMAC abans de parsejar `document_id`, identificador decimal canònic 1–2147483647 sense casts permissius, resolució de rol `FULL`, control de factura/estat `READY|ARCHIVED`, lectura de bytes privats/hash i resposta `no-store`. L'ID no és cap permís per si mateix.

**[Dossier d'integració UC078/13](../UC-078/13-integracio-descarrega-segura-2026-10-18.md)** · [Evidència de SHA i 31 controls estàtics](../../05-proves-i-evidencies/UC-078/2026-10-18-integracio-descarrega-segura-main.json). Els runners PHP/Node `run-uc036-*` i `uc036-manifest-coverage.test.cjs` són codi incorporat de #923, no proves executades en el HEAD conjunt. Resultats històrics dels mateixos blobs, atribuïts al propietari: 27 + 23 + 6 PASS. MySQL, HTTP/HMAC/ACL real, PDF QR òptic, hosting i crash #696 **NO EXECUTATS / AJORNATS**.

**No confondre amb desplegament:** sense FTP/SQL/DDL/migracions/flags/AEAT, cap document fiscal lliurat a usuaris en aquest lot. Les decisions de formats continuen a `DEC-UC078-FORMATS-2026-10-16-01`. Registre XML AEAT separat de PDF/QR.
