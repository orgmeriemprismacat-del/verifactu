# UC-023 — Un terminal orfe del mateix rebut invalida la conciliació

**Data:** 21/10/2026. **Perímetre:** diagnòstic posterior al cobrament (PR #1145). No és una nova ruta de cobrament, banc ni emissió fiscal. No es modifiquen #929, #903, #1022, `original/` ni `codi-drive/`.

## Defecte concret i recuperació

`Uc023InstallmentEvidenceInspector::hasMatchingPairedAuditTrail` acceptava una primera parella correcta d'acció i auditoria SIF i retornava `true` sense comprovar si, **dins de la mateixa CORRELATION_ID**, hi havia un altre terminal del **mateix UUID_PAYMENT** però d'un altre REQUEST_ID sense parella SIF, o un terminal amb REQUEST_ID absent. Un historial econòmic parcial podia semblar `CONSISTENT`. Aquest defecte es va reproduir en PHP amb una reconstrucció selectiva del mètode: el cas nominal passava, però quatre variants amb terminals orfes eren acceptades incorrectament. No hi ha afirmació que s'hagin observat aquestes dades a producció.

## Correcció implementada

La mateixa funció de l'inspector (sense escriptor ni DDL) recull totes les claus `REQUEST_ID + CORRELATION_ID` que tenen terminals atribuïts al pagament seleccionat tant a `payment_action_event` com a `sif_audit_event`. Refusa un terminal del pagament amb identificador de petició absent o malformat. Exigeix per **cada** petició seleccionada una i només una fila `REQUESTED` i una terminal en ambdós ledgers, amb `UUID_PAYMENT` i resultat coherent (`CREATE/SUCCEEDED` o `IDEMPOTENCY_REUSE/REUSED`). Qualsevol terminal orfe, duplicat, ambigu o amb tipus diferent fa `false`, `REVIEW_REQUIRED` i exit 1 en el CLI existent. Dos replays complets sota una mateixa correlació continuen sent acceptables.

Les operacions d'altres pagaments sota una correlació compartida no proven ni invaliden per si soles el pagament seleccionat. Un intent FAILED sense UUID_PAYMENT assignat tampoc no es declara moviment econòmic nou. Les correlacions terminals diferents continuen bloquejades per `Uc023TerminalCorrelationPolicy` i demanen revisió especialitzada, **no** repetir el CHARGE.

## Estat de codi i proves

- Inspector publicat: `sif/src/Service/Uc023InstallmentEvidenceInspector.php`, Git blob `72436513903e5fdd88f9fcb64e589e188f5e7dfb` al tall de l'increment.
- Runner versionat: `sif/tests/run-uc023-paired-audit-pure.php`, Git blob `9a1b87935d6331eb9cfcbc8e9ff2330752a2c4ab`, **40 casos definits** (30 previs, 10 addicionals), inclòs replay doble vàlid, peticions amb REQUESTED/terminal orfes i altres pagaments.
- **Execució local real i acotada**: PHP CLI 8.4.24, `php -l` PASS de la reconstrucció selectiva del mètode i del harness, **15 PASS / 0 FAIL** sobre els exemples de la correcció; abans del fix, quatre dels cinc exemples inicials havien FALLAT en el sentit de permetre un fals positiu.
- **Revisió estructural de la font remota:** la funció usa totes dues col·leccions de terminals seleccionats, exigeix la unió de peticions i ja no retorna `true` en trobar la primera parella. El workflow existent executa el runner complet.
- **NO EXECUTAT en aquest increment:** el runner complet de 40 casos amb la classe sencera byte-idèntica al blob remot, PHP CLI amb autoload de tot el SIF, PDO/MySQL8, dues sessions, HTTP/HMAC, banc, emissor F1 manual, AEAT/PDF/QR/SMTP i entorns. No transferir els 15 PASS del harness a 40 PASS de repositori.

## Fronteres i decisió

Aquest increment cobreix un defecte read-only de #1145. La primera fracció sense F1 continua depenent de l'atestació bancària real homologada i de l'emissor manual atòmic propietari dels fronts #929/fiscals, i la INTRANET/projecció de #903. DEC-FRAC-2026-10-11-01..06 no canvia. **UC-023 global PARCIAL / NO-GO**. Cap merge, migració, DDL, dades reals, flags, secrets, FTP ni desplegament.
