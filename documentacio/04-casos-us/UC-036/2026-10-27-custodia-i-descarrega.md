# UC-036 — custòdia i descàrrega, 27/10/2026

Encàrrec: «implementa el cas d'us uc-036». Es completa la verificació local del
circuit existent i es corregeix la lectura privada, sense substituir la generació
PDF/QR ja integrada per #1170 ni el contracte HMAC integrat per #1177.
Baseline inspeccionat: `159745089`. Canvis en arbre local; no fusionats ni desplegats.

## Contracte vigent i components

S'apliquen DEC-UC078-FORMATS-2026-10-16-01 i els contractes de custòdia/reintent
que referencia: el document del destinatari és PDF amb QR integrat; l'XML del
registre AEAT segueix el transport existent. No s'amplien drets XML/PNG.

- Generació existent: `FiscalDocumentJobProcessor`, snapshots fiscals congelats,
  renderitzador PDF, `PrivateDocumentWriter`, `document_job` i `factura_documents`.
- Consulta existent: POST signat → autenticador HMAC amb protecció de replay →
  `DocumentDownloadId` → scope resolt al servidor → `InvoiceDocumentAccessService`.
- Només FULL i documents READY/ARCHIVED; custòdia privada, hash verificat i
  `fiscal_document_access` persistent abans de retornar bytes; HTTP no-store.
- Correcció: `PrivateDocumentStore` invalida la memòria cau de stat i limita la
  lectura efectiva a `maxBytes + 1`, rebutjant l'excés encara que el fitxer hagi
  crescut entre la comprovació de mida i la lectura. No s'accepta un prefix truncat.

## Proves reproduïbles

PHP 8.4 en la imatge local `verifactu-php:8.4`, contenidor efímer sense xarxa
externa (`--network none`). Només dades sintètiques i fitxers temporals.

| Ordre des de l'arrel | Resultat |
| --- | --- |
| `php sif/tests/run-uc036-document-id-pure.php` | 27 PASS |
| `php sif/tests/run-uc036-signed-download-boundary-no-db.php` | 23 PASS |
| `php sif/tests/run-uc036-download-body-http-no-db.php` | 6 PASS |
| `php sif/tests/run-uc036-document-access-sqlite.php` | 31 PASS |
| `php sif/tests/run-uc007-private-store-symlink-no-db.php` | 17 PASS |
| `php sif/tests/run-immutable-pdf-custody-offline.php` | 12 PASS |
| `php sif/tests/run-pdf-fiscal-unit.php` | 28 PASS, 0 FAIL després de corregir el fixture |
| `node sif/tests/uc036-manifest-coverage.test.cjs` | PASS |

El nou runner executa els repositoris i el servei real sobre SQLite en memòria:
bytes originals READY/ARCHIVED, rol efectiu i correlació, scope absent/MINIMAL/
altra factura, estats no publicats, hash alterat, absència, excés de mida amb hash
correcte, symlink intern, prioritat STORAGE_REF, ID invàlid/inexistent i fallada
real d'INSERT d'auditoria. Aquesta última impedeix retornar bytes.
El workflow UC-036 incorpora el runner i les dependències que han de disparar-lo.

La primera execució de PDF dona 27 PASS/1 FAIL: el fixture del test d'immutabilitat
de l'adreça ometia la província obligatòria del receptor ES. Es completa el fixture
amb Barcelona; no es relaxa cap validador fiscal ni cap assert. La reexecució
completa del runner PDF dona 28 PASS/0 FAIL. Total final: 144 comprovacions PHP
correctes, més el control Node del manifest PAY. `git diff --check` correcte.

## Límits

SQLite no acredita locks, concurrència ni durabilitat MySQL. El runner HTTP
exerceix 405/413 abans de configuració/SQL; el runner HMAC utilitza claims simulats.
Els tests PDF no acrediten lectura òptica del PDF final al hosting. El control de
creixement concurrent de fitxers es corregeix al codi; no es presenta com a cursa
reproduïda. No s'executen migracions, AEAT, SMTP, flags ni operacions al hosting.
Resta la validació conjunta MySQL/HTTP autenticat, worker i eines QR reals per
certificar el cas en l'entorn objectiu. Implementació local i validació d'entorn
són estats independents; aquest increment no declara el desplegament ni el
tancament operatiu de tota la UC.
