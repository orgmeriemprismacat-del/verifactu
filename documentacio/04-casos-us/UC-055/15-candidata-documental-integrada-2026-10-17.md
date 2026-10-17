# UC-055 — Candidata conjunta de generació, reintents i custòdia (17/10/2026)

## Tall i objectiu

- **Main base immutable:** `eedccad53b4b5a67bbdd7dc786590c71ec746fcd` (tree `a816e2ac5986c2fe4dae0930aa7a6dfc455eada7`).
- **Branca candidata:** `integration/uc055-pdf-qr-custody-20261017`; PR contra `main`, **DRAFT i sense merge**.
- **Codi font traslladat per SHA Git existent**, sense reimplementar altres fronts:
  - **#921** head `03bbf3122e70276e4798b37efebd0df125d1c842`: `DocumentRepository`, `DocumentJobRepository`, tres runners i CI. Evita contingut buit, false-success PDO, IDs fora de rang i reutilització idempotent incoherent.
  - **#928** head `6e618a0f70e38469fd7cb507fc62c93231244b35`: `PrivateDocumentWriter`, `run-document-worker.php`, `VerifactuFiscalPdfRenderer`, proves pures i integració, decisió aprovada de PDF+QR i dossiers. Inclou selectivament la font #977 tancada sense merge; no crea un guard alternatiu.
  - **#923** head `f57e0258cd0561c76a97d839050dd877465fa3c2`: `DocumentDownloadId`, `documents/download.php`, prova d'IDs i documentació UC-036. No altera HMAC/anti-replay/ACL.
  - **#876** head `e5e60fccc4840f25534ad1611792f58926ed67d7`: només `PrivateDocumentStore` (rebuig de bytes buits) sense copiar la cerca UC-007. #939 conté el mateix blob lector, per això **no es duplica**.

Aquesta candidata **no es considera integrada a main**. Les PR d'origen no es tanquen ni es fusionen automàticament. Els deltes originals han estat transferits com a blobs Git, no reproduïts ni reescrits.

## Abast funcional final aprovat

La decisió **DEC-UC078-FORMATS-2026-10-16-01** fou acordada per la responsable i està inclosa com a fitxer propi a la candidata amb una entrada additiva al registre de decisions actual de main. Document per al destinatari: **PDF amb QR fiscal incorporat**. L'XML de registres AEAT queda al seu circuit propi; **no** s'habiliten Facturae/XML ni PNG QR independents. Cap dada històrica de `document_job` / `factura_documents` no s'elimina ni es reclassifica.

## Recorregut SIF integrat en codi a la candidata

1. `InvoiceService` / servei de facturació encola atòmicament `document_job` PDF a partir d'UUID i versió del generador; fallada en aquesta transacció impedeix un fals `PENDING`.
2. CLI `sif/scripts/run-document-worker.php` comprova l'arrel privada **fora del DocumentRoot** abans de crear una connexió i reclamar jobs; el filtre executable continua essent exclusivament **PDF**.
3. `FiscalDocumentJobProcessor` verifica el snapshot ALTA immutable, reclama/reintenta amb lease i genera PDF/QR mitjançant el renderer; el PDF exigeix capçalera/EOF i identitat fiscal congelada.
4. `PrivateDocumentWriter` comprova ancestres/symlinks abans de `mkdir`, publica sense sobreescriptura, rellegeix i hash SHA-256; una caiguda posterior es reconcilia amb els **mateixos bytes originals**.
5. `DocumentRepository` persisteix hash i path, `DocumentJobRepository` tanca el job `COMPLETED` a la mateixa transacció SQL; els errors van a `RETRY` / `ERROR` + incidència, no a una segona factura ni a un reinici silenciós d'ERROR.
6. `documents/download.php` valida ID estricte, autenticació HMAC i permisos del servei abans de la lectura amb `PrivateDocumentStore`. El lector rebutja fitxer buit, absent, fora de custòdia o amb SHA distint. L'adaptació final d'UI/portal és frontera UC-007/080 i s'ha de verificar independentment, no duplicar #939.

**Responsabilitat delimitada:** aquesta candidata integra el codi funcional SIF dels documents; no importa canvis econòmics de #939 ni promou el generador llegat de `codi-drive` o `original`.

## Comprovacions i evidència

