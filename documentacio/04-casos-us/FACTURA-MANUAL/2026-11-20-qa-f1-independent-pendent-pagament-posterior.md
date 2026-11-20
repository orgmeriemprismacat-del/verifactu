# QA de F1 manual independent pendent i cobrament posterior — PR #1954

Data: 20/11/2026. Entorn previst: DEV amb dades sintètiques. ESTAT: NO EXECUTAT.

Abans de fer proves: backup i preflight read-only de SIF/intra_dev; verificació de migracions, ACL, MySQL8, HMAC, workers PDF/AEAT/SMTP i fiscalitat de l'operació. No activar flags ni retirar 503 sense acceptació.

| Cas | Prova | Resultat esperat |
|---|---|---|
| FM-01 | PREVIEW de servei realitzat, modalitat NONE | Sense F1/CHARGE/AEAT fins a confirmar |
| FM-02 | Data futura, servei no realitzat o motiu absent | 422/409, zero mutacions |
| FM-03 | Primera ISSUE F1 independent NONE | Una F1/A, zero CHARGE, audit/UC069/resguard atòmics |
| FM-04 | Repetició o ACK perdut | Mateix número/UUID, cap nova factura ni resguard |
| FM-05 | PDF READY, resguard i CONTACT/Gestió | PDF privat hash-verified; sense reenviament incert |
| FM-06 | Flags OFF, operació sense auditoria o sense revisió bancària | Bloqueig abans de CHARGE |
| FM-07 | Transferència parcial | Un CHARGE i allocation sobre mateixa F1, saldo pendent exacte |
| FM-08 | Segon pagament amb altra referència pel restant | Segon CHARGE assignat a la mateixa F1, saldo zero |
| FM-09 | Doble clic o replay mateixa comanda | Idempotència: cap cobrament nou |
| FM-10 | Mateixa referència amb banc/import/factura incompatibles | Conflicte; no segona operació |
| FM-11 | Import superior al pendent o F1 rectificada | Rebuig; cap nova factura |
| FM-12 | CURS/PACK/GRUP, TPV o compensació | Circuit especialitzat, sense writer manual independent |
| FM-13 | Dos operadors, una mateixa referència simultània | Una única referència atribuïda i segona operació bloquejada |
| FM-14 | Pèrdua de connexió després de COMMIT | Comanda en conciliació, cap segon CHARGE |

Executar en un checkout verificat: php -l dels fitxers nous, php sif/tests/manual-workspace-boundary-pure.php, php sif/tests/manual-independent-pending-payment-scope-no-db.php, php intranet/tests/manual-invoice-draft-preview-no-db.php, php intranet/tests/manual-invoice-entity-and-journal-pure.php, node intranet/tests/manual-invoice-mail-workspace.test.cjs.

NO-GO fins a proves reals en MySQL/HTTP/SMTP/PDF, verificació del camp bank_reviewed de l'actor i eliminació controlada del hard-503 UC002 només en una acceptació específica.


## Preflight de Comvive (previ a QA real)

Executable privat (sense arguments): sif/scripts/cron/factures-manuals-preflight.php. Resultat al fitxer privat manual-invoice-preflight-last.json, amb nom llegible factures-manuals-preflight-last.json quan el cron estigui correctament registrat. No és una migració ni una prova HTTP o SMTP. READY_FOR_TEST_ONLY no significa operativa habilitada; safe_to_deploy=false sempre. Intranet té runtime/flags independents, que el preflight PAY no pot validar.

**Estat actual:** script versionat, encara NO executat. No programar-lo recurrentment sense necessitat; és una comprovació manual per preparar la QA. Cap DDL/flag/FTP enviat en aquest treball.

