# Setena passada de PR antigues — 12/10/2026

Continuació de DEC-PR-HYGIENE-2026-10-12-01. Base observada: `47d9af02846ba729b64086757483b811e6ecca66`. Fonts històriques retirables com a candidates de fusió directa amb deltes encara pendents. No és absorció completa ni descart funcional. Es preserven branch, head i cada blob de les **152 rutes**.

| Font | Seguiment obert | Continuació preservada |
|---|---|---|
| #156 UC-003 | #721 | #211 i workers actuals |
| #160 UC-018 | #722 | main WEB/SIF; #697 només CMS/rutes, no substitut del bescanvi |
| #180 AEAT | #723 | #213/#331/#313/#316/#324 i #696 per subflux |
| #144 UC-021 | #724 | main lock/guard de #681, #703 UC004, #711/#719 manuals |

[Manifest de fonts i comparacions](historic/PR156-160-180-144-fonts-pendents-2026-10-12.json).

## Evidència de blobs

| Font | Referència | Rutes | Idèntiques | Absents | Diferents |
|---|---|---:|---:|---:|---:|
| #156 | main | 37 | 0 | 11 | 26 |
| #156 | #211 | 37 | 7 | 1 | 29 |
| #160 | main canònic | 29 | 0 | 14 | 15 |
| #180 | main canònic | 47 | 0 | 26 | 21 |
| #144 | main | 39 | 4 | 10 | 25 |

codi-drive/web-actual i intranet-actual s'han mapat a web/ i intranet/. Absència del path no prova absència funcional global; documentació pot haver-se mogut. No s'han executat suites funcionals.

## Deltes i límits de recuperació

### Font #156 → #721

La font #156 té 37 rutes: respecte main fixat, 0 blobs idèntics, 11 absents i 26 diferents; respecte #211, 7 idèntics, 1 absent i 29 diferents. L'única ruta absent de #211 és la migració antiga de invoice_origin_guard; #211 en té una altra amb nom i blob diferents (no és una equivalència verificada).

- Contrastar fencing/LOCKED_BY, resultat complet abans de PROCESSED, binding DS_ORDER/provider_ref/IDPAG/import, parcial→complet i lock-order abans de numeració/cadena.
- Mapar RedsysCoveredInvoicePaymentService i les proves antigues contra el routing/cobertura real actual. No restaurar-lo damunt els workers compartits PACK/GRUP.
- Resoldre el DDL actual de invoice_origin_guard sense executar dues migracions històriques com a equivalents.
- Preservar les regles actuals de callbacks caducats/REVIEW, un CHARGE i N assignacions, i facturació només de l'import no cobert. #211 és candidata pendent, no prova d'absorció íntegra.
- CI real del SHA reconciliat, concurrència MySQL, preproducció Redsys, drain/cutover i evidència del worker continuen pendents.

### Font #160 → #722

Comparació de les 29 rutes de #160 amb main, mapant codi-drive/web-actual/ a web/: 0 idèntiques, 14 absents, 15 diferents. Les absències són de ruta, no una afirmació de manca funcional global.

Troballa concreta: web/inc/GiftRedemptionConfirmationToken.php i GiftRedemptionConfirmationBoundaryTest.php són absents. El writer web/ajax/enviarInscripcioBescanvia.php observat usa AES-128-CBC i consulta DATAI/DATAF/HORES/DATA_RESOL, mentre la font proposa AES-256-GCM, token v2 al fragment, POST/no-store/no-referrer, correu emmascarat i guards d'edició abans de mutar. No s'ha executat el flux.

