# FAC-044 DEV: de la titularitat acreditada a l'expedient operatiu

## Límits i ordre

No executar SQL per atribuir titularitat, inventar cobrament, crear una baixa,
rectificativa, justificant o una reserva. No reutilitzar els quatre casos
DEV-QA de consulta com a autoritzacions. No canviar els gates pel desplegament.

1. PAY privat: desplegar les classes i scripts segons el manifest (fora del
   DocumentRoot). Provisionar `htdocs/private/fac044-course-owner/` i
   `htdocs/private/fac044-course-owner/incoming/` mode 0700, arxius 0600,
   sense enllaços ni accés HTTP. Les claus **públiques** existents
   `SIF_FAC044_DIRECT_REQUEST_PUBLIC_KEY_B64` i
   `SIF_FAC044_DIRECT_OWNERSHIP_PUBLIC_KEY_B64` han de correspondre a
   dues autoritats independents RSA >= 2048. No copiar claus privades a PAY.
2. Amb un CHARGE real, individual, CURS, confirmat i amb atribució fiscal
   completa, el propietari privat pot executar
   `php scripts/process-fac044-course-owners.php --prepare <id_insc> <uuid_payment>`.
   Retorna un abast **sense signar**, amb rollback (també del FLOW inicial).
   No necessita activar l'escriptor; no acredita el titular. Si només hi ha
   FTP/cron, el propietari de custòdia puja `draft-roster.json` (0600)
   al directori privat, amb una llista de fins a 100 objectes de dos camps
   `id_insc` enter i `uuid_payment` string, seleccionats del cens real.
   Executar el cron privat `scripts/cron/devolucions-preparar-titularitat.php`
   i recuperar `draft-result.json` (0600) per FTP privat; el log només té
   recomptes. El fitxer conté drafts sense signar i referències REVIEW.
   **Comvive sense sortida:** el cron escriu també
   `htdocs/private/fac044-course-owner-draft-status.json` (0600) des de
   l'arrencada, o el mateix nom dins `private/fac044-course-owner/` si
   el directori privat arrel no és escrivible però el de titularitat sí.
   `COMPLETED` / `REVIEW_REQUIRED` amb `result_written=true` confirma
   l'escriptura del resultat de **la mateixa execució** (inclou SHA-256).
   `ERROR` inclou l'etapa, classe/codi i, quan pertoqui, mode/permisos i
   índex del selector, sense credencials, missatges SQL, dades de cobrament
   ni proves. Si no es genera cap dels dos fitxers d'estat, verificar que
   Comvive realment executa el PHP CLI de PAY-DEV i pot escriure en un
   directori privat; una execució interrompuda abans del bootstrap no
   es pot registrar. No considerar un `draft-result.json` antic com
   l'èxit d'una execució nova. No es canvien flags ni permisos automàticament.
   Si hi ha candidats REVIEW, l'estat incorpora `details.review_reasons`
   (recompte per codi) i `details.review_cases` (índex 1-based del roster,
   causa i comprovacions tècniques disponibles). Els checks procedeixen
   de la mateixa transacció FE/FLOW: tipus d'assignació, cobertura fiscal,
   reversions, presència de l'operació a la instantània, estat de la
   procedència comercial i correspondència CURS. Només indicadors i
   comptadors; no dades personals, UUID de cobrament, imports ni contingut
   de la instantània. `OTHER_DOMAIN_REVIEW` continua bloquejat i requereix
   més anàlisi, no autoritza una excepció. El format operatiu de
   `draft-result.json` no canvia; no s'obtenen ni se signen proves amb
   aquest diagnòstic.
3. Reconciliar a la font real del proveïdor/banc o comptabilitat, i obtenir
   l'autorització de petició de l'actor real. Els dos propietaris independents
   signen els documents descrits a sota. Si falta prova, aturar i deixar REVIEW.
