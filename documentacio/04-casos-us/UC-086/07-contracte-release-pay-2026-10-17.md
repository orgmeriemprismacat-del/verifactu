> **Continuació 17/10/2026:** [dos scripts CLI ja inventariats disposen d'auditoria en #927](09-cobrament-cli-i-reclamacions-2026-10-17.md). Aquests scripts i Gateway/ContextFactory/Repository ja figuren al manifest. **No corregeix** les cinc omissions noves del manifest #976 que es documenten més avall.

> **Continuació 17/10/2026:** [barrera preventiva de la segona transacció](08-gate-transaccio-unica-2026-10-17.md). És codi propi de #927, no repara ni modifica el manifest PAY de #976; les cinc omissions d'aquest dossier segueixen pendents a main i #976 en el contrast més recent.

# UC-086 · Contracte de paquet PAY i dependència de #976 — 17/10/2026

**Estat NO-GO de release.** Aquesta comprovació és read-only i no modifica el manifest compartit propietat de la PR #976. Codi propi nou versionat a #927; no és una implementació alternativa del builder/manifest, cap merge, desplegament ni DDL.

## Fonts fixades

- Main de contrast: 8f3fcab39b89dcd67d9331b82b5fee90eb886b8e; #927 HEAD de partida e17d4ee4f6d6dea683196c9782ee5000396e15b4.
- Manifest main sif/config/pay-domain-deployment.json blob 653a27df0fbd288f1c12b27bfcdd058890ea3c53.
- Manifest de #976 head a3043d6e317cfdce9bbfa049ed4d7c895b6462f9, blob 7834898f0cffdb6eb969fd3b375addb4180ac0e6. #976 OPEN/DRAFT i propietària del manifest i CLI PAY/GRUP; no s'ha modificat en aquest lot.

## Defecte verificat C-086-RELEASE-01

Els dos manifests no contenen aquests cinc paths a sifFiles, imprescindibles quan es compon la candidata #927:

| Path PAY/SIF | Motiu |
| --- | --- |
| src/Service/RedsysWorkerPaymentAuditTrail.php | Dependència obligatòria del RedsysCallbackWorker constructor canònic estès a #927. |
| src/Exception/CommitOutcomeUnknownException.php | Dependència obligatòria de TransactionRunner i del control d'INCIDENT del worker. |
| src/Repository/PaymentActionHistoryRepository.php | Repositori de la consulta auditada de pagaments de #927. |
| src/Service/PaymentActionHistoryService.php | Servei de consulta, permisos i audit SEARCH/VIEW/EXPORT. |
| public/api/payments/audit.php | Punt d'entrada POST intern de consulta i exportació paginada de metadades. |

El fitxer s'ha d'afegir a la llista SIF del manifest responsable i el builder del front ha de validar existència, destinació, autoload i runtime. No habilitar una API ni un worker sense aquestes dependències; cap test sintètic acredita paquet desplegable.

## Prova versionada i resultats

Nou script read-only sif/tests/run-uc086-release-manifest-contract.php. Sense paràmetres inspecciona el directori sif/ actual; amb un path de directori inspecciona un fixture aïllat. Valida JSON, la llista sifFiles, la presència física dels cinc fitxers i la declaració exacta de cada path, sense executar migracions ni mutar res.

- **PASS executat** en PHP 8.4.24: 5/5 en fixture sintètic amb tots els fitxers i declaracions.
- **FAIL negatiu esperat executat**: 4 PASS / 1 FAIL (exit 1) després de treure public/api/payments/audit.php del manifest del fixture.
- **FAIL de preflight estàtic del manifest real**: inspecció de JSON de main i #976: **5 omissions de 5**. La prova CLI no s'ha executat sobre un checkout de GitHub complet; no atribuir a aquesta inspecció una suite real del builder.
- **NO EXECUTAT**: builder/release complet, proves MySQL, scripts/CLI reals al hosting i integració de totes les PR coordinades.

**Dependència exacta:** #976 ha d'afegir aquests cinc paths sense perdre els altres pendents coneguts UC-003 (RedsysWorkerResultClassifier, WebInvoiceRelationOutbox, WebInvoiceRelationWriter). Es requereix prova del manifest sobre la composició final main + #927 i front #976, seguida del build complet, abans d'autoritzar cap release. Aquesta observació no implica que #976 hagi quedat superada ni que tot UC-086 sigui complet.

**Estat:** control de release IMPLEMENTAT EN BRANCA; paquet i entorn NO VERIFICATS. UC-086 PARCIAL / NO-GO.
