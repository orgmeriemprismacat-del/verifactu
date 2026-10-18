> **Matriu de consolidació actualitzada 18/10/2026**: [11 · quatre PR propietàries, fitxers disjunts, fix #876 17/17 i manifest #923 amb una sola alta](11-consolidacio-dependencies-2026-10-18.md). **SUPERADA PER** la falta de la classe al manifest dins la branca #923 (commit `01d52399`); encara falta integrar a main i repetir tests sobre els SHA finals. #921 continua pendent d'integració. Sense merge, desplegament, FTP o DB.

> **Dependència #876 corregida en branca — 18/10/2026:** `PrivateDocumentStore` de #876 (blob `b07c8d0b7fc45966d037a384d6ce37fbcb5f462d`) rebutja symlinks interns amb **17/17 PASS** reals; el seu blob anterior tenia 6/17 FAIL. Vegeu [dossier 08, actualització SUPERADA PER](08-descàrrega-scope-i-dependencia-custodia-2026-10-18.md). Codi pendent d'integració a main; no hem duplicat la correcció a #928.

> **Continuació 18/10/2026 · backfill PDF:** [09 · revalidació de factura sota lock](09-backfill-pdf-lock-2026-10-18.md). Implementació a #928, 7 casos PASS amb servei exacte i PDO simulat; no MySQL real.

> **Continuació 18/10/2026 · descàrrega:** [10 · no exposar CREATED, conservar READY/ARCHIVED](10-descàrrega-sif-ready-2026-10-18.md). 5 casos PASS amb classe exacta i control negatiu; integració MySQL encara pendent.

> **Continuació 18/10/2026 (recuperació PDF):** [09 · revalidació de l'elegibilitat fiscal sota el lock i 7 casos reproduïts](09-backfill-pdf-lock-2026-10-18.md). Codi + runner a #928; proves amb servei exacte i PDO simulat, control negatiu del blob antic. No equival a MySQL/hosting ni autoritza merge.

> **Continuació 18/10/2026:** [08 · permisos de descàrrega (23 PASS PHP) i defecte de symlink intern a la lectura propietària #876](08-descàrrega-scope-i-dependencia-custodia-2026-10-18.md). Nous runners amb blobs exactes, CI configurada, i comentari a #876 amb la prova negativa real. #928 continua en branca, sense merge; E2E/QR òptic/hosting pendents.

> **Continuació de codi 17/10/2026:** [07 · reús privat verificat, PDF EOF terminal i root separat de public](07-hardening-custodia-i-pdf-2026-10-17.md). Correccions publicades només a #928, regressions afegides i evidència aïllada separada de la CI. #876/#921/#923 continuen dependències. Sense merge, BD o desplegament.

> **Addenda de codi UC-087 (17/10/2026):** [06 · XML segur al PDF fiscal immutable (UC087)](06-uc087-pdf-text-xml-immutable-2026-10-17.md). Implementació publicada en la PR propietària, amb proves focalitzades identificades i proves d'entorn separades. No equival a integració en `main` ni a permís d'IDOtro.

> **Continuació tècnica 17/10/2026:** [06 · nou contracte PDF→custòdia offline, notificacions, dependències i proves](06-continuacio-proves-consolidades-2026-10-17.md). #928 continua DRAFT; les suites del nou workflow estan pendents d'execució efectiva a CI. L'històric inferior queda preservat.

> **Addenda UC-087 (16/10/2026):** [05 · PDF lligat al NIF/IDOtro de l'ALTA immutable](05-receptor-aeat-pdf-uc087-2026-10-16.md). La correcció de receptor al renderer propietari #928 i les proves estan publicades **només en branca**; 11 PASS locals sobre mètode exacte amb excepcions simulades, runner integrat i entorn NO EXECUTATS. **SUPERADA PARCIALMENT** la manca de comprovació de destinatari del PDF anterior. IDOtro real OFF; sense merge/deploy.

> **Revalidació independent del main del 16/10/2026 i workflow de regressió pur:** [04 — SHA d86dbe48, divergència, proves, dependències i porta d'integració](04-revalidacio-main-2026-10-16.md). #928 continua DRAFT / NO-GO. La CI nova no té PASS acreditat; la verificació d'entorn i les dependències #876/#921/#923 continuen pendents.

> **Continuació vigent:** [implementació PDF amb QR i consolidació #977 → #928](03-implementacio-pdf-qr-2026-10-16.md). **DEC-UC078-FORMATS-2026-10-16-01 aprovada:** PDF amb QR per al destinatari; XML només comunicació AEAT. 6/6 custòdia, 9/9 límit/entrada worker i 7/7 renderer PASS locals. El guard és al writer existent: **SUPERADA PER aquesta consolidació** la dependència d'una classe nova al manifest. #977 coberta i tancada sense merge; branca preservada. #876/#921/#923 i proves finals pendents; UC encara no integrada ni desplegada.

> **Reauditoria vigent 16/10/2026:** [main@ac7ca979, recorregut, procedència, dependències i proves](02-reauditoria-main-2026-10-16.md). **PARCIAL / NO-GO.** #928 té 6/6 proves de custòdia PASS; #977 té 8/8 PASS locals, però continua en branca i amb dependència del manifest #976/#967. #876/#921/#923 obertes. [SHA i evidència](../../05-proves-i-evidencies/UC-078/2026-10-16-reauditoria.json). No s'ha fet merge ni desplegament.
>
> **SUPERADA PER aquesta reauditoria** la qualificació anterior del runner com a no executat; els talls històrics següents es conserven. PDF/QR del 14/10 és evidència històrica separada, no verificació nova del hosting.

# UC-078 — Generar i custodiar PDF, QR i XML

**Tall auditat:** `main@6f72def5b5b638e0582733a174190da7717bd9c6`, 15/10/2026.  
**Estat:** PARCIAL; PDF integrat al codi SIF, sense qualificació d'entorn ni tancament de PDF/QR/XML.  
**Branca d'aquesta revisió:** `audit/uc078-private-custody-boundary-20261015`. No és una release.

## Contracte vigent i abast

1. La nova emissió del SIF encua el PDF amb la factura en la mateixa transacció, sense generar-lo dins del commit fiscal (**DEC-DOC-PDF-2026-10-12-01**).
2. El document es genera a partir de l'ALTA fiscal congelada, es publica en custòdia privada sense sobreescriptura i s'enllaça a `factura_documents` amb SHA-256. Una caiguda entre publicació i commit documental recupera **els bytes originals**, no renderitza una versió nova (**DEC-DOC-RETRY-2026-10-12-01**).
3. Una prova de QR PNG no acredita que sigui llegible al PDF final: cal descodificació òptica independent dels bytes del PDF custodis, amb payload exacte i mida 30–40 mm (**DEC-DOC-2026-10-12-01**).
4. `document_job` admet `PDF`, `QR`, `XML`, però la implementació operativa del worker revisada és **només PDF**. L'XML SOAP de l'AEAT no es pot considerar per aquest fet un XML de factura independent ni un document custodit.
5. `codi-drive/` i `original/` són fonts de contrast, no autoritats de desplegament. No reobrir escriptures fiscals llegades, ni canviar les rutes privades sense inventari físic.

**Fonts obligatòries:** [decisions](../../../00-control/01-governanca/registre-decisions.md), [outbox PDF](../../../00-control/01-governanca/DECISIO-PDF-EMISSIO-TRANSVERSAL-2026-10-12.md), [recuperació immutable](../../../00-control/01-governanca/DECISIO-RECUPERACIO-PDF-IMMUTABLE-2026-10-12.md), [QR final](../../../00-control/01-governanca/DEC-PDF-QR-FINAL-2026-10-12.md).

## Auditoria de recorregut, matriu de fitxers i proves

[01 — Auditoria i consolidació del 15/10/2026](01-auditoria-consolidacio-2026-10-15.md).

La fitxa [UC-078 històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-078.md) continua conservada com a `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW`: **no s'ha promocionat com a prova de completitud**. Les referències antigues que suggerissin un worker únic multiformat o un èxit de QR a partir del PNG queden **SUPERADES PER** les tres decisions anteriors en el seu abast respectiu. La resta de punts de la fitxa només es revaliden amb codi, proves i dades reals.

**Tancament UC-078: NO.** Aquest dossier acredita un tall estàtic i una correcció selectiva, no un PDF desplegat, un job XML/QR executat, l'evidència òptica ni autorització per activar PRE/PROD.