4. Via FTP de custòdia, pujar el parell complet al directori incoming amb el
   nom de 64 hex de `proof_reference` (sense el prefix) + `.json`. Pujar
   primer amb extensió temporal i fer rename només un cop completat.
   El cron privat `scripts/cron/devolucions-acreditar-titularitat.php`
   publica i incorpora només parells signats vigents si
   `SIF_COURSE_OWNER_CERT_DEV` ja és habilitat pel responsable. Alternativa
   CLI: `--publish <proof_reference> < parell.json` i
   `--apply <proof_reference>`. No es registra cap moviment.
   El cron processa fins a 100 entrades; un fitxer .processing es conserva
   davant error/resultat incert: NO esborrar-lo/reintentar a cegues. Contrastar
   journal i petició original; .done és custòdia privada, no cua.
5. Crear la petició de negoci real: baixa autoritzada (propietaris UC-006/CUR-010),
   reducció UC-090 ja efectiva o petició directa autoritzada. Per a peticions
   directes, utilitzar el mecanisme existent
   `publish-fac044-intake.php prepare` / `prepare-native-reduction` i
   `issue-fac044-source.php` en les autoritats independents. L'abast
   de titularitat nou és llegit pel mateix `SharedReceiptVerifiedOwnerResolver`,
   `CourseTermsFundEvidence` i preparador FAC-044; la signatura de certificat
   no substitueix cap d'aquestes peticions.
6. Si només hi ha FTP/cron, provisionar `private/fac044-intake/incoming`
   (0700). Cada `<request-uuid>.json` (0600) conté exactament els camps
   `actor` (actor V1 o null V2), `previous_sha256` (null per primera
   publicació, digest exacte per renovació) i `pair` (string JSON del parell
   FAC044 DIRECT ja signat). El nou cron privat
   `scripts/cron/devolucions-publicar-peticions.php` invoca el publicador
   existent, amb el mateix gate DIRECT_PUBLISH. No crea una aprovació.
   La incorporació real segueix el cron existent de la intranet
   `scripts/cron/devolucions-incorporar-peticions.php` amb els seus permisos,
   gates i reserves. No programar-los ni habilitar-los per defecte.
7. Validar visualment els casos creats i les accions segons estat i permisos.
   Mantenir les dades de cobrament existents. No executar moviments bancaris,
   facturar, alliberar reserves o registrar decisions via aquest importador.

## Contracte de la font de titularitat

Parell JSON amb exactament quatre strings `request`, `request_signature`,
`ownership`, `ownership_signature`. Cada document és JSON UTF-8 i la
signatura RSA-SHA256 base64 de **bytes exactes**:
`SIF/DEV/FAC044/COURSE-OWNER/1/REQUEST\n` + request i
`SIF/DEV/FAC044/COURSE-OWNER/1/OWNERSHIP\n` + ownership (LF real).
No reutilitzar signatures DIRECT/1. Les fonts signen únicament documents
revisats, amb l'evidència original en custòdia autoritzada, mai un esborrany
autoemplenat per PAY.

- REQUEST: `schema=FAC044_COURSE_OWNER_V1`, `issued`, `expires` (Unix
  enters, màxim 900 s), `request_id` UUID, `actor` persona/servei autoritzat,
  `action` ISSUE/REVOKE, `uuid_payment`, `scope`.
- ISSUE scope: els set camps exactes del draft: uuid_payment,
  receipt_reference, uuid_operation, idpag, enrollment_id,
  confirmed_charge_cents, coverage_fingerprint. No reconstruir-los amb SQL.
- OWNERSHIP: schema igual, issued/expires, request_sha256 (digest exacte
  dels bytes request) i proof. ISSUE proof: verified true, scope idèntic,
  proof_reference determinista del draft, proof_hash SHA-256 de l'evidència
  real en custòdia, valid_until UTC `YYYY-MM-DD HH:MM:SS.ffffff`,
  payer_type/ref, owner_type/ref, basis DIRECT/THIRD_PARTY/ASSIGNMENT,
  evidence_source PROVIDER_VERIFIED/ACCOUNTING_APPROVED. Tipus PERSON/ENTITY,
  referències canòniques opaques, no IBAN/PAN ni document original.
