# FAC044 · Reutilització del permís de rectificació · 30/12/2026

[DEC-FAC044-UC005-ROL-COMPARTIT-2026-12-30-01](../../../00-control/01-governanca/DEC-FAC044-UC005-ROL-COMPARTIT-2026-12-30-01.md) · [contrast DEV previ](2026-12-30-fac044-retest-sessio-diagnostic.md).

## Causa reproduïda en el contrast anterior

La cua, els modals V5, cerca, factura F1 i recuperació de baixa 125458 eren accessibles. En preparar la rectificativa de la factura A2026/2956 (180 €), `grouped_members` donava HTTP 503 `FISCAL_ROLES_CONFIG` ref PAY e6859ee4dd4bfb3e. No hi ha prova que la persona actual tingui qualsevol permís ampli pel fet que una factura rectificativa hagi estat emesa anteriorment. El carregador INI accepta la clau; el bloqueig és el duplicat de l'allowlist per a l'acció concreta.

## Implementació i proves

Base de revisió `3c25f5aef9fe32af034e94fd7468dbfde3162129`; base de candidata `2eb97c157fdc7288063fac2b4210fecc12e05d06`. S'han preservat els canvis concurrents de main a manage.php i al productor individual, amb reexecució de lint, 41 comprovacions i regressions de ruta/massiva PASS. No s'ha modificat HTML/CSS/JS de Gestió de devolucions, ni els seus controls o disseny original aprovat. S'arregla l'admissió compartida dels recorreguts rectificatius de DEV, sense canvi de flags ni de criteri fiscal. S'han verificat explícitament els actors amb rol UC005 vigent, altres rols, actor absent, scopes autodeclarats, llistes explícites, gates tancats, PRE/PROD i la separació del classificador general.

- PHP WASM 8.5 `sif/tests/fac044-rectification-role-reuse-no-db.php`: **41 comprovacions PASS**, inclou executor canònic, proposta no disponible, propietari/target i denegació de decisions no rectificatives. PDO SQLite buida, cap consulta o mutació fiscal.
- 6 suites PHP de regressió FAC044 (direct receipt, operator, mass rectification/free retention, native disposition, native reduction, original TPV) PASS; 1 suite PHP INTRA (16 assercions) PASS. 3 suites Node PAY i 9 INTRA de disseny, imports/justificant, modal, PDF, sessió, canvi de curs, V5.3 i recuperació PASS.
- Lint PHP WASM de 15 fitxers, incloent modificats i dependències, PASS. En el primer llançament de la regressió faltaven dependències INTRA locals; recuperades del mateix commit de base, les suites definitives passen.
- No s'ha executat una emissió, una baixa definitiva, un retorn, traspàs o altre fet real. No s'ha activat cap flag. No hi ha una nova observació HTTP després del canvi perquè no s'ha publicat a hosting. PDF contextual manté el bloqueig de pin separat del retest anterior fins a nova revalidació.

## FTP DEV

Només els vuit fitxers funcionals PAY, partint de la fusió:

- `sif/src/Service/InternalFiscalCorrectionScopeResolver.php`
- `sif/public/api/factures/rectify.php`
- `sif/public/api/enrollment-cancellations/manage.php`
- `sif/src/Service/Fac044MassCancellationRectification.php`
- `sif/src/Service/Fac044IndividualCancellationRectification.php`
- `sif/src/Service/FiscalCorrectionCaseExecutor.php`
- `sif/src/Service/StudentWalletFiscalProducer.php`
- `sif/src/Service/TransitionalCourseChangeFiscalProducer.php`

`sif/config/sif.php` només canvia un comentari, no cal publicar-lo per aplicar aquesta correctiva; no sobrescriure la configuració privada. Proves i documents són del repositori. No cal tocar INTRANET o WEB per aquest canvi, ni pins, SQL, crons o flags. Si no hi ha llista UC074 específica, no afegir-la només per aquest recorregut; cal que el rol actual coincideixi amb l'allowlist UC005 ja configurada. Si hi ha una llista UC074 explícita, conservar-la i respectar-la. Fora dels recorreguts rectificatius DEV, política prèvia intacta.

