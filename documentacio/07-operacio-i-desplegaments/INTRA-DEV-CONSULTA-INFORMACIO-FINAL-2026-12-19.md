# Consulta informació de l'alumne · QA transitori · 19/12/2026

**Abast:** detall d'una matrícula seleccionada (botó Informació), no cercador ni fitxa general de Consulta alumne. Implementació de lectura; NO-GO de desplegament/activació. QA contrastada: `97536e17c661fdbdadf8283da5b62f58dc51e771`. Les PR #2112, #2182, #2179, #2113 i #2181 figuren obertes a GitHub, però el codi s'ha incorporat selectivament a QA (commits `ffffff41d99d`, `dd8ed4522a67` inclou #2181, `dff86838b68b`, `97536e17c661`). No es reimporten PR ni es fa merge.

## Contrast de fonts i correcció

- `original/intranet/Intranet.php` (blob `b4b3ee742c705d823f79533bdf295a61484daf4b`): `buscarInfoMostraInfo` (300–307), `buscarInfoCursHono` i `buscarInfoJorHono` (317–330), `modalConsultaInformacio_resultatCerca` (6917–7449), estats i tipus de matrícula (6509–6648 i grups originals), pujada a aula oberta (3516–3535), confirmació mailing (15932), canvi/baixa (1041–1045), `actualitzaCertificatInscripcions` (3253–3264) i `buscarHaRealitzatCurs` / `cnsHaRealitzatCurs` (538 i 675).
- `web/database/bootstrap/web_dev_2026-10-10.sql`, `web/database/schema-next/web_dev_greenfield_2026-10-10.sql` i `web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql`: tipus i valors per defecte de `inscripcions`, estat de `curs`, aula, honoraris, `jornades`. No s'ha consultat BD real. `curs.ESTAT` documenta 0 Anul·lat, 1 Actiu, T Tancat, P Pendent, I Intensiu; aquest mapa no s'aplica a jornades.
- Decisions: DEC-INTRA-2006-V3-20261212-01, DEC-INTRA-DEV-CERTIFICATS-ACADEMICS-2026-11-20-01, DEC-INTRA-CANVI-CURS-SENSE-CONSENTIMENT-20261218, DEC-INTRA-2178-V5-2026-12-12-01 i DEC-INTRA-2179-DEUTE-SIMPLE-20261218. Conservar les decisions, els quatre apartats existents, IDPAG, SIF, titularitat i procedència, devolucions V5 i Template.php original; cap nou requisit de consentiment.

| Camp WEB | Semàntica mostrada |
|---|---|
| NOM, COGNOMS, DNI, CORREU, TELEFON, ADRECA, Codi_Postal, Poblacio, PERFIL, Titulacio | Valors per ID+DNI de la matrícula seleccionada; mateix editor permès, no es pren la darrera matrícula de l'alumne. |
| ID, TIPUS_INSC, DATA_INSC | ID inscrit visible, I individual, G grup, P pack, R regal; data/hora original amb format llegible. |
| INSC CURS | 0 no inscrit, 1 inscrit, X baixa, C canvi, D duplicat, M morós; codi original conservat també en text. |
| PERENNE | 0 pendent de pujada si inscrit (selector original exigeix INSC CURS=1), 1 alta registrada, X sense alta registrada (per defecte o escrit en canvi/baixa). No és prova de l'estat real de Moodle. |
| INSC_MAILING | 1 inscrit al mailing (confirmació original); 0 no consta inscripció. Només lectura històrica, no requisit de consentiment addicional. |
| CERTIFICAT, OBS CERT | Valor i anotacions originals, inclòs no aprovat; buit o NULL no consta. No es confon el resultat acadèmic amb el registre de descàrrega. |
| GENERAT | 0 sense marca (default DDL); 1 marca escrita per actualitzaCertificatInscripcions i ús com a criteri de curs realitzat. 2 només acreditat que restringeix canvi i baixa igual que 1 en la taula original; **significat precís i escriptor no acreditats**. No inferir aprovat, PDF, enviament, ni equivalència amb 1. Es conserva 2 i s'explicita la limitació. Altres valors no es camuflen. |
| OBSERVACIONS, COMENTARIS | Contingut original, els marcadors /n i /r d'OBSERVACIONS es representen com a salts llegibles i s'escapa HTML. Sense tocar la dada desada. |
| DATA_BAIXA, MOTIU_BAIXA, QUI_BAIXA | Mateixes dades de la matrícula d'origen. C i X es diferencien i adverteixen si manca data. El lector no afirma conciliació PAY/SIF ni matrícula efectiva a Moodle. |
| Curs, dates, hores, GTAF, curs escolar, perfil, tutor i seguiment | L'edició es cerca per codi complet i tuple ANY/MES/CURS; l'aula i tutoria no decideixen l'existència del curs. No es tria arbitràriament una fila ambigua. Si manca curs es consulta la jornada exacta (incloent històric, sense interpretar altres estats). Preserva quatre enllaços originals al Moodle; no reactiva l'enllaç a intranet productiva. |
| Pagament | Mateix lector #2006/#2179. No s'afegeixen saldos, moneder, càlculs, noves operacions ni mutacions de diners. |

## Fitxers i propietaris

- Canvi funcional delimitat a `intranet/app/IntranetEnrollmentAcademicReader.php`, **només** lectura/render de la informació acadèmica. El fitxer conté també el context de baixa #2113: les seves funcions, query resultant ENROLLMENT_SQL, COURSE_SQL, i el circuit de baixa es preserven; INFORMATION_ENROLLMENT_SQL incorpora ID i TIPUS_INSC només al detall. No duplicar lector ni rutes.
- Fitxers exclusius nous de proves: `intranet/tests/test-consulta-informacio-detail.php` i `intranet/tests/test-consulta-informacio-academic-sql.py`.
- **No modificats (propietaris compartits)**: `intranet/app/ajax/alumnes/consulta.php`, `intranet/app/pages/alumnes-mostrar-alumne.php`, `intranet/public/js/alumnes-mostrar-alumne.js`, CSS, `Intranet.php`, `Template.php`, lector de pagament, servei de certificats i navegació Moodle.
- Proposta per al responsable de JS compartit: a `academicTabs(body, initial)` eliminar únicament el bloc `enrollment.find('.field-wrap').each(... label === 'GENERAT' ...)` que afegeix el text genèric «Els valors 1 i 2 restringeixen canvis i baixes a la intranet original.»; el servidor ja mostra text verificat per a cada valor. Mantenir boundary `DATA INSC`, els IDs dels editors, quatre pestanyes, control de versions de peticions, i totes les accions. No fer cap canvi al cercador ni als altres modals.
- Dependències: #2024 (significat exacte GENERAT=2 i eventual edició acadèmica, no reactivar l'UPDATE original); #2023 (edició DNI/correu); #2006/#2179 (imports, notes, reclamacions, enllaços i pagador), #2112/#2113 (mutacions i relectura de canvi/baixa), #2181 (V5). Certificats acadèmics: mantenir generador i journal OBS CERT existents; no s'han reescrit. La ruta original de dades del curs `/curs/mostrar-curs/#/...` no està migrada a DEV: depèn del front Cursos, sense enllaç a producció. Pendent validar que l'estat de Moodle coincideix amb el flux executat; enllaços són de consulta, no prova d'alta.

## Proves

- **PASS 31/31** `python intranet/tests/test-consulta-informacio-academic-sql.py`: SQL exacta extreta del lector candidat, SQLite en memòria sintètica, curs sense tutor, múltiples tutors, aula absent/duplicada, edició exacta, jornada històrica i ambigua, origen de canvi/destí/baixa seleccionats per ID+DNI, dates i observacions originals, IDPAG separat i intacte. No és MySQL ni prova del controlador PHP.
- **PREPARADA, NO EXECUTADA** `php intranet/tests/test-consulta-informacio-detail.php` (render, estats, codis desconeguts, dates, baixa/canvi, escapament, tutor i camps). L'executor no disposa de PHP; tampoc s'han pogut executar els runners PHP existents d'acadèmic, certificats, navegació i baixa. Pendent PHP lint i proves HTTP/BD/DOM amb permisos i dades sintètiques en entorn autoritzat.
- **FAIL preexistent reproduït sobre QA i candidat**, no causat pel lector: `node intranet/tests/consulta-alumne-async-race.test.cjs` (mock jQuery no té children a decorateStudent, línia 137 JS); `node intranet/tests/consulta-alumne-v3.cjs` (espera asset 3.7-2006, QA porta qa-2179-2112-2113-20261219). Proposta per al responsable dels tests compartits: ampliar mock children/length per al nou render i alinear el test de versió amb la pàgina QA; reexecutar després sense afeblir les assercions de seguretat.
- GitHub Actions no utilitzat. Sense migracions, flags, desplegament, main, ni BD/PAY/Moodle/SMTP real.
