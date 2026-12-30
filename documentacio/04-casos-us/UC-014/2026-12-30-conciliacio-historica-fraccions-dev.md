# Continuïtat del fraccionament històric · DEV · 30/12/2026

## Abast i regles vigents

Correcció tècnica sol·licitada per Meriem, mantenint el mode transitori, sense activar cap flag, sense migrar ni emetre ni cobrar. Aplica DEC-FRAC-2026-10-11-01 i DEC-FRAC-2026-10-11-05: el pagament acreditat no es torna a cobrar, la suma de les assignacions i dels fons ha de quadrar exactament i no es dedueix un cobrament únicament de WEB.PAGAMENT. No introdueix una decisió fiscal nova.

## Evidència DEV observada

- CURS 125449, IDPAG 3000049: 56 EUR a pagar, 10 EUR pagats a WEB, 46 EUR pendents. A la consulta SIF i als mètodes de pagament no apareixen factura, transacció, lot ni mètode acreditats. Això no demostra l'absència d'un cobrament bancari: cal consultar-ne l'evidència original. No s'ha modificat la matrícula.
- CURS 125446, IDPAG 3000047: 180 EUR a pagar, 0 EUR pagats, sense factura WEB; no acredita una fracció històrica pagada.

## Correccions

- El lector de cobertura històrica compta cada CHARGE físic una sola vegada. Valida totes les assignacions positives de tipus permès a la mateixa factura i la seva suma exacta. Rebutja assignacions duplicades, alienes, insuficients o excessives i errors SQL. Continua exigint la resta de proves i controls preexistents.
- La preparació OTP dels enllaços històrics carrega únicament els codecs de la família i format de token corresponents. No depèn de components aliens a la ruta. Manté flags, autenticació, validació criptogràfica, revocació i OTP.
- Diagnòstic DEV de lectura per IDPAG: família WEB, rebuts SIF, assignacions, moviments i origen fiscal, intents, notificacions i diari signat de Redsys. No aprova operacions ni extreu PII, tokens, referències bancàries o payloads. Limita consultes i files; exigeix sif_dev, web_dev i transaccions de lectura.

## Diagnòstic pendent de desplegament

Després de desplegar els fitxers PAY, obrir https://pay-dev.prisma.cat/api/dev-course-preflight.php. Autoritzar a la pròpia pàgina amb el token privat preexistent (no compartir-lo). Seleccionar «Fraccionament històric · IDPAG (només lectura)» i introduir 3000049. Desar únicament l'informe JSON. Si el preflight no està habilitat amb la configuració existent, no activar cap flag per aquest diagnòstic. Un informe amb discrepància o font absent requereix conciliació amb l'evidència original; no és permís per tornar a cobrar, marcar com pagat, inventar assentaments ni obrir el circuit.

## Verificació

PHP 8.4 en executor WASM sense MySQL: lint dels fitxers PHP, 54 assertions de cobertura històrica CURS, runner del diagnòstic (incloses discrepàncies, notificacions sense rebut, límits de lectura i redacció) i runner de selecció de codecs. No s'ha provat amb DB MySQL real ni callback/TPV ni el nou HTTP desplegat. No es declara acceptació E2E. La consulta d'Intranet DEV s'ha fet només en mode lectura; no hi ha cap canvi de disseny ni funcionalitat Intranet.

## Revalidació posterior a la pujada comunicada per Meriem (30/12/2026)

- PAY DEV GET `/api/dev-course-preflight.php` presenta encara les tres opcions anteriors (UC014, FAC044, cadena fiscal), també després de recarregar. No hi ha selector de fraccionament ni camp IDPAG. El blob de `main` de #2920 sí que els conté, igual que els cinc altres fitxers desplegables. Es constata divergència de versió efectiva; no se'n pot determinar la causa concreta (ruta de transferència, versió de fitxer o caché de PHP) sense accés al hosting. No s'ha obtingut un informe HTTP autenticat de conciliació.
- A INTRA DEV s'ha actualitzat la consulta SIF de 125449/3000049: 56 EUR a pagar, 10 EUR WEB, 46 EUR pendents, sense factura ni transacció/lot/revisió retornats. PACK 125438/3000041: 45 EUR contractuals per aquest membre, 0 pagats i no fraccionat. GRUP 125442/3000045: 117 EUR contractuals per aquest membre, 0 pagats i no fraccionat. Aquests dos darrers no són proves de fraccions històriques ja cobrades.
- **R2 tècnica:** comparació dels fons externs confirmats per membre i import WEB, també dins d'un PACK/GRUP quan la suma global coincideix; comprovar cadascuna de les respostes de Redsys acreditades (notificació amb signatura vàlida/diari signat), distingir denegació de resposta d'aprovació i marcar aprovació sense CHARGE REDSYS confirmat exactament coincident, incloent-hi import/order contradictori. Intenció no liquidada i cua no processada visibles per separat. El diagnòstic no és aprovació d'una transacció, no canvia el checkout. No es canvien decisions de negoci, flags ni dades.
- La pàgina GET ara mostra el marcador `HIST-FRAC-DEV-20261230-R2`, i el JSON d'èxit del servei retorna el mateix marcador. Si falta un script del mapa tancat, una petició autenticada retorna 503 amb `PREFLIGHT_SCRIPT_NOT_DEPLOYED` en comptes del fatal PHP. Sense ampliar el token, host, entorn ni ACL.
- Pujar només els dos fitxers runtime R2: `sif/public/api/dev-course-preflight.php` → `/htdocs/public/api/dev-course-preflight.php`; `sif/src/Service/HistoricalFractionDiagnostic.php` → `/htdocs/src/Service/HistoricalFractionDiagnostic.php`. Confirmar que els altres quatre fitxers de #2920 ocupen el destí corresponent (sense carpeta sif duplicada). Si el marcador no apareix després de pujar el fitxer correcte, comprovar caché/OPcache del hosting amb el procediment autoritzat, no desactivar proteccions.
- Un cop visible el marcador i l'opció, executar a la pròpia pàgina amb el token privat preexistent i IDPAG 3000049. Compartir només el JSON, mai el token. Sense confirmació bancària original no reconciliar automàticament els 10 EUR. Proves de R2: lint PHP, 54 assertions cobertura CURS, suite diagnòstic R2 amb PACK/GRUP, aprovació sense CHARGE/contradictòria, denegació signada, coincidència exacta, límits i redacció, suite de selecció de codecs PASS en PHP 8.4 WASM. MySQL real i E2E no executats.

