# UC-063 · Composició de validació integrada (18/10/2026)

> **ESTAT POSTMERGE · 18/10/2026 — SUPERADA PER AQUESTA NOTA la qualificació anterior de "candidata no fusionada".** La PR d'integració [#1151](https://github.com/orgmeriemprismacat-del/verifactu/pull/1151) figura `merged=true`, squash `69f3696fcd0de263e0c15e0880e0a80e51eb2ca5`. Arbre de `main@69f3696fcd0de263e0c15e0880e0a80e51eb2ca5`: `6a345c22d9ba8ac7419bc8ad3e4d9618403afe35`, exactament el mateix de la candidatura examinada `7786c7155cefc250c3f8da209e78a45e16e80b28`. Per tant, els 68 fitxers d'origen i aquest dossier són codi/documentació **INTEGRATS A MAIN** en bytes, no merament en branques. Els quatre PR d'origen es preserven com a procedència, no s'han fusionat per separat. **Continuem NO-GO d'entorn**: sense PHP de suite acreditat, MySQL/TPV/E2E ajornats, cap DDL, flags, FTP o desplegament. Els apartats següents reflecteixen les etapes històriques de composició anteriors al merge.


> **CANDIDATA TÈCNICA, NO FUSIÓ DE PR NI DESPLEGAMENT.** Aquesta branca fa una composició literal dels blobs ja publicats als fronts propietaris i afegeix exclusivament aquesta evidència de coordinació. No és una PR competidora ni autoritza la mutació econòmica, la BD, el TPV o cap flag.

## Base i procedència

- Repositori: `orgmeriemprismacat-del/verifactu`.
- Base canònica contrastada: `main@f6bb6fc926494f4ce4bb77bff9c37a749f186116`.
- PR #852: `4b14f7a7c016f7e52ac2d64016604b11a07f6e65`, 41 paths propietaris (parser genèric i F-03).
- PR #996: `ad00255b382b47468746385e26e1f59923e79ceb`, 10 paths (parser CURS).
- PR #1093: `346de7a75d818c5999e2097a3442d1f1d7985c1a`, 16 paths (API de creació/preflight).
- PR #955: `0f8f1c00a124adc7cfddccb5e2cd0941ee4b1078`, 1 path (README UC-063).
- **68 paths d'origen, 0 solapaments entre propietaris; 1 fitxer additiu de composició.** La branca anterior queda preservada a `archive/uc063-compose-pre-f6bb6fc-ad0cfc7-20261018`.
- Diferències noves des de `main@055e37d75ff5981290f998a5560f0a9eaeb0a670`: 21 commits, 16 paths d'UC-087/AEAT, **cap path coincident** amb les quatre PR. Es preserven els nous blobs de main.
- `original/` i `codi-drive/` es mantenen immutables, sense secrets o dades de producció.

## Contracte compost: revisió estàtica

- `RedsysPaymentIntentService.php@516fd963e7b4d9b43b50977a4219a53ed23cd01c`: DS_ORDER literal, IDPAG canònic, guard F-03, journal i claims.
- `RedsysCoursePaymentIntentService.php@f648618e9255a8a7a27aba44d4fe32b8328ff205`: enter positiu canònic i controls comercials CURS.
- `public/api/redsys/course-intent.php@8e69e167f7a1c452c6b13c8667bc4d9889d587ce`: HMAC, cos acotat, IDPAG canònic, errors 5xx constants.
- `scripts/preflight-redsys-course.php@5ead4d80eef86203d4a34e58591d70a5310a3d3a`: journal signat, retirada, taules exactes i extensions.
- `RedsysCoursePaymentStatusService.php@9382c59182d32a516ba325e37f96e893ac961d36` i `RedsysNotificationRepository.php@f3b36682c0ef3013c0392319ba9341e898ac4e92`: blobs integrats a main preservats exactament.
- `run-uc063-generic-create-pre-sql-no-db.php@286d895dc5835982c1ed517495ed9dc5a8532072`: 22 casos declarats; no atribuir execució completa a aquesta composició.
- La PR #976, fora del lot, conserva el lector status `9382c591...` segons contrast de la branca `38e48a361abfd6bcb6b14ed5e82d83d6de8bba34`; segueix sense integració autorizada.

## Estat real de proves i integració

| Comprovació | Estat |
| --- | --- |
| Paths dels 4 fronts, SHA de Git i absència de solapaments | **PASS estructural** |
| Comparació contra main nou, sense perdre canvis UC-087 | **PASS estàtic** |
| Comprovació d'invariants HTTP, parsers, journal i lector status | **PASS estàtic** |
| GitHub Actions run 39081037370: PHP 8.2/8.4 | **NO EXECUTAT**: `failure` amb `steps=[]`, sense runner |
| GitHub Actions run 39081037356 | **NO EXECUTAT**: job `pure` sense passos ni runner |
| GitHub Actions run 39081036758 | **NO EXECUTAT**: zero jobs |
| PHP `-l` i 22 casos sobre el HEAD compost | **NO EXECUTAT EN AQUEST TALL** |
| MySQL 8, concurrència, migracions, HMAC/TPV Redsys, E2E, SMTP, PDF/QR, AEAT i hosting | **AJORNATS / NO EXECUTATS** |

**No s'ha fet** merge a `main`, FTP, desplegament, DDL, execució de migracions, activació de flags ni càrrec real. Qualsevol integració definitiva exigeix autorització expressa, revisió de les dependències dels propietaris i verificació dels SHA en el moment de l'operació. La composició no converteix quatre PR DRAFT en funcionalitat desplegada.

## Reconciliació i autorització d'integració de codi · 18/10/2026

**Aquesta secció SUPERa només l'estat de base/autorització d'integració de les fotografies anteriors.** La responsable ha demanat expressament **integrar el codi pendent** després de la composició. No ha autoritzat desplegament, execució de migracions, moviments econòmics, canvis de flags ni proves d'entorn destructives.

- **Nou tall de `main` abans de la PR d'integració:** `59e0ef56ade92a3cc46469a287441e8de6736ce9`. El delta des de `main@f6bb6fc926494f4ce4bb77bff9c37a749f186116` afecta només governança i documentació UC-087 (4 rutes), sense solapament amb els 68 fitxers de les quatre PR.
- Els 68 blobs de #852/#996/#1093/#955 s'han reaplicat per SHA sobre el nou arbre de main; aquest document és l'únic fitxer addicional de la candidatura (69 en total). El codi `sif/src/Service/RedsysPaymentIntentService.php@516fd963...`, el lector `RedsysCoursePaymentStatusService.php@9382c591...`, els guards de custòdia i les dependències UC-003/UC-087 de main es preserven.
- Les quatre PR de procedència continuen identificades pels seus HEADs anteriors i **no s'han fusionat separadament**. La composició autoritzada evita reemplaçaments complets successius de les classes compartides.
- **Verificació de fitxers: PASS estructural**; manca evidència de `php -l` i execució nativa dels runners sobre el HEAD complet. GitHub Actions mostrava runs amb zero passos i runner buit. **No convertir aquests errors d'infraestructura en fallada funcional ni en PASS.**
- El futur resultat de merge només serà un estat de **codi integrat a main**, no un GO de funció bancària/fiscal. Comprovar la integració efectiva per SHA de `main`, comparar blobs i registrar el commit de fusió abans de declarar el tall complet.
- Proves MySQL 8, concurrència, Redsys sandbox, HMAC real, AEAT, SMTP, PDF, QR, hosting, DDL i desplegament continuen explícitament **NO EXECUTATS / AJORNATS**.

