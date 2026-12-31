# UC071 — correccions de regressió, transaccions i admissió impagada (31/12/2026)

Base contrastada: `main` [c45665c05dc9](https://github.com/orgmeriemprismacat-del/verifactu/commit/c45665c05dc96fe270e5b321ae9c3111eef2f76c).
Reconciliat amb `main` 5f32736c998f: els dos commits posteriors només modifiquen la diagnosi de migració PROD i el registre de decisions, sense solapament amb els fitxers del candidat.
Inventari: AL-010 i AL-011. Revisió focal; no certificació de l'executor complet.

## Implementat

- La reserva impagada exigeix IDPAG positiu, dins del rang original, diferent de l'origen i encara no publicat. Es manté l'allocator original.
- La preparació WEB no continua si no ha iniciat la transacció. Les tres confirmacions de l'executor acadèmic impagat comproven el retorn de commit. Després de la revocació PAY i la relectura SIF, es comprova de nou el guard independent abans de la publicació acadèmica. El guard continua sent obligatori; no se'n fabrica cap.
- La invitació impagada comprova l'obertura i commit de les dues sessions; una transacció oberta parcialment es recull al finally. Manté la signatura, els propietaris i el procediment idempotent existents.
- L'admissió del lease WEB compartit dels escriptors SIF que ja hi participen protegeix tant origen com destí en `MOODLE_PENDING` i `UNPAID_MOODLE_ACKNOWLEDGED`. La parella autoritzada de preparació pagada no contorna els checkpoints impagats. El circuit d'invitació signada continua separat i la fase COMPLETE deixa de ser un marcador pendent.
- Regressions actualitzades a l'ordre dels locks prestats de CUR010 i al contracte de qualificació UC071 INTRA (compte WEB existent, SQL exacte i propietari INTRA d'avisos); es manté la igualtat byte-a-byte dels tres miralls SIF/WEB/PAY i la comprovació de les concessions d'exemple. UC013 llegeix la ruta pública canònica del JS.

No es modifica ni el càlcul, ni l'atribució econòmica, ni la titularitat, ni la semàntica de factura/rectificativa, ni la devolució V5, ni el disseny V9, ni l'ACL, ni els flags. No s'afegeixen consentiments, comptes, grants o migracions; cap operació real.

## Provat localment

14/14 suites Node PASS, en una còpia parcial exacta dels fitxers rellevants de main més el candidat:

- INTRA: course-change-native-runtime-no-db, course-change-reuse-web-scope, course-change-v9-partition (85), course-change-v9-read-review (28).
- SIF: course-change-edition-fence-no-db, course-change-invoice-draft-wiring-no-db, course-change-native-preparation-no-db, course-change-notice-release-no-db, course-change-preparation-publisher-no-db, course-change-qualified-writer-no-db, course-change-unpaid-checkpoints-no-db.
- Connectivitat contextual FAC044: refund-course-change-link-no-dom.
- UC013: test-uc013-course-change-fiscal-ui (49), test-uc013-course-change-ui (26).

Afegida prova PHP pura `sif/tests/course-change-unpaid-admission-no-db.php` de la denegació en ambdós checkpoints impagats, exclusió de la parella pagada per a aquests, admissió exacta dels checkpoints pagats i cas sense marcador. PHP CLI no disponible: no executada; lint PHP, concurrència MySQL, PHP/HTTP, Moodle, SMTP i QA completa NV.

## Pendent — NO GO

La protecció persistent nova és només una part de l'exclusió necessària. El runtime privat INTRA versionat encara no materialitza `unpaidFence` / `unpaidGuard` per al cas sense pagament, factura ni despeses. La preparació SIF V9.34 requereix el paquet independent, i la seva classificació impagada nativa només cobreix la factura prèvia o les despeses amb feina fiscal. No es pot convertir la manca d'un document en evidència de no existència. Cal integrar una composició nativa amb propietari independent, exclusió real de totes les vies d'ingrés i relectura viva de l'àmbit zero, sense crear factura o moviment fictici. L'admissió durable evita un forat de recuperació en els canals participants; no acredita tots els escriptors legacy.

Cal validar a DEV amb dades de prova i propietaris efectius: origen impagat 0, destí impagat 0, tarificació correcta, revocació real PAY i enllaç nou, cap duplicat després de caigudes; també escenaris pagament parcial/total, titular diferent, fraccions, factura anterior/rectificativa, FAC044, Moodle, avisos i Consulta. Provar rebuig de cobraments/cancel·lació durant Moodle i fins a ACK; el tancament ha de deixar el pagament del nou curs operatiu. Els gates de transició, devolució, SIF i permisos han de continuar vigents. No GO per execució completa, no desplegat, no merge.
