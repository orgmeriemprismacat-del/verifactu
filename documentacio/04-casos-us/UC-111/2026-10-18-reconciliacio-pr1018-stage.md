# UC-111 A111-01/A111-03 · Reconciliació de staging i estats (#1018)

**Data:** 18/10/2026. **Main fixat:** `055e37d75ff5981290f998a5560f0a9eaeb0a670` (arbre `fae4e2dcb34cc0ab80114215ecdd69e0aa6edf77`). Font #1018 HEAD `0ea86e9dc7d4b74389761cd10544edb9635ac406` arxivada com a `archive/uc111-pr1018-before-reconcile-0ea86e9-20261018`. Nova branca reconstruïda sense merge ni rebase destructiva de main; històric conservat.

## Contrast de regressions

Els sis paths modificats existents a main (inclòs el dossier `03-proves-evidencies-i-bloquejos.md`) continuaven byte-idèntics als de la base original #1018 `dcc8e9ebe39fe9284de4cdaab741a9121389e89f`. Per tant, se'n poden usar els deltes revisats sense restaurar una versió anterior de cap component:

- `NoviceSecretaryDecisionJournalRepository.php`: parseig estricte de `VALIDAT` després d'exigir una única fila, abans de validar el participant.
- `NovicePromotionDecisionReconciler.php`: elimina el cast numèric permissiu.
- `NovicePromotionEnrollmentStager.php`: pendent 0/''0'' obligatori i errors cruels fail-closed abans d'escriptures SIF.
- `NovicePromotionSecretaryDecisionProjector.php`: només 1/''1'' o 2/''2'' després del parseig canònic, sense aprovar `1junk`.
- `NovicePromotionSecretaryNotificationService.php`: contrast cru de decisió i destinatari amb la projecció, sense SMTP.
- `documentacio/04-casos-us/UC-111/03-proves-evidencies-i-bloquejos.md`: addenda original mantinguda, no promovem documents històrics externs.

La resta de fitxers #1018 (guard nou, receptor `stage.php` i `recovery.php`, lector de recuperació, client WEB signat i suites pures) no existien a main i s'incorporen amb els **mateixos blobs** de la candidata, sense modificar original/codi-drive.

## Contracte i recorregut

WEB JASOM ingressat i confirmat en transacció amb `recent_titulat` i intent outbox de **#1109** → consumidor backend qualificat obre `SifNoviceEnrollmentStageClient` de WEB→PAY, signe HMAC i host HTTPS mateix entorn → `sif/public/api/novice-promotion/stage.php` (POST OFF per defecte, rol de canal explícit) → `NovicePromotionEnrollmentStager::stage()` rellegeix WEB autoritativament i crea o reutilitza `commercial_operation` / `discount_validation=PENDING` sense generar grant. L'operació amb outcome incert es consulta a `recovery.php` (read-only, OFF per defecte), no es reedita o reenvia a cegues. Validació de secretaria segueix #915; no activar un POST fiscal ni afirmar èxit per una classe existent.

**Dependències imprescindibles de codi no implementat:** `Uc111JasomStageTrustedContextSource` de #1109 continua sense resolver productiu autoritzat; no transformar DNI/USUARI ni imports del navegador en prova de persona/preu. També manca connectar un operador/worker autoritzat que executi una única remesa d'outbox, que no és part de #1018. En entorns reals, el SIF ha d'accedir amb credencial WEB separada de lectura, el receptor HMAC i rols han d'estar configurats, i les BD han de tenir esquema transaccional compatible. #878 protegeix la pujada legacy; #965/#1044 fan el bridge privat; #915 porta Secretaria; cap d'aquests es dona per integrat.

**Decisió de negoci:** DEC-USOC-JASOM-SALDOS-2026-10-15-01 ACORDADA a main: la validació no concedeix crèdit; el saldo promocional arriba després de pagament total conciliat, una sola vegada. Integració amb #1109 i #915 posterior; no inventar nova regla fiscal. AGENTS i protocol DEC-GOV-2026-10-11-01 seguits.

## Evidència i límits

- **Revisió estàtica:** 6 fitxers modificats amb blobs de base exactes a main; cap sobreescriptura inadvertida; codi nou recuperat byte-idèntic de la branca font.
- **PHP 8.4.24, sense extensions carregades:** `NovicePromotionLegacyStatus.php` blob `5efcfa7ed2715d83e19812fca07942fdc5855af6` copiat exactament; `php -n -l` PASS, 26 casos purs PASS (0/1/2 int i string acceptats; 20 formats corruptes rebutjats). La prova va utilitzar una excepció de codi 409 sintètica compatible amb la signatura real; no és una execució dels cinc lectors SIF sobre PDO.
- **NO EXECUTAT:** suites completes de #1018 sobre nou HEAD, SIF i WEB MySQL real, transaccions/locks, HMAC HTTP, rol i protecció CSRF, persistència de journal i reconciliation, hosting, SMTP, Redsys, AEAT, migracions o flags. PASS antics d'altres HEADs no acrediten aquest.
- **Estat:** DOCUMENTAT, IMPLEMENTAT **EN BRANCA**, PROVAT limitat al guard pur; hosting/E2E/desplegament NO. NO-GO del conjunt UC-111. Cap merge, DDL, FTP, SMTP, flags o dades reals.