- REVOKE scope: enrollment_id, receipt_reference, certificate_fingerprint,
  issue_event (del journal original). Nou request_id. Proof: verified true,
  context (action, request_id, els quatre camps scope i proof_reference
  original), proof_hash de la revocació independent. La font revocada no
  es pot reemplaçar per ISSUE. Revocació del certificat, no del cobrament.
- Custòdia: conservar els fitxers publicats i els seus locks estables; no
  modificar-los per FTP ni eliminar evidència activa. Només publicador privat.
  Les signatures de l'acció es comproven dins la finestra inicial; els
  consumidors posteriors exigeixen certificat no revocat, prova signada
  original exacta vigent, font present, fingerprint i abast real idèntics.
  No renovar el certificat canviant hashes o terminis.

## Estat

No hi ha acreditacions independents adjuntes ni connexió a la BD/hosting en
aquesta entrega. Els 29 CHARGE Redsys confirmats del cens DEV no tenen
titularitat acreditada en la consulta facilitada: no es poden donar per
operatius fins al pas 3. Es manté el mode transitori. Cap flag, cron, secret
o moviment activat. Els cobraments compartits, migrats, bancaris o amb
atribució incompleta necessiten el seu propietari especialista existent.

## Seguiment del resultat privat (28/12/2026)

El resultat de cron aportat per DEV indica `result_written=true`, 0 drafts,
15 revisió: 13 `COMMERCIAL_PAYER_LINEAGE_REVIEW` amb PAYER/link absents i
cobertura completa, 2 `CONFIRMED_CHARGE_REQUIRED`. El productor i consumidor
individual FAC044 comparteixen ara l'abast del cobrament directe CURS
congelat, amb operació nativa, CHARGE Redsys únic, matrícula i IDPAG
coincidents, sense origen monetari contradictori. No es creen PAYER ni links
sintètics. Els diagnòstics `DIRECT_CURS_CHARGE_REVIEW`,
`DIRECT_CURS_OPERATION_REVIEW`, `DIRECT_CURS_FUND_ORIGIN_REVIEW` mantenen
els casos no acreditats en revisió.

Desplegar PAY `src/Service/LateDiscountChargeDeclaredPayerSource.php`,
`src/Service/LateDiscountVerifiedReceiptPayerReader.php` i
`scripts/process-fac044-course-owners.php`; repetir el mateix cron privat
de preparació i recuperar el status. Els dos CHARGE no confirmats requereixen
consulta de només lectura del rebut a sif_dev abans de corregir el roster.
Un draft no és un certificat, cap baixa ni un expedient operatiu: s'han de
lliurar encara les autoritzacions i acreditacions reals per completar-lo.
Cap migració, flag nou o moviment econòmic.

## Emissió real per FTP/cron de les dues autoritats (28/12/2026)

**Resultat real PAY-DEV aportat:** 15 drafts `UNSIGNED_SCOPE`, zero REVIEW,
903,00 EUR en 12 matrícules. El cron d'acreditació anterior no era emissor:
amb cap document signat a incoming no podia incorporar cap titularitat.
No se n'infereix cap persona/entitat, devolució ni import disponible.

### Desplegament separat

- **REQUEST i OWNERSHIP**, cadascun en la seva instal·lació/compte tècnic
  autoritzat i separat de PAY: base SIF versionada amb les dependències
  existents, i `scripts/authority/Fac044CourseOwnerSourceIssuer.php`,
  `scripts/authority/Fac044AuthorityBatch.php`,
  `src/Service/Fac044CronStatus.php`,
  `scripts/cron/devolucions-emetre-acreditacions.php`,
  `scripts/cron/devolucions-preparar-peticions.php` (només REQUEST),
  `scripts/cron/devolucions-emetre-peticions.php`.
  **Aquests emissors no són fitxers del manifest PAY.**
