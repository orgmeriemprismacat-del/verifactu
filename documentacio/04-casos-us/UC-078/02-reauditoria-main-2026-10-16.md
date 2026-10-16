> **Continuació vigent:** [implementació PDF amb QR i consolidació #977 → #928](03-implementacio-pdf-qr-2026-10-16.md). **DEC-UC078-FORMATS-2026-10-16-01 aprovada:** PDF amb QR per al destinatari; XML només comunicació AEAT. 6/6 custòdia, 9/9 límit/entrada worker i 7/7 renderer PASS locals. El guard és al writer existent: **SUPERADA PER aquesta consolidació** la dependència d'una classe nova al manifest. #977 coberta i tancada sense merge; branca preservada. #876/#921/#923 i proves finals pendents; UC encara no integrada ni desplegada.

# UC-078 · Reauditoria i consolidació del 16/10/2026

**Baseline immutable:** `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, reconsultada al final sense canvi.
**UC PARCIAL / NO-GO operatiu.** Fonts recuperades selectivament amb el connector GitHub: no checkout complet, no hosting.
Aquesta passada revisa les fonts, no hereta els PASS d'auditories anteriors.

## Autoritat i abast

Llegits AGENTS, README arrel/documentació/SIF, registre canònic, protocol, decisions de fraccionament, fitxa històrica UC-078, dossier #928, plantilla de PR i entorns.
Regles aplicades: DEC-GOV-2026-10-11-01, DEC-DOC-PDF-2026-10-12-01 (job atòmic), DEC-DOC-RETRY-2026-10-12-01 (bytes originals) i DEC-DOC-2026-10-12-01 (QR del PDF final). No es decideix cap format XML ni s'introdueix una regla fiscal.
**SUPERADA PER aquest tall**, dins d'UC-078, la lectura literal dels estats històrics «implementació en branca» dels tres documents de decisió: el job central i la recuperació són presents a main; les correccions #928/#977 continuen en branca. Els documents originals es preserven amb data i context.

## Recorregut comprovat estàticament

1. `InvoiceService` invoca `withPdfJob` dins de la transacció d'emissió/replay; `DocumentJobRepository::ensurePending` identifica UUID_FACTURA + PDF + GENERATOR_VERSION. No es crea una nova factura per un error documental.
2. `scripts/run-document-worker.php` construeix renderer, writer i processor amb `documentTypeFilter: 'PDF'`. El filtre arriba al claim, recuperació i incidències terminals. XML AEAT de `Aeat/XmlCodec.php` pertany al transport de registres, no és factura XML per al destinatari.
3. `InvoiceDocumentSnapshotRepository` llegeix ALTA immutable, verifica hash/identitat, camps duplicats del snapshot i originals de rectificativa. `VerifactuFiscalPdfRenderer` consumeix aquest snapshot i integra el QR; `AeatInvoiceQrUrlBuilder` calcula la URL. La lectura del codi no acredita contingut fiscal ni lectura òptica en hosting.
4. `PrivateDocumentWriter` publica amb hard link sense sobreescriptura, rellegeix bytes i SHA-256. Clau: `factures/<uuid>/pdf/<hash-versio>-<uuid-job>.pdf`. `factura_documents` READY i `document_job` COMPLETED es confirmen en transacció, comprovant lease/attempt i hash.
5. Error després del commit fiscal: RETRY amb backoff; esgotament: ERROR i incidència amb journal. Caiguda després de publicació: lectura dels mateixos bytes, comprovació PDF mínima i registre sense nou render; lease final expirada té recuperació específica abans de terminalitzar. No s'ha executat aquesta caiguda.
6. `POST /api/documents/download.php`: HMAC, resolució d'abast, `InvoiceDocumentAccessService`, política d'autorització, lectura hash a `PrivateDocumentStore` i audit ALLOWED/DENIED/FAILED. La conversió permissiva del document_id de main és propietat de #923; bytes buits, de #876/#921.
7. El worker obre incidències, però no envia directament correu al destinatari. Notificacions/SMTP tenen consumidors separats; no acreditats aquí.
8. `recover-missing-pdf-jobs.php` i `InvoicePdfJobRecoveryService` separen consulta i aplicació. No invocats, ni tan sols per inferir l'estat de dades reals. ERROR no s'ha de rearmar automàticament.

## Codi i procedència

| Fitxers necessaris | Classificació i resultat |
| --- | --- |
| InvoiceService, DocumentJobRepository, snapshot, processor, renderer i QR URL sota sif/ | JA CONSOLIDATS a main per a PDF; preservats |
| PrivateDocumentWriter | ADAPTAT / PENDENT D'INTEGRACIÓ a #928, guard abans i després de mkdir; no segona implementació |
| PrivateDocumentWriterTest + runner UC078 | ADAPTAT/NOU a #928; ampliat en aquesta passada amb symlink extern i dangling |
| Worker + PrivateDocumentRootGuard | ADAPTAT/NOU / PENDENT D'INTEGRACIÓ a #977; no copiats a #928 |
| PrivateDocumentStore / DocumentRepository / endpoint download | JA CONSOLIDATS com a infraestructura, correccions PENDENTS #876/#921/#923; intactes |
| codi-drive/intranet-actual/ajax/alumnes/descarregaFactura.php | SUBSTITUÏT per la custòdia SIF per a documents fiscals nous: genera un PDF legacy temporal, POST/same-origin/guard i neteja. No té semàntica de job immutable. No promocionat |
| original/intranet/ajax/alumnes/descarregaFactura.php | SUBSTITUÏT en aquest recorregut: GET/sessió/generaFactura; referència immutable, no restaurada |
| intranet/ajax/alumnes/descarregaFactura.php | ABSENT al tall (404), sense deduir que falti la descàrrega SIF: existeix l'endpoint canònic anterior |
| Fitxa històrica uc-078.md | PENDENT DE REVALIDACIÓ completa; no promocionada en bloc |
| Dispatcher/artefactes XML o QR independents | PENDENT DE DETERMINAR/DECISIÓ fora del worker PDF inspeccionat; suport de tipus a BD no és implementació executable |

Els SHA dels fitxers llegits consten a [l'evidència](../../05-proves-i-evidencies/UC-078/2026-10-16-reauditoria.json). La mostra codi-drive és concreta: no s'ha fet inventari recursiu nou de tot codi-drive ni es reutilitza com a prova el recompte històric de 41 entrades. Diferència amb origen no significa defecte.

## PR i SHA consultats

| PR | Estat al tall | HEAD |
| --- | --- | --- |
| #928 | OPEN, sense merge; front actualitzat | `b177794cf5f8697868b921b4bb04d23b10e5f826` abans; tests nous `dbd4dfcde102c4e7cf82310852411f4d6c405f49` |
| #977 | OPEN/DRAFT, sense merge | `95d75fc0500f3bdedf90ee048643c9a2aee6e828` |
| #876 | OPEN, lectura/proxy | `e5e60fccc4840f25534ad1611792f58926ed67d7` |
| #921 | OPEN, registre documental | `c32e4597276583b9947c1a2481260b0c5a9e851b` |
| #923 | OPEN, ID descàrrega | `f57e0258cd0561c76a97d839050dd877465fa3c2` |
| #976 | OPEN, manifest compartit | `80818ba7fbb5dbbacdeca8e2db72b7f795b9d79f` |
| #967 | OPEN, manifest compartit | `d5070ab738d94c7520d22360aa591204bd31fde7` |
| #579 / #582 | MERGED, filtre PDF / documentació | `3c64e279c63981350d28be5956da2c1eff182401` / `e1a02a6aecdb56d14ce24e78f4c35eb5fa0b9e9d` |
| #822 | MERGED, consulta/documents | `727fdab89f820796c3479daea627d61f4104cc33` |

Els fitxers dels fronts adjacents no s'han modificat. El canvi executable d'aquesta passada són regressions addicionals sobre el fix existent #928: no un segon writer.

## Proves executades i controls negatius

PHP **8.3.6 CLI Linux**, sense pdo_mysql/mysqli. Fonts exactes verificades amb hash Git (corregit el salt de línia addicional de la còpia local abans de la validació final).
Dependències mínimes d'autoload/Assert/interface/excepció recuperades de la baseline; no mocks del writer, filesystem real sintètic.

| Prova | Resultat |
| --- | --- |
| Runner #928 original | 4 PASS / 0 FAIL |
| Runner ampliat a #928, writer de branca | **6 PASS / 0 FAIL** |
| Mateix runner ampliat, únicament writer substituït pel blob main | **3 PASS / 3 FAIL esperats**, exit 1 |
| Runner #977 amb guard/worker exactes | **8 PASS / 0 FAIL** |
| php -l sobre 33 còpies PHP de la mostra main/#928/#977 | **33 PASS / 0 FAIL**; no és lint de tot el repo |
| Manifest main inclou PrivateDocumentRootGuard | **FAIL estàtic**, entrada absent |
| MySQL, HTTP/ACL/HMAC reals, PDF/QR nou, SMTP/AEAT, hosting | **NO EXECUTAT** |
| Crash #696, suites destructives i recuperació --apply | **NO EXECUTAT; ajornament preservat** |
| CI del nou commit | No acreditada pels PASS locals; no s'hereta estat de runs anteriors |

Els FAIL del control negatiu demostren: creació lateral dins de custòdia, creació fora de custòdia i excepció incorrecta per symlink dangling. No són tres bugs nous independents: són variants del guard tardà UC078-FS-01. Fixtures netejades en finally, incloent sentinel extern intacte amb el fix.

L'evidència existent del 14/10, `2026-10-14-pdf-worker-sql-e2e.json`, registra vuit PDF sintètics tFPDF/Dompdf, READY/COMPLETED, hashes coincidents i lectura òptica al commit `c2d4ecb45e1ccb792bfec2708a0505dce76b59ba`. **És evidència històrica llegida**, no una prova nova d'aquest tall, ni certificació del hosting.

## Pendents i condicions de sortida

- **Codi en branca:** revalidar i integrar #928/#977/#876/#921/#923 sota autorització de merge. No donar-los per resolts a main.
- **Manifest:** main no declara `src/Service/PrivateDocumentRootGuard.php`. #976/#967 ja editen `sif/config/pay-domain-deployment.json`; incorporar-ho coordinadament abans de confeccionar el paquet, conservant els seus deltes. No crear aquí una tercera variant. Prova pendent: cobertura allowlist i presència física de la classe, després de reconciliar fonts.
- **Formats:** decidir si cal XML de destinatari i PNG QR independent, esquema/semàntica i consumidor. No activar dispatcher multiformat.
- **Custòdia final:** comprovar arrel física fora de HTTP, aliases, permisos/ACL, límit, hard links i configuració real. No moure fitxers de `factures/`, `invoices/` o `rectifications/` per normalitzar noms.
- **Entorn final:** esquema/índexs/locks, dues sessions, scheduler PDF, DLQ/incidència, permisos i revocació, descàrrega per objecte, coherència hashes, lectura independent del PDF custodiat final i variants rectificativa/multipàgina.
- **Crash #696:** mantenir ajornat fins a DEV complet i TEST exclusiva `sif_test_pdf_crash`, migrada/buida i sense workers/AEAT, amb autorització específica. No usar cap BD operativa ni forçar emissions.
- **Límit residual:** no s'ha provat concurrència maliciosa del filesystem ni procedència criptogràfica independent quan la custòdia està compromesa.

DOCUMENTAT i PROVAT LOCALMENT el lot; IMPLEMENTAT a branques separades; VERIFICACIÓ OPERATIVA i DESPLEGAMENT pendents.
Cap merge, deploy, FTP, migració, BD operativa, activació de flags o missatge a tercers.

## CI observada després de publicar

Sobre `d579f659a2d9fe31f293fc652f9d2d6653f2439b`, nou workflows consten `failure`. Els jobs inspeccionats `pay-domain` (116946502469) i `sif-tests` (116946501991) retornen `steps=[]`. **CI NO ACREDITADA**: no consta execució de proves en aquests dos jobs i no s'atribueix la fallada al codi. Els PASS locals continuen separats. Aquesta anotació documental no canvia les fonts PHP provades.
