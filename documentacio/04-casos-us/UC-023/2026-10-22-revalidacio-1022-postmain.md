# UC-023 — Reconciliació de #1022 amb main, diagnòstics read-only (22/10/2026)

**Tipus:** informe de revalidació de codi/documentació de la **mateixa PR #1022**, no un executor fiscal ni una autorització de desplegament. **SUPERADA PER aquest tall** la fotografia de baseline `main@38b9f05253c668960c848f3a91224ff63683ff0a` del dossier del 21/10 quant a l'ancoratge de Git; els criteris DEC-GOV-2026-10-11-01 i DEC-FRAC-2026-10-11-01..06, les correccions i l'històric continuen vigents. Les proves no s'hereten automàticament entre SHA.

## SHA i frontera

- Repositori: `orgmeriemprismacat-del/verifactu`.
- **Main contrastat:** `0f26c771c20e01863a66637d59e715ebeece1566`.
- **HEAD anterior #1022:** `6d488169cacc79b1a608e921af099408180db7a3`. Conservat íntegrament a `archive/uc023-1022-before-main-reconciliation-20261022`.
- Main havia avançat 9 commits respecte `38b9f05253c668960c848f3a91224ff63683ff0a`: canvis de **UC-088**, cap dels vuit paths propis de #1022. Aquesta reconciliació es fa amb un sol commit fill de main que reafegeix selectivament els vuit blobs propis; no equival a un merge de cap PR.
- Propietaris sense merge al tall: #929 `0a0751fe1a68fd19e22f0f60b9903735510fc0ed` (receptor/gates manual, F1 atòmica pendent), #903 `c88afcfd20e218b9250c0d88f2f4c614721a8ae0` (workspace, POST/CSRF/ACK, notificacions i WEB), #1145 `c96fb425c4b2dc3a24ef9ef6879acea703c740b0` (evidència d'auditoria). Altres fronts fiscals #1083/#1067, lifecycle #702 fora del lot.

## Comparació de procedència i estat dels fitxers

| Camí | Classificació | Git blob preservat |
| --- | --- | --- |
| `sif/database/diagnostics/2026_10_16_uc023_workspace_installment_readonly.sql` | Pendent de promoció (branca #1022), 5 SELECT read-only | `4cf092691430a6777dfab4644255be618645530a` |
| `sif/tests/uc023_workspace_ledger_offline_test.py` | Adaptat en #1022, 48 fixtures definides; encara no verificades íntegrament | `aeaaa2044815dce3973dd80bc6c0c7a78bb986d2` |
| `.github/workflows/uc023-workspace-ledger-offline.yml` | Pendent de promoció, runner Python aïllat | `e2d62db9aee9536dc00803b68e15a43e089ac1ae` |
| `documentacio/04-casos-us/UC-023/2026-10-16-revalidacio-main-i-diagnostic-workspace.md` | Històric versionat, no substitueix aquest tall | `8e07599068dc86f1e7f5aa8817eb3f3adae1260b` |
| `documentacio/04-casos-us/UC-023/2026-10-21-tancament-diagnostic-readonly.md` | Històric de correccions i execucions per SHA | `9c282a6f8e56d0b961bd51f6d0d15dea45363b3a` |
| `documentacio/05-proves-i-evidencies/UC-023/2026-10-21-workspace-ledger-36-sqlite-offline.log` | Evidència anterior, no del runner 48 | `71c8e3e41cb2326b56283b5779df5874fa7a62b8` |
| `documentacio/05-proves-i-evidencies/UC-023/2026-10-21-workspace-ledger-40-sqlite-offline.log` | Evidència anterior, no del runner 48 | `0c7913150f559228cb14735e478c47b9e2e0603f` |
| `documentacio/05-proves-i-evidencies/UC-023/2026-10-22-claims-externes-offline.md` | Evidència dirigida de les claims externes | `93c1e24a9666134944c9ab4aa0b11932fa064401` |

**No copiar** `original/` ni `codi-drive/` sobre el canal canònic; el seu comportament legacy és referència, no autoritat fiscal. Les rutes antics GET/escriptura local es mantenen substituïdes; els 503 de `intranet/alumnes-pagaments.php` i `ajax/alumnes/efectuarPagament.php` a main no s'aixequen aquí.

## Recorregut executiu i errors

`INTRANET` (503 a main; #903 consumidor proposat) → client HMAC/ruta dedicada #929 → `POST /api/payments/installment.php` existent a main i gate/servei en branca → `payment_transaction` / `payment_allocation` / `enrollment_fund_movement` / `fact_rels`, amb claims `payment_external_receipt_claim` → auditoria `payment_action_event`, `operational_event`, `sif_audit_event` → projecció WEB/outbox postcommit #903. Una primera fracció manual sense F1 necessita encara atestació econòmica independent i emissor fiscal canònic de F1+ALTA+CHARGE/assignacions/lot en **una transacció**; una política de routing no és aquest emissor.

Errors 401/403 (HMAC/rol), 405, 422 (format), 409 (conflicte o cobertura incompatible), 503 (canal bloquejat o situació a reconciliar). Un timeout posterior a COMMIT obliga a consultar el mateix identificador immutable, mai crear una F1 o CHARGE nou. PDF/QR/AEAT i SMTP són dependències dels seus emissors/workers, no dels SELECT de diagnòstic.

## Revisió estàtica i proves executades al nou tall

- **Revisió estàtica del repositori:** 8/8 controls PASS sobre els blobs remots: cinc SELECT sense DML, 48 etiquetes de fixture úniques, controls de claim només a A/D, FK/unique de fixtures, DDL canònic de claim amb FK i índex, sis casos de claim aliena amb pagament propietari real, dos casos de claim pròpia, i recompte global de lots en B. No substituir per un parser SQL MySQL.
- **Prova local independent executada:** SQLite 3.46.1, amb `PRAGMA foreign_keys=ON`, vuit variants semàntiques de claim externa: **8 PASS / 0 FAIL**. És reproducció independent del predicat de A/D, no execució de les cinc consultes completes sobre el runner remot.
- **NO EXECUTAT:** els **48 casos integrals** del runner remot `aeaaa204...`, MySQL 8, dues sessions, `EXPLAIN`, collation/PAD SPACE, DDL/grants físics, CI amb steps vàlids, HMAC/HTTP/banc, emissor F1 MANUAL, PDF/QR/AEAT/SMTP, WEB/PRE/PROD. La CI anterior `failure` amb `steps=[]` no acredita un FAIL de test concret ni és PASS.
- **Dependència física de la consulta:** `sif/database/migrations/2026_10_04_000033_add_payment_external_receipt_claim.sql` és a main; s'ha verificat l'estructura versionada, **no** que s'hagi executat en cap `sif_dev`/`sif_test`/`sif_pre`. No executar aquests diagnòstics fins a verificar que la taula real existeix i que el compte té permisos read-only. Qualsevol fila anòmala significa REVISIÓ; no reparar automàticament.

## Estat de lliurament

**#1022, perímetre de desenvolupament:** codi, SQL, proves definides i documentació preparats en branca, comparats amb main i sense competència amb altres PR. **Proves d'integració: NO ACREDITADES. UC-023 global: PARCIAL / NO-GO.** Cap merge, DDL, dades reals, flags, FTP, secrets o desplegament executat.