**Retest:** obrir el mateix original real des del cas 125458, «Rectificar imports», verificar resposta i proposta sense arribar a confirmar cap document sense decisió real; si s'autoritza l'emissió, verificar document real i relació abans de reprendre la baixa i la reserva. Confirmar que no s'ha duplicat cap emissió o retorn. Recepció, factura rectificativa, baixa, expedient i resolucions monetàries **NV després del desplegament**. La presentació continua el V5 sense alteracions. **IMPLEMENTAT i PROVAT localment**; no afirmar desplegat ni GO E2E.


## Segon contrast físic DEV després dels 8 fitxers de rectificació (30/12/2026)

La responsable informa que ha penjat els vuit fitxers de #2886. En sessió real INTRANET DEV i sense operacions monetàries:

- FAC044: llistat, quatre expedients antics de només consulta, capçalera amb nom de curs, pestanyes i imports accessibles; 380 € pendents de retornar, 72 € pendents de decidir. La manca d'accions mutatives als expedients QA de consulta no és una acreditació de fallada del circuit operatiu.
- Expedient vinculat a matrícula 125440: factura original A2026/2948, F1, 72 € visible en context. PDF no disponible: `READ_GATE_BOOTSTRAP_MISMATCH`. Lectura/visual PASS parcial, PDF FAIL.
- Matrícula 125458 (IDPAG 3000054): consulta i recuperació del cas `CANCEL-eb542ebd3394a7ebeb601dff6bbdf356`, amb la decisió prèvia en REVIEW; no es confirma novament, ni es dóna de baixa, ni es registra retorn. La factura A2026/2956 de 180 € apareix en la cerca del terminal rectificatiu; l'acció de lectura `grouped_members` encara retorna 503 `FISCAL_ROLES_CONFIG`. Ref PAY `2f8cade59f92574f`, ref INTRA `d5a98a63bf10330b`; línia PAY d'origen demanada, no aportada en el moment de documentar.
- El mateix codi genèric agrupa la manca de llista UC005 i UC074. No es pot inferir si falta UC005, si hi ha una política explícita o si hi ha drift de versió. La decisió vigent no autoritza a inventar rols ni a ampliar l'ACL. El canvi de diagnòstic separa `FISCAL_UC005_ROLES_CONFIG`, `FISCAL_UC074_ROLES_CONFIG`, `FISCAL_UC005_PERMISSION` i `FISCAL_UC074_PERMISSION`, amb compatibilitat de codis antics a INTRA i sense canviar HTTP, autorització, gates, ni operacions. PHP lint 3 fitxers, 53 comprovacions (41 autorització + 12 contracte diagnòstic) i quatre suites Node FAC044 (modal, PDF, formulari i sessió) PASS locals, no prova d'emissió.
- FTP estrictament per aquest canvi: PAY `sif/public/api/factures/rectify.php` → `htdocs/public/api/factures/rectify.php`; INTRA `intranet/app/ajax/facturacio/facturaManual.php` → `htdocs/app/ajax/facturacio/facturaManual.php`. Cap migració, cron ni flag.
- Per al PDF, s'ha contrastat de nou el blob de main: `intranet/app/inc/comprovarSessio.php` = `5852b3560787d877a6c6a3373c72fe26097bf46d`; `intranet/app/SifInvoiceReadContext.php` = `14e20c6ea27cf042eda2a7e7bf955d6a1b54e99d`. Reconciliar amb les dues claus aprovades `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB` i `SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB` al runtime INTRA, fitxers exactes en mode binari (sense BOM ni canvis de salts de línia) i configuració efectiva FastCGI (el valor de procés té precedència sobre INI). No s'aprova un blob arbitrari del servidor ni s'omet el pin.
- Pendent: verificar al hosting la causa de la llista i/o drift, PDF, rectificativa legítima, incorporació de reserva, baixes/anul·lacions, devolucions, conservació, traspàs, incidència/reprendre i idempotència amb expedients reals elegibles. NO-GO operatiu complet; no s'han creat QA addicionals, ni emès factures, ni registrat cobraments/retorns, ni activat flags.

