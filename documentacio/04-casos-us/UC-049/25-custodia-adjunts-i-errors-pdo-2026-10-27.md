# UC-049 · 25 — Custòdia d'adjunts i errors SQL de notificacions (27/10/2026)

**Abast:** correcció del circuit automàtic compartit que la UC-049 consumeix. La UC-058 continua propietària de claims/SMTP/ACK; la política de destinataris reals segueix [PENDENT #1374](https://github.com/orgmeriemprismacat-del/verifactu/issues/1374). Codi en PR #1188; no equival a fusió, activació, desplegament o missatge enviat.

## Resultat implementat

- `NotificationMailComposer::readyInvoicePdf()`: substituït el lector manual `realpath/file_get_contents` per `PrivateDocumentStore::readVerified()`, el lector fiscal ja canònic a la UC-080. Per cada factura es valida UUID, metadades de document `READY`, referència `STORAGE_REF` o ruta privada antiga, SHA-256 vàlid, bytes sota arrel privada, symlinks dels ancestres, mida i revalidació després de llegir. Després s'exigeix una capçalera PDF i `%%EOF`. La comprovació de destinatari contra ALTA immutable continuava **abans** dels bytes.
- `NotificationMailComposer::find()`: `prepare/execute=false`, SQLSTATE de fallada o tipus de fila malformat es tracten com a **error**, no com a no-trobat. Només absència amb SQLSTATE de no dades permet `null`. Afecta també relectures de PACK/REGAL i CHARGE confirmat.
- Consulta a `respGrups`: `prepare/execute/fetchAll` tenen comprovació del resultat i SQLSTATE, mantenint cardinalitat exacta d'un responsable.
- `Uc049DevQaInvoiceMailComposer`: comprovació del `SELECT` i SQLSTATE del correu fiscal abans de preparar un PDF QA. No canvia l'adreça de destí DEV, que continua sent només la bústia privada de prova.

## Regressions preparades

- `sif/tests/run-uc049-shared-pdf-custody-no-db.php`: fake PDO amb PDF temporal, hash correcte/incorrecte, fallback de ruta, document absent, ruta fora d'arrel, symlink, contingut no-PDF i fallada de SELECT.
- `sif/tests/run-uc049-notification-read-failclosed-no-db.php`: fake PDO amb fila, absència legítima i errors de `prepare`, `execute`, `fetch` i SQLSTATE.
- `sif/tests/Contract/uc049-mail-boundary-no-db.cjs --strict`, suite offline i workflow actualitzats. Comprovacions **estàtiques exactes de fonts GitHub 21/21** en aquesta continuació. Aquestes comprovacions no són execució nativa dels runners.
- **PENDENT D'EXECUTAR:** suite PHP/Node completa i entorn MySQL TEST, SMTP, HMAC/HTTP, PDF/QR òptic, concurrència i hosting. GitHub Actions amb zero passos no és un resultat funcional.

## Estat i límits

Aquesta tasca resol una via de lectura privada inconsistent i errors SQL silenciosos en el runtime, però **no dóna drets de recepció** als contactes per coincidir amb el correu de l'ALTA. El circuit de factura/document/avís manual a destinataris reals continua sense aprovació de la política de #1374; les PR de GRUP/UC058 pendents requereixen conciliació pel seu propietari. **No marcar UC-049 global com a DESENVOLUPAMENT COMPLET** fins a implementar la decisió i cobrir el recorregut complet, separant desenvolupament, proves i desplegament.
