# UC071 — canvi de curs transitori: contrast V9 i revisió del circuit

Base inicial revisada: `ba10a48a27decae628774e8bb6262275096c00d3` (`main`); reconciliació amb `e0b3fded6239056b1b95c631ae7790b307d8ba9b` després de la recepció del log. La maqueta de la responsable és `Canvi-de-curs-v9.html` del 19/12. Es preserven les correccions de la consulta de les PR #2336, #2338 i les lectures acotades integrades després. No s'incorporen escenaris, persones, documents ni efectes simulats de la maqueta.

## Incidència d'obertura

La captura de DEV mostra `Consulta d’alumne temporalment no disponible. Referència: 6059c37cc92f81ba`. El gestor global d'errors de `consulta.php` converteix excepcions no classificades i SQL en 503 i no exposa la causa al navegador. El log PHP facilitat per la responsable confirma `action=course_change_context stage=ACTION class=Error status=503 reference=6059c37cc92f81ba`. No inclou l'origen (fitxer/línia), ni missatge, ni errno SQL; la versió desplegada tampoc no s'ha acreditat. Per tant, no es pot atribuir l'error a una columna, grant, flag, classe o dependència concreta. Les millores ja integrades conserven l'origen si falla la lectura inicial de la relació regal, l'històric o el catàleg en els supòsits delimitats; una matrícula base no llegible continua fallant de forma segura.

Aquest increment distingeix al log les etapes ACL, entrada, connexió WEB, preparació/lectura/projecció de l'origen, context, progrés, catàleg, destí, tarifes, evidència econòmica, condicions, devolucions, revisió, preview, preflight PAY i serialització. No canvia la connexió, els controls d'accés ni el comportament davant fonts no disponibles. S'afegeix la referència de correlació a l'error de destí/preview, i davant Error PHP es registra `php_kind` (classificació acotada) i `php_site` (nom del fitxer, no ruta, i línia); no es mostra SQL, missatge PHP brut, traça ni informació de la matrícula. Cal tornar a provar amb la versió desplegada documentada i revisar la nova referència. No es declara resolt el 503.

## Altres avisos del mateix log (propietaris separats)

| Senyal | Diagnòstic verificat contra codi | Acció |
|---|---|---|
| `INTRA_DEV_STUDENT_SECTION_UNAVAILABLE stage=NOTES mysql_errno=1146` | `IntranetStudentNotesReader` de main va a WEB; la responsable confirma `aobservacions` a `gestio_dev`. | PR #2345 corregeix propietari i permisos; en revisió, no duplicar ni crear taula a WEB. |
| `INTRA_DEV_STUDENT_ALIAS_SEARCH_UNAVAILABLE mysql_errno=1146` | `IntranetAcademicIdentityProjection::searchAliasEvidence` consulta la taula `web_dev.academic_identity_projection_history`, absent al moment de l'error segons la responsable. | DDL manual vigent [PROPOSTA-2023-ACADEMIC-IDENTITY-PROJECTION-DEV.sql](../../05-bases-de-dades/PROPOSTA-2023-ACADEMIC-IDENTITY-PROJECTION-DEV.sql), preflight i grants mínims; confirmar l'existència i repetir la consulta. Cap migració executada per aquesta PR. |
| `INTRA_ACADEMIC_PROJECTION_PROFILE_UNAVAILABLE class=mysqli_sql_exception` | `profileSummaries()` usa la mateixa projecció; el log antic no inclou errno d'aquesta línia i no permet certificar causa separada. | Comprovar la mateixa taula i permisos, sense emprar una identitat històrica com a correcció confirmada. |
| `INTRA_RUNTIME_UNKNOWN_KEY_IGNORED` (sis claus) | El lector INTRA ignora claus alienes deliberadament. Les cinc claus `SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED`, `SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED`, `SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED`, `SIF_MANUAL_LINKED_INVOICE_MAIL_ENABLED`, `SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED` existeixen a `sif/config/manual-invoice.runtime.example.ini`; `SIF_PAYMENT_RECONCILE_ROLES` és consumida per `sif/config/sif.php`. | Revisar la separació d'INI privats INTRA/PAY i retirar les claus exclusives SIF de l'INI INTRA, conservant els valors i el canal SIF. No afegir-les al allowlist INTRA ni activar flags. No és la causa acreditada del 503. |

## Matriu de càlcul (exemples sintètics, imports en euros)

