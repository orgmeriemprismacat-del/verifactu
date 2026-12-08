# UC-018 · Conciliació dels correus originals (28/11/2026)

Seguiment #2025, #2036 i #722. Decisió ja aprovada [DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01](../../../00-control/01-governanca/DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01.md): adreces internes @formacio, transport WEB.params i sis correus originals. La correcció no crea una política comercial nova.

- Els quatre destinataris interns divergents del SIF ara coincideixen amb WEB/PAY. Gmail i alumne no canvien.
- El claim signat incorpora codi de missatge i SHA-256 del destinatari que rebrà el mateix MailSMTPComvive. Es comproven sota el lock de la fila abans de passar de PENDING a SENDING; no es desa el correu en clar. Els controls de redirecció QA del transport continuen independents.
- Es conserven UUID, claus idempotents, textos, remitents, sis notificacions, credencials i consum original. Les files històriques amb hash antic es reutilitzen amb la seva identitat immutable, però un PENDING divergent no s'envia; revisió manual sense reescriptura ni segon outbox. SENT no es reenvia. No migrar automàticament.
- Actualització coordinada WEB/PAY i SIF necessària: el claim antic sense metadades es rebutja. No desplegar parcialment.
- Proves: regressió d'integració ampliada (sis hashes, replay, bloqueig de destinatari històric); comprovació estructural dels sis factories i dels dos hashes previs del manifest. PHP/MySQL/HTTP/SMTP no executats.
- La correcció no acredita que el contingut complet del formulari reenviat coincideixi amb la matrícula persistent; revisió d'escapament, dades server-side i error SMTP després de consum continuen pendents a #2036/#722.
- UC-017: plantilla OK i targeta privada ja candidates a #2032; KO #2035, reserva i còpia gestió no resolts per aquesta PR. Cap merge, FTP, flag, DDL, SMTP real o desplegament.

DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVES NATIVES PENDENTS / NO VERIFICAT / NO DESPLEGAT.

## Segon tall: comanda i resultat postconsum

- UC-017: comprovació de l'enllaç original de comanda: `PrismaPayUrls::url('/regal/pagament/')` + GiftLegacyLinkToken v2 amb propòsit payment. Es conserva la plantilla de comprador i la referència REGAL-id del cutover. S'afegeix la indicació de codi temporal només si els flags OTP vigents i l'entorn ho permeten. Gestió rep resum propi de comanda sense enllaç ni credencial, mateix destinatari i outbox. No es canvien els comptes bancaris, descomptes ni termini comercial; resta validar el circuit de transferència i recepció del correu.
- El claim signat dels dos correus de comanda també exigeix codi de missatge i hash del mateix destinatari usat a SMTP. Reutilitza el guard sota lock del primer tall. No es crea cap notificació nova ni es modifica la clau idempotent.
- UC-018: un error de claim o SMTP després del consum confirmat no provoca per si sol un error de matrícula. Es conserva la resposta amb token existent, s'anota identificador de matrícula i comptador (sense dades de destinatari ni secrets), i el registre d'outbox segueix pendent de conciliació; SENDING no es reintenta a cegues. No es neutralitzen altres errors de negoci, generació de token o operacions auxiliars. Falta acreditar aquests casos.
- Proves estructurals de paritat WEB/PAY i de separació/claim de comanda: 10/10 comprovacions V8 PASS. Regressió preparada al test GiftReservationNotificationBoundaryTest; PHP natiu/MySQL8/HTTP/SMTP no executats.
- Coordinació: #2032 ha incorporat també el correu KO (#2035), amb gates i #2038 pendent; la present PR modifica RegalCurs.php i manifest, que se solapen amb #2026/#2032 i altres PR. Reconciliació selectiva obligatòria abans de merge, amb preservació de tots els deltes. Actualització simultània dels endpoints/clients WEB/PAY/SIF. No es toca el transport ni s'autoritza cap enviament real.

## Tercer tall: fonts de dades dels correus

