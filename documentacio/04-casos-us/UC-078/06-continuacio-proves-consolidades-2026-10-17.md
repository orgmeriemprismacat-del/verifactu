> **Reconciliació de registre del 17/10/2026, revisió definitiva d'aquesta continuació:** la versió intermèdia del registre basada en un snapshot de main es considera **SUPERADA PER** la reconciliació `8d9e54d5060011d7d4ce1df74cf9e886e1f94d17`: fitxer de la PR reconstruït des del blob base `088fe59cccbf3d1bdc1db92927956c9ff2f41dad`, afegint **només quatre línies** per a DEC-UC078-FORMATS en una secció documental estable. La comparació Git base→HEAD mostra **4 addicions, 0 supressions**; així els canvis posteriors d'altres UC de main no es perden en un merge futur. GitHub retorna `mergeable=true`, `mergeable_state=unstable` per checks sense execució acreditada. Sense merge ni alteració de main.

> **ACTUALITZACIÓ POSTERIOR 17/10/2026 · SUPERADA PARCIALMENT l'etiqueta NO EXECUTAT dels runners offline d'aquesta fitxa:** [resultats reproduïts amb blobs exactes](../../05-proves-i-evidencies/UC-078/2026-10-17-offline-exact-php-results.json): **12/12 PASS** custòdia immutable, **6/6 PASS** custòdia/symlinks UC078, **9/9 PASS** worker/arrel pre-SQL; total **27 PASS, 0 FAIL, 0 SKIP**, PHP 8.4.24 Linux, `git hash-object` concordant en els 10 fitxers font i `php -l` 10/10 PASS. No s'ha executat el nou runner combinat, el renderer complet, MySQL, PDF òptic, HTTP, SMTP o AEAT. CI no acreditada, crash #696 ajornat. Aquesta evidència és de proves selectives locals reals, no pas checkout complet ni verificació de hosting.

# UC-078 · Continuació de la implementació i proves de custòdia — 17/10/2026

**Tall canònic:** `main@${main}`. **Candidata:** #928, HEAD abans de documentar `${head}`, sense merge. Aquesta fitxa continua els dossiers 01–05, no esborra els talls antics ni els PASS històrics i manté els enllaços SUPERADA PER aplicables.

## Abast aprovat i autoritat

- Llegits `AGENTS.md`, els README generals/SIF/documentació, el protocol i índex de decisions; DEC-DOC-PDF-2026-10-12-01 (job PDF atòmic), DEC-DOC-RETRY-2026-10-12-01 (recuperar bytes originals), DEC-DOC-2026-10-12-01 (QR òptic del PDF final).
- **DEC-UC078-FORMATS-2026-10-16-01**: PDF amb QR incorporat per al destinatari. XML AEAT és transport de registre, NO factura XML ni QR PNG independent descarregable.
- El registre de decisions de la candidata s'ha reconciliat contra `main@8f3fcab39b89dcd67d9331b82b5fee90eb886b8e` amb totes les decisions d'altres UC intactes i l'acord UC078 afegit. Només és vigent a #928 fins a una integració autoritzada.

## Recorregut i riscos comprobats

1. **Productor**: `InvoiceService::withPdfJob` dins la transacció fiscal, `DocumentJobRepository::ensurePending` amb clau UUID_FACTURA/PDF/versió. Errors d'encuament d'emissió nova impliquen rollback; errors documentals postcommit no provoquen una altra factura.
2. **Worker**: `scripts/run-document-worker.php` amb `documentTypeFilter='PDF'`. A #928 el writer verifica la custòdia fora del DocumentRoot HTTP abans de connexió SQL/claim. No es construeix worker XML/QR independent.
3. **Render**: `InvoiceDocumentSnapshotRepository::loadFrozen` verifica ALTA fiscal; `VerifactuFiscalPdfRenderer` utilitza dades congelades, URL/QR AEAT i exigeix bytes PDF amb capçalera/EOF. Les validacions del receptor de la UC-087 publicades a la mateixa PR es conserven. No es considera una comprovació òptica de PDF real.
4. **Custòdia**: `PrivateDocumentWriter` rebutja arrels públiques i symlinks abans de `mkdir`, publica immutabilitat per hard link i SHA-256 després de lectura. `FiscalDocumentJobProcessor` registra READY/COMPLETED, RETRY/ERROR/incidència, i recupera bytes físics idèntics després d'una interrupció, sense re-render ni reemissió.
5. **Descàrrega**: `/api/documents/download.php` + HMAC i control d'abast + `InvoiceDocumentAccessService` + `PrivateDocumentStore`, amb auditoria d'accés. Correccions de bytes buits i ID/metadata a #876/#921/#923 pendents d'integració.
6. **Notificació**: `NotificationMailComposer::readyInvoicePdf` consulta un document PDF READY, en valida ubicació i hash i només llavors el prepara com a adjunt. No cal duplicar SMTP dins del worker de documents. Aquesta consulta és estàtica; entrega SMTP real no verificada.

