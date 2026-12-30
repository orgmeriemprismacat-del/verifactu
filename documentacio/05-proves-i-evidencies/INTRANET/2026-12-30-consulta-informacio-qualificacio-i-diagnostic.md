# Consulta informació — revalidació DEV i qualificació del writer (30/12/2026)

## Resultat físic abans del candidat

La responsable declara els fitxers #2903/#2905 pujats i la configuració de `INTRA_PAYMENT_AUDIT_SECRET` completada. Aporta `INTRA_DEV_STUDENT_CONSULTATION_FAIL action=personal_fields stage=ACTION class=Error status=503 reference=12941b26e159bda0` i múltiples avisos `INTRA_RUNTIME_UNKNOWN_KEY_IGNORED` pels tres noms antics del journal. Aquests noms **no es carreguen**; es poden retirar del fitxer privat INTRA, conservant els paràmetres establerts `SIF_LEGACY_INTRANET_DB_*`. No són tres credencials noves.

Reprova en sessió INTRA DEV autenticada, sense desar, sense enviaments i sense canviar cap flag:

| Recorregut | Resultat |
|---|---|
| Fitxa alumne i lectures de les quatre pestanyes ART 125438 | Lectures visibles; Moodle actual no localitza el curs (positiu NV). |
| Editar fitxa general | 503 genèric, c01a0092c2dc29b1 |
| Dades personals de la matrícula | WRITER_SCOPE, a3839d3538c5ec55 |
| Inscripció | WRITER_SCOPE, fad6961837f458fc |
| Observacions i reclamacions de Pagament | 503 genèric, 25e2c8623d0ba1e0 |

No es pot atribuir el 503 a una credencial, al servidor MySQL o a una línia concreta a partir d'un genèric `class=Error`. No es declara resolt el bloqueig físic ni confirmat el desament.

## Candidat

- `IntranetStudentAdminWebWriter`: la precomprovació anterior enviava NULL per a totes les assignacions, també en camps obligatoris; ara utilitza únicament els valors exactes del snapshot i el CAS binari previst (inclòs latest-join general), valida el mateix allowlist tancat, i executa només EXPLAIN. Cap UPDATE de prova.
- `IntranetStudentPersonalEditor`: lectura DEV en sessió de lectura verificada i SELECT exactament generat pel planner, no reutilitza la connexió legacy amb escriptura. Fora de DEV manté la ruta de lectura existent.
- `consulta.php` i `IntranetConsultaInformacioEdit`: diagnòstic per etapa d'ACL/lectura/autorització PAY/clau/journal/qualificació WEB, cadena de causes fins a quatre nivells amb tipus, basename/line, tipus d'error PHP i errno/sqlstate si disponibles. No registrar missatges/SQL/paràmetres/DNI/secrets. Diagnòstics d'operador només al compte DEV ja autoritzat. Errors després d'UNKNOWN es mantenen incerts, sense repetir el DML.
- SQL de desament, propietaris, ACL/CSRF, gates originals, journal INTRA, evidències V1, imports, factures, certificació, CSS i component visual no es canvien. No derivar la clau de pagament; configurada segons la responsable.

Contracte: [decisió WEB DEV](../../../00-control/01-governanca/DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01.md). 

## Proves i desplegament

81 proves Node dels contractes Consulta alumne/Consulta informació/journal PASS. PHP WASM lint dels quatre PHP i prova `consulta-informacio-edit-no-db.php` PASS: plans general, enrollment, payment i validacions de CAS, valors NULL reals, camps exclosos, errors privats i diagnòstic. Sense motor MySQL natiu, PHP natiu, FTP directe ni CI acreditada. No són un E2E de BD.

Pujar com a conjunt, sota el mateix `htdocs` de la intranet DEV:

- `intranet/app/ajax/alumnes/consulta.php`
- `intranet/app/IntranetConsultaInformacioEdit.php`
- `intranet/app/IntranetStudentPersonalEditor.php`
- `intranet/app/IntranetStudentAdminWebWriter.php`

Verificar que les dependències existents són les de main (especialment `ConnexioWeb.php`, `InvoiceReadDatabaseConnection.php`, `IntranetMysqliConnection.php`, `IntranetEnrollmentPaymentReader.php`, `IntranetPaymentNoteAudit.php`, `IntranetStudentAuditJournal.php`, `TransitionalDedicatedWebWriter.php`; no cal cap secret nou). No transferir fitxers de proves ni documentació al servidor. Reprovar l'obertura dels quatre editors i identificar, si continua, la línia correlacionada `INTRA_DEV_STUDENT_CONSULTATION_FAIL` amb `scope`, `stage`, `edit_stage`, `causeN` i `causeN_php_kind/causeN_mysql_errno`. El candidat és tècnic; desament i ACK de journal exigiran prova DEV autoritzada amb una matrícula de prova, no dades reals ni econòmiques. No GO PRE/PROD.

## Reprova física posterior a #2942 (30/12/2026)

La responsable declara els quatre PHP pujats. Sessió DEV autenticada; matrícula de proves fictícia CLEE 125475; les quatre pestanyes tornen a mostrar dades. No s'ha canviat cap dada ni enviat cap correu.

| Editor | Resultat de l'obertura després del desplegament declarat |
|---|---|
| Dades personals generals | `INFO_EDIT_WEB_PROBE (error PHP)`, f20d919cf82ee574 |
| Dades personals de la matrícula | `WRITER_SCOPE`, c790453857a2b772 |
| Inscripció | `WRITER_SCOPE`, ed4e43c3b87ff4b3 |
| Observacions i reclamacions | `INFO_EDIT_WEB_PROBE (error PHP)`, 0e49ab6114eddb51 |

El nou codi de la ruta AJAX s'executa, i els dos editors no modals superen els passos del snapshot, autorització específica, clau i journal abans d'arribar al writer. L'error PHP surt a l'etapa que carrega i crida el writer; no hi ha evidència d'un error de credencial o grant MySQL. S'ha sol·licitat la línia correlacionada del log amb `cause0` i `cause0_php_kind`. A `main` s'han comprovat els SHA dels quatre PHP i les dependències del journal; 81 contractes Node i prova PHP WASM sense BD PASS. No es pot identificar la instrucció exacta ni verificar un UPDATE real fins a obtenir la causa; cap intent d'escriptura ni canvi de flags, dades o secrets.
