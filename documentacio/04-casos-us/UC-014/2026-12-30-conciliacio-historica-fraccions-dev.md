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

## R4 — conciliació de la procedència original del lot històric (30/12/2026)

Meriem demana «concilia doncs», després de l'auditoria R3. Aplicació de DEC-FRAC-2026-10-11-01/05: reconèixer els fons íntegrament atribuïts que ja existeixen, no generar diners, noves factures, relacions artificials ni inferències a partir de WEB.PAGAMENT. Sense activar flags; no s'aprova aplicar el pla general de migració ni cap criteri fiscal nou.

### Contrast real, només lectura, SIF DEV

S'han contrastat les 108 factures històriques amb fons directes SIF coincidents amb WEB. Cada cas té exactament un rebut confirmat, un lot físic original atribuït a la matrícula i a la línia fiscal, una assignació positiva a la mateixa F1 que suma el rebut, una línia positiva que suma la factura i una única transacció confirmada dins l'IDPAG. Els imports de lot, rebut, assignació i línia coincideixen; empremtes de factura i rebut presents. Resultat:
- 75: relació ORIGIN canònica, HISTORIC_LINK, claim de factura i claim bancari.
- 32: un únic HISTORIC_LINK exacte, claim de factura i claim bancari, però cap ORIGIN. Els 32 tenen una sola relació històrica per document original i una sola transacció per ordre, sense moviments addicionals. La clau de factura i claim és literalment `HISTORIC|LEGACY:ASSO:<legacy_id>`. En 10, canal MIGRACIO i claus exactes `HISTORIC_TPV|DS_ORDER:<order>` i `FUND|HISTORIC|PAY:<uuid_payment>|LINE:<id_linea>|INSC:<id_insc>`; en els altres 22, canal MIGRATION i claus `C51|HIST_BOOK|GESTIO:<legacy_id>|ORDER:<order>` i `C51|HIST_BOOK_FUND|GESTIO:<legacy_id>|ORDER:<order>`. La verificació SQL ha retornat 32/32 (10+22) coincidències exactes, no simples coincidències de prefix o preu.
- 1: ORIGIN i HISTORIC_LINK correctes, però cap claim de la referència, cap altre claim del rebut i cap notificació Redsys amb aquesta ordre. Necessita contrast amb GESTIO DEV abans de reparar qualsevol índex de rebut. No s'ha confeccionat cap evidència.
- Les 294 sense lots, 34 amb altres moviments i parcials sense marcador de fracció continuen exigint origen documental/bancari o una conciliació especialitzada. Els sis PACK/GRUP històrics parcials sense lot no s'atribueixen per aquesta via CURS.

### Implementació

El lector de cobertura històrica reconeix **només** aquests dos formats exactes d'importació d'un rebut REDSYS i una sola línia/assignació/lot, amb claim bancari, hash de rebut, document i claim original, clau de lot i ordre única, mateixa matrícula i IDPAG, tots els imports positius exactes i la resta de condicions prèvies (DEV, estat, relacions, absència de rectificació/ALTA/intent natiu). Qualsevol ORIGIN contradictori, clau inesperada, relació o ordre duplicada, claim absent o atribució múltiple segueix REVIEW. La prova és el lot persistent, no una relació nova deduïda del saldo. No es duplica cobertura nativa ni es transfereix titularitat fiscal.

El planificador abans de Redsys i l'emissor atòmic descobreixen les F1 històriques des dels lots físics atribuïts que no tenen relació ORIGIN, revaliden exactament la mateixa prova i afegeixen exclusivament la cobertura ja pagada, sense assignar-hi el rebut nou. L'emissor revalida dins la transacció i impedeix que la cobertura es compti dues vegades; una referència d'operació a una F1 històrica només passa si aquesta mateixa F1 ha estat íntegrament provada. Es manté el guard de destinatari de les assignacions efectives del DS_ORDER actual. No es canvien gates, SQL DDL, dades, claims, factures originals, AEAT o PRE/PROD. Cap canvi funcional ni visual INTRANET.