## Fitxers i procedència

| Fitxer o grup | Classificació |
| --- | --- |
| `InvoiceService`, `FiscalDocumentJobProcessor`, `DocumentJobRepository` (base) | JA CONSOLIDAT a main com a camí PDF, preservat |
| `sif/scripts/run-document-worker.php` | ADAPTAT a #928, guard de custòdia abans de SQL |
| `sif/src/Service/PrivateDocumentWriter.php` | ADAPTAT a #928, límits root/symlink pre/post-mkdir |
| `sif/src/Service/VerifactuFiscalPdfRenderer.php` | ADAPTAT a #928, reconeixement PDF + receptor AEAT congelat, inclou la continuació UC-087 |
| `sif/tests/run-uc078-render-custody-no-db.php` | NOU en #928, uneix renderer real amb writer real i emmagatzematge temporal |
| `sif/src/Service/PrivateDocumentStore.php` / metadata / descàrrega | PENDENT DE PROMOCIÓ pels fronts propietaris #876/#921/#923, no duplicat |
| `codi-drive/intranet-actual/ajax/alumnes/descarregaFactura.php` | SUBSTITUÏT per al PDF d'una factura SIF nova (legat temporal, no estat immutable) |
| `original/intranet/ajax/alumnes/descarregaFactura.php` | SUBSTITUÏT per a nova emissió; font conservada i immutable |
| Històric `documentacio-pendent-validacio/06-fitxes-funcionals/uc-078.md` | PENDENT DE REVALIDACIÓ completa, no promocionat |

## Proves: què s'ha executat i què no

**PASS executat ara, en PHP 8.4.24 CLI local:** `php -l` sobre el nou runner de 5.379 bytes: sintaxi correcta, i blob Git `3b0a2f5ac6b47fbf998078d96bc6889d994b07d8` comprovat byte a byte contra el fitxer local.

**Codi/proves publicades:** workflow `.github/workflows/uc078-pdf-custody.yml` inclou 7 runners independents: 4 específics UC078/UC087, unit fiscal PDF existent, custòdia immutable offline existent, i prova conjunta nova. El runner nou comprova construcció de PDF sintètic des d'ALTA, metadades de QR en HTML, custòdia privada/sha, reús sense re-render, rebuig de bytes distints, d'un PDF truncat i manipulació d'un fitxer temporal. No fa MySQL, SMTP, AEAT, HTTP, emissió fiscal ni QR òptic real.

**PASS històrics, NO reexecutats en aquesta sessió:** #928 custòdia 6/6, worker 9/9, renderer 7/7 (anteriors a UC-087); #876 52/52, #921 14/14 + 15/15, #923 27/27. No sumem aquests PASS com a E2E conjunta.

**NO EXECUTAT:** els 7 runners contra checkout completa exacta de GitHub, unit/integració MySQL, dues sessions/locks, e2e de processament real, HTTP HMAC/ACL/revocació, hosting, SMTP/AEAT, rasterització i lectura independent dels bytes d'un PDF fiscal final, PDF multipàgina/rectificatives en entorn. Els checks CI GitHub de #928 no acrediten un PASS en aquest tall. Crash #696 ajornat expressament.

## Dependències i portes pendents

- #928 és **l'única candidata pròpia** i no s'ha fusionat. #977 és font selectivament coberta, tancada sense merge, no cal afegir cap classe `PrivateDocumentRootGuard` al manifest.
- #876, #921 i #923 continuen separades i obertes. No s'ha fet cap canvi competidor a `PrivateDocumentStore`, repositoris de metadades ni endpoint de descàrrega.
- #976/#967 són propietaris concurrents del manifest compartit. Els tres runtime PHP de #928 ja figuren a la allowlist del `main` revisat, sense tocar-los.
- `main` avança paral·lelament: abans del merge autoritzat cal repetir comprovació i reconciliar el delta de #928 amb `main` i validar els blobs efectius, sense restaurar arxius de codi-drive/original.
- Configurar i provar arrel privada, rutes físiques/aliases, permisos i processos en entorn aïllat; després comprovació QR del PDF final i documents adjunts autoritzats. **No executar prova crash #696 ni scripts destructius** fins al TEST exclusiu autoritzat.

**Resultat d'aquesta continuació:** més implementació de prova integrada i governança consolidada a la mateixa PR; no es declara l'UC implementada a main, verificada en host o desplegada. **NO-GO operatiu fins al tancament de dependències i proves.**
