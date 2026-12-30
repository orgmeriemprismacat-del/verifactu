# CUR-010 · CEMI 01/2027: comprovació DEV i conciliació pendent (30/12/2026)

## Encàrrec i límit
Meriem demana completar l'anul·lació original i comprovar els avisos/resguards a DEV, en mode transitori, sense activar cap flag. La verificació següent és observació del circuit desplegat, no una nova execució, ni una acreditació de finalització o un canvi de criteri fiscal.

- Edició CEMI 01/2027, arrel original `c34722df342c97ca728f207d9978ceca`.
- INTRA DEV, log aportat 30/12 22:00:51: `CUR010_HISTORICAL_INVOICE_ATTRIBUTION_REQUIRED`, fill 124722, `OWNER_RECONCILE_CHILD`, `CourseCancellationBatchExecutor.php:213`, diagnòstic ff8addfef4be9cc7. L'admissió es conserva per conciliació original; el 409 d'admissió no acredita un segon error fiscal.
- Relectura visual autenticada de l'estat dels cursos: ACTIU / operació pendent de revisar, 2/3 baixes acreditades i X, 2 Moodle no aplicables, 1 per verificar; edició, tutor/aula pendents. Un inscrit pagat a la taula. 1 evidència econòmica pendent; expedients no acreditats. Avisos a alumnes, tutors, resguards Secretaria i altres interns: No preparat.
- WEB DEV, consulta de lectura aportada per Meriem: 124722, grup FACTURA_RELACIONADA 64131, IDPAG 184218, I, PAGAMENT/A_PAGAR 80,00 €, FRACCIONAT=0, FRACCIO NULL, DATA PAG 2026-09-12, una única matrícula al grup. Això localitza el candidat; no acredita el document fiscal, les línies individuals o el lot monetari.
- Cerca a la bústia Gmail connectada: cap coincidència d'anul·lació/resguard CEMI després del 29/12; un missatge d'inscripció CEMI no és evidència d'avís d'anul·lació. No hi ha prova SMTP/resguard.
- La pestanya PAY phpMyAdmin no disposa de sessió autenticada; falta contrast de GESTIO i PAY (documents del grup 64131, tipus/estat i línies, pagament confirmat i assignació per IDPAG 184218). No s'ha fet cap escriptura de BD.

## Lectura del codi
`IntranetCancellationCommand::courseReviewReason` associa el missatge a PAID_WITHOUT_INVOICE + INCOMPLETE (WEB amb referència de factura, cap arrel fiscal exacta per matrícula). La recuperació torna a llegir PREVIEW amb el mateix request; la mera coincidència de grup o import no autoritza la rectificativa o un nou cobrament. `EnrollmentCancellationSnapshotService` usa línies/relacions exactes; `HistoricalInvoiceLegacyPayloadAdapter` exigeix evidència explícita per document, i `FiscalCorrectionSourceGuard` exclou originals HISTORICAL/NO_VERIFACTU del circuit UC005 natiu. Conservar les decisions prèvies, particularment [DEC-CUR010-QUOTA-NO-INICIADA-2026-12-29-01](../../../00-control/01-governanca/DEC-CUR010-QUOTA-NO-INICIADA-2026-12-29-01.md). Verificar si és un original natiu no atribuït, una migració sense cobrament/atribució o una factura absent abans d'una reparació.

## Estat
PARCIAL, NO GO: no s'ha completat ni tornat a executar l'arrel, no s'ha creat cap nova baixa, cap rectificativa o devolució ni s'ha enviat cap avís. No es pot acreditar Moodle, expedients ni correus finals. Cap PHP, esquema, cron, flag o ACL modificat en aquesta verificació. El següent pas és conciliar l'origen fiscal/monetari de 124722 amb dades reals, reprendre exclusivament la referència original i verificar rebuts, Moodle i la bústia de proves (incloent resguard.secretaria@prisma.cat); no inferir cap ACK.
