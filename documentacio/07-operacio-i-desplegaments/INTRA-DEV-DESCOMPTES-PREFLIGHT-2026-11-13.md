# Validar descomptes: visor, disponibilitat i preparació de DEV

> **Incidència USOC, 16/11/2026 · Diagnòstic HTTP 503, sense nova decisió de negoci.**
> INTRA-DEV va registrar INTRA_USOC_VALIDATION_FAILURE ref=482cdc081ccdc7c7 action=decide phase=SIF_RESPONSE reason=USOC_UPSTREAM_HTTP_503 http=503. Això acredita que el controlador INTRA va superar sessió, apartats i CSRF i va obtenir JSON de PAY; no acredita si la mutació WEB/SIF s'ha confirmat. Revisió de main: les rutes, els require, el client HMAC i la validació de reintents són coherents; no s'ha demostrat un trencament per merge.
>
> El controlador INTRA conserva **només en memòria de la petició** el camp intern error quan PAY retorna una fallada a secretary_validation_apply. IntranetUsocValidationFailureDiagnostic transforma únicament missatges PAY exactes i coneguts en codis fixos reason=USOC_UPSTREAM_503_*. Un text desconegut, massa llarg o malformat és USOC_UPSTREAM_HTTP_503_UNCLASSIFIED. El text original mai s'escriu al log ni al JSON públic: la resposta HTTP i el missatge del navegador no canvien. No s'afegeixen rols, flags, exempcions, contactes, correus ni reintents automàtics.
>
> Després de desplegar **ambdós fitxers PHP** de la mateixa revisió a INTRA-DEV (app/ajax/alumnes/sendMsgValidatCurosDescomptes.php i app/IntranetUsocValidationFailureDiagnostic.php), una incidència real quedarà classificada al registre Apache d'INTRA: FEATURE_DISABLED (flag PAY), DATABASE_TARGET_MISMATCH (parella sif_dev/web_dev), INTRA_ACL_* (lector/consulta intra_dev), WEB_ENGINE_UNAVAILABLE (preflight InnoDB) o OFFER_SOURCE_UNAVAILABLE (consulta de tarifa). Sense coincidència, revisar el registre privat PAY; **no** deduir que una nova decisió és segura. En PAY també cal verificar les claus efectives SIF_ENV, SIF_UC019_SECRETARIA_DEV_ENABLED, SIF_UC019_WEB_WRITE_* i SIF_LEGACY_INTRANET_DB_*, sense copiar-ne els valors als logs ni al xat.
>
> **Abans de tornar a prémer ENVIA:** contrastar per la matrícula afectada web_dev.inscripcions.VALID_DESC i el registre corresponent de sif_dev.usoc_validation_decision (REQUESTED, REVIEW_REQUIRED, COMMITTED), així com l'outbox. Si cal reprendre, conservar **exactament** la mateixa decisió i el requestId guardat al navegador; no generar una petició nova, no canviar el sentit, no activar un worker SMTP per provar-ho. Les proves afegides són sintètiques/offline: no representen un deploy FTP, HTTP/SIF real, bases de dades, correus ni autorització per PRE/PROD.



> **Correcció posterior a #1745:** [CSP amb notificacions i lectura amb grants parcials](INTRA-DEV-DESCOMPTES-VISOR-CSP-GRANTS-2026-11-13.md). Dos fitxers de runtime; 8 suites / 1.207 comprovacions locals PASS. El JS i els CSS de #1745 s’han observat al hosting; el PHP autenticat i el desplegament de la correcció continuen pendents.

**Abast:** instrucció expressa de Meriem del 13/11/2026: arreglar l’obertura del carnet, implementar les correccions de disponibilitat i conservar dos apartats funcionals per comparar el disseny. La lògica de validació, les concessions per expedient i els avisos continuen compartits. Les proves i el commit efectiu consten al lliurament de la PR; aquest procediment no acredita FTP, DDL o SMTP executats al hosting.

