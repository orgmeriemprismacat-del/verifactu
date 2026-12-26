# DEC-INTRA-GATEWAY-RUNTIME-LOAD-2026-12-25-01 — Arrencada dels apartats INTRANET DEV

**Aprovació expressa de Meriem 25/12/2026:** revisar altres bloquejos de càrrega i corregir-los, integrar amb main en mode transitori i sense activar flags. Implementació i proves locals en aquesta PR; hosting i desplegament NV. No modificar política fiscal, rols, permisos, CSRF, HMAC, llistes de gates ni secrets.

## Causa i decisió

Els gateways validaven host, HTTPS, DocumentRoot, ruta i fitxer, però no carregaven necessàriament el runtime privat abans de requerir el controlador. Hi ha almenys 23 pàgines/AJAX (p. ex. consulta factura, document, situació econòmica, baixa, USOC i UC090) que consulten paràmetres o flags abans de la revalidació comuna; si només es defineixen al fitxer INI, el circuit podia quedar bloquejat malgrat la configuració operadora. Alguns controladors carregaven el runtime pel seu compte; no afegir una còpia del loader a cada controlador.

- `IntranetPublicBoundary::enforce` valida primer la frontera i després carrega, una vegada per petició, `IntranetRuntimeEnvironment`. No crea valors, no importa claus fora de l'allowlist, no activa cap flag, no concedeix permisos, no modifica controls de negoci. L'error de configuració es registra amb referència i codi controlat; comportament fail-closed. Un DEV amb SIF_ENV diferent de development no és admès. La selecció PRE/PROD del terminal vinculat conserva els gates existents.
- Una ruta relativa de `INTRA_RUNTIME_SECRETS_FILE` en DEV es resol com des d'Inici, a partir de public/, fins i tot si després el gateway fa chdir. No canviar el contracte del paràmetre explícit del mètode ni dels altres entorns. La frontera privada rebutja també public/ encara que DOCUMENT_ROOT no estigui disponible.
- 27 controladors de pàgina amb l'alerta genèrica ara capturen les inclusions i classifiquen dependències, mètode, sessió, ACL i render. No exposar una excepció, SQL, credencials o rutes absolutes. El log `INTRA_SECTION_LOAD` conserva referència, fase, HTTP, classe limitada, errno MySQL i nom/linia de fitxer. No confondre una caiguda DB 503 amb sessió 401 ni convertir una denegació 403 en accés.
- Tres inclusions UC130 apunten directament a app/ (CommercialService i LegacyCommercialSources), sense exigir wrappers de l'arrel. El pin PRE/PROD de contextos de lectura ara comprova les implementacions app/ realment executades, no els wrappers. Es manté el digest i els controls, no es modifica el seu valor operatiu.
- Dos enllaços CSS de comunicats a fitxers inexistents passen al CSS compartit existent. No restaurem la UI antiga ni habilitem apartats retirats.

## Abast i proves

Revisió estàtica de 917 PHP sota app/public/uc130, inclosos arxius de còpia que no s'executen; 3191 inclusions literals analitzades. Les integracions externes sota private/vendor, Google i SMTP, i configuració UC130/WEB pròpia del hosting no es poden acreditar amb el repo; no crear falsos vendors ni valors de connexió. Mantenir gates i dependències privades. Els tests de gateways s'actualitzen per verificar les parelles reals (no recompte històric de 60), la redirecció intencionada de Notificacions i 96 variants de rutes netes sense fer HTTP. IDs d'inventari amb referències de codi: ACC-001, ACC-002, ACC-003, ACC-004, ACC-006, ACC-007, ACC-008, ACC-009, AL-001, AL-002, AL-008, AL-009, AL-010, AL-011, AL-012, AL-013, AL-014, AL-015, AL-016, AL-017, AL-018, AL-019, AL-020, AL-021, AL-022, AL-024, FAC-001, FAC-002, FAC-003, FAC-004, FAC-005, FAC-007, FAC-008, FAC-009, FAC-013, FAC-014, FAC-015, FAC-016, FAC-017, FAC-018, FAC-019, FAC-020, FAC-021, FAC-022, FAC-028, FAC-044, CUR-002, CUR-003, CUR-004, CUR-009, CUR-010, CUR-011, CUR-013, CUR-015, CUR-016, CUR-017, CUR-018, CUR-019, CUR-020, CUR-021, CUR-022, CUR-023, CUR-024, CUR-025, CUR-026, CUR-027, COM-001, COM-002, COM-003, COM-004, COM-005, COM-006, COM-007, TUT-003, TUT-004, DAT-002, SIF-001, SIF-002, SIF-003, SIF-004, SIF-005, SIF-007, SIF-008, SIF-009, DES-001, DES-002, DES-003, DES-004, DES-005, DES-006, DES-007, DES-008, DES-009, DES-010, DES-011, DES-012, DES-013, DES-014, DES-015, DES-016, DES-017, DES-018, DES-019, DES-020, REG-001, REG-004, REG-005.

- PHP WASM: 94 gateways pàgina, 176 AJAX, 96 variants rutes; fixture de runtime/diagnòstic 14 PASS; pins canònics 8 PASS; extra keys 33 PASS; fragment inert de 280 claus PASS; sessió FAC044 24 PASS; UC007 19 PASS. Lint dels 37 PHP modificats/afegits PASS. El test UC076 antic de transport sintètic requereix PHP sense mysqli; les aprovacions s'han comprovat en una prova nova sense obrir connexions. No MySQL real, no HTTP de hosting ni FTP. No migracions, ni canvis de secrets ni flags.

## Pins i desplegament

Els pins DEV del bootstrap i context de lectura no canvien respecte #2277. La correcció del digest i dels contextos canònics implica requalificar PRE/PROD quan els seus gates d'identitat estiguin autoritzats. Candidat calculat sobre la base revisada (no és aprovació):

- `SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256=a06b9ed154b2e61db02b9b88ae333540d6f468ae1b0b8653eba712dd5dd2ff14`
- `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB=8884aea3a6e5bca89d0937c843998c2656030cc8`
- `SIF_UC001_APPROVED_READ_CONTEXT_BLOB=3797ed8cd43d91ad68b57af9e05f75b01e6a7b5a`
- `SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB=14e20c6ea27cf042eda2a7e7bf955d6a1b54e99d`

No incorporar els pins al runtime de manera automàtica. Verificar el desplegament FTPS dels fitxers exactes i la càrrega d'Inici, apartats, AJAX, gate OFF/ON segons configuració ja aprovada; en cas de manifest incomplet, compartir la referència de diagnòstic i log associat, mai el contingut de l'INI.
