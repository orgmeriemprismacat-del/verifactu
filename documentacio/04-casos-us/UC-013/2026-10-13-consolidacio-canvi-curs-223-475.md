# Canvi de curs USOC i replay COMPLETED — consolidació #223/#475

DEC-PR-HYGIENE-2026-10-12-01; continuació autoritzada «continua unint prs». Una candidata DRAFT concentra la procedència del canvi USOC i el reintent del canvi general. Les fonts es retiren ADMINISTRATIVAMENT, no com a funcionalitats completament absorbides. PENDENT VALIDACIÓ FISCAL dels supòsits i callers. Cap fusió funcional a main ni activació.

## Cobertura i preservació

114 occurrences de 109 paths font: 30 paths nous candidats exactes (serveis USOC, proves, preflight, dues migracions no aplicades i auditoria font), 19 occurrences exactes a main, 15 documents històrics reubicats exactes i 50 deltes de versions shared/legacy conservats exactes com .txt. El manifest associa original, font, SHA i destí. Les 50 versions no són codi activat ni absorció funcional: seguiment explícit #826, més #706/#746/#702. codi-drive i original romanen exactes a main; no es restitueixen les carpetes documentals antigues retirades.

La font #223 ja té l’orquestrador i el marcador FISCAL_EXECUTING abans d’efectes, amb bloqueig de replay interromput. Es preserven les classes, sense afirmar reconciliador complet, rollback global ni coordinació de locks amb tots els altres escriptors. Els constructors/repositoris/API actuals continuen requerint wiring i contractes reconciliats abans d’execució. Les proves que apunten al legacy/preflight i les suites d’integració no queden qualificades per la seva conservació.

CourseChangeCommandService es construeix sobre els bytes actuals de main i afegeix només tres camps de la fila persistent a statusResult: source_course, target_course i preview_fingerprint. El status no recalcula preview, fons ni efectes fiscals. Els altres serveis i repositoris existents, APIs i config es preserven exactes. El replay COMPLETED complet del backend legacy encara és pendent; no s’habilita cap confirm/Moodle/cobrament per aquest increment.

S’ha detectat i corregit al test main LegacyPrismaStudentCourseChangeBoundaryTest un parse error: tres textos de cerca amb $ dins cometes dobles necessitaven escapar el símbol. Correcció literal, sense relaxar assertions; tota aquesta suite encara no executada.

## Evidència local i límits

PHP 8.3.6: 26 comprovacions PASS: sis fixtures de claim/lock/replay interromput, 13 mètodes purs source de target/fund-plan/idempotència i set fixtures PDO sobre statusResult actual (sis estats i event absent). 83 lint PHP PASS i sintaxi JS PASS. 153 blobs descarregats amb SHA Git exacte; igualtat de tots els paths main existents, amb dues excepcions explícites comprovades retirant les insercions: tres camps de status i tres escapes de test.

No MySQL real, HTTP, AEAT, SMTP, banc, DDL, flags, hosting o desplegament. Els PDO fixtures no proven concurrència, durabilitat MySQL ni efectes. Dues migracions USOC candidates no aplicades; el gestor de migracions és una altra línia. Els PASS i afirmacions dels documents font són històrics datats, no nova aprovació fiscal o GO.

## Pendents

#826 registra cada grup de deltes: config/API/shared repositories/services/tests/CI/adaptadors, constructors/wiring, preflight i paths legacy, checkpoints supervisats i locks entre escriptors. #706 conserva reserva destí i deltes #152; #746 conserva reason/initiator_actor_id original de #554; #702 conserva lifecycle/reconciliació econòmica. Mantindre font del pagador, procedència de fons i deute del curs origen segons decisions ja aprovades; no restaurar polítiques fiscals/serveis antics. #824 rectificatives/refund, #790 escola i #806 PACK continuen obertes i separades.

DOCUMENTAT/CODIFICAT a candidata; PROVAT LOCALMENT només en l’abast anterior. Integració del circuit, verificació d’entorn i desplegament pendents. NO-GO runtime. Heads font com a pares Git i branques preservades; tancament administratiu no és descart funcional.