Aquest document completa [la compleció funcional de #1726](INTRA-DEV-DESCOMPTES-COMPLECIO-2026-11-12.md) i **supera les instruccions operatives desfasades** de [posada en servei inicial](INTRA-DEV-DESCOMPTES-POSADA-EN-SERVEI-2026-11-12.md). La paritat de contingut dels correus, la còpia independent de Secretaria, el visor privat novell i el wrapper UC111 ja tenen implementació; no s’han de tractar com a desenvolupament pendent d’aquella primera fotografia.

## 1. Resultat esperat a les dues pantalles

L’apartat original continua sent `/alumnes/validar-descomptes/`. La segona vista, `/alumnes/validar-descomptes-alternatiu/`, serveix per comparar la presentació mentre es treballa amb els mateixos pendents, resolucions, justificants i correus. L’històric roman a `/dades/historic/validacio-descomptes/` i conserva la seva autorització independent. [Aprovació canònica de les dues vistes](../../00-control/01-governanca/DEC-INTRA-DESCOMPTES-DUES-VISTES-2026-11-13-01.md).

«Actualitzar» recupera la disponibilitat i els permisos efectius de la petició actual. Una inscripció pendent no desapareix perquè un circuit estigui desactivat: la fila mostra la causa. Si hi ha una operació incerta, es conserva la mateixa identitat i decisió per reprendre-la; actualitzar no crea una validació nova ni reenvia un avís ja confirmat.

Obrir el carnet significa consultar els bytes privats verificats. El navegador ha de presentar el PDF/imatge i mantenir la descàrrega com a acció explícita. No es reconstrueixen rutes amb DNI ni noms originals, ni s’eludeixen concessions quan el document no es pot llegir. La comprovació manual del contingut continua sent responsabilitat de Secretaria.

El visor permet tancar amb Escape, retorna el focus al botó d’origen i elimina l’URL de memòria en tancar/sortir. Si la consulta es revoca durant una descàrrega o un càlcul de hash, la resposta antiga no obre el document, encara que després es torni a habilitar: cal una obertura nova. El termini de 45 segons inclou capçaleres i cos de la resposta per evitar botons bloquejats indefinidament.

L’estat d’aplicació es conserva separat dels avisos ALUMNE/SECRETARIA. `RECORDED` prova que l’avís està registrat però no consulta l’estat actual d’enviament; `SENT` és acceptació SMTP registrada, no recepció comprovada a la bústia. Un estat opcional desconegut es presenta com a tal i no provoca repetir una validació confirmada.

### Fitxers coordinats d’INTRA

Cal instal·lar les peces del mateix commit sobre la distribució INTRA existent. Aquest llistat és el conjunt del canvi, no una aplicació completa independent; conserva la resta de dependències de sessió, shell, CSS i clients del canal.

| Grup | Fonts coordinades |
|---|---|
| Pàgines i presentacions | `app/IntranetDiscountValidationView.php`, `app/IntranetDiscountValidationAlternativeView.php`, `app/pages/alumnes-validar-descomptes.php`, `app/pages/alumnes-validar-descomptes-alternatiu.php`, `public/alumnes-validar-descomptes-alternatiu.php` |
| Rutes, shell i menú | `public/.htaccess`, `app/IntranetPublicBoundary.php`, `app/IntranetDevAccess.php`, `app/IntranetDevHome.php`, `app/ajax/menu.php` |
| Disponibilitat i llistat | `app/DiscountValidationAvailability.php`, `app/DiscountValidationQueueReader.php`, `app/ajax/alumnes/discountValidationQueue.php` |
| Estat dels avisos | `app/DiscountValidationNotificationStatus.php`, `app/UC020bSecretaryProjectionGate.php`, `app/ajax/alumnes/sendMsgValidatCurosDescomptes.php`, `app/ajax/alumnes/sendMsgValidatProfessorNovell.php` |
| Navegador | `public/js/validar-descomptes-taules.js`, `public/css/validar-descomptes-taules.css`, `public/css/validar-descomptes-alternatiu.css` |

El shell calcula versions de CSS/JS segons els bytes instal·lats. El CSP del portal de descomptes admet les imatges i marcs de PDF `blob:` del visor, mantenint `object-src 'none'`; no traslladar aquesta excepció a la resta de portals. No cal una migració de menú per a l’alternativa: l’enllaç es deriva de l’apartat canònic autoritzat. No substituir el fitxer privat de secrets amb l’exemple.

## 2. Carregar la configuració del servidor correcte

Els exemples són fragments per fusionar al fitxer privat existent; no substitueixen claus ni credencials operatives. Una clau duplicada no és una forma d’actualitzar-la.

| Runtime | Fitxer i precedència real | Conseqüència |
|---|---|---|
| INTRA | `intranet/app/IntranetRuntimeEnvironment.php`; `private/config/runtime-secrets.ini`, o ruta privada explícita `INTRA_RUNTIME_SECRETS_FILE` | **Una variable del procés PHP preval sobre l’INI.** Un `SIF_ENV` contradictori es rebutja. El carregador només admet la llista de claus aprovada. |
| PAY/SIF | `sif/config/sif.php` carrega `sif/config/load-runtime-secrets.php`; a Comvive pla, `htdocs/private/config/runtime-secrets.ini` | Els valors admesos de l’INI s’exporten al procés PAY. No aplicar-hi automàticament la precedència d’INTRA. |
| Cron PAY | El mateix runtime privat PAY, carregat pel wrapper abans de comprovar flags | No depèn que el cron hereti l’entorn de PHP-FPM. No passar secrets ni adreces com a arguments. |

A DEV, PAY calcula `SIF_NOTIFICATION_SMTP_ENABLED` a partir d’un `SIF_DEV_SMTP_TEST_RECIPIENT` vàlid. Configurar aquest destinatari no prova que SMTP funcioni: cada worker té a més els seus flags propis. Conservar la política QA i els flags dels altres circuits.

## 3. Disponibilitat d’INTRA i permisos

Font d’autorització: una sola fila d’`intra_dev.apartats` amb la URL canònica `/alumnes/validar-descomptes/`; `ROLS_VISUALITZAR` per consultar i `ROLS_EDITAR` per modificar. Els rols actuals de l’usuari es llegeixen de la BD, i PAY torna a validar-los independentment. El segon disseny no crea una segona política de permisos. No afegir mapes de rol alternatius per fer desaparèixer un 403.

| Acció | Claus INTRA a comprovar |
|---|---|
| Consultar els pendents | Sessió vigent, READ d’`apartats`, connexions lectores INTRA/WEB i fitxers del llistat. No exigeix habilitar escriptures. |
| Validar USOC | `SIF_ENV=development`, `SIF_UC019_SECRETARIA_DEV_ENABLED=1`, WRITE actual. |
| Obrir justificants documentals | `SIF_UC116_SECRETARY_DEV_ENABLED=1` i `SIF_UC020B_SECRETARIA_DEV_ENABLED=1`, READ actual i concessió READ_EVIDENCE del cas al SIF. |
| Aplicar una validació documental | Els anteriors, `SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED=1`, WRITE actual i concessions d’acció vigents. La preparació d’un cas requereix també el servei d’intake configurat. |
| Validar docent novell | `SIF_NOVICE_SECRETARY_DECISION_ENABLED=1`, `SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED=1`, WRITE i writer WEB explícit. `SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED` continua OFF. |
| Obrir la titulació novella | Gates del circuit novell, READ actual, cas privat inequívoc i READ_EVIDENCE vigent. |

Si la lectura del carnet funciona però la projecció està desactivada, s’ha de poder consultar el document i explicar el bloqueig d’ENVIA. La disponibilitat indicada a la cua no substitueix les comprovacions de cada POST ni afirma que hi hagi accés a tots els expedients.

**Connexions i HMAC:** conservar `SIF_LEGACY_INTRANET_DB_*` i `SIF_LEGACY_DB_*` de l’entorn INTRA, així com la parella `SIF_INTERNAL_API_KEY_ID/SECRET` coherent amb PAY. Les rutes signades existents són `/api/usoc/manage.php` i `/api/novice-promotion/manage.php`; els URL documentals apunten a `https://pay-dev.prisma.cat/api/discount-evidence/manage.php`, `/api/discount-sensitive/intake.php` i `/api/discount-sensitive/projection.php`. No apuntar INTRA-DEV a PAY de producció.

El writer novell és `SIF_NOVICE_WEB_WRITE_DSN/USER/PASSWORD` al runtime **INTRA**. Ha de verificar `web_dev` i InnoDB a `inscripcions` i `recent_titulat`. No hi ha fallback al lector ni permisos fiscals implícits. El [fragment d’exemple](../../intranet/config/discounts.runtime.example.ini) manté les activacions a 0 fins a configurar l’entorn.

## 4. PAY, esquema, custòdia i concessions

PAY necessita els lectors independents de `sif_dev`, `web_dev` i `intra_dev`, claus HMAC coincidents i el codi corresponent a la release. El preflight comprova la identitat real amb `SELECT DATABASE()`, no només el text dels DSN.

| Circuit | Prerequisits PAY |
|---|---|
| USOC | `SIF_UC019_SECRETARIA_DEV_ENABLED=1`; writer dedicat `SIF_UC019_WEB_WRITE_DSN/USER/PASSWORD`; journal i taules de tarifa/conveni/oferta. |
| Documental | `SIF_UC020B_INTAKE_DEV_ENABLED=1`, `SIF_UC020B_INTAKE_RULES_JSON`, `SIF_UC020B_INTAKE_PENDING_STATES_JSON`, `SIF_UC020B_INTAKE_BENEFICIARY_ROLES_JSON`; política del cas real, no una regla inventada al navegador. |
| Projecció documental | `SIF_UC020B_PROJECTION_DEV_ENABLED=1`, `SIF_UC020B_PROJECTION_WEB_WRITE_DSN/USER/PASSWORD`, `SIF_UC020B_PROJECTION_GRANT_CODES_JSON`, `SIF_UC020B_PROJECTION_PENDING_STATUSES_JSON` i `config/private/uc020b-projection-hooks.php` instal·lat a partir de l’exemple canònic. |
| Docent novell | `SIF_NOVICE_SECRETARY_DECISION_ENABLED=1`, journal/taules de validació i fonts comercials autoritzades quan correspon JASOM. |
| Accés de pagament després de validar | `SIF_REDSYS_COURSE_CUTOVER_ENABLED=1`, `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1` i runtime PAY privat. Cap altre pendent, import i procedència conciliats. La validació no cobra. |

La migració `2026_11_12_000117_documentary_administrative_denial.sql` fa nullable `discount_evidence_work.UUID_EVIDENCE`, conserva la FK i afegeix la clau generada i única `CASE_REVIEW_KEY` per REVIEW/PRICE_PROJECTION. Cal contrastar esquema físic i ledger/hash de migració, i conciliar duplicats abans de l’ALTER. No repetir una migració ja aplicada ni esborrar registres per superar-ne el preflight.

El diagnòstic nou observa l’estructura d’aquesta migració amb `SHOW COLUMNS`, `SHOW INDEX` i `SHOW CREATE TABLE`, i només el booleà d’existència de grups duplicats. **No executa DDL ni substitueix el ledger de migracions.** Si la taula no existeix o no hi ha permisos de metadades, informa del bloqueig sense consultar documents.

| Justificant | Configuració i límit |
|---|---|
| Descompte documental | `SIF_UC116_PRIVATE_ROOT`, fora de `public/`; PDF/JPEG/PNG, màxim 2 MiB, hash verificat i retenció del cas. |
| Titulació novella | `SIF_NOVICE_EVIDENCE_PRIVATE_ROOT` i `SIF_NOVICE_EVIDENCE_RETENTION_POLICY_CODE`; PDF/JPEG/PNG, màxim 5 MiB; prova única READY/RESTRICTED i no caducada. Directori `novice-evidence` i fitxer privats sense permisos de grup/altres ni symlinks. |

READ de l’apartat no concedeix READ_EVIDENCE d’un expedient. Un document antic fora de custòdia privada necessita el flux d’ingrés autoritzat; no es publica un enllaç legacy amb DNI per evitar el control. Una prova absent pot admetre la denegació administrativa expressa ja prevista, però no l’aprovació sense prova.

### Propietari de concessions

El botó de concessió exigeix a INTRA `SIF_UC020B_GRANT_ADMIN_WEB_DEV_ENABLED=1`, `SIF_UC116_GRANT_ADMIN_ENABLED=1`, `SIF_UC116_GRANT_ADMIN_ACTOR`, `SIF_UC020B_GRANT_ADMIN_ROLE`, `SIF_UC020B_GRANT_ADMIN_KEY_ID` i `SIF_UC020B_GRANT_ADMIN_SECRET`. PAY exigeix també els dos flags, la parella administrativa existent, el mateix propietari/rol i els codis de grant per acció. Les credencials són diferents de les del client ordinari.

Es comproven identitat i rol actuals, més WRITE d’`apartats`. L’acció explícita només habilita el mateix actor/cas durant 24 hores segons la política existent; no reactiva una concessió revocada/caducada. La lectura del carnet no pot executar aquesta acció automàticament.

## 5. Correus i crons de Secretaria

Els tres circuits recuperen l’autenticació original de **`web_dev.params`, `TIPUS='autentificacioSecretaria'`**, exactament una fila vigent i format `email|password|display-name`, a través de `DiscountSecretaryLegacySmtpProfile`. No crear credencials noves `SIF_SMTP_*` ni substituir la font per la del pagament CURS.

PHPMailer ha de ser a `sif/vendor/phpmailer/src/{Exception,PHPMailer,SMTP}.php`. `SIF_DEV_SMTP_TEST_RECIPIENT` ha de ser vàlid; si s’ha carregat configuració de correu WEB, `WEB_DEV_SMTP_MODE=redirect` i el mateix `WEB_DEV_SMTP_TEST_RECIPIENT`. En DEV, To i Reply-To es redirigeixen a QA.

| Cron privat de PAY, sense arguments | Flags específics | Fitxer privat de resultat |
|---|---|---|
| `scripts/comvive-usoc-secretary-notifications.php` | `SIF_UC019_SECRETARIA_DEV_ENABLED=1`, `SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED=1` | `private/logs/usoc-secretary-mail-last.json` |
| `scripts/comvive-discount-evidence-notices.php` | `SIF_UC116_SMTP_DEV_ENABLED=1` | `private/logs/discount-evidence-mail-last.json` |
| `scripts/comvive-novice-secretary-notifications.php` | `SIF_NOVICE_SECRETARY_DECISION_ENABLED=1`, `SIF_UC111_SECRETARY_SMTP_ENABLED=1` | `private/logs/novice-secretary-mail-last.json` |

El wrapper carrega el runtime abans dels flags i exigeix poder escriure el registre privat abans d’invocar el consumidor. Cada execució tracta una entrega pendent com a màxim. Conservar ALUMNE i SECRETARIA com a entregues independents: PENDING no és enviat; IDLE no prova cap enviament; SENT requereix l’acceptació registrada d’aquella entrega.

Si una entrega ja és SENT, reparar l’altra no la torna a enviar. SENDING després de timeout/crash queda per conciliació amb el Message-ID i el servidor SMTP; no es torna a validar la matrícula ni es fa un reenviament cec. La recepció efectiva a la bústia QA es comprova separadament de l’acceptació SMTP.

## 6. Diagnòstic per Comvive i FTP, sense SSH

Nou punt d’entrada privat: `sif/scripts/comvive-discount-validation-preflight.php`, inclòs al manifest canònic de PAY. És CLI i no admet arguments. Al panell Comvive, configurar una execució puntual amb el mateix executable PHP i arrel privada que els wrappers existents, apuntant a `htdocs/scripts/comvive-discount-validation-preflight.php`. No copiar-lo a `public/` ni cridar un worker d’enviament per provar la configuració.

El resultat es desa, amb permisos 0600 i substitució atòmica, a `htdocs/private/logs/discount-validation-preflight-last.json`, consultable per FTP. La sortida del cron només conté versió, estat i booleans. No inclou excepcions literals, DSN, adreces, passwords, rols, documents o identificadors de matrícula.

El preflight:

- comprova flags efectius de PAY, bústia QA i coherència de la política WEB;
- verifica presència de PHPMailer, wrappers, plantilles i provider privat;
- observa arrels de custòdia fora de `public/`, configuració HMAC i presència dels writers dedicats;
- obre només lectors i comprova els tres esquemes, metadades de les taules principals i la fila canònica d’`apartats`;
- inspecciona el perfil original de Secretaria sense connectar al servidor SMTP;
- contrasta la forma física de la migració 117 i l’absència de grups duplicats.

`PREREQUISITES_READY_NO_SEND` significa que aquestes comprovacions han passat. No és un GO general: el resultat manté explícitament `smtp_verified=false`, `intra_runtime_verified=false`, `writer_privileges_verified=false`, `case_grants_verified=false`, `http_roundtrip_verified=false` i `validation_performed=false`. No consulta una matrícula, no prova l’elegibilitat del seu document, no executa els writers ni certifica tot l’esquema funcional. Els camps `checks` i `databases` identifiquen els prerequisits que falten.

`CONFIG_OR_CODE_UNAVAILABLE` indica que el runtime o una dependència no s’han pogut carregar; revisar el paquet i el fitxer privat, sense copiar el secret al log. `CONNECTION_TARGET_OR_METADATA_UNAVAILABLE` impedeix considerar verificada aquella base. `DISCOUNT_PREFLIGHT_PRIVATE_REPORT_UNAVAILABLE` exigeix corregir l’accés al directori privat: no relaxar-lo cap a `public/`.

## 7. Prova funcional després de configurar el hosting

1. Entrar a les dues pantalles amb un lector i un editor de prova. Comprovar la mateixa cua i que READ no permet cap mutació, també amb POST directe.
2. Obrir PDF/JPEG/PNG autoritzats, tancar el visor i tornar-lo a obrir. Provar grant revocat, document substituït, caducat, absent i hash incorrecte: no s’han de lliurar bytes no autoritzats ni aprovar sense revisar.
3. Desactivar/restituir una disponibilitat a DEV de manera controlada, prémer Actualitzar i verificar l’estat nou. L’operació incerta conserva la decisió i el requestId.
4. Resoldre casos sintètics de cada circuit i combinació; contrastar estat WEB/SIF, imports i absència de cobrament induït. La mateixa inscripció resolta no pot validar-se de nou des de l’altra vista.
5. Observar dues entregues d’outbox, les execucions dels crons i la bústia QA. Confirmar que reintentar una fase pendent no duplica la que ja és SENT.

**Evidència local del diagnòstic:** `php sif/tests/run-discount-operational-preflight-no-db.php` executa el servei real amb PDO sintètic i fitxers privats temporals; cobreix destinació errònia, taula absent, MyISAM, migració incompleta, expressió/índex/FK, duplicats, perfil absent, QA divergent, arrel pública i symlink de sortida. Lint nadiu del servei/wrapper/test executat. Les proves no s’han connectat al hosting ni han tramès correu.

## 8. Resultat local d’aquest lliurament

**28 suites i 2.566 comprovacions PASS** en PHP 8.4.27 i Node, incloent **868 comprovacions DOM** de les vistes i el JS reals amb APIs/documents sintètics. Lint dels **28 PHP modificats/nous** i sintaxi de **6 JS/tests**: PASS. Cobertura: gates combinats, dues vistes i tres circuits amb Sí/No, permisos revocats/restituïts, reintents entre vistes, denegació USOC recuperada, document revocat durant lectura/hash, cos de resposta bloquejat, falta de grants i estats de correu independents. La regressió del contingut original dels correus continua passant sense invocar SMTP.

La verificació visual s’ha intentat i queda pendent: Chromium local no pot crear el socket requerit (`Operation not permitted`); el navegador compartit ha rebutjat el protocol de la previsualització local. No s’ha eludit cap restricció ni s’ha atribuït una captura visual als tests DOM. [Resultats, comandes, hashes i límits](../05-proves-i-evidencies/INTRA-DEV/descomptes-dues-vistes-2026-11-13.json).

## 9. Diagnòstic de reintent USOC amb PAY 500/503 (16/11/2026)

Registre observat a INTRA-DEV, 03:24:47: `action=decide phase=SIF_RESPONSE reason=USOC_UPSTREAM_HTTP_503_UNCLASSIFIED http=503`. **No identifica per si sol un 503 de PAY**: el controlador de Secretaria converteix en 503 també els HTTP 500/502/504 de PAY. El missatge no acredita que el journal sigui `COMMITTED`, ni que hi hagi cap correu pendent.

Després de desplegar aquesta revisió a **INTRA-DEV**, el registre privat `INTRA_USOC_VALIDATION_FAILURE` inclourà `upstream_http=<codi efectiu de PAY>`. `http=503` continua sent el codi públic d'INTRA; `upstream_http=500` identifica un error intern de PAY, sense repetir ni canviar la decisió. Només es classifiquen per literal exacte els errors coneguts i mai no es registra el text d'una excepció PDO, credencial, identificador d'alumne o `requestId`.

Quan `upstream_http=500`, verificar primer el **runtime privat de PAY DEV**: `SIF_UC019_WEB_WRITE_DSN`, `SIF_UC019_WEB_WRITE_USER`, `SIF_UC019_WEB_WRITE_PASSWORD` (presència, no valors), a més del lector `SIF_LEGACY_DB_*`. El writer separat no obté credencials automàticament del lector ni del runtime INTRA. Comprovar també que la destinació efectiva és `web_dev`, que les taules exigides tenen InnoDB i que els privilegis específics són efectius. Un writer DSN buit provoca `RuntimeException('UC-019 WEB writer DSN not configured')` i, al PAY actual, `JsonResponse::fromThrowable` el transforma en **HTTP 500**. Aquesta és una hipòtesi verificable, no una causa provada del registre.

Per a la revisió física disponible sense SSH: programar una execució **puntual** de `sif/scripts/comvive-discount-validation-preflight.php` al PHP/cron privat de Comvive i llegir per FTP `private/logs/discount-validation-preflight-last.json`. Aquest preflight és read-only i no verifica els privilegis d'escriptura ni una decisió real. Complementar-lo amb la inspecció de `sif_dev.usoc_validation_decision.STATE` i `web_dev.inscripcions.VALID_DESC` del mateix cas **sense alterar-los**; si hi ha diferències, fer reconciliació autoritzada abans de prémer REPRÈN amb el mateix `requestId`. No esborrar `sessionStorage` ni executar un nou ENVIA, ni reiniciar cap worker de correu per ocultar la fallada.