- Connexió física DEV pròpia (SIF i, per a peticions, WEB), amb el mateix
  guard/fence i FLOW; rollback de les sessions, incloses les files FLOW.
  Per signar peticions amb certificats de titularitat gestionats, la
  font ha de poder llegir la **mateixa custòdia privada publicada vigent**
  i els locks estables del consumidor. No serveix una còpia antiga que pugui
  ocultar una revocació. Autorització de lectura del proveïdor/Comptabilitat
  i del propietari comercial independent, no credencials compartides de PAY.
- Les tres variables **existents** `FAC044_SOURCE_ISSUER_DEV`,
  `FAC044_SOURCE_ISSUER_PURPOSE` (REQUEST o OWNERSHIP),
  `FAC044_SOURCE_ISSUER_PRIVATE_DIR` es poden llegir des de l'INI privat
  del servidor de la font. El nou carregador només les accepta a l'emissor,
  exigeix coincidència amb el valor d'entorn si hi és i no escriu ni
  configura valors per defecte. El fitxer privat ha de ser 0600.
  Mantenir els gates existents: si l'emissor no està habilitat, DISABLED,
  no activar-lo en aquest desplegament.
- Directori de cada autoritat `FAC044_SOURCE_ISSUER_PRIVATE_DIR` (0700),
  amb exclusivament **la seva** clau `request.pem` o `ownership.pem` (0600),
  corresponent a la clau pública FAC044 ja configurada. Claus RSA diferents;
  cap clau privada a PAY, ni crear-ne una de reemplaçament per agilitzar QA.
- PAY: afegir `src/Service/Fac044CronStatus.php`, actualitzar
  `scripts/process-fac044-course-owners.php`,
  `scripts/publish-fac044-intake.php` i els dos crons
  `devolucions-acreditar-titularitat.php`, `devolucions-publicar-peticions.php`.
  Manifest PAY inclou la nova dependència de diagnòstic i els fitxers de
  runtime ja presents a main que faltaven a l'inventari estàtic.
- INTRA: actualitzar `scripts/cron/devolucions-incorporar-peticions.php` i
  `scripts/sync-pending-refund-intake.php`. Cap canvi a permisos ni ACL.

Els directoris de cues i evidències següents els provisiona el propietari de
cada font amb mode 0700, fitxers 0600. No usar DocumentRoot, links simbòlics,
evidència fictícia, logs de cron, ni enviar claus o proves personals al xat.
En cada cron, treball màxim de 100 fitxers, sortida en un directori nou
`run-<id>` dins custòdia i estat privat `fac044-<etapa>-status.json`.
El fitxer `fac044-authority-<etapa>-bootstrap-status.json` sota
`htdocs/private/` registra l'arrencada i el codi de sortida fins i tot si
la configuració de la font falla. Només lliurar els fitxers de la mateixa
execució nova quan l'estat i el directori coincideixen; no usar resultats
antics. REVIEW no és aprovació. ERROR requereix revisar la causa.

### A. Acreditar els rebuts CURS preparats

1. Lliurar `draft-result.json` a les dues fonts autoritzades. Per cada
   `proof_reference` utilitzar-ne els 64 hex (sense prefix) com a fitxer
   `<hex>.json`. **Els drafts només delimiten l'abast**, no són grants.
2. Al directori REQUEST, el propietari de la petició publica la seva
   aprovació real a `course-owner-grants/<hex>.json` amb els camps exactes:
   `schema=FAC044_COURSE_OWNER_GRANT_V1`, `status=APPROVED`,
   `approved_by` (identitat autoritzada), `approved_at`, `valid_until`
   (UTC amb sis decimals), `evidence_sha256` (digest de la decisió
   d'autorització real sota custòdia), `request_id` (UUID estable de la
   petició de certificació), `actor` (autoritzat per certificar), `scope`
   (els set camps exactes del draft). El document original revisat resideix
   a `evidence/<evidence_sha256>.source`. No es genera l'aprovació a PAY.