**PROVAT:** PHP 8.4 WASM, 12 lints, 104 assertions no-DB PASS (formats exactes, descobriment compartit, càlcul de fracció, origen contradictori, ordre duplicada, lot equivocat, falta de claim, múltiples assignacions, doble cobertura, límit DEV; verificació estàtica de la crida a l'emissor). **VERIFICAT:** contrast SQL real SELECT de les 108 files. **NO DESPLEGAT / NO VALIDAT E2E:** 107 tenen la prova necessària en el conjunt analitzat però no es declara un checkout complet ni es diu que tots els altres requisits comercials del checkout estiguin qualificats. Cap escrit a les bases de dades. Els tres fitxers runtime R4 substitueixen els mateixos tres de R3, sense SQL ni configuració addicional.

## R5 — contrast documental de GESTIÓ DEV (31/12/2026)

**Verificat a les bases reals de DEV, només SELECT:** s'han contrastat les 466 matrícules parcials (437 amb marcador i 29 sense). Hi ha 72 sense referència de grup de factura original; les altres 394 files apunten a 385 grups diferents (no són 385 cobraments). 384 grups existeixen a `gestio_dev.factures`, un no. Resultat de l'agrupació de documents tipus A amb TPV, import positiu, data i número de comanda positiu únic a GESTIÓ:

| Tipus de grup a WEB parcial | Grups | Import TPV exacte amb la suma parcial WEB | TPV amb evidència però import diferent | Sense TPV únic acreditat | Sense document |
|---|---:|---:|---:|---:|---:|
| CURS | 381 | 155 | 23 | 202 | 1 |
| PACK | 3 | 1 | 0 | 2 | 0 |
| GRUP | 1 | 0 | 0 | 1 | 0 |
| Total | 385 | 156 | 23 | 205 | 1 |

150 dels 156 coincideixen amb un únic document i una única comanda TPV, sense E_FACT. **Aquest és un cribratge documental, no una autorització de migració o prova d'atribució a la matrícula:** inclou rebuts ja presents en SIF, no compara tots els membres de les famílies, i no acredita devolucions, altres mètodes, ni moviments posteriors. No deduir un lot per la coincidència del preu, ni convertir el camp WEB.PAGAMENT en un cobrament.

- **CURS 101448, IDPAG 18301:** document original GESTIÓ 45321 (grup 39070), tipus A, TPV, 40,00 EUR, 01/01/2022, E_FACT=0, una sola fila per número de comanda; el número original normalitzat, data i import coincideixen exactament amb el rebut SIF existent. Atès el contrast R4, falta únicament el claim d'ordre en el conjunt de proves observat. Per tant les 108 factures històriques amb fons directes tenen evidència econòmica, però 101448 continua no elegible al checkout fins a la reparació i verificació efectiva del claim.
- **PACK 125072, IDPAG 184410:** document 64928, grup 64278, TPV 0,10 EUR del 30/09/2026, ordre única. És candidat a contrast de lot i atribució completa de família, no un cobrament SIF acreditat ni autorització de creació.
- **GRUP 1515:** documents 27965 (TPV 200 EUR, sense ordre) i 40534 (Caixa -20 EUR); no són prova d'atribució de 140 EUR als membres parcials. **PACK 18552:** document 45569 TPV 50 EUR sense ordre. **PACK 19084:** document 46061 TPV 125 EUR sense ordre. **18668:** família mixta I/P i document no identificat per al membre parcial PACK. Continuen REVIEW. Les cinc denegacions GRUP i els deu rebuts aprovats PACK/GRUP de R3 no es reescriuen.

### Reparació acotada del claim (no del cobrament)

S'afegeix `sif/scripts/repair-historical-course-receipt-claim-dev.php`, exclusivament CLI, amb tres identificadors exactes i previsualització per defecte. El mode transitori i els gates del circuit ordinari es mantenen. Reutilitza el lector de cobertura per provar íntegrament el rebut tancat, però només la previsualització de manteniment pot contrastar una absència de claim, via el lector GESTIÓ DEV ja existent. Exigeix ORIGIN i HISTORIC_LINK canònics, una única factura històrica, una línia, una assignació i un lot original, les claus originals literals i el hash, mateix import, ordre i dia, única ordre incloent variants amb zeros inicials, cap claim alternatiu, intent, notificació o evidència callback. El lector ordinari continua rebutjant el claim absent. El propietari privat de reparació torna a provar el pla sota bloqueig, invoca només `PaymentRepository::claimVerifiedExternalReceipts` (mai `registerPayment`), revalida el document original i la lectura canònica, audita com RECONCILE, confirma en la mateixa transacció. No emet factures, no modifica imports, no crea rebuts ni activa flags.

Previsualització de l'únic cas concret:

```sh
php sif/scripts/repair-historical-course-receipt-claim-dev.php --enrollment=101448 --idpag=18301 --legacy=45321
```

Només si la previsualització real retorna PREVIEW_ONLY, es pot considerar aplicar el hash exacte amb aprovació explícita de l'escriptura i finestra de manteniment. El CLI exigeix aquesta confirmació i conserva l'exclusió de manteniment del recuperador històric existent. No s'ha obtingut un hash real ni aprovat/aplicat la mutació durant l'auditoria; l'accés autoritzat ha estat de lectura. El script requereix la configuració existent de DEV, incloent el lector GESTIÓ i la tanca transitòria ja configurada; no s'activa cap flag per forçar-lo.

**PROVAT:** 14 lints PHP 8.4 WASM i 123 assertions en fixtures (19 noves; proves negatives d'origen, comanda, import, data, duplicat/claim, intent, notificació, callback i entorn). **PENDENT:** execució real del CLI i postflight amb MySQL DEV, amb aprovació d'escriptura de l'índex, desplegament dels fitxers R4/R5 i checkout efectiu. No s'ha aplicat migració, no s'ha escrit a cap BD i no s'ha efectuat cap pagament. 

## R6 — execució autoritzada de 101448, adaptació al cron Comvive (31/12/2026)

Meriem confirma que ha desplegat els dos fitxers R5 i autoritza explícitament la reparació real de l'índex de cobrament de la matrícula 101448, només DEV i sense flags. No autoritza cap cobrament nou. El panell Comvive no està connectat a l'assistent; Meriem indica que no el podem veure. Segons la configuració operativa existent, només admet seleccionar un fitxer PHP, sense arguments CLI. El programa R5 amb arguments no era executable directament en aquest panell.

Es manté el mateix script privat `sif/scripts/repair-historical-course-receipt-claim-dev.php` (R6, cap altre fitxer runtime a actualitzar). Si s'executa sense arguments, després de verificar runtime DEV:
- l'abast és exclusivament 101448 / IDPAG 18301 / GESTIÓ 45321; per defecte és **PREVIEW_ONLY** sense cap escriptura de BD;
- l'operador el selecciona a «Ejecutar un archivo PHP», `htdocs/scripts/repair-historical-course-receipt-claim-dev.php`, amb la versió PHP CLI habitual de PAY-DEV, una sola execució. No programar-lo periòdicament;
- el report de previsualització és `htdocs/private/logs/historical-course-claim-101448-preview-last.json`. Si requereix revisió, indica la fase i motiu controlat, sense secrets. No transformar el report en una autorització automàtica;
- l'aplicació necessita el hash exacte del report real i un fitxer privat, fora de GitHub i de public: `htdocs/private/config/repair-historical-course-claim-101448.apply.json`, amb els cinc camps exactes `scope=HISTORICAL_REDSYS_CLAIM_101448`, `job_id` únic, `manifest_sha256` exacte, `maintenance_confirmed=true` i `expires_at` UTC en format ISO `YYYY-MM-DDTHH:MM:SSZ`, futur i com a màxim una hora. En una finestra de manteniment confirmada, executar el mateix PHP una única vegada. L'autorització s'ha de conservar en privat; no és un flag de runtime;
- la petició es valida i consumeix atòmicament, amb exclusió local de cron i bloqueig canònic de manteniment SIF; una execució repetida no pot reaplicar una petició consumida. Un error o un report STARTED sense final exigeix conciliació abans de repetir. Report independent `htdocs/private/logs/historical-course-claim-101448-apply-<job_id>.json`, i marcador durador `htdocs/private/config/repair-historical-course-claim-101448.<job_id>.claimed.json`.
- El resultat de l'operació distingueix el claim reparat de la comprovació addicional de WEB/SIF: `fraction_readback` reutilitza el diagnòstic de fraccionament sobre transaccions de només lectura, retorna import contractual, pagat, fons directes SIF, pendent i incidències bancàries, sense crear intent, factura, cobrament o fila de lock. `checkout_verified=false` és intencional; no s'ha realitzat un checkout HTTP ni pas per Redsys.

El CLI amb tres arguments explícits continua funcionant com R5. Es mantenen les barreres de configuració, prova, hash i manteniment; no s'exposa cap endpoint HTTP d'escriptura. **PROVAT:** lints PHP 8.4 WASM (15), 123 assertions de cobertura històrica i 23 de l'autorització privada i reports (146 en total, no-DB). **PENDENT:** execució real del cron de previsualització per l'operador i després aprovació privada del hash, execució real, readback i prova de checkout amb enllaç vigent. No s'ha escrit en cap BD ni activat cap flag.

## R7 — Resultat real del primer cron i diagnòstic de la prova

El report de DEV de 2026-12-31 00:34:01 UTC acredita que R6 ha arribat a `PROOF` i ha retornat `REVIEW_REQUIRED` / `SifException` / `CHECK_PRIVATE_RUNTIME_OR_PROOF`, en mode PREVIEW. No hi ha hash d'aprovació ni s'ha iniciat l'escriptura. L'origen exacte del rebuig de DEV no queda identificat pel report R6.

R7 manté totes les comprovacions d'identitat, unicitat, atribució, absència de conflictes, manteniment i runtime. Corregeix un defecte del patró de dates (microsegons SQL) i comprova hores, minuts i segons vàlids; no es pressuposa que aquest defecte sigui la causa concreta del cas. El report privat identifica el build `HISTORICAL-CLAIM-101448-R7`, la comprovació `proof_check` i `proof_facts` amb booleans o comptatges limitats, sense ordres, UUID, dades personals ni errors SQL bruts. El checkout habitual conserva el mateix rebuig genèric; no accepta un claim absent ni una prova ambigua.

**Provat:** 15 lints de PHP 8.4 WASM, 141 assertions de cobertura històrica i 23 del cron/autorització (164 totals, no-DB). **Pendent:** desplegar els dos fitxers PHP actualitzats a PAY DEV, tornar a executar el mateix cron privat en PREVIEW sense petició APPLY i recuperar el report. Només amb prova favorable i hash vàlid es pot autoritzar l'operació única de reparació. La reparació real, readback i checkout Redsys continuen pendents. No s'ha activat cap flag ni creat cap cobrament, factura o intent.

## R8 — Contrast del bloqueig real del lot (31/12/2026)

L'informe real R7 a 00:56:01 UTC acredita `IMPORT_EXACT_KEYS`: `old_channel=true`, `old_receipt_key_exact=true`, `old_lot_key_exact=false`, els tres indicadors C51 falsos. La resta de fases anteriors ha passat, inclòs l'origen canònic; encara no s'han executat les comprovacions GESTIÓ i unicitat posteriors en aquest cron. No hi ha hash, no s'ha començat la reparació i no s'ha modificat cap registre. El nou intent d'accés de lectura a phpMyAdmin torna al formulari amb «Failed to set session cookie»; no s'ha pogut observar el literal de la clau del lot de 101448, i s'ha demanat la consulta de lectura acotada.

El validador R5/R7 reutilitzava indegudament la prova estricta de procedència de l'importador **sense ORIGIN** també en la reparació privada de casos amb ORIGIN canònic. Amb una sola línia/assignació/lot, factura i matrícula exactes i la resta de condicions prèvies, R8 admet addicionalment només els formats literals que produeix el codi central versionat:
- `PaymentEnrollmentFundAllocationService`: `FUND|PAYMENT:<uuid_payment>|INV:<uuid_factura>|INSC:<id_insc>`;
- `CourseEnrollmentFundAllocationService`: `FUND|CURS|ORDER:<DS_ORDER>|INSC:<id_insc>`;
- `InstallmentEnrollmentFundAllocationService`: `FUND|INSTALLMENT|PAYMENT:<uuid_payment>|INSC:<id_insc>`.

Exigeix el rebut d'importació històric exacte (canal, clau del rebut i hash), l'origen canònic, un sol lot físic extern a la línia amb el mateix UUID de pagament i clau i cap moviment de reversió; el manifest incorpora un hash del lot real perquè una substitució invalidi l'aprovació. No s'accepten claus desconegudes, aproximades o amb identitats diferents, ni s'estenen aquests formats al descobriment de factures sense ORIGIN. Els contrastos independents de GESTIÓ, ordre normalitzada, absència de claims/intents/notificacions/evidència signada, manteniment i revalidació sota lock es mantenen. Només s'ha modificat el mecanisme de prova de reparació privada i el marcador `HISTORICAL-CLAIM-101448-R8`; cap reescriptura de lot, ni de cobrament, ni de factura, ni cap flag.

**Provat:** 15 lints PHP 8.4 WASM, 160 assertions de cobertura històrica i 23 del cron/autorització (183 en total, no-DB). **Pendent:** identificar el literal de DEV i comprovar si correspon a un format central admès, desplegar els dos fitxers runtime, obtenir PREVIEW_ONLY/hash i executar la reparació privadament amb l'autorització expirable. El codi no declara que el lot de 101448 correspongui a un dels nous formats fins a obtenir l'evidència real; si tots els indicadors literals continuen falsos, REVIEW es manté. Checkout real, readback i reparació pendents.

## R9 — Confirmació real de la clau del lot de 101448 (31/12/2026)

Meriem ha aportat el resultat de la consulta de només lectura a SIF DEV: una fila EXTERNAL_ALLOCATION per matrícula 101448, IDPAG 18301, línia de factura 63, clau de lot `HIST_FUND_ROOT|<UUID_PAYMENT>` amb coincidència literal completa amb l'UUID del mateix pagament. Es confirma la causa de la negativa `old_lot_key_exact=false` de R7: és un format històric diferent del format d'importació detached. No es copia cap UUID real a les fixtures ni es reescriu el registre original.

R9 admet estrictament `HIST_FUND_ROOT|<UUID_PAYMENT>` només amb el rebut original MIGRACIO / HISTORIC_TPV de clau exacta, l'origen canònic de factura, matrícula i línia provat independentment, una única assignació i lot físic extern de quantia positiva i exacta, absència de reversió i totes les verificacions GESTIÓ i d'ordre/claim de R8. Aquest format no codifica la línia ni la matrícula, per tant no s'accepta en descobriment detached ni en C51. No s'accepten altres UUID, prefixos sense UUID, sufixos, altres canals o importadors ni claus semblants. L'empremta del lot continua vinculada al hash del manifest. Les barreres runtime, postflight, aprovació privada expirable, exclusió i lock continuen intactes. 

**Provat:** 15 lints PHP 8.4 WASM, 181 assertions de cobertura històrica i 23 del cron/autorització (204 totals, no-DB). **Pendent:** desplegar els dos fitxers runtime, executar cron PREVIEW i obtenir hash real, executar la reparació i readback i comprovar checkout real. El resultat SQL acredita el format del lot, no l'execució del cron R9 ni el cobrament/claim reparat. Cap flag, factura, pagament ni registre econòmic modificat.
