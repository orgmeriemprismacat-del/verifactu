# UC071 — canvi impagat sense rebut, document ni despeses (31/12/2026)

**Estat: IMPLEMENTACIÓ CANDIDATA · 15 suites Node PASS · PHP/MySQL/DEV NV.**
Continuació de la PR #3033, sobre main 5f32736c998f712d188bc0fc9d4838abd180950d.
No és un GO de producció ni una autorització fiscal. No s'han canviat flags, executat migracions, emès documents, fet cobraments, enviat correus ni modificat inscripcions o Moodle.

## Defecte i abast

El cas individual ordinari amb PAGAMENT=0, tarifa positiva, cap gestió pendent, cap document i cap precedent monetari no podia progressar amb el proveïdor local sense `unpaidFence/unpaidGuard`. L'adaptador PREPARE anterior només admetia el propietari de pagaments/fiscal. La ruta de Secretaria ara recupera el mateix intent des de null, PAY_PENDING, MOODLE_PENDING o UNPAID_MOODLE_ACKNOWLEDGED. El marcador signat `unpaid_no_document=true` separa explícitament aquest cas de MANUAL_UNPAID_NEW, MANUAL_UNPAID_REPLACEMENT, import pagat i circuits de jornada.

- Mateix propietari WEB, amb reserva original IDPAG, verificació de la tarifa i motiu, comprovar absència de precedents, revocar l'enllaç original, publicar les dues files i conservar el diari.
- Exclusió real SIF/WEB amb locks de comanda, edicions, origen, FLOW i checkout; després de publicar el destí, nova entrada amb el lock del destí abans de Moodle.
- Comprovar documents, moviments, transaccions, reserves i antecedents FAC044, projeccions pendents i les lectures canòniques UC071 de cobraments i mètodes. Zero WEB sol no és prova. No es creen saldos, moneders, consentiments, factures, devolucions o moviments ficticis.
- Represa de bloqueig PAY i Moodle amb el mateix IDPAG; després de Moodle, l'aprovació independent d'avisos (clau original) i el propietari INTRA amb rebut verificat són imprescindibles. Reutilització de la invitació PAY original, plantilla i transport QA d'SMTP. ACK terminal només amb rebut existent i conciliat.
- L'evidència PREPARE de tres rols és independent i immutable; mai ocupa el fitxer d'aprovació d'avisos INTRA. La renovació exigeix el mateix hash d'aprovació i signatures vigents. No es generen claus ni signatures al repositori.

## Proveïdors i qualificació (DEV, pendents de verificació real)

El productor privat desplegat `sif/private/config/course-change-native-preparation-producer.php` ha de retornar EXACTAMENT els tres registres signats APPROVAL, OBLIGATION, OWNERSHIP del domini existent SIF/DEV/UC071/PREPARE/1. No és una aprovació nova de Secretaria ni un consentiment de l'alumne. S'apliquen les tres claus públiques independents ja previstes i l'ACL real; els emissors de prova han de conservar l'abast d'aprovació immutable durant renovacions. La carpeta `sif/private/uc071-preparation` ha de ser privada i provisionada. No hi ha credencials o claus privades versionades.

- Lectura sense efectes: `php sif/scripts/course-change-original-evidence.php prepare-context ID OPERACIO ACTOR`.
- Generació/publicació privada: `prepare-native ID OPERACIO ACTOR`; la cua existent `prepare-pending LIMIT AFTER` també selecciona el cas ordinari i renova les seves fases. El productor ha d'estar configurat; absència o canvi d'evidència implica REVIEW, no un permís implícit.
- El mateix procés autenticat de Secretaria (o el CLI privat `process-transitional-course-change.php --prepare OPERACIO`) reprèn la fase. L'INTRA original ja genera l'avís amb `intranet/scripts/course-change-preparation-evidence.php generate-unpaid-pending LIMIT AFTER` i el seu productor independent; no se substitueix ni sobreescriu.
- Co-ubicació del codi INTRA privat, propietaris SQL WEB/INTRA, Moodle, prova FAC044/CUR010, redirecció SMTP QA i signatura d'avisos reals obligatòries. El hash de release PAY ha canviat: cal qualificar la release real, no portar una qualificació antiga. Si no hi ha qualificació o transport, el circuit conserva el checkpoint i no s'autoritza cap efecte nou.

## Evidència i prova pendent

Executades 15 suites Node de regressió UC071/UC013, incloent `course-change-native-unpaid-no-db.cjs` i `course-change-unpaid-checkpoints-no-db.cjs`; totes PASS (fonts, DOM simulat, no PHP ni BD). Afegida prova pura `sif/tests/course-change-native-unpaid-intent-no-db.php` per al marcador, recuperació, IDPAG i import, absència de documents i ruta fiscal separada. No executada per absència de PHP CLI. No s'han executat les dues suites FAC044 fora de l'abast en el checkout parcial, per manca dels fitxers de prova dependents.

Per donar GO: executar PHP lint i la nova prova amb PHP 8.5; comprovar amb un alumne de QA DEV els imports igual, superior, inferior i ajust manual, cap avís abans de Moodle, tipus 0/1 i renúncia de gestió justificada, reserva repetida i resposta perduda després de bloqueig i després de publicació, ACK Moodle i receipt SMTP/NO_NOTICES, idempotència de la invitació i Consulta alumne; assajar competència amb TPV/transferència/manual, devolució, canvi de tarifa, bloqueig aliè, canvi de document/propietari i expiració/retirada de l'evidència. Repetir els circuits de pagament parcial/total, factura prèvia, gestió i devolucions ja existents. Les jornades sense qualificació i les combinacions amb documents o scopes múltiples no es forcen per aquesta branca.

## Reconciliació amb main

Main 3cca2c9da7ea262edccf82fbf49ca222ecc52ecd va avançar 35 commits mentre es feia la revisió. Únic solapament de la PR: inventari; AL-010/AL-011 no havien canviat en main, s'hi han aplicat només les dues files pròpies, preservant totes les altres. Recarregades les versions vigents de la pantalla i JS de Consulta alumne; repetides les 15 suites Node rellevants: 15 PASS, 0 FAIL. Continua NV en PHP/MySQL/DEV.