3. Executar a REQUEST `scripts/cron/devolucions-emetre-acreditacions.php`.
   Cada sortida conté exclusivament `request` i `request_signature`.
   La font ha rellegit el CHARGE i la mateixa cobertura real sota FLOW.
   Traslladar privadament aquests fitxers a OWNERSHIP
   `course-owner-requests/<hex>.json`; el grant signat caduca com a màxim
   als 900 segons (o abans si expira l'aprovació real).
4. La font OWNERSHIP diposita la prova revisada per proveïdor/Comptabilitat a
   `course-owner-proofs/<hex>.json`, amb exactament `schema=FAC044_COURSE_OWNER_PROOF_V1`,
   `status=APPROVED`, `approved_by`, `approved_at`, `valid_until`,
   `evidence_sha256`, `request_id`, `scope`, `payer_type`, `payer_ref`,
   `owner_type`, `owner_ref`, `basis`, `evidence_source`.
   La prova original real és `evidence/<evidence_sha256>.source`. Les
   referències i la base han d'identificar el titular real i la persona que
   va pagar, no el destinatari de factura. El fitxer d'aprovació es llegeix
   **només** de la custòdia d'aquesta autoritat, no de la cua REQUEST/PAY.
   El productor valida data, digest dels bytes originals, tipus, base,
   abast exacte, vigència, signatura REQUEST i clau pròpia. La signatura
   OWNERSHIP conté el digest de REQUEST i la prova, no el document original.
   No hi ha mapeig automàtic de matrícula/DNI/TPV a titular.
5. Executar el mateix cron a OWNERSHIP. A `run-<id>/<hex>.json` es genera
   la parella completa validada amb el mateix parser que PAY. Lliurar
   únicament aquestes parelles a PAY `private/fac044-course-owner/incoming/`
   amb transferència temporal i rename a `<hex>.json` un cop completes.
   Executar PAY `devolucions-acreditar-titularitat.php` abans de caducitat.
   Recuperar `htdocs/private/fac044-course-owner-accredit-status.json`:
   candidates/issued/reused/review/revoked (EMPTY, DISABLED, REVIEW_REQUIRED,
   COMPLETED o ERROR). Confirmar les files de `shared_receipt_verified_owner`
   i el journal; conservar .done i .processing com al contracte original.
   No reintentar un claim incert.
6. Si manca el document real o aprovació, en REVIEW. No generar una
   autorització amb el mateix comprovant de pagament no identificat. El
   verificat cobreix només el rebut; no implica que hi hagi un retorn.

### B. Produir i incorporar peticions de devolució reals

El productor directa FAC044 conserva el contracte preexistent i no crea una
baixa ni un motiu a partir d'un import cobrat. Les baixes/edicions anul·lades
reals passen pels propietaris UC006/CUR010, amb els seus controls; no
convertir-les en excés artificial. Aquest lot cobreix sol·licituds directes
EXCESS, DUPLICATE i PRICE_REDUCTION amb abast i saldo revalidats.

1. REQUEST `intake-decisions/<request-uuid>.json` és el read model
   del fet comercial autoritzat: els dos camps exactes `decision` i
   `protection` del contracte existent de `publish-fac044-intake.php prepare`.
   Decision inclou request_id/case_id estables, kind, intent, enrollment_id,
   uuid_payment, duplicate_of, lots, display i grants explícits. Protection
   és la prova de l'obligació protegida real, o la referència de reducció
   UC090 efectiva; no reduir imports per crear saldo artificial. Per UC090
   natiu, alternativament `approval_id` i `grants`: la font ha de tenir
   `native-reduction-grants.json` aprovat i coincident. S'exigeix el grant
   explícit svc-fac044-intake manage=true/decide=false i decider real.
2. Executar REQUEST `devolucions-preparar-peticions.php`. El fitxer
   `run-<id>/<request-uuid>.json` conté els dos documents sense signar,
   amb les dues signatures null. La foto real es prepara de nou amb el
   mateix preparador SIF/WEB, protecció, lots i reserves. La vigència
   dels documents és de 900 s des de prepare; no convertir un draft
   en aprovació, ni copiar-lo d'un altre rebut.
3. Per a cada autoritat: posar la parella a la seva `intake-pairs/<request-uuid>.json`
   i la seva aprovació real, en custòdia independent, a
   `intake-approvals/<request-uuid>.json`: exactament `schema=FAC044_DIRECT_BATCH_APPROVAL_V1`,
   `status=APPROVED`, `approved_by`, `approved_at`, `valid_until` (ha de
   cobrir la vigència del parell), `evidence_sha256`, `request_id`, `purpose`
   (REQUEST o OWNERSHIP), `document_sha256` (digest del **seu document
   revisat** de bytes exactes, no digest del wrapper), `native_approval_id`
   (null ordinari), `previous_sha256` (null a primera publicació; digest
   de publicació anterior si és renovació CAS). L'original de l'aprovació
   és `evidence/<evidence_sha256>.source`. Només pel productor UC090
   natiu, `native_approval_id` és l'aprovació efectiva del journal i
   `document_sha256=null`; cada font guarda el mateix roster privat
   d'autoritzacions i llegeix de nou el journal canònic.
4. Executar REQUEST `devolucions-emetre-peticions.php` i lliurar la seva
   sortida (parell signat només REQUEST) a `intake-pairs/` d'OWNERSHIP.
   Amb l'aprovació pròpia vigent, executar allí el mateix cron: rellegeix
   els dos documents, verifica signatura REQUEST, digest explícit i
   prova real, i entrega l'envelope exacte per a PAY (actor null,
   previous_sha256 i pair). No lliurar el draft ni cap clau. Si ha caducat,
   nova preparació i revisió, no substituir el UUID ni saltar el termini.