Origen 80, sense despeses. Cada cel·la es contrasta amb `IntranetCourseChangePreview::amounts` (`due=price+fee-paid`, tractament d'excés), `IntranetTransitionalCourseChangePricing::read` (tarifa i preu WEB) i la presentació `alumnes-canvi-curs.js`. El preu no acredita tarifa aplicable ni titularitat; l'execució exigeix evidència del propietari. Es prova la partició de presentació, no una escriptura de WEB/SIF/PAY.

| Destí | Impagat (0) | Parcial (40) | Pagat (80) |
|---|---:|---:|---:|
| Igual (80) | Pendent 80 | Pendent 40 | Sense pendent, ni excés |
| Més car (110) | Pendent 110 | Pendent 70 | Pendent 30 |
| Més barat (50) | Pendent 50 | Pendent 10 | Excés 30; tractament a triar |

Amb un pagament parcial superior al nou total també hi ha excés. Amb despeses de 15 el total de destí puja 15 i la diferència es recalcula; l'acumulació de despeses prèvies no està en aquest `main`. Es mantenen explícitament diferenciats els imports previstos per traspassar, l'excés vinculat al destí i l'import pendent de tractament a l'origen (retorn total/parcial o decisió pendent). No s'emeten reserves, devolucions ni saldos amb una preview. La partició és només representació de l'esborrany.

## Estat per fase

| Fase | Font de codi de main | Estat i acció pendent |
|---|---|---|
| Entrada al modal | `consulta.php` / `IntranetTransitionalCourseChangeReader` | Lectura preparada i exacta matrícula/DNI; disponibilitat DEV NV. Diagnòstic acotat afegit; cal log i reproducció autenticada. |
| Presentació V9 | `alumnes-canvi-curs.js` / CSS | Origen i destí diferenciats; s'afegixen codi, mes/any, estat visible, resum acadèmic, tarifa registrada, cobrament i observacions agrupats; destí mostra tipus de canvi i no confon tutor no verificat amb no assignat. Moodle aquí és una previsió WEB, no verificació d'accés. No s'inventa el camp Generats ni es declara paritat visual. |
| Catàleg i condicions | `Reader`, `Pricing`, `Terms` | Catàleg real i tarifes orientatives (ordinària, antiga alumna, Carnet Jove, descompte validat, promoció); especials/vinculades en revisió. No es pot inferir tarifa històrica a partir de la contemporània. |
| Càlcul i preview | `Preview::amounts`, `Refunds::revision` | Càlcul de preu, despesa i diferència, versió de revisió, motius, ajust i notificacions; la comparació ara diferencia pagat inicial i pagat previst. Despeses acumulades i imputació curs-primer s'han de reconciliar amb l'executor de la PR #2221. |
| Facturació i fraccions | `EconomicEvidence`, `fiscal()` JS | Visualització orientativa de factures i PDF, històriques i fraccions; no garanteix rectificatives, factura nova ni atribució per fracció. Contracte fiscal del canvi d'import / despeses i casos múltiples pendent d'integració i validació. |
| Titularitat / diners / devolucions V5 | `EconomicEvidence`, `Refunds`, FAC044 | Evidència/projector i reserva pròpia en context d'expedient; no és autorització de traspassar. La preview vinculada es bloqueja fins a verificar reserva. Cap saldo disponible. Necessària la conciliació d'IDPAG, lots, titular i reserva pel propietari. |
| Consentiment addicional | `Preview::amounts` | No requerit; ignora camp anterior. Es manté autorització d'actor, no equival a consentiment. |
| Confirmació / alta i tancament acadèmic | `consulta.php`, `IntranetEqualPriceCourseChange`, JS | Confirmació explícitament deshabilitada; accions públiques només context/destí/preview. Executor privat limitat existent, no connectat al modal. No funcional de cap a cap en main. |
| PAY | `EqualPriceCourseChange::inspect` | Preflight limitat al mateix import sense pagament, no revoca accés ni genera cap nou enllaç des del modal actual. Integrar executor amb controls de cobrament existents. |
| Moodle i notificacions | `Preview::make`, `academic_review` | Previsualització dels correus i efectes acadèmics; no alta, baixa ni enviament, ni confirmació de recuperació en el recorregut públic. |
| Canvi des d'anul·lació massiva | FAC044 / `Refunds::pendingCase` | Entrada de l'expedient prepara comparació, no consumeix reserva. Mantenir l'origen del flux a Estat de cursos / Gestió de devolucions, no duplicar anul·lació aquí. |
| Recuperació/idempotència | `IntranetCourseChangeProgress`, executor privat | Journal i estats de progrés es mostren quan són verificables; no camí públic de reexecució del modal. Cal recuperar els passos de la mateixa operació, amb conciliació de fons abans del tancament. |
| Resultat Consulta alumne | `alumnes-canvi-curs.js` | Lectura d'estats i revisió en modal. No resultat acadèmic/econòmic complet del canvi perquè confirmació no està disponible. |

La PR #2221 segueix sent una branca d'execució separada; no s'ha de substituir la UI/lectors nous amb la seva versió antiga. La reconciliació requereix revisió explícita pels serveis propietaris del canvi, sense alterar el motor de diners compartit, devolucions V5 ni la interfície general de Consulta alumne. No es declara implementat UC071 mentre no es pugui confirmar i verificar el resultat final, incloent factures/rectificatives, despeses acumulades, PAY, Moodle i avisos. Aquesta PR és independent de l'execució i no habilita l'operació.

## Evidència

- `node --check intranet/public/js/alumnes-canvi-curs.js`: PASS.
- `node intranet/tests/course-change-v9-read-review.cjs`: PASS, 24 particions de presentació, camps reals del resum, referència de correlació i contracte estàtic de diagnòstics; DOM sintètic mínim, no navegador.
- PHP no disponible a l'executor; no s'afirma lint ni execució PHP. MySQL, HTTP DEV autenticat, comprovació visual, SIF/PAY, Moodle, correus i E2E: NV. No s'activen flags, escriuen dades ni desplega/merge a main.