- El títol, dates, durada i reconeixement provenen de la consulta de l'edició (CURS/ANY/MES). SELECT DISTINCT evita rebutjar files repetides amb dades equivalents; si les dades acadèmiques discrepen o no hi ha edició, el flux falla tancat. Pendent validar cardinalitat real de curs.
- El consentiment mailing es normalitza a Yes/No/Registred, d'acord amb mostrarBescanvia.min.js, abans de preparar missatge i persistència. S'inicialitzen comentaris i condició d'estudiant. No es canvien preus; s'explicita el text de Campus que fins ara seleccionava la variable indefinida tipusDescompte.
- Els camps personals i acadèmics interpolats en els dos cossos HTML s'escapen, i els assumptes es normalitzen sense CR/LF. El fragment d'alerta configurat des de params es conserva; auditoria d'aquest HTML administratiu separada.
- Sota lock de matrícula existent, comparar ANY/MES, nom/cognoms, correu, adreça, CP, població, perfil, titulació, telèfon, comentaris i consentiment amb la petició normalitzada. En divergència, 409 abans de redeem/SMTP, no sobreescriure ni reenviar a una adreça diferent. És una protecció conservadora del replay; una edició legítima posterior per Secretaria necessita un procediment de recuperació autoritzat. En replay, resguard amb data persistent quan disponible. La data de nova inscripció conserva el comportament anterior; validar tipus DATA_INSC i data/hora real en MySQL.
- No és una instantània immutable del cos del correu: els textos acadèmics/alertes poden variar amb el catàleg i params. Pendent separar les dades persistides dels fragments dinàmics, acreditar reconeixement i accés Campus (inclosa la referència històrica a curs escolar 2020-2021) i revisar correcció de dades posterior a matrícula. No modificar polítiques comercials, fiscals o del Campus.
- 28/28 comprovacions estructurals V8 abans de refinar SELECT DISTINCT, revisió de blobs i hash del mirall; regressió afegida a GiftRedemptionLegacyMailBoundaryTest. PHP/MySQL/SMTP no executats.
- Còpia Gestió de pagament OK: no activar BCC amb targeta regal adjunta (propaga el codi) ni adjuntar factura a un tercer. Proposta de còpia de metadades separada al mateix outbox/worker, pendent acord sobre destinatari i format; coordinar #2032 i #2027.

## Revisió prèvia a la integració #2037

- El mirall PAY de BESCANVIA encara conservava el perfil SMTP antic, `num_rows()` i `fetch()` post-INSERT. S'alinea byte a byte amb l'escriptor WEB canònic, inclosa la higiene mysqli ja aprovada a DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01. No canvia transport ni política de destinataris. SHA-256 del manifest recalculat, regressió de paritat afegida. Proves natives i hosting pendents; desplegament coordinat WEB/PAY/SIF imprescindible. #2032 i #2038 segueixen separats.

## Conciliació operativa dels destinataris històrics (28/11/2026)

#2036 / #2037: el bloqueig `RECIPIENT_MISMATCH_REQUIRES_REVIEW` és deliberat. La PR #2037 és MERGED, però no acredita que existeixin files afectades ni que s'hagin conciliat. L'autoritat és `notification_outbox` + `notification_delivery_attempt`, i per al resultat extern el registre SMTP. No confondre aquest circuit UC-018 amb l'outbox de pagament UC-017 o els avisos de comanda #2068.

### Inventari de només lectura (MySQL 8)

Executar en una connexió de consulta a la BD SIF de l'entorn corresponent. No retorna el payload, correu, codi del regal, DNI, ni dades acadèmiques. Els UUID són referències internes; no difondre el resultat fora de l'equip autoritzat. Un resultat buit només acredita l'absència de coincidències en la BD consultada al moment de la consulta. No és una autorització per enviar o modificar.