5. PAY: penjar els envelopes complets a `private/fac044-intake/incoming/<request-uuid>.json`
   i executar `devolucions-publicar-peticions.php`. Estat privat
   `htdocs/private/fac044-intake-publish-status.json`. INTRA: executar
   `devolucions-incorporar-peticions.php` amb les ACL i gates actuals.
   Estat privat `htdocs/private/fac044-intake-incorporation-status.json`
   (eligible/incorporated/existing). Validar el resultat a Gestió de
   devolucions, no registrar moviments bancaris, factures ni disposicions
   per crear una prova.

**Límit:** no tenim accés a les aprovacions originals de la font de
Comptabilitat/proveïdor ni a les seves claus o instal·lacions. No hi ha
connector que pugui deduir el titular final de la confirmació Redsys.
Aquest increment connecta la custòdia autoritzada, l'emissió i el transport
real i signat; **no** aprova els 15 rebuts ni les seves devolucions.
No es proporciona cap registre d'aprovació inventat. Sense la font
independent real, els casos continuen en REVIEW. Cap flag, migració,
credencial, cron efectiu o dada de negoci modificada. Verificació estàtica
PHP i manifest; execució física DEV, disponibilitat de custòdia, signatures
reals, permisos i creació dels expedients encara pendents.


## Diagnòstic del bootstrap de les autoritats · 28/12/2026

Dos resultats reals comunicats a les 05:08:01 i 05:19:01 UTC aturen
l'emissor amb `ERROR/worker_exit_before_ack`. Això acredita l'arrencada
CLI i l'escriptura privada, no la causa de l'excepció, ni una acreditació.
No repetir el cron antic ni canviar flags, claus o permisos per provar
d'evitar l'error.

Actualitzar conjuntament a la instal·lació independent corresponent
`src/Service/Fac044CronStatus.php`,
`scripts/authority/Fac044AuthorityBatch.php` i els tres crons d'emissió
(`devolucions-emetre-acreditacions.php`, `devolucions-preparar-peticions.php`,
`devolucions-emetre-peticions.php`). No penjar les claus ni els emissors a PAY.
Només s'amplia el diagnòstic; es mantenen els gates i el contracte del productor.