**Logs PAY aportats després del contrast:** no inclouen la referència de rectificació esmentada, però acrediten un segon bloqueig operatiu independent: `SIF_FAC044_PROJECTION_COVERAGE qualification=PROOF_MISSING` repetit en les lectures de saldos, amb `SIF_STUDENT_WALLET_READ_REVIEW reason=EVIDENCE_UNRECONCILED`. El codi `Fac044NativeProjectionCoverage::callback` crida `Cur010PhpAdmissionReadiness::diagnostic(..., false, true)`, que comprova `private/config/cur010-php-admission-proof.json` i el dossier d'escriptors. No és titularitat, ni un flag, ni un registre QA; l'acreditació de concurrència FAC044 continua exigida per DEC-FAC044-VERIFICACIO-PERMISOS-DEV-2026-12-29-01, a diferència de l'ajornament explícit de CUR010. No es pot declarar saldo disponible ni autoritzar una operació sense aquesta prova en la regla vigent. S'ha demanat si cal adoptar el mateix ajornament acotat de DEV, sense fabricar acreditacions. Separadament, el log `SIF_STUDENT_PANEL_READ_FAIL` (ref `bbcca2459e96bb3b`) identifica MySQL 1146 a `EnrollmentPaymentMethodSearch.php:45` (cerca per mètode de pagament AL-consulta); la línia és un helper PDO comú i no identifica la taula. No es dedueix una migració errònia ni s'ignora la taula absent. Cal identificar l'objecte i connexió reals abans de corregir aquest altre flux.


## Tercer contrast DEV: expedients LING i diagnòstic de pin (30/12/2026)

La responsable informa que el pin `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB` ja era al runtime-secret d'INTRANET i faltava a SIF. Contrast HTTP en una sessió genuïna d'INTRANET DEV, sense ordres d'escriptura:

- Sis expedients visibles: quatre antics de només consulta i dos de l'anul·lació massiva real LING, `CANCEL-3374cedbeab9f9a977237e585950c1de` i `CANCEL-274ee2e852ce8f69d02de248c93323f0`. La safata manté 380 € pendents de retornar i 72 € pendents de decidir.
- Els dos LING tenen estat `FISCAL_REVIEW` i mostren la mateixa factura original A2026/2967 (F1, 154 €), amb atribució de grup pendent. El zero de la projecció no acredita que el dret econòmic sigui zero; tampoc la factura conjunta acredita 154 € per cada expedient. Es corregeixen els indicadors, l'estat i el text del modal/safata per mostrar l'import pendent de revisió, sense comptar-lo als totals ni habilitar retorns sense reserva. Es preserven excepcions especialitzades, quantitats, permisos, estats i decisions monetàries.
- Lectura contextual i botó «Veure factura» disponibles per A2026/2948 (72 €) i A2026/2967 (154 €). La visualització del PDF torna a fallar en ambdues: el missatge és el de pin de sessió divergent. El pin aprovat d'INTRANET ha de coincidir exactament amb els bytes físics; el Git blob vigent de `app/inc/comprovarSessio.php` és `5852b3560787d877a6c6a3373c72fe26097bf46d` i el de `app/SifInvoiceReadContext.php` és `14e20c6ea27cf042eda2a7e7bf955d6a1b54e99d`. El valor de procés pot eclipsar el privat. No es pot inspeccionar el sistema de fitxers privat del hosting des de la sessió web.
- Nou diagnòstic: `INTRA_READ_PIN_MISMATCH scope=BOOTSTRAP|CONTEXT reason=FTP_TEXT_TRANSFORM|DIFFERENT_BYTES_OR_PIN`; només classifica si una variant de BOM/salts de línia coincideix, però continua rebutjant qualsevol byte diferent. `INTRA_RUNTIME_READ_PIN_SHADOWED key=...` indica una discrepància de valor efectiu de procés i privat a DEV, sense log de valors. Cap modificació del bootstrap, context, pins, flags ni precedències. El modal exposa quin fitxer i quina clau aprovada cal contrastar.
- Proves locals: 9 suites Node (formulari, modal, PDF, sessió, canvi de curs contextual, projecció V5, decisions V5.3, recuperació traspàs V5.3 i custòdia no assignada) PASS; PHP WASM lint 2 fitxers PASS i 11 comprovacions de pins i diagnòstic PASS; `node --check` PASS. No són execució del circuit monetari ni acreditació física.
- FTP INTRA DEV: `intranet/app/Uc001ReadChannelGate.php`, `intranet/app/IntranetRuntimeEnvironment.php`, `intranet/public/js/gestio-devolucions.js` als directoris homòlegs `htdocs/app/` i `htdocs/public/js/`. Contrastar els dos fitxers pinats indicats i el valor efectiu de les dues claus en INTRA i, quan correspongui, a PAY/SIF. No acceptar un pin arbitrari; FTP binari. Cap migració, cron ni flag.
- No s'ha tornat a iniciar la rectificació definitiva ni interferit amb un altre esborrany de facturació en curs. No s'ha creat cap expedient de proves, cobrat, retornat, rectificat ni alterat evidència. No hi ha acreditació nova de concurrència FAC044; el bloqueig independent `PROOF_MISSING` es manté sota la decisió vigent. La finalització dels dos expedients LING i la resta de recorreguts monetaris continuen NV. PDF post-FTP NV. NO-GO E2E fins a reconciliació i proves reals.


## Quart contrast físic DEV després dels cinc fitxers: discrepància binària demostrada (30/12/2026)

