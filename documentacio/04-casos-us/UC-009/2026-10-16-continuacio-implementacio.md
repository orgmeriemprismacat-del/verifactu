# UC-009 · Continuació d'implementació i reconciliació de fonts (16/10/2026)

**Base main:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, reconsultada i sense canvi respecte la primera passada.
**Continua #995**, pare `d650cf1b10d9901513df052e0826f9b693d8e82b`. Instrucció: «continuem fins a accabar d'implementar el cas d'ús».
**IMPLEMENTACIÓ PREPARADA EN BRANCA; UC NO TANCADA.** Cap merge ni desplegament; barreres 503 intactes.

## Què s'ha implementat

### Referències de configuració recuperades

Les quatre plantilles `sif/config/environments/*.runtime-secrets.example.ini` recuperen els endpoints canònics del seu mode i `SIF_AEAT_SYSTEM_PRODUCER_NIF/NAME`. La de producció recupera `SIF_AEAT_PRODUCTION_ENABLED="0"`, identificador de release de referència i path privat de referència. La recuperació és selectiva de #213; es preserven dades postals, topologia, noms de BD/credencials separades, SMTP, secrets de checkout com a placeholders i flags 0 més nous.

**No es modifica cap fitxer privat ni cap variable del procés operatiu.** Els endpoints són els que ja exigeixen `SoapTransport` i l'entrada del worker. La plantilla PROD no autoritza cap release. La identitat del productor és la de l'entitat productora verificada, no el NIF personal de la desenvolupadora.

Regressió sobre les plantilles exactes de main: **1 mètode PASS / 3 FAIL** (endpoint placeholder, camps de release absents, productor absent). Mateix test sobre candidata: **4/4 PASS**. Es parseja INI real i es comproven duplicats; no es fixen els placeholders antics d'emissor, perquè els actuals són una adaptació vàlida.

### Accés compartit de pàgina i bridge, darrere del 503

Nou `intranet/SifAeatAccess.php`:
- delega autenticació/refresc de rols i permís de menú a `LegacyInvoiceReadContext::open('/sif-registres-aeat.php')`;
- obté actor amb `SifAuthenticatedActor`, normalitza rols i exigeix intersecció amb `SIF_AEAT_READ_ROLES`; configuració buida denega;
- persisteix el mateix context compartit, sense tornar a deserialitzar un objecte de sessió.

La pàgina i el bridge preparats el consumeixen. Es retira la deserialització permissiva pròpia (`allowed_classes=true` / `unserialize` sense allowlist). La pàgina preparada només admet GET; 405 precedeix l'accés. El bridge continua POST-only, whitelist de sis accions i CSRF per a les dues reconciliacions; l'actor signat es deriva de l'usuari validat. Errors d'accés 401/403/503 i errors de servei queden redaccionats. Un error SIF 401/5xx no exposa el seu cos intern.

**L'entrada real encara retorna 503 abans de tot això**: s'ha completat el cablejat del cos preparat, no s'ha habilitat el canal. No es creen flags nous ni s'amplia la frontera DEV/TEST dels connectors compartits. El permís de menú ha de correspondre exactament a la ruta canònica; absència/ambigüitat denega segons el context compartit, no s'insereix cap fila.

La sessió, el validador de menú i les connexions compartides continuen sent dependències amb els seus límits. Les proves amb dobles no certifiquen aquestes implementacions contra BD real. No es modifica cap fitxer compartit del front #939.

### Recursos locals del panell

La pàgina ja no requereix `/js/general_v5.js`, `/css/general.min.css` ni `/css/general_v5.min.css`, absents de l'arbre canònic consultat. No es promociona el shell legacy, que faria AJAX a menú/rols i un POST de preferències fora de l'abast UC-009.

S'adapta el CSS propi amb una navegació simple responsive i enllaços same-origin a Inici, incidències i registres AEAT. Es preserven el contingut del panell, modal, taules, token i JS funcional. Els dos únics assets locals de la pàgina són el CSS i el JS UC-009 canònics; Bootstrap/jQuery externs fixats amb SRI es conserven. El menú general de la intranet i la seva alta a BD no s'inventen.