El fitxer privat `fac044-authority-course-owner-bootstrap-status.json`
conserva ara `stage` (última etapa), `error_code` controlat i, si escau,
`details`/ `details_stage` (comprovacions booleanes o comptadors) i
`error_details` (codi de sortida o categoria PHP). No inclou missatges
d'excepció, paths, claus, contingut INI o evidència. Diagnòstic:

- `runtime_secrets`: càrrega del runtime SIF.
- `authority_course_owner_dependency` / `authority_batch_dependency`:
  fitxer PHP corresponent absent o error de càrrega.
- `authority_ini_selection`, `authority_ini_directory`,
  `authority_ini_read`, `authority_ini_parse`: localització, custòdia,
  lectura (inclou indicador de permisos privats) o format INI.
- `authority_ini_gate`, `authority_ini_purpose`,
  `authority_ini_private_dir`: valor present, format o conflicte
  INI/entorn. Sense canviar el valor.
- `authority_runtime_configuration`: presència de configuració privada,
  propòsit vàlid, DEV i estat del gate existent (no l'activa).
- `authority_private_directory`: existència, permisos privats, enllaç i
  escriptura de la custòdia. `authority_batch_lock`: barrera d'execució.
- `authority_worker`: consultar també el fitxer corresponent
  `fac044-course-owner-status.json` de la mateixa execució de la font.
  Un retorn no zero ja no es registra com a `FINISHED`.
- `WORKER_EXIT_BEFORE_ACK` només és el codi d'error de shutdown; ja no
  esborra l'etapa anterior. `AUTHORITY_BOOTSTRAP_EXCEPTION` identifica
  un error capturat; `AUTHORITY_WORKER_NONZERO` un retorn no zero.

Si manca la font independent o no està habilitada, no continuar amb les
signatures ni activar-la per aquest diagnòstic. El fitxer nou i el resultat
privat del worker (si existeix) són imprescindibles per diferenciar l'error
real. Validació estàtica pendent d'execució en el hosting DEV; cap
aprovació o expedient generat en aquesta correcció.

## Simplificació 28/12 · mateix circuit, sense quart servei

[Decisió i límits](../../00-control/01-governanca/DEC-FAC044-SIMPLIFICACIO-CIRCUIT-2026-12-28-01.md).

El cron PAY de preparació del roster ara indica `details.ownership_cases` (índex del selector) i `details.owner_records_verified`. Amb `OWNER_RECORD_VERIFIED` no cal repetir ISSUE; cal encara el motiu de negoci i l'autorització exacta. `UNSIGNED_SCOPE` requereix prova independent; `OWNER_RECORD_REVIEW` requereix revisar el registre existent (no substituir-lo); `SCOPE_REVIEW` indica origen incomplet. `draft-result.json` conserva la forma anterior; els verificats no tornen a la llista d'esborranys. Només el mateix resultat amb digest i `result_written` és vigent.

REQUEST: en el cas **exclusiu** UC090 natiu, si existeix el registre d'aprovació `intake-approvals/<request-uuid>.json` amb `native_approval_id`, `document_sha256=null`, evidència original i roster real, i no existeix un parell explícit a `intake-pairs`, el mateix cron `devolucions-emetre-peticions.php` prepara i signa el REQUEST directament. No cal executar abans el cron de preparació ni traslladar un draft intern. Un parell explícit conserva preferència i les peticions ordinàries requereixen el digest exacte revisat. Les sortides REQUEST es lliuren a OWNERSHIP com abans; OWNERSHIP valida el seu registre i signa, PAY publica l'envelope i INTRA incorpora automàticament. No hi ha cap canvi de claus, gates, caducitats, autorització o protecció.

INTRANET: la safata mostra l'últim rebut privat del cron d'incorporació només a un operador de gestió autoritzat. No és una cua d'altes manuals ni una aprovació. Sense font privada llegible, es mostra que no hi ha resultat verificable; no rebaixar permisos 0600. No cal modificar WEB per aquest increment: continuen el propietari acadèmic, lectura bloquejada, protecció, fence i ACK. Els 15 cobraments actuals necessiten proves i motius reals; no es generen sol·licituds ni titularitats per omplir la demo.