La responsable comunica la pujada dels cinc fitxers. La recàrrega real de `/facturacio/gestio-devolucions/` en la sessió autenticada confirma sis expedients (quatre QA de consulta i dos natius d'anul·lació LING). A2026/2948 (72 €) i A2026/2967 (154 €, conjunta) mostren les dades contextuals, però el PDF continua indisponible amb `READ_GATE_BOOTSTRAP_MISMATCH`. Els dos LING tenen una entrada real d'historial `FISCAL_REVIEW` de 30/12 a les 18:25, sense atribució individual; el client encara mostra «Sense import a retornar» i zero, que el commit anterior ja va corregir. Es pot obrir el formulari natiu de matrícula/cobrament/motiu; no es presenta cap motiu fictici ni es confirma res. El detall històric mostra «Execució no confirmada», última actualització 2026-12-30T19:19:01+00:00; aquest indicador és del consumidor antic i no bloqueja les altes natives.

**Causa de desplegament contrastada, no deduïda del text del modal:** la ruta HTML retorna `/js/gestio-devolucions.js?v=20d0f4158033`. El shell `IntranetDevAccess.php` calcula aquest sufix amb els primers 12 caràcters de SHA-256 del fitxer físic, i la pàgina retorna `Cache-Control: private, no-store`. El blob del JavaScript de main previ a #2934, commit `defd80774c86be42156da00018cb97109733e6e6`, SHA-256 canònic prefix `657950cbdd15`, convertit íntegrament LF→CRLF dóna exactament **`20d0f4158033`**. El JavaScript nou de #2934, merge `a6b5a3f6aec55a4e9c797eaa4873fecc4d94dcd4`, té prefix **`fabd84a9ed08`** i la seva variant CRLF té prefix `79919d1f2bb7`. Això identifica una versió anterior amb conversió de salts de línia servida pel hosting; no només caché de JS al navegador. No s'ha obtingut el fitxer PHP físic o els valors del procés, per tant la transformació del bootstrap és una hipòtesi fundada però no confirmada. S'ha demanat el log tancat `INTRA_READ_PIN_MISMATCH` / `INTRA_RUNTIME_READ_PIN_SHADOWED`.

### Correcció operativa de la transferència

S'ha preparat un paquet ZIP privat dels cinc fitxers exactes de `a6b5a3f6aec55a4e9c797eaa4873fecc4d94dcd4` (sense secrets, configuració ni dades). S'ha verificat cada Git blob i cada SHA-256 tant abans d'empaquetar com després de recuperar-lo del ZIP. Els cinc fitxers a pujar en mode **binari** (mai ASCII/automàtic), sobreescrivint els originals a la ruta física homòloga d'INTRANET DEV, són:

| Destí FTP | SHA-256 |
| --- | --- |
| `htdocs/app/Uc001ReadChannelGate.php` | `fec5751f86cb2212ee85776ff3f8b9f1f6b9a819a48fc4e2fb57bb44ddb5f9f3` |
| `htdocs/app/IntranetRuntimeEnvironment.php` | `04714218df9683ea110096e920504a82f8f7b6e53042f21037f4721f8d25be6e` |
| `htdocs/public/js/gestio-devolucions.js` | `fabd84a9ed089bd52479e102db9d300c590421517c04f1b9ac14179393eba47e` |
| `htdocs/app/inc/comprovarSessio.php` | `1df68d071c4837a0b1082a666c3402937725b0fa4e125c831e72d2579c394e4e` |
| `htdocs/app/SifInvoiceReadContext.php` | `f0b4c0e731daf0d0d145707089a9e00d33111671d662556219ad52500efedacd` |

No obrir/desar els originals amb un editor que transformi BOM o EOL. Si cal, baixar-los per FTP **també binari** a una carpeta nova i comparar SHA-256 (Windows PowerShell `Get-FileHash -Algorithm SHA256 -LiteralPath 'ruta del fitxer'`). El sufix de la pàgina, per aquest release, ha de ser `fabd84a9ed08`. Si el servidor encara serveix `20d0f4158033`, confirmar que la connexió i sobreescriptura FTP són de la mateixa arrel que `intranet-dev.prisma.cat`, no seguir canviant pins.

L'error PDF es produeix a INTRANET abans de la petició de binari a PAY: `Uc007InvoiceEntryPageTag::documentReadiness()` aplica `Uc001ReadChannelGate::assertReady` i comprova els bytes de `app/inc/comprovarSessio.php` i `app/SifInvoiceReadContext.php` contra els pins de l'entorn efectiu d'INTRANET. Els pins del release són els mateixos que al tercer contrast; no actualitzar-los al hash d'un fitxer antic o transformant, ni retirar el gate. Si tots els SHA-256 físics són exactes però continua el bloqueig, contrastar el valor de procés FastCGI vs INI privat, utilitzant només els codis fixos del log. Mantenir integritat de documents, ACL i HMAC.

**Estat:** codi correctiu ja integrat #2934, candidat de cinc fitxers verificat byte a byte; DEV HTTP encara serveix versió anterior/CRLF, PDF FAIL abans de PAY. Cap modificació runtime nova ni de política i cap activació de flag. Cap simulació ni escriptura de negoci. No es declara retest monetari PASS: cobertura FAC044 independent no acreditada sota les decisions vigents, expedients LING encara en revisió fiscal; rectificació definitiva/reserva, devolució TPV/transferència, conservació, canvi i recuperació NV. No cal un cron ni migració nous per aquesta actuació.


## Revisió d'implementació posterior: vincle del PDF a l'expedient i diagnòstic de configuració (30/12/2026)

En entrar al tab autenticat anterior, encara es veia la safata de sis expedients i l'estat antic de LING. La recàrrega real retorna ara el recovery natiu de sessió `FAC044_SESSION_REVALIDATION · 0d45d6887460bc6a`: sessió caducada/no verificable; no s'ha repetit cap ordre, ni inferit l'estat del FTP actual a partir del DOM antic. El retest de PDF després del ZIP queda NV fins a una nova sessió real. No es confon 401 amb pin divergent ni amb permís fiscal.

**Dos defectes d'implementació detectats, independents del desplegament físic:**

1. El lector contextual FAC044 recuperava un document de l'expedient amb matrícula, DNI i ACL verificats al servidor, però el botó de PDF cridava UC080 només amb `document_id`, com la consulta general de Factures. El transport general ja tenia la seva ACL; no revalidava el cas/versió/fila que havia originat aquesta selecció contextual. Ara la branca contextual envia `case_context={case_id,version,invoice_index,invoice_uuid}` + ID de document i la mateixa CSRF de lectura FAC044. El proxy reutilitza el propietari de selecció `PendingRefundCaseInvoice`, exigeix entorn DEV i gate FAC044 existent, Consulta alumne READ, FAC044 READ, Factures READ, CSRF, cua viva, versió/fila exactes, matrícula/DNI del cas resolts al servidor, número/tipus/UUID canònics i un únic PDF READY/ARCHIVED seleccionat. Revalida el mateix context abans i després del transport signat UC080; es manté la verificació MIME, mida, identificador, envolupant i custòdia del binari. No es concedeix cap rol ni es canvia l'autorització general UC007 o el context UC042 de Consulta alumne. No es lliuren bytes en cas d'identitat, document, fila o estat canviants. No es canvien els pins.
2. El nou log `INTRA_RUNTIME_READ_PIN_SHADOWED` depenia de si `SIF_ENV` ja era al procés quan el bucle visitava els pins. Si l'INI privat tenia les claus en un altre ordre, una sobreescriptura podia no quedar registrada. Ara usa l'entorn privat ja validat abans del bucle; conserva exactament la precedència de procés i no exporta ni loga cap valor nou.

**Provat localment (no és acceptació de DEV ni operació simulada):** PHP WASM lint 5 fitxers; 47 assercions de contracte de selecció contextual (incloent scope obsolet, selecció de document diferent, UUID diferent, context extra/ambigüitat, MIME/tipus/status i les dues revalidacions del proxy), 12 comprovacions byte/pin, nou contracte JS de payload i 9 suites Node FAC044 PASS; `node --check` PASS. Cap HTTP o BD escrita durant les proves locals. No s'ha emès ni retornat cap import.

**FTP coordinat (INTRANET DEV només, mode binari):**
- `intranet/app/PendingRefundCaseInvoice.php` → `htdocs/app/PendingRefundCaseInvoice.php`.
- `intranet/app/ajax/alumnes/sifDocument.php` → `htdocs/app/ajax/alumnes/sifDocument.php`.
- `intranet/public/js/gestio-devolucions.js` → `htdocs/public/js/gestio-devolucions.js`.
- `intranet/app/IntranetRuntimeEnvironment.php` → `htdocs/app/IntranetRuntimeEnvironment.php`.
- Per tancar la discrepància física prèvia, conservar/transferir també els tres fitxers exactes del paquet precedent: `Uc001ReadChannelGate.php`, `app/inc/comprovarSessio.php` i `SifInvoiceReadContext.php`. Els dos pins UC001 publicats al tercer contrast no canvien. No cal cron, DDL, flag o canvi de configuració. Verificar bytes després de FTP, reiniciar sessió i provar el PDF real des d'una fila del cas.

**Límits:** IMPLEMENTAT i PROVAT localment; actual DEV no revalidat en sessió, no GO operatiu. Els dos LING en revisió fiscal observats abans de caducar la sessió no són expedients de retorn autoritzat. No s'aixeca la qualificació independent `PROOF_MISSING` (decisions FAC044 vigents); rectificació definitiva, assignació, reserva, retorn total/parcial, conservació, canvi, cancel·lació i represa reals continuen pendents de verificació. El fix no és un bypass del gate ni un PDF generat o reconstruït.