- Construir una candidata petita en web/ i sif/, sense editar codi-drive/ ni copiar-lo en bloc. Reconciliar el contracte de tokens, claus, caducitat/replay i compatibilitat dels clients.
- Contrastar permisos per regal concret de mateixes hores: el resolver main inspeccionat no conté stableLegacyCourseHours; no aprovar implícitament política nova de valor/romanent/caducitat.
- Recuperar guard de curs/hores/termini, títol server-side, resposta neutra, errors SMTP post-CONSUME i proves de concurrència/replay/compensació sense CHARGE ni factura nova.
- Recuperar runner/workflow UC018 adaptats als paths canònics; la font de proves encara requereix codi-drive i no es pot marcar PASS sobre web/.
- Rate-limit, reconciliació outbox FAILED/SENDING, regles dies-inscriu-cursos, SMTP i E2E d'entorn pendents.

### Font #180 → #723

47 rutes contrastades amb main; codi-drive/intranet-actual/ mapat a intranet/: 0 idèntiques, 26 absents, 21 diferents. Absència al mateix path no demostra absència funcional: main ja té FiscalMapper i un processor amb FiscalDocumentRendererInterface.

- Extraure i contrastar mapper fiscal server-side, exemptes, rectificatives pre-freeze i IdSistemaInformatico. Preservar DEC-AEAT-F3-2026-10-04, sense ampliar F3.
- AeatFiscalCorrectionService i AeatInvoiceRecordMapper amb proves específiques són absents al path original. Mapar subsanació/anul·lació al ledger i serveis actuals, amb classificació, actor/rol/CSRF i camps construïts al servidor; una rectificativa no substitueix aquests procediments.
- Tres paths UI intranet antics són absents als paths canònics observats. #331 és candidata pròpia pendent, no absorció acreditada; recuperar solament controls compatibles.
- NativeFiscalDocumentRenderer antic és absent. No restaurar un renderer paral·lel: les decisions vigents exigeixen QR del PDF final, bytes immutables recuperats i job PDF transaccional. Comparar els requisits amb la implementació documental actual i #696.
- Reconstruir traça de declaració responsable/matriu d'integració sense declarar certificat, representació, enviament AEAT, storage/QR ni TEST/PROD verificats. Validació fiscal i evidències reals segueixen pendents.

### Font #144 → #724

39 rutes contrastades: 4 idèntiques, 10 absents i 25 diferents al path original. Idèntics: dos documents UC021, EnrollmentPaymentFlowLockRepository i JointInvoiceEnrollmentFundAllocationService. La migració antiga enrollment_payment_flow_lock té el mateix blob que la nova 2026_10_12_000006 de main: NO afegir una segona migració només pel nom.

- #681 cobreix lock/guard; no acredita tot el circuit empresa, repartiment, ACL o portal extern.
- InvoiceBeforePaymentAeatPayloadEnricher i la prova homònima són absents: contrastar funció amb assembler/mapper AEAT actual abans de recuperar codi.
- Recuperar o remapar Uc021CompanyResponsiblePaymentFlowTest, Uc021InvoiceVisibilityTest, Uc021RedsysConcurrencyTest, ConcurrentUc021RedsysWorker, runner i workflow: absents a main observat.
- Validar invoice_scope=FULL, participants visible_alumne=0, preview/fingerprint/confirm signat, ledger quantitatiu participant_allocations, parcial→complet sense segon registre fiscal i guard Redsys/callback tardà.
- Portal/autenticador extern legítim per empresa/responsable segueix pendent: CIF/correu ni sessió d'alumne no són autorització.
- Reconciliar amb N factures/assignacions i manuals compartits actuals. Proves PHP/MySQL, ACL/PDF, UI repartiment i E2E d'entorn pendents.

## Tractament administratiu

Abans de tancar les fonts: issues oberts, manifest versionat, comprovació del head i branch originals. Després: rellegir estat closed/no-merged i referències. Les candidates de treball actual queden preservades. No hi ha rebase massiu, DDL aplicat, activació ni desplegament.

DOCUMENTAT: sí. Comparacions de contingut: verificades per SHA. IMPLEMENTAT/PROVAT/VERIFICAT funcionalment: pendent per delta; DESPLEGAT: no. No-GO PRE/PROD. Una actualització de main posterior no modifica aquesta fotografia immutable.
