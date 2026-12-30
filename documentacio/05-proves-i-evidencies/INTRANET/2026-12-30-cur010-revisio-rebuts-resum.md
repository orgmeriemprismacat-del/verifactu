# CUR-010 · Revisió de diagnòstics i resum de recuperació
30/12/2026 · mode transitori, cap flag. Correcció tècnica dels contractes ja acordats DEC-CUR010-CENS-RECUPERACIO-CUR002-2026-12-30-01, DEC-CUR010-RELECTURA-REBUTS-I-ACK-2026-12-30-01 i DEC-CUR010-QA-RESERVA-125439-2026-12-30-01; no es canvia la regla funcional ni fiscal.
 
- Llegeix els estats 0/X només dels IDs del manifest original en la mateixa consulta del cens; si falta un original, no acredita el cens. X no significa ACK de baixa, Moodle o reserva.
- Els errors semàntics locals de relectura especialitzada/ordinària i el motiu de revisió històrica es preserven; errors de binding/arrel, connexió, ACL, transacció i lease no es consideren èxit. Conserva tots els diagnòstics pendents només per a Developer. El no-op de consulta no es repeteix si ja hi ha diagnòstic.
- Resum dels darrers rebuts: distingeix cens WEB, baixes acreditades, retirada Moodle acreditada per fill i expedients/reserves. Relectura terminal de totes les particions del rebut FAC044 (PACK/GRUP/USOC/REGAL), inclòs el dret REGAL sense import, i decisió actual per cas, amb ACL, edició, matrícula i origen exactes. Detall no disponible si no hi ha evidència. Sense noves ordres ni liquidacions.
- Manté patró visual comú de la pantalla, impacte únicament al resum de selecció, recuperació i diagnòstic exclusius Developer, estats i filtres originals, avisos QA separats de l'ACK natural.

## Proves locals
PHP 8.4 WASM, cinc suites sense BD: cur010-roster-recovery-no-db, cur010-final-circuit-no-db, cur010-final-owner-no-db, cur010-hmac-economics-no-db i cur010-recovery-summary-no-db PASS; Node cur010-workspace-regression PASS, sintaxi JS PASS. No proves d'escriptura MySQL, Moodle físic, SMTP, visual de navegador ni retest sobre FTP d'aquest increment. 

## Desplegament
PAY: src/Service/Cur010NativeEconomics.php, src/Service/Cur010HmacEconomics.php, src/Service/CourseCancellationOperationSummary.php, src/Repository/EditionCancellationManifestRepository.php.
INTRA: app/Cur010IntranetBatchOwner.php, app/CourseCancellationBatchPlan.php, app/CourseCancellationBatchExecutor.php, app/Cur010CommandDiagnostics.php, app/IntranetCancellationCommand.php, public/js/cursos-previ-inici-cursos-estat-cursos.js.
Cap SQL nou ni cron. Publicar coordinadament PAY i INTRA. 

## Estat real
Darrera prova DEV documentada a 2026-12-30-cur010-logo-reprova-reserva-qa.md: 1/6 baixes acreditades, cinc pendents; 125439 fora del cens i reserva QA de 180 EUR encara no acreditada com retirada. Es conserva el pagament i la factura A2026/2947. No s'ha reexecutat l'SQL de manteniment ni la baixa ni creat nova arrel. Reprendre exclusivament la referència b9d3ae7f38c3b72f84b67bac139e87a6 després de validar la retirada QA i conciliar el cens de manera independent; no incorporar 125439 al manifest ni forçar la reserva, ni aprovar revisió fiscal automàticament. L'ACK dels destinataris reals no equival al lliurament a test. Acceptació DEV total encara NV.
