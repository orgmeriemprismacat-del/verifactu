# UC071 · PAY: tanca la degradació a matrícula ordinària

PR #3033 · AL-010/AL-011 · 02/01/2027

Correcció tècnica dels contractes DEC-INTRA-CANVI-PAY-20261220, DEC-INTRA-CANVI-DESPESES-20261220 i DEC-FRAC-2026-10-11-01/05. No canvia cap decisió fiscal, comercial, de titularitat ni cap autorització. Desenvolupament DEV, sense flags nous o activació de cap gate.

## Fallada i solució

L'entrada de cobrament reconeixia les proves de traspàs físic o els candidats manuals/zero pendents, però una decisió fiscal nativa RECTIFY_AND_REISSUE sense fill monetari encara podia retornar null i semblar una matrícula ordinària. A més, el repositori seleccionava primer els UUIDs explícits de la via nativa i només en absència d'aquests cercava altres candidats; una F1 diferent relacionada amb el mateix destí no estava protegida per aquesta barrera, i una coincidència nativa podia ocultar un altre esdeveniment fiscal.

- Checkout, callback i projecció WEB comparteixen la detecció de candidats UC071 per inscripció: manual, zero i natiu. Una decisió de traspàs sense fill real es rebutja fins a COMPLETE; cap import de la nova matrícula passa a ser una obertura monetària. Si s'ha desactivat el gate a DEV després d'iniciar el canvi, les obligacions UC071 conegudes no es degraden a checkout ordinari. PRE/PROD no afegeixen lectures. Matrícules ordinàries DEV sense candidat continuen igual.
- L'adaptador atòmic de PaymentRepository cerca en una única lectura tots tres tipus de candidats, per UUID exacte del segell o relació/línia/traspàs real. Un resultat no és aprovació: qualsevol ambigüitat, estat no terminal, IDPAG aliè, owner o mutex incorrectes bloquegen. El segell i les proves reals es revaliden abans de l'assignació.
- L'assignació nativa valida TOT el conjunt de factures del rebut contra el conjunt fiscal segellat (cap UUID desconegut, doble entrada, tipus d'assignació diferent ni cobertura canviada). Es conserva la recollida sobre diverses F1 legítimes i la capacitat individual de cadascuna. V6/V7 amb despesa i nou cobrament exigeixen una única F1 de cobertura completa i INSTALLMENT_PAYMENT també en la relectura dels cobraments passats, igual que el callback existent; no es reescriuen rebuts.
- No hi ha canvis a emissors, càlcul comercial, IDPAG, procedència, rectificatives, devolucions V5, CADENA UC071, Template.php o modal. No s'incorporen ni es modifiquen DDL ni flags. No s'afegeixen consentiments ni moneder.

## Verificació

Candidat PDO simulat (mateixos paràmetres que SQL real): tres modalitats, tres estats incomplets, canvi de matrícula/mètode/canal/IDPAG, conflictes entre esdeveniments, traspàs absent, gate desactivat, matrícula ordinària, PROD sense consultes. Prova contractual del conjunt natiu: dues F1 de 50 i 30 €, 30 i 10 € traspassats respectivament; assignació posterior en cada document en la seva capacitat, UUID aliena, assignació duplicada, import de més, omissió de la F1, tipus nou/cobertura alterada i IDPAG diferent. V6/V7: 65 € totals, 50 € traspassats, 15 € pendents, cobrament parcial/tancament sobre la mateixa F1, rebuig de 15,01 € o nova F1, i tipus d'assignació incorrecte en rebuts existents.

Reexecució local PHP 8.5 WASM 40/41 sense BD (lock/permisos de publicació POSIX de la suite existent no qualificats), lint PHP 19/19, Node 22/22. No s'ha contactat MySQL ni els serveis PAY/Redsys, SMTP, Moodle o AEAT; no és E2E. El modal no s'ha modificat. Falta QA física i validació fiscal dels supòsits complexos: factures històriques/compartides, F1 parcialment pagada en cartera multifactura, despeses prèvies multifactura, conservació fiscal d'igual import i custòdia complexa. NO GO fins a validar-los; no merge a main ni desplegament.

Contrast GitHub: main observat `906f720e2158`, 115 commits nous des de la base comuna; comparació retorna 300 fitxers (límit de resposta), amb almenys dos camins coincidents (inventari i RedsysCoursePaymentIntentService). Cal reconciliació completa en branca abans d'una eventual integració; no s'ha incorporat main en aquest lot.