- **#921:** 49/49 proves PHP sense DB sobre blobs originals (evidència de la PR font, no un PASS automàtic d'aquest nou commit).
- **#928:** proves unitàries i runners sintètics de custòdia/worker/renderer documentats a les fonts de la PR; no són un E2E d'aquest nou commit.
- **#923:** 27 comprovacions pures del parser d'ID reportades a la PR font; pendents de reexecutar en la candidata.
- **Lector privat nou:** `sif/tests/run-uc055-private-read-no-db.php`, 10/10 PASS local PHP 8.4.24 amb `PrivateDocumentStore`, `SifException` i autoload de blobs Git exactes. No fa cap connexió DB ni escrit fora de temporals propis.
- **CI candidata:** workflow dedicat per lint i runners pures; si GitHub Actions continua retornant `failure` amb `steps=[]`, el resultat és **CI NO ACREDITADA**, no inferir un error funcional.

**Gates d'entorn expressament diferits:** MySQL8 TEST exclusiva i migrada, E2E de PDF+QR amb relectura òptica sobre bytes custodiats finals al SHA compost, permisos `private/`, HMAC/ACL/rols/anti-replay en HTTP, cron i workers reals, recuperació d'errors en host, SMTP i AEAT segons dependències. **Crash #696 ajornat explícitament** fins a DEV complet i TEST aïllada; no executar `--apply` ni proves destructives a una BD compartida.

## Criteris de finalització

- **IMPLEMENTAT A BRANCA:** fonts SIF combinades i documentades, decisions versionades; no equival a integrada a `main`.
- **PROVAT LOCALMENT:** només proves amb execució real i blob SHA acreditat; evidències anteriors per PR no equivalen a E2E conjunta.
- **VERIFICAT A L'ENTORN:** pendent d'autorització i disponibilitat de TEST/PRE; no bloqueja descriure codi complet, però sí declarar la UC operativa.
- **DESPLEGAT:** NO. Sense merge a main, FTP, DDL, migració, flags, enviaments fiscals o correus.

## Preflight estàtic del manifest de lliurament PAY-DEV

**Defecte nou localitzat i corregit en aquesta candidata:** el parser de descàrrega `sif/src/Service/DocumentDownloadId.php` existeix a la font exacta de #923, però **no figurava** a `sif/config/pay-domain-deployment.json` del main base. Si s'hagués construït un release PAY segons aquell allowlist, l'endpoint PHP hauria invocat una classe absent. **No s'afirma que existeixi aquesta fallada al hosting actual**, que no s'ha consultat.

La candidata incorpora exactament una entrada additiva `src/Service/DocumentDownloadId.php` al manifest, preservant totes les entrades de main. El workflow `uc055-combined-pdf-custody.yml` comprova que els **8 fitxers runtime** de l'endpoint/worker/repositoris/writer/reader/renderer/parser figuren **una única vegada** en el manifest; el canvi de manifest també activa el workflow quan hi ha runners disponibles.

**Verificació executada del fitxer GitHub:** JSON parsejat, 8/8 paths presents exactament una vegada; blob manifest `64874961ec355dbe07e327c83e027e2735aa000e`. [Evidència de manifest i límits](../../05-proves-i-evidencies/UC-055/2026-10-17-manifest-runtime-8-pass.json).

**Límit:** és un preflight de **codi versionat**, no una validació de fitxers a `htdocs/` ni permís per FTP o activar el worker. Requereix comprovar a l'entorn real directori privat fora de DocumentRoot, configuració, SSL/HMAC, permisos i dependències abans de producció. Crash #696 segueix ajornat.

## Seguiment de proves d'entorn ajornades

La [incidència #1087](https://github.com/orgmeriemprismacat-del/verifactu/issues/1087) conserva la checklist detallada de DEV/TEST, permisos de custòdia, migracions amb entorn aïllat, jobs idempotents i concurrents, QR òptic sobre PDF final, HMAC/ACL, notificacions i PRE/PROD. La prova física de caiguda **#696** manté explícitament el seu bloqueig original; #1087 només hi enllaça.

**Com qualificar el resultat:** el codi documental queda **IMPLEMENTAT EN LA CANDIDATA #1084**, amb trasllat selectiu de 31 blobs existents i el nou guard de manifest; això no implica ni fusió a main ni `VERIFICAT`/desplegat. Cap prova d'entorn exigeix intervenció de la responsable en aquesta fase de desenvolupament; l'execució queda anotada per a una fase posterior autoritzada.

