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


## Enduriment de contractes fiscals i QA PHP pura — 20/11/2026

S'han revisat els camps contra l'esquema del SIF, no només la previsualització HTML: la taula factura_linia té CONCEPTE VARCHAR(180) i DETALL TEXT. L'emissor independent ara valida el concepte màxim de 180 i persisteix el detall a la columna separada; les UI/preview segueixen el mateix límit. El formulari de dades fiscals limita l'adreça a 150, com la classe de manteniment d'entitats; el builder SIF també impedeix gravar en factura una adreça legacy de més de 180 caràcters. Aquesta validació s'executa abans del número fiscal.

Data fiscal d'una F1 independent: si el servei ja s'ha prestat, la seva data real confirmada; si encara no s'ha prestat però existeix una transferència declarada, s'utilitza el dia del moviment bancari declarat per a la previsualització d'avançament, **que només pot emetre's després de comprovació humana del rebut**. La previsualització no acredita que el banc l'hagi confirmat. No s'accepta una data de servei prestada quan la casella de servei realitzat és falsa, ni una F1 pendent sense servei realitzat. Els règims fiscals no educatius segueixen amb flags OFF i PENDENT VALIDACIÓ FISCAL.

La política del SIF per a F1 independent pendent és ManualIndependentPendingInvoiceIssuePolicy. Comprova el rol HMAC, l'origen INDEPENDENT, servei prestat, data, cap INSCRIPCIO i cap bloc payment **abans** de preparar el flag server-owned emesa_abans_cobrament. La política genèrica InternalInvoiceIssuePayloadPolicy conserva la barrera d'UC004 per a dades del client; no s'ha eliminat ni rebaixat.

**QA pura en hosting:** s'ha afegit sif/scripts/cron/factures-manuals-qa-pura.php al manifest PAY. Es llança manualment sense arguments en SIF_ENV=development i executa cinc grups d'assercions PHP amb classes SIF reals i PDO fals. No requereix sif/tests/ en el desplegament, no obre connexió SQL ni envia SMTP, ni emet factures. Report privat: MANUAL_INVOICE_PURE_QA / manual-invoice-pure-qa-last.json. El resultat correcte només acredita aquests contractes purs; safe_to_deploy sempre false. No s'ha executat al hosting ni s'ha programat com a cron recurrent. Proves natives d'Intranet i SQL/HTTP/PDF/AEAT/SMTP encara obligatòries.

**Evidència actual:** 20 invariants addicionals d'integritat i desplegament passats en JS V8, no són resultats natius PHP. El 503 d'UC002 i UC004 i tots els flags fiscals/SMTP continuen sense modificar.