```sql
SELECT
    o.UUID_NOTIFICATION,
    o.TEMPLATE_CODE,
    o.STATUS,
    COALESCE(a.total_attempts, 0) AS total_attempts,
    COALESCE(a.sent_attempts, 0) AS sent_attempts,
    COALESCE(a.sending_attempts, 0) AS sending_attempts,
    CASE
        WHEN o.STATUS = 'SENT' THEN 'PRESERVE_SENT'
        WHEN o.STATUS = 'SENDING'
             OR COALESCE(a.sending_attempts, 0) > 0
             OR COALESCE(a.sent_attempts, 0) > 0
             THEN 'REVIEW_SMTP_EVIDENCE'
        WHEN o.STATUS = 'PENDING'
             AND COALESCE(a.total_attempts, 0) = 0
             AND o.TEMPLATE_VERSION = '1'
             AND o.RECIPIENT_TYPE = 'EMAIL'
             THEN 'REVIEW_UNATTEMPTED'
        ELSE 'REVIEW_OTHER_STATE'
    END AS reconciliation_class
FROM notification_outbox AS o
LEFT JOIN (
    SELECT UUID_NOTIFICATION,
           COUNT(*) AS total_attempts,
           SUM(CASE WHEN STATUS = 'SENT' THEN 1 ELSE 0 END) AS sent_attempts,
           SUM(CASE WHEN STATUS = 'SENDING' THEN 1 ELSE 0 END) AS sending_attempts
    FROM notification_delivery_attempt
    GROUP BY UUID_NOTIFICATION
) AS a ON a.UUID_NOTIFICATION = o.UUID_NOTIFICATION
WHERE (
    o.TEMPLATE_CODE IN ('GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY',
                        'GIFT_REDEEM_SECRETARY_CONFIRMATION')
    AND o.RECIPIENT_HASH = SHA2('inscripcions@prisma.cat', 256)
) OR (
    o.TEMPLATE_CODE IN ('GIFT_REDEEM_RESGUARD_PRIMARY',
                        'GIFT_REDEEM_RESGUARD_SECONDARY')
    AND o.RECIPIENT_HASH = SHA2('resguard.secretaria@prisma.cat', 256)
)
ORDER BY o.TEMPLATE_CODE, o.UUID_NOTIFICATION;
```

La correspondència vigent és `inscripcions@formacio.prisma.cat` i `resguard.secretaria@formacio.prisma.cat`, respectivament. Són quatre identitats de missatge independents: no agrupar ni deduplicar els resguards només perquè coincideix l'adreça. Gmail i l'alumne queden fora; canvis personals de matrícula es resolen pel procediment autoritzat de recuperació, no per substitució de domini.

### Resolució individual

| Classe | Acció |
| --- | --- |
| PRESERVE_SENT | Conservar fila, intents i ACK. No reenviar; una incoherència del journal es revisa separadament. |
| REVIEW_SMTP_EVIDENCE | Comprovar registre SMTP, UUID d'intent i resultat real; no resetear SENDING ni reintentar un ACK incert. Un registre SENT no acredita necessàriament recepció final. |
| REVIEW_UNATTEMPTED | Verificar consum CONSUMED, reconciliació RECONCILED, matrícula persistent i concordança de clau, correlació, plantilla i payload amb el bundle original. Confirmar absència d'enviament en logs històrics (també legacy) i vigència/necessitat del missatge. Només candidat a una resolució autoritzada. |
| REVIEW_OTHER_STATE | Conservar; revisar FAILED/CANCELLED, intents anteriors, versions o identitat divergent, sense automatismes. |

