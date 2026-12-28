# Consulta alumne · titularitat i procedència històrica multiarrel (28/12/2026)

AL-001, AL-008, AL-025 i FAC-044. Continuació de DEC-INTRA-FAC044-PROCEDENCIA-HISTORICA-LECTURA-2026-12-28-01 i DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01. Mode transitori, sense activar cap flag, modificar permisos ni executar cap operació de negoci.

- El lector històric reconstrueix la partició exacta dels traspassos UC071/CANCEL amb diverses arrels físiques. Exigeix els enllaços CONSUMES persistits, la suma exacta en cèntims, l'àmbit fiscal i el productor natiu completat. Les branques natives amb àmbit fiscal explícit exigeixen el seu segell i ACK originals. No se substitueix cap arrel física pel primer rebut o pel UUID de l'arribada.
- Un lot multiarrel només acredita el romanent si equival a la totalitat del lot original. Es permet propagar íntegrament una partició prèvia exacta; una part d'un lot mixt sense desglossament original queda en REVIEW. Les branques que tornen a la mateixa arrel s'agreguen per identificador i evidència idèntica. No es prorrateja ni s'aplica FIFO.
- Cada arrel es verifica contra la seva pròpia assignació fiscal, cobrament original i acreditació vigent del titular, amb els mateixos bloqueigs i membres comercials. Es valida l'àmbit WEB/SIF i el DNI delimita l'accés, no identifica el propietari econòmic. No s'emet cap titularitat conjunta artificial.
- El lector de les famílies directes passa pel mateix proveïdor de titularitat que els orígens històrics, inclosa la via de certificats comptables quan cobreixen exactament el rebut i l'àmbit del membre. Les arrels PACK/GRUP/USOC continuen amb el propietari especialista; no es dedueix la part de cadascú a partir de l'IDPAG.
- Només lectura: es pot presentar l'import econòmic acreditat però mai com a nou traspàs d'un lot mixt històric. El contracte de l'escriptor continua exigint una única arrel per lot natiu. No es canvien els productors ni les autoritzacions de pagaments/devolucions.

## Validació

- PHP WASM: suite `sif/tests/student-wallet-summary-no-db.php`, 83 assercions PASS (inclosa la partició multiarrel exacta, ordre independent, reunificació, propagació íntegra i rebuig de restes parcials, arrels inconsistents i imports insuficients).
- PHP WASM: lint dels tres serveis modificats i de la suite.
- Node: `consulta-alumne-v12-row-wallet.test.cjs` i `consulta-alumne-v12-html.test.cjs` PASS; sintaxi JS comprovada.
- No s'ha executat MySQL ni HTTP DEV, ni s'han llegit els rebuts reals del DEV. La vigència de les acreditacions i els bloqueigs en concurrència real requereixen comprovació a DEV.

## Casos que no es poden donar per acreditats només amb codi

Romanents multiarrel parcialment consumits sense partició persistent, cobraments sense assignació inequívoca o certificat vigent, transferències sense productor terminal vàlid, titularitats diferents sense vinculació autoritzada, arrels de compensació indirectes que no disposen del propietari de procedència natiu i rebuts comptables compartits sense certificats de membre verificables. Es conserven en REVIEW; no es fabriquen proves ni s'atribueix la propietat econòmica a partir del nom del pagador o del DNI. No s'acrediten ni es modifiquen registres reals en aquesta PR.