`AeatIntranetUiContractTest` apunta ara als fitxers **intranet/** que es lliuren, recupera controls perduts de preflight/entorn/release i deixa de validar el panell només contra codi-drive. Els tests estàtics no són una prova de navegador ni de semàntica completa.

## Reconciliació completa de l'inventari #213 / #732

Font immutable: `9a583db69eeaddf02b343050e1c833fdc752df71`. Manifest històric `PR213-236-313-316-324-331-315-fonts-2026-10-12.json`.
**45/45 rutes font relocalitzades/consultades al main actual: 31 blobs exactes, 14 diferents, cap absent en aquest inventari.** Això no significa equivalència semàntica íntegra ni UC acabada. Els documents exactes són fonts històriques conservades; no s'aproven ni promocionen automàticament.

| Delta / grup | Classificació actual i tractament |
| --- | --- |
| JS panell | JA CONSOLIDAT, exacte a #213; presentació SENT és correcció encara en #975 |
| Pàgina | ADAPTADA; 503 actual + accés compartit i shell propi en aquest lot |
| Workflow uc-009-audit | ADAPTAT: manté passos i amplia migracions/documentació; falta convocatòria release, propietat #979 |
| README configuració | ADAPTAT i preservat; canvis de BD/PDF/identitat. `SIF_AEAT_MODE` és primari; TRANSPORT_MODE resta àlies de compatibilitat a config, no substitut recomanat |
| Quatre INI | ADAPTATS; deltes AEAT recuperats selectivament en aquest lot, sense reemplaçar les altres famílies |
| Preflight CLI | ADAPTAT i fail-closed de main preservat; REVIEW correspon a #924. Les metadades històriques `required_checks`, `schema.failed_checks` i `checks.declared_invoice_scope_valid` no s'han recuperat al CLI actual: dependència explícita de #924, no una tercera edició del seu fitxer |
| SerialWorker | JA CONSOLIDAT amb millores: validació del context abans de BD i HOLD persistent explícit. No restaurar el worker antic |
| AeatEvidenceReconciliationServiceTest | JA CONSOLIDAT: totes les línies font no buides són subseqüència ordenada de main; casos d'integritat addicionals preservats. MySQL no executat |
| AeatWorkflowTest | JA CONSOLIDAT: main afegeix la prova de HOLD de dos workers, conserva la resta. MySQL no executat |
| AeatIntranetUiContractTest | ADAPTAT en aquest lot a les rutes canòniques i accés compartit; controls antics recuperats amb els guards nous |
| AeatWorkerPreflightScriptTest | ADAPTAT; guarda schema/readiness/redacció. Worker gate actual cobreix schema/F3/context; templates recuperades en nova Unit. Fitxer de #924 intacte |
| Runner principal | ADAPTAT; preserva classes noves. Recuperar release test és #979, no es duplica |
| Documents/UML/manifestos històrics exactes | JA CONSERVATS com a font; estats operatius **SUPERATS PER** els dossiers datats actuals, no per la mera igualtat de blob |

La [matriu JSON](../../05-proves-i-evidencies/UC-009/2026-10-16-continuacio-implementacio.json) conserva SHA de les 45 rutes. #732 **no es tanca**: romanen dependències concretes de #924/#979 i qualificació del canal. No hi ha cap fitxer executable d'aquest lot solapat amb #877/#922/#924/#975/#979; el nou workflow offline no edita els seus workflows.

## Requisits #180 / #723 contrastats

Font `7701368e9783d13f0a6cc144d7f0ea9674c0bf03`. No s'importen 47 paths en bloc.

- **Mapper d'emissió:** `AeatInvoiceRecordMapper` històric queda SUBSTITUÏT per `InvoiceRepository → FiscalSnapshotFactory → RegistrationSnapshot → FiscalMapper → RecordFactory`. La primera estructura és congelada al graf fiscal i les dades AEAT es deriven al servidor, no del navegador. Es preserven imports exactes, productor separat i restriccions F3 vigents. `AeatFiscalMapper` antic queda com argument BC no consumit a InvoiceService; no és el mapper executiu actual.
- **Per què no reintroduir-lo:** el mapper històric feia conversions float, fallback d'exempció i productor=emissor. No es trasplanta sobre el mapper més nou. #942 porta FiscalMapper/FiscalSnapshotFactory/RegistrationSnapshot per NIF/IDOtro; aquests tres paths no es modifiquen aquí.
- **Subsanació/anul·lació:** `FiscalRecordService`, builder i validator de transicions existeixen a main i creen registres immutables/cua; no són rectificatives. En canvi, els comandos HTTP administratius `subsanate_record/cancel_record` i el wrapper `AeatFiscalCorrectionService` de #180 **no són a operations.php/main**. No es declaren coberts pel fet que existeixi el servei de baix nivell. Cal consolidació específica UC-075/076 i política d'autorització/DTO; config/sif.php és també fitxer del front #987. No s'afegeix un nou rol o writer fiscal per inferència.
- **Documents:** NativeFiscalDocumentRenderer històric no s'ha de restaurar: la custòdia PDF/QR actual i les seves proves finals tenen fronts propis. El bundle SOAP no equival al PDF fiscal; #928/#977/#921/#923 continuen separades segons l'abast respectiu.
- **Declaració responsable:** no es transforma l'esborrany en signable ni s'acredita representació, certificat, transport o TEST/PROD amb aquestes proves. Els requisits fiscals oberts continuen PENDENT VALIDACIÓ FISCAL on pertoqui.

#723 queda amb aquests límits explícits; aquesta continuació no declara reconciliació de tots els requisits de totes les UC productores.

## Proves noves executades

PHP 8.3.6, Linux, snapshot parcial. [Resultats complets, ordres, logs i hashes](../../05-proves-i-evidencies/UC-009/2026-10-16-continuacio-implementacio.json).

| Prova | Resultat i límit |
| --- | --- |
| Templates noves sobre baseline | **1 PASS / 3 FAIL** reproduïts; no fallada de BD/hosting |
| Runner offline ampliat | **18 mètodes PASS**: 4 release + 3 flow + 4 templates + 3 UI estàtica + 2 worker gate estàtic + 2 API preflight estàtic |
| Runner pur release existent | **14 PASS**, mateixa cobertura parcial que se solapa amb el runner anterior |
| Accés compartit | **12 comprovacions PASS**; context doblat, no validació del login/SQL real |
| Pàgina preparada, cos després del 503 | **34 comprovacions PASS / 7 subprocessos CLI**: render, assets, token, errors redaccionats, GET-only i denegacions sense token |
| Bridge preparat, cos després del 503 | **15 casos HTTP PASS** en loopback amb servidor PHP efímer; context i client SIF doblats: mètode, JSON, whitelist, actor servidor, CSRF, reconciliació, errors i redacció |
| Entrades reals canòniques | **8 PASS**, sempre 503 en invocacions CLI; no s'ha retirat la barrera real |
| Contracte intranet existent | **41 assertions PASS**, estructurals; no és autenticació real |
| Lint / JS / workflow | **8 PHP PASS**, node --check PASS; YAML parsejat |

Les fixtures de cos preparat copien la font després del **primer return de la barrera** a directoris temporals amb dobles. No modifiquen les entrades canòniques ni activen cap flag. L'HTTP acreditat és exclusivament d'aquest bridge de fixture: **no és HTTP amb sessió/RBAC/HMAC reals**.

Nou workflow `uc009-prepared-offline.yml` executa aquests controls sense MySQL ni secrets. Els workflows principals en altres fronts es preserven. Les comprovacions locals no acrediten que GitHub hagi assignat runner ni executat passos al commit final.

## Estat que queda i següent frontera

**IMPLEMENTAT EN AQUESTA BRANCA:** refresc release gate, plantilles AEAT coherents, context compartit del panell/bridge, shell local autònom, mètodes/denegació/redacció, tests canònics i controls offline/fixtures.

**CODI EN ALTRES PR, encara no main:** #877 menú, #922 visibilitat d'integritat, #924 preflight REVIEW, #975 SENT i #979 cobertura principal. No es dupliquen ni es donen per integrades. Continuen també les dependències #942 de mapper i UC-075/076/#723 de comandos fiscals administratius. Aquest és el límit concret per avançar sense competir amb els fronts que la responsable ha demanat preservar.

**CONFIGURACIÓ/DADES/PROVES POSTERIORS:** ruta exacta i permisos de menú, rol READ/RECONCILE, sessió actual/refresc de rols, claus HMAC i path signat per entorn, esquema físic/ledger/cua, ACL privada/certificat/release; MySQL 8 i dues connexions, crash/commit incert/reconciliació sense reenviament, AEAT TEST, custòdia i projecció/notificació quan correspongui. No es confirma la vigència física d'una BD per un dump antic. Ajornaments expressos, inclòs #696, intactes.

**NO EXECUTAT:** login real, sessió/menu/RBAC de hosting, CSRF/HMAC real complet, MySQL/concurrència, AEAT/certificat, SMTP, PDF/QR/crash, navegador i desplegament. No presentar aquests pendents com a simples resultats PASS que encara falten adjuntar.

El treball queda publicable/revisable dins #995 sense merge ni activació. **No es declara tota la UC implementada ni acabada**, perquè encara depèn de la consolidació coordinada i dels comandos administratius quan entrin en el recorregut.
