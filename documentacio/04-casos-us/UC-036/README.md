> **Manifest PAY del parser corregit a la #923 — 18/10/2026:** [dossier 04 (addenda SUPERADA PER)](04-prova-signatura-replay-i-scope-2026-10-18.md). `src/Service/DocumentDownloadId.php` consta al manifest de la branca amb una única alta, comprovació estàtica PASS. **Encara absent a main** i pendent de conciliació amb #967/#976, CI i desplegament. La CI no és un PASS d'entorn.

# UC-036 · Generar / consultar PDF, QR o XML

**Estat de la revisió del 15/10/2026:** auditoria sobre `main` `6f72def5b5b638e0582733a174190da7717bd9c6`, amb una correcció limitada en branca. **PARCIAL / NO-GO funcional i operatiu**; documentar o publicar una PR no equival a acabar la UC.

- [Auditoria contrastada i consolidació](01-auditoria-i-consolidacio-2026-10-15.md): versions, flux real, classificació main/codi-drive/original, excepcions, decisions, dependències, proves i entorns.
- [Evidència de regressió PHP pura](02-evidencia-proves-pures-2026-10-15.md): què s'ha executat i què no.

## Fronteres

- **UC-036:** estat, generació/consulta de metadades i identificació de l'artefacte documental.
- **UC-078 / UC-055:** job, renderer, custòdia, reintents, recuperació i incidències.
- **UC-080:** autenticació, autorització FULL, bytes immutables i auditoria d'accés.
- **UC-007:** consulta de la factura i metadades; **UC-001/004/005:** emissió/rectificació, no modificades per aquesta auditoria; **UC-009:** transport AEAT, independent de l'XML de factura electrònica.
- **UC-049:** enviament de comunicacions, no acreditat com a part executable automàtica d'aquest recorregut.

No revalidem en bloc l'històric: [fitxa UC-036](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-036.md) i [UML UC-036](../../../documentacio-pendent-validacio/07-uml-integrat/uc-036-generar-consultar-documents.md) continuen consultables com a antecedents. Les afirmacions de «generador/worker/endpoint no existeixen» queden **SUPERADES PER** la implementació contrastada a `main` descrita a l'auditoria. No implica que XML/QR independents estiguin implementats.

## Revalidació del 18/10/2026 — estat posterior al tall anterior

**[Reauditoria sobre main 6d7e5b1195bd i conciliació de propietaris](03-reauditoria-main-2026-10-18.md)**: els estats de PR del dossier del 15/10 són fotografies antigues; per exemple, **#871 ja consta fusionada**, però #923/#928/#921/#876/#939 no ho estan. **No s'ha fet merge.**

**Format funcional acordat a DEC-UC078-FORMATS-2026-10-16-01 en la PR #928 (encara no integrada a main): PDF amb QR incorporat** com a document destinatari; XML de transport de registres AEAT separat. XML/Facturae del destinatari i PNG QR independent **fora de l'abast acordat**, no pendents com a condició d'aquest lliurament PDF. **SUPERADA PER** aquesta decisió la pregunta «cal decidir XML/QR independents?» dels dossiers previs, només com a bloqueig del PDF actual; els textos històrics i els tipus de dades es conserven.

**[Evidència nova reproduïble](../../05-proves-i-evidencies/UC-036/2026-10-18-reauditoria-pure-php.json):** PHP 8.4.24, **27/27 PASS**, **4/4 lint PASS**, bytes exactes verificats per Git blob SHA. Cap E2E d'entorn ni CI verda acreditada. La correcció d'ID executiva encara és **codi en la #923**, no a main.

**Bloqueig de paquet PAY confirmat el 18/10:** el manifest desplegable encara no conté `src/Service/DocumentDownloadId.php`, malgrat empaquetar `public/api/documents/download.php`. Nou test pur `sif/tests/uc036-manifest-coverage.test.cjs` (**FAIL real de predicat sobre els manifests revisats**); CI especialitzada afegida però no acreditada. Sol·licitud de coordinació als propietaris #967/#976, **sense editar el manifest competidor**. Veure §7 de la reauditoria.

## Regressió HMAC / replay / scope del 18/10/2026

- [Prova conjunta sobre autenticador i autorització reals](04-prova-signatura-replay-i-scope-2026-10-18.md): parser de la #923, autenticació HMAC, antireplay simulat amb PDO fals, rols FULL/MINIMAL i policy d'accés. **23/23 PASS amb PHP real**, sense BD física ni HTTP complet.
- [Evidència JSON i Git blobs](../../05-proves-i-evidencies/UC-036/2026-10-18-hmac-id-scope-23-pass.json): separa la simulació SQL, els errors esperats, la reproducció local, el workflow i el paquet PAY encara bloquejat.

Aquests PASS no substitueixen la suite d'entorn ni resolen la manca de `DocumentDownloadId.php` al manifest. La CI nova encara requereix resultats reals dels seus passos.

## Límit HTTP real de la descàrrega — 18/10/2026

- [Dossier 05: límit 128 KiB i retorn 413 abans de SQL](05-limit-body-http-2026-10-18.md). Correcció executiva pròpia de la #923 a `sif/public/api/documents/download.php`, preservant el contracte signat i els serveis de custòdia/autorització.
- [Evidència exacta](../../05-proves-i-evidencies/UC-036/2026-10-18-download-body-http-local-6-pass.json): **6/6 PASS** del runner HTTP local amb la candidata i **2 PASS/4 FAIL esperats** al blob exacte antic de main. PHP 8.4.24, sense BD ni secrets. Workflow focalitzat actualitzat, CI del HEAD no acreditada.
- El bloqueig del manifest PAY `DocumentDownloadId.php` i els fronts #928/#921/#876/#939 continuen **independents i pendents d'integració**. No s'ha fet merge, deploy, FTP, DDL ni flags.

## Reconciliació selectiva sobre main actual — 18/10/2026

[06 — Reconciliació selectiva amb main del 18/10/2026](06-reconciliacio-main-i-proves-2026-10-18.md): revisió nova de `main@72f26c10384dd79ba25aebb4b1a819aaa8b26ae0`, després de #1170 i #939. **SUPERADA PER aquest tall** l'afirmació antiga que la #939 encara era oberta i que totes les millores de #928 mancaven a main. #1170 ha integrat un lot concret de PDF/QR/custòdia; la resta de #928 no es dóna per integrada. La #923 manté exclusivament parser/endpoint, tests, dossier i incorporació de la seva dependència al manifest PAY basat en main, **sense restaurar versions anteriors de runtime**. No s'han executat E2E, cap merge ni cap desplegament.