La decisió vigent preserva hash i clau immutables i no crea un segon outbox. Per tant, no executar UPDATE de RECIPIENT_HASH ni duplicar files amb una clau nova; tampoc forçar l'antic destinatari al client HMAC. Si el correu és obsolet i no s'ha enviat, una cancel·lació individual, motivada i auditada pot ser apropiada mitjançant el circuit autoritzat existent. Si segueix essent necessari, cal acordar el mecanisme de correcció auditat (p. ex. substitució versionada vinculada a l'original, amb cancel·lació i creació atòmiques, verificació sota lock, replay que resolgui la substitució, i prova de no duplicació). Aquesta opció NO s'aprova ni s'implementa aquí perquè canviaria el contracte vigent. No usar la cancel·lació com a autorització per crear un correu nou.

### Acceptació pendent

- Inventari a DEV/TEST/PRE i, només amb accés de consulta autoritzat, a PROD; registrar recompte per classe, entorn i data, sense secrets.
- Contrast de logs SMTP i evidència de negoci per cada UUID real; no deduir un enviament o absència només de PENDING.
- Regressió preparada dels quatre hashes antics, replays, SENT/SENDING i intents; execució MySQL8/SMTP pendent.
- Cap enviament, mutació de BD, FTP, canvi de flags, desplegament ni resolució real acreditats en aquest tall. #2036 continua oberta.

## Candidata de recuperació individual — 07/12/2026

Continuació de #2090 i #2036 sobre main actual. Aquesta secció amplia la proposta anterior: substitució versionada implementada en branca, **no autoritza l'execució real ni el desplegament**. La petició de continuar s'interpreta com a desenvolupament del mecanisme candidat; no com a permís per modificar registres reals, activar SMTP o executar PROD.

- `GiftHistoricalNotificationRecoveryService`: només quatre codis i hashes antics exactes, template 1 / bundle 2, clau, correlació i payload originals verificats, cap factura ni pagament associats. Exclusió de Gmail, alumne, avisos de compra, intents previs (qualsevol estat), SENT/SENDING/FAILED/CANCELLED no supersedits i identitats divergents.
- `PENDING` sense intents: comprovar dret consumit, operació acadèmica completada, vinculació REGAL i matrícula amb USAT i codi coincidents. Comprovar manualment absència d'enviament legacy/SMTP, necessitat vigent i autorització; l'operador aporta el SHA-256 de l'evidència revisada, no el contingut sensible. El hash acredita la referència aportada, no substitueix la verificació humana.
- Transacció única SIF: lock original i intents, crear un únic successor amb clau determinista original + `|RCPT2` (mateixa plantilla i payload), cancel·lar original amb `UC018_HISTORICAL_RECIPIENT_SUPERSEDED` i afegir esdeveniment `UC018_HISTORICAL_RECIPIENT_RECOVERY` amb reviewer, hash d'evidència i vinculació original-successor. No es reescriu el hash original. No es modifica el dret, la matrícula, el pagament o la factura.
- Replay normal WEB/PAY valida la identitat original i resol el successor existent només amb cancel·lació i auditoria concordants. Si manca successor o audit, bloqueig; mai en crea un des del replay. El circuit existent de claim/complete conserva l'autoritat sobre l'enviament. La recuperació no envia SMTP ni crea un segon worker. Si una petició concurrent encara ha rebut UUID original, el seu claim veu CANCELLED; un replay posterior resol el successor.
- La consulta WEB és de lectura i no és una transacció distribuïda; la posterior ruta normal de bescanvi ha de tornar a validar l'estat i les dades abans de claim. No enviar manualment des del CLI ni simular una confirmació.
- CLI privat `sif/scripts/recover-historical-gift-notification.php`: DEV/TEST/PRE exclusivament i coincidència config/env. Requereix accés autoritzat al servidor. Preview per defecte:
```bash
php sif/scripts/recover-historical-gift-notification.php --uuid=UUID --reviewer=OPERATOR --evidence-sha256=HASH
```
Per a una execució futura expressament autoritzada i amb evidència revisada, afegir `--confirm=SUPERSEDE_REVIEWED_UNSENT_NOTICE`. No utilitzar en producció. Davant commit incert, inspeccionar original/successor/audit i no reenviar a cegues. Un nou replay de l'operació retorna el mateix successor si el primer commit va ser efectiu.
- Regressions preparades: quatre hashes #2090; E2E amb compra/bescanvi, preview sense mutació, substitució, reexecució idempotent, replay, cancel·lació original i claim únic del successor, rebuig d'intent ambigu. Pendents execució PHP/MySQL8, verificació de locking i errors d'audit/commit, verificació real de dades i canal SMTP. No es disposa de l'inventari real ni evidència SMTP en aquesta sessió. No tancar #2036 fins que la validació i conciliació necessàries estiguin acreditades.

## Revisió prèvia a la integració — 08/12/2026

- #2130 reconciliada amb main d64f092af (111 commits de diferència): els cinc paths preexistents del delta eren idèntics a la base anterior; els dos nous s'han preservat. No s'ha modificat main.
- El claim dels quatre avisos interns comprova sota lock el hash vigent, codi i canal SMTP. Un client que presenti el hash antic exacte o ometi la vinculació de destinatari no pot enviar. Un successor RCPT2 requereix original cancel·lat i auditoria concordant (recurs, correlació, motiu, reviewer, hash d'evidència i vinculació). El replay torna a consultar la cancel·lació per evitar una lectura anterior a la substitució.
- La recuperació exigeix origen de compra pagat, CHARGE CONFIRMED amb import coherent, dret consumit, destí completat i una única relació USAT amb el codi corresponent al hash SIF. Es verifica el hash sense retornar el codi. La lectura legacy continua sense transacció distribuïda; no s'autoritza cap enviament des del CLI.
- El manifest PAY inclou el servei i el CLI privat; cap canvi de manifest del mirall WEB/PAY ni de secrets.
- Regressions MySQL preparades per PROD prohibit, relació USAT ambigua i successor sense auditoria, a més de les anteriors. No executades.
- Evidència local PHP 8.4.24: lint correcte del servei (blob 7b7ebcedb87905cca36db797d2143743ee908dbe) i runner pur (blob 129f4a560a5de3514223a3e491fe5523b9ad5a7c). Executat el runner amb autoload mínim i SifException exacta (blob 666b776e462322f5112b52908a178e9a026cc979): **80 PASS / 0 FAIL**. Valida els quatre codis, hash, clau, longituds, payload, determinisme i rebuig d'identitats no admeses. No acredita la transacció MySQL, l'SMTP, la concurrència ni el checkout complet. PDO MySQL no disponible en l'entorn local de revisió; no consta CI executada.
- Integració i GO operatiu encara pendents de regressions MySQL8 en entorn aïllat, inventari real i evidències. #2090 queda absorbida per #2130; no fusionar separadament.

## 08/12/2026 · ACK acadèmic independent del bundle de correus (#2036)

- Revisió del main actual: #2037 i #2098 integrades; #2131 restaura els assumptes originals segons DEC-UC017-UC018-ASSUMPTES-ORIGINALS-2026-12-07-01; #2130 integra recuperació històrica individual. #2032 ja fusionada. No reobrir ni reproduir aquestes correccions. #2090 absorbida per #2130.
- Encàrrec de continuar #2036 («fes»): corregir el problema residual que, després de CONSUMED + RECONCILED, una excepció de l'enqueue podia convertir el bescanvi confirmat en error HTTP. També un bundle incomplet o mal format podia generar error WEB/PAY després de l'ACK.
- API: exigeix els ACK i la correspondència d'identificadors, i que no hi hagi transaccions obertes abans de separar l'efecte de correu. Si l'enqueue falla, registra UC018_GIFT_MAIL_BUNDLE_REVIEW amb ID de matrícula i retorna l'ACK real amb notification_bundle.status=REVIEW_REQUIRED, notifications=[]; no inventa notificacions ni desfa el consum. Els outbox ja persistits es conserven; un replay autoritzat reutilitza les mateixes claus. No s'implanta un reintent automàtic ni un nou worker.
- Client: conserva verificació HTTP/JSON i ACK de bescanvi; tracta el bundle absent com a revisió de correu. WEB/PAY: emet token privat després de l'ACK, exigeix els sis codis exactes i sis UUID diferents abans del primer claim; bundle invàlid no genera cap claim ni SMTP. Conserva els sis factories, destinataris, contingut i assumptes actuals. Els errors postcommit no substitueixen el token de confirmació per error de matrícula; es registren sense PII/credencials. L'error en una tasca auxiliar pot deixar efectes postcommit pendents de conciliació; la fallada de generació del token continua separada i no s'oculta. No afirmar que el correu ha estat enviat només pel retorn del token.
- Paritat: writer WEB/PAY blob 69fe81a9e8e9617992796743930a7872f50a86f7, client blob 2d565da1f6e768fad67bd1fdb470cf6ac529fbd3. SHA-256 manifest recalculats i valors previs verificats. 16 comprovacions estructurals JS sobre contingut exacte de GitHub PASS; regressió PHP estructural afegida a GiftRedemptionLegacyMailBoundaryTest (NO EXECUTADA). No s'han executat PHP lint, MySQL, HTTP ni SMTP. No és prova de recuperació funcional.
- QA conjunta: fallada de l'enqueue al primer/intermedi/últim missatge, relectura parcial i replay, bundle absent/invàlid/duplicat, SMTP fallit/ACK ambigu, no duplicar enviats, confirmació consultable, recuperació amb #2130 i guard de matrícula. Verificar evidència operacional dels logs i outbox; el log no substitueix una incidència durable si la BD no permet registrar-la. #2143 manté l'abast privat ajornat. No canvis de destinataris ni de contingut, no DDL, merge, desplegament o enviament real.

## 08/12/2026 · Finalització de la implementació pública del bundle UC-018 (#2152)

- Encàrrec de la responsable: «acaba amb la implementacio pendent». Abast: #2036/#2152, no reobrir recuperació administrativa #2143 ni modificar les adreces/assumptes aprovats. No canvis de criteri fiscal, cap nou cobrament o factura, ni impacte funcional en pantalles/ACL Intranet.
- SIF: GiftRedemptionNotificationBundleService::enqueueAtomically reutilitza TransactionRunner; només després de l'ACK acadèmic i amb connexions sense transacció oberta. Tot nou insert del bundle es confirma junt o es desfà; les files preexistents i els successors #2130 es mantenen. No repetir automàticament un COMMIT incert. El replay autoritzat conserva claus i fingerprints; una identitat divergent segueix bloquejada. El correu de l'alumne es resol d'una fila inequívoca de la matrícula persistida. Si falla el bundle, REVIEW_REQUIRED i zero UUID al retorn; intenta obrir incidència idempotent UC018_GIFT_MAIL_BUNDLE_REVIEW (errors_verifactu + sif_incident_action, transacció separada, només ID matrícula/operació/dret i text fix). Si la BD no permet registrar-la, log sanititzat, mai falsa afirmació de persistència. Tancament de la incidència requereix revisió operativa.
- WEB/PAY: les credencials originals WEB.params es consulten després de l'ACK acadèmic, per comptes independents. Una configuració absent/inconsistent no impedeix el bescanvi ni permet claim dels missatges d'aquell compte; conserva PENDING i log de revisió. No es repeteix la consulta del compte estàndard entre els sis correus. UUID v4 exactes/únics i sis codis exactes abans de claims; resposta should_send, identificador de notificació, estat SENDING i UUID d'intent verificats abans SMTP. Es comprova també ACK final amb identitat i estat esperat; resposta incerta no desencadena cap reenviament automàtic. Mailing i catàleg postal s'executen separadament després dels sis intents de lliurament, amb comprovació SQL i logs independents; no bloquegen la confirmació ni el correu de l'alumne. S'apliquen les regles originals de consentiment i catàleg, sense canvi de destinatari, remitent, text o assumpte. No s'implanta autoservei nou de reenvia ni reintents a cegues de FAILED/SENDING.
- Proves: 15/15 comprovacions estructurals JS sobre HEAD de la candidata, més 28/28 comprovacions PHP 8.4.24 CLI aïllades amb dobles de client i MailSMTPComvive: sis claims/completions, SENT/SENDING/FAILED, claim perdut, identificador/estat/intent invàlid, credencial absent, SMTP false, ACK final perdut/incorrecte, excepció de factory i vuit variants de bundle absent/invàlid. Extracte literal de 4112 bytes del writer blob 5b84462d54312455e53c5ec6637369ff7ff3b8fc (de giftMailIssues a tancament sendGovernedGiftMail), FNV-1a32 f5b848c7 contrastat amb GitHub, lint de l'extracte PASS. No és execució del writer complet ni HTTP/SMTP real. Regressions MySQL preparades: conflicte al darrer missatge desfà les insercions noves, represa parcial amb SENT immutable, una incidència i un journal en replay. No executades: PHP local sense pdo_mysql, servidor MySQL ni checkout complet; no s'acrediten CI, DEV/PRE o desplegament.
- Mirall writer WEB/PAY blob 5b84462d54312455e53c5ec6637369ff7ff3b8fc, client 2d565da1f6e768fad67bd1fdb470cf6ac529fbd3. SHA-256 writer a8a498d184880040b9faf365ce6548b2050c00c9c22ec90555cf50b284a225b2, client f82cd52688d892677d121e4913cc505367de47e59535f8accfd6dbec1483989a, manifest recalculat. QA global REGAL pendent: atomicitat i concurrència reals, fallades/ACK ambigus, evidència operativa i inventari històric de només lectura; dependència administrativa #2143 ajornada per decisió expressa. No DDL, canvi de flags, enviaments, merge a main o desplegament en aquest tall.

## 08/12/2026 · Reconciliació #2152 i reexecució aïllada

Continuació del treball demanada («continua») després de completar la implementació pública. S'ha recuperat el delta selectiu de #2152 sobre main bc977e9edadaf33a20ab0b14563716f7b8c80243, amb HEAD anterior 945d575b89cea34c9979cb5768833e9f2b60c829 preservat a archive/2152-before-reconcile-20261208. Deu fitxers recuperats amb el mateix blob; únic conflicte el manifest privat PAY: dos hashes del bescanvi substituïts sobre el manifest nou, 980 entrades alienes preservades. Paritat writer/client WEB/PAY i hash dels dos fitxers acreditats. Nova base posterior b5ec40a20a2fd6336d363c6dced638b6ba6fd020 incorpora lliurament fiscal i SMTP de REGAL: 60 commits per darrere de main a la darrera comparació, sense paths solapats amb el delta de la candidata, mergeable=true abans d'aquest registre.

Reexecució local PHP 8.4.24: extracte literal verificat de 4112 bytes del writer (FNV-1a32 f5b848c7; SHA256 cf711db1b17f11f68d795d6a97b55b75dbb3781a375b436b4ceb50ca989bf34e), php -l PASS, 28/28 comprovacions amb client/SMTP simulats PASS. No execució del writer complet, ni MySQL (sense pdo_mysql), HTTP o SMTP real. Workflows del HEAD reconciliat 1c0e5da3 consultats: 18 en cua, inclòs SIF PHP MySQL tests, sense resultat acreditat. Es manté QA conjunta REGAL després de les integracions, #2143 ajornada, cap canvi funcional en aquest tall ni autorització de desplegament, migració, flags o correus reals.

## 08/12/2026 · Autorització d'integració i comprovacions locals (#2152)

La responsable indica expressament «deixa d'executar els github actions i fes tu les comprovacions abans d0integrar a main». Abast: #2152, comprovacions locals abans de fusionar i QA funcional conjunta REGAL posterior. No llançar/reexecutar Actions manualment; commits de la revisió amb [skip ci] i mateix marcador al missatge de merge. No s'han alterat ni desactivat workflows globals (GitHub pot disparar esdeveniments automàtics de la configuració existent). No implica autorització de desplegament, DDL, canvi de flags ni enviament real.

Revisió prèvia: GiftEnrollmentStager, GiftRedemptionService i LegacyGiftUsageReconciler exigien transaccions pròpies però no comprovaven el valor de retorn de BEGIN/COMMIT. Ara tots tres rebutgen BEGIN no confirmat, els dos recorreguts de COMMIT no confirmat, preserven l'error original si falla rollback i no retornen ACK d'èxit. Sense nou reintent automàtic. L'API comprova també que UUID_OPERATION i UUID_ENTITLEMENT de staging coincideixin amb consum abans d'enqueue. Mateixes regles de negoci, destinataris, plantilles i fiscalitat; no canvi Intranet/#2143.

PHP 8.4.24 CLI local: 28/28 comprovacions de frontera mail sobre extracte exacte de 4112 bytes (SHA256 cf711db1b17f11f68d795d6a97b55b75dbb3781a375b436b4ceb50ca989bf34e); 23/23 comprovacions amb LegacyGiftUsageReconciler complet (blob f0981cb9c13d8f84a31e76138ca75db61a34a904), SifException exacta i PDO simulat; 24/24 comprovacions amb GiftRedemptionNotificationBundleService complet (blob d189dca79c32295fc0eca3412eeb05eef862dd3d) i TransactionRunner complet (blob 2d34fbabf9b24c6cebcfb1a848f6b05644347da9), PDO/outbox/incident/recovery simulats. Total 75/75 assercions executades, lint dels fitxers complets copiats i extracte PASS; no equival a execució MySQL ni writer complet. Nou runner de reconciliació transaccional `sif/tests/run-gift-redemption-transaction-ack-no-db.php` registrat. 18/18 comprovacions estructurals JS sobre blobs finals, inclou els sis COMMIT i tres BEGIN comprovats, ACK exacte, manifest/miralls i sis factories. No s'ha executat el codi complet d'staging/consum, ni HTTP, MySQL (sense pdo_mysql), SMTP real o concurrència real. Queden a la QA global; no certificar desplegament.