## Contrast de les BDs reals DEV (30/12/2026) — només SELECT autoritzats

S'ha consultat WEB DEV i SIF DEV per separat amb els comptes de lectura autoritzats. Sense executar cap cobrament, callback sintètic, migració, DDL, canvi de dades o canvi de flags.

- PACK: set ordres aprovades; no hi ha notificacions denegades PACK al registre consultat. GRUP: tres ordres aprovades i cinc denegades (tres IDPAG; resposta 9754, signatura vàlida, una única evidència coincident per ordre, sense CHARGE, claim, cua ni vincle fiscal d'aquella ordre). Un GRUP té tres ordres diferents posteriors a denegacions anteriors, prova de reintent real, no d'un cobrament final aprovat. Les cinc denegacions es conserven, no són pagaments ni requereixen comptabilitzar cap import.
- Els deu rebuts aprovats PACK/GRUP tenen import confirmat, assignació i lots exactes (23 membres); coincideixen amb WEB. Les tres famílies GRUP denegades no tenen cap import pagat a WEB.
- WEB: 437 matrícules parcials amb FRACCIONAT=1 (431 I, 4 P, 2 G) i 29 parcials I sense marcador. Entre les 437, 109 tenen fons directes SIF coincidents (1 natiu, 108 històrics), 294 no tenen lots i 34 necessiten atribució de moviments addicionals. Entre les 29 sense marcador, 28 sense lots i una discrepància. Els sis membres parcials històrics PACK/GRUP no tenen lots SIF; no generalitzar la prova del CURS a la família compartida. La manca de lot no prova absència de cobrament bancari.
- CURS 125407: import WEB 10 EUR coincident amb SIF natiu; queda pendent la validació del checkout efectiu. CURS 125449 / 3000049: 10 EUR WEB, cap rebut, lot, factura, intent ni notificació SIF; l'operació comercial existeix però no acredita el cobrament. No s'inventa cap CHARGE.
- De les 108 factures històriques amb fons directes coincidents, 86 rebuts són SOURCE_CHANNEL=MIGRACIO i 22 MIGRATION. Totes són F1 sèrie A, HISTORICAL/NO_VERIFACTU, liquidades, d'origen MIGRACIO, sense ALTA/rectificació/intent natiu. Hi ha 76 amb relació ORIGIN exacta i la relació HISTORIC_LINK; 75 d'aquestes tenen també claim bancari. 32 tenen només HISTORIC_LINK i claim de factura; una de les 76 no té claim bancari. La coincidència de fons no és suficient per declarar-les elegibles: conservar la comprovació exhaustiva de línies, assignacions, rebut i origen. No reatribuir per semblança ni per FACTURA_RELACIONADA.

### Correcció tècnica R3

Aplica DEC-WEB-PAY-BILLING-PER-RECEIPT-2026-12-30-01, no una decisió fiscal nova:
- El lector de rebut històric reconeix els dos valors literals de canal d'importació ja existents, amb les mateixes proves obligatòries de factura original, relació canònica, claim, DS_ORDER, assignacions, lots i límits; també a l'obertura congelada. Cap nova categoria de cobrament.
- Eliminades les dues referències residuals a la classe eliminada de continuïtat de destinatari: planificador pre-Redsys i emissor atòmic. Una F1 històrica ja liquidada no participa de les assignacions del DS_ORDER nou. No es normalitza ni es revalida com a nou checkout l'adreça/identitat de la F1 històrica. Se'n conserva el snapshot original i el control de destinatari de les factures EXISTENTS que sí es cobren en el guard actual.
- PHP 8.4 WASM: lint de 12 fitxers i 58 assertions del runner històric, incloent rebuig d'un canal desconegut, manca de claim o origen, import incorrecte, doble assignació, límit DEV i planificador amb dades actuals diferents. L'assertion de l'emissor comprova l'absència de la classe retirada i preservació del guard d'assignació, no és una prova MySQL d'emissió.
- Fitxers runtime PAY DEV (no cal SQL ni flags): `sif/src/Service/HistoricalClosedCourseCoverage.php`, `sif/src/Service/CourseReceiptCoveragePlanner.php`, `sif/src/Repository/CommercialCourseInvoiceCoverageRepository.php` al mateix arbre `/htdocs/src/`.
- **VERIFICAT**: diagnòstic de dades real de WEB DEV/SIF DEV de només lectura; **PROVAT**: codi R3, fixtures locals; **NO DESPLEGAT/NO VALIDAT HTTP E2E**: cal desplegar els tres fitxers i provar el checkout amb un enllaç vàlid i després una resposta TPV de proves real. Cap canvi funcional ni visual INTRANET. Els casos sense origen, sense claim o amb moviments incompatibles requereixen evidencia original/conciliació de migració, no un desbloqueig per confiança en WEB.
