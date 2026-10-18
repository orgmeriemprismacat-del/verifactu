# UC-007 / dependència UC-078 — rebuig d'àlies simbòlics en lectura de PDFs privats

**Tall:** 18/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`. **Propietària de codi:** [PR #876](https://github.com/orgmeriemprismacat-del/verifactu/pull/876) (DRAFT, no integrada). **Consumidora:** [UC-078 / PR #928](https://github.com/orgmeriemprismacat-del/verifactu/pull/928). Aquest document és una addenda selectiva; no substitueix l'auditoria de 14/10 ni converteix els seus 52 PASS històrics en proves noves.

## Defecte reproduït

`PrivateDocumentStore::readVerified()` calculava `realpath($candidate)`, comprova que el destí real queda sota `SIF_DOCUMENT_ROOT` i contrasta el hash. Quan `alias.pdf` era un symlink que apuntava a un altre PDF físic **dins del mateix root**, amb els mateixos bytes i SHA-256, la lectura s'acceptava. També acceptava ancestres simbòlics interns i algunes rutes absolutes que arribaven per alias extern. La política d'escriptura/recuperació de `PrivateDocumentWriter` (PR #928) exigeix custòdia amb clau física directa; la consulta de document no ha de convertir un alias en una altra clau documental.

La comprovació SHA i l'autorització per factura/rol eren barreres separades. **No s'ha demostrat cap bypass HMAC/ACL ni retorn de bytes amb hash incorrecte.** És una incoherència de custòdia física i procedència.

## Canvi funcional dins la PR propietària

- `sif/src/Service/PrivateDocumentStore.php` — blob antic `e63dc9b99e47132b35905ef5a51bb93eb1bac6f5`; corregit `b07c8d0b7fc45966d037a384d6ce37fbcb5f462d`: comprova `is_link()` a la ruta **lèxica** completa, inclosos els directoris ancestres, abans d'aplicar `realpath()` i després de llegir els bytes. Rebutja un alias amb 403 encara que el destí i el SHA coincideixin; preserva els checks de mida, ruta fora del root, hash i retorn dels mateixos bytes.
- `sif/tests/run-uc007-private-store-symlink-no-db.php` — blob `5d9ecb438f737c8de15e3b2fc844456950f0a6f0`: 17 contractes amb fitxers temporals, incloent casos adversos reals de symlinks interns, externs, dangling i ancestres. Executa només en CLI i elimina les seves fixtures sense seguir symlinks.
- `.github/workflows/uc007-private-document-boundary.yml`: lint PHP i runner pur; cap DB, SMTP, AEAT, HTTP o mutació fiscal.

**Procedència:** es conserva `PrivateDocumentStore` canònic a `sif/src/Service/`. No es promociona codi de `original/` ni `codi-drive/`, ni es dupliquen `InvoiceDocumentAccessService` o `PrivateDocumentWriter` d'altres fronts. `sif/config/pay-domain-deployment.json` ja conté el lector de runtime, sense introduir cap nova classe desplegable. Els runners de prova són desenvolupament, no fitxers de runtime a publicar al hosting.

## Proves reals executades i porta d'integració

[Evidència JSON amb fonts SHA i negatives exactes](../../05-proves-i-evidencies/uc007-read-boundary-20261014/2026-10-18-private-document-symlink.json).

Amb PHP **8.4.24 CLI Linux**, i el mateix runner real executat sobre còpies que coincideixen exactament amb els blobs Git:

| Cas | Blob antic | Blob corregit |
| --- | --- | --- |
| 17 comprovacions sintètiques | **11 PASS / 6 FAIL** (exit 1) | **17 PASS / 0 FAIL** (exit 0) |
| Lint PHP del lector i runner | Sense error | **PASS** |

Els sis FAIL previs reprodueixen: symlink de fitxer intern, symlink de directori intern, accés absolut per aquest directori, dangling symlink, àlies exterior que torna a dins i component `..` amb ancestre simbòlic. Els casos que ja eren correctes (ruta normal, 0 bytes, hash erroni, absents, fora del root) es preserven.

**Límits explícits:** no s'ha executat el runner complet de 52 casos UC-007 d'aquesta PR en aquesta passada, ni MySQL8/HTTP/HMAC/ACL/SMTP/QR òptic, ni hosting. Les dues comprovacions de symlink pre/post-lectura redueixen el risc de substitució, però **no acrediten absència absoluta de TOCTOU** si un atacant pot reemplaçar directoris entre syscalls; comprovar permisos de custòdia a l'entorn. Crash PDF #696 expressament ajornat.

## Relació amb la UC-078 i estat

Això resol el defecte funcional de lectura identificat i notificat al comentari de [#876](https://github.com/orgmeriemprismacat-del/verifactu/pull/876#issuecomment-6242684178), **a la PR que n'és propietària**. La UC-078 encara depèn de l'acceptació de #876 i dels contractes de #921 (metadata/cua), #923 (ID de descàrrega) i #928 (PDF/worker). No s'ha fet merge ni cap actuació d'entorn.

**DOCUMENTAT:** sí, en branca #876. **IMPLEMENTAT:** sí, en branca. **PROVAT:** 17/17 local segur. **VERIFICAT al hosting:** no. **DESPLEGAT:** no. **UC-078 global:** encara no integrada.
