# UC-036 · Reauditoria i reconciliació del 18/10/2026

**Abast:** únicament la generació, estat i consulta del document fiscal associat a la factura, amb les dependències indispensables dels canals SIF/Intranet. Aquesta és una **auditoria nova** sobre el tronc i les candidates reconsultades; no converteix en vigents tots els judicis del dossier de 15/10.

## 1. Versions i propietat dels canvis

- main verificat: **6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6** (commit 17/10 22:52 UTC).
- PR propietària de la correcció d'ID: **#923**, branca audit/uc036-document-boundary-20261015, HEAD abans de la revalidació **f57e0258cd0561c76a97d839050dd877465fa3c2**; **DRAFT, no fusionada**.
- Comparació GitHub main...#923 en el tall: **6 commits per davant / 1204 per darrere**, merge-base 6f72def5b5b638e0582733a174190da7717bd9c6. Això exigeix conciliació del delta abans d'una integració expressament autoritzada. **No s'ha fet merge ni rebase.**
- PR dependents obertes i no integrades al tall: **#928** (renderer/worker/escriptura/custòdia i decisió de format), **#921** (metadades i cua), **#876** (lectura segura/intranet), **#939** (integració consulta/documents i PrivateDocumentStore). No s'han tocat els seus fitxers. **#871 ja és merged**: la menció «oberta» al dossier del 15/10 és **SUPERADA PER** aquesta consulta.
- Regles llegides: AGENTS.md, DEC-GOV-2026-10-11-01, protocol de decisions, DEC-DOC-PDF-2026-10-12-01 (#682 merged), DEC-DOC-2026-10-12-01 (#683 merged), DEC-GOV-UC-DEV-2026-10-16-01 a main. Format actual: DEC-UC078-FORMATS-2026-10-16-01 **ACORDADA, PERÒ DOCUMENTADA A #928, NO A MAIN**.

## 2. Lliurament funcional acordat, sense inventar-ne altres

**PDF amb QR fiscal incorporat és el document del destinatari.** XML de registre/transport AEAT és un flux diferent, no el document XML del receptor. Facturae/XML del receptor i PNG QR descarregable **no formen part de l'abast ara aprovat**; la decisió de #928 substitueix la pregunta «decidir XML/QR independent» com a bloqueig del lliurament PDF actual (**SUPERADA PER DEC-UC078-FORMATS-2026-10-16-01**), no declara implementats aquests formats. No activar consumidors XML/QR ni alterar files històriques.

La persistència admet tipus XML/QR i l'API té mapping MIME, però aquesta permissivitat no prova productor, validació fiscal ni disponibilitat real; no equival a un endpoint de Facturae. El worker de main e9ca0e4c96c34e260fcd93ae628aae2b47030eb5 filtra explícitament **PDF**.

## 3. Recorregut observat i responsabilitats

1. Emissió UC-001/004/005: InvoiceService 9389756dd09c028d1046a335c4bd52384b9d4946 i InvoiceBeforePaymentService b01cc950b036ec6fdf7b335b6bdad7cc0d5143e8; factura i ALTA fiscal immutable + document_job PDF en transacció. No es reemet factura perquè falli un PDF.
2. Job i processament: DocumentJobRepository 316e291ae705fe41d8e3e7f832182ef836c2d052, FiscalDocumentJobProcessor 1f059a4f54b39eb20972697118bd25a3bc1f0a04, run-document-worker.php e9ca0e4c96c34e260fcd93ae628aae2b47030eb5; snapshot congelat, renderer/QR, SHA i custòdia privada, factura_documents + estats del job. Les millores de #928 i els guards de #921 **encara no són main**.
3. Fallades: RETRY o ERROR terminal, sense sobreescriure bytes ni reemetre; en recuperació de bytes existents s'han de validar hash/versió/propietat. recover-missing-pdf-jobs.php b5225c983443173bc43e5e84482d1f39768b0c3f té via DRY_RUN; **no executar --apply**, ni el crash #696 expressament ajornat.
4. Consulta: InvoiceQueryService aff75c383f55279b1cbff0426cb4ba01d0ad1550, intranet/ajax/alumnes/sifFactures.php 5fd303ab0a9846dc8e86e18345636b724fd9bae6, JS i proxy intranet sifDocument.php d25ced18f9fc9e6973d2e0d614b222e5c0608f52. El proxy requereix gate SIF_UC080_DOCUMENT_ENABLED, sessió, origen, ID estricte i client HMAC; no s'ha activat cap gate.
5. Download SIF: POST /api/documents/download.php, signatura/antireplay, InternalInvoiceScopeResolver, InvoiceDocumentAccessService c8a81f2afa767af7e929b62eacb5a3687337d76a, política FULL, PrivateDocumentStore f0cd570e0626347bd39dd8085846a864b4ab24f9, SHA i fiscal_document_access. Els estats DENIED/FAILED/ALLOWED auditen la decisió, no proven que el navegador hagi rebut tot el fitxer.
6. Comunicacions UC-049: no inferir enviament automàtic per l'existència de READY ni introduir SMTP des del worker. Consum i entrega reals continuen sense acreditar.

## 4. Inventari de procedència i disposició

| Element | Blob observat / procedència | Classificació i acció |
|---|---|---|
| SIF download.php a main | 584c22ab6313b677feb7061a9becbbfc7903d2c7 | **Pendent promoció de #923**: coerció (int) de document_id encara a main |
| SIF download.php a #923 | 28ef88fc0ff648fad4cba81313bc8a8727fa869a | **Adaptat en branca**; parser estricte abans de servei, manté auth i ACL |
| DocumentDownloadId.php a #923 | cf176e66eaf32766dbe02c658b9734b73e9cdc2e | **Nou i pendent promoció** |
| Regressió pura UC-036 a #923 | 9b593b38a2f146ca382f9f67c8782bafaf218e32 | **Test propi ja publicat en branca** |
| SifException.php main | 666b776e462322f5112b52908a178e9a026cc979 | **Ja consolidat**, contracte 422 |
| Renderer / writer / worker | main 62c65ba0240bb644b397237ebbda5ae774fcd814 / a9f70c6dddeac8a7e0541936f9f83c9aabf2b6ff / e9ca0e4c96c34e260fcd93ae628aae2b47030eb5 | **Ja consolidat en PDF de base; millores pendents a #928**; no sobreescriure |
| DocumentRepository / DocumentJobRepository | main c16b28fd85c56951eb2358056ba12d0fe7a6e446 / 316e291ae705fe41d8e3e7f832182ef836c2d052 | **Ja consolidats, guards addicionals #921 pendents** |
| PrivateDocumentStore / sifFactures.php | main f0cd570e0626347bd39dd8085846a864b4ab24f9 / 5fd303ab0a9846dc8e86e18345636b724fd9bae6 | **Pendents de reconciliació entre #876/#939**, sense implementació competidora |
| Proxy intranet sifDocument.php | codi-drive/intranet-actual a3983004bf86e00b4f7014cd743f31e18dd56568 → main d25ced18f9fc9e6973d2e0d614b222e5c0608f52 | **Ja adaptat**: origen legacy, ara SifInvoiceReadContext, Uc001ReadChannelGate, límit de cos i ID estricte; divergència intencionada |
| Descàrrega fiscal legacy | original/intranet/ajax/alumnes/descarregaFactura.php 188667c390d1367d834efb913671e498e427d581 → codi-drive/intranet-actual/... 0c3c1d923331409c909684e06d8864a3e57d03c5 | **Substituït per a documents SIF immutables**; la versió de codi-drive encara genera PDF legacy temporal i no és una via a restaurar |
| XML destinatari / PNG QR separat | No s'ha acreditat productor canònic | **Fora del lliurament aprovat; no promocionar ni activar** |

La comparació de procedència anterior és per fitxers/contracte (i hashes observats), no un diff exhaustiu de tots els arbres original/codi-drive. Cap material original o codi-drive modificat.

## 5. Proves executades en aquesta reauditoria

**PHP 8.4.24 CLI Linux.** Reconstrucció local exacta de SifException, DocumentDownloadId, runner UC-036 i endpoint de #923; els seus **4 Git blob SHA coincideixen amb GitHub**. Executats sense DB, xarxa, secrets ni mutacions:

- PASS: runner sif/tests/run-uc036-document-id-pure.php **27/27** (0 FAIL).
- PASS: php -l dels **4/4** fitxers (0 errors).
- PASS estàtic: API principal main encara té coerció; candidata #923 crida DocumentDownloadId::fromJson; worker main filtra PDF; XML AEAT no es confon amb factura PDF; es mantenen HMAC/ACL en el fitxer comparat.
- GitHub Actions sobre HEAD anterior de #923: nou workflows registrats amb conclusió failure; **NO és prova que els tests PHP hagin fallat**, i no hi ha CI PASS acreditada.
- NO EXECUTAT: endpoint HTTP autèntic, HMAC/antireplay/roles/ACL contra MySQL, lectura real de custòdia, worker/processador MySQL, SMTP, AEAT, OCR/QR òptic del PDF final, rectificatives reals, concurrència, scheduler i DEV/PRE/PROD. Suite SIF amb reinicialització BD i crash #696 no s'executen sense les autoritzacions/prerequisits.

## 6. Pendents sense confondre desenvolupament amb entorn

**Codi pendent d'integrar:** delta de #923 a main i reconciliació de #928/#921/#876/#939 segons propietaris, revisant conflictes i HEADs de nou abans de qualsevol merge autoritzat. No consta un nou productor XML/QR independent exigit per l'abast acordat.

**Dades, configuració i comprovacions posteriors:** documents i jobs existents (incloent possibles ERROR/RETRY), arrel SIF_DOCUMENT_ROOT privada, permisos i symlinks, funcions QR/PDF reals, cron, actor FULL, claus per entorn, enablement del proxy, hashes i bytes reals, estat del correu posterior a READY i lectura òptica final. No executar DDL/FTP/deploy/flags/recuperació --apply ni fer merge.

**Estat del lliurament de desenvolupament de UC-036:** PDF+QR de base a main; correcció d'ID i enduriments de custòdia/metadades **encara en PR**. **UC-036 no es pot declarar completament integrada**. La verificació E2E és un estat separat; les absències de tests no s'han confós amb codi absent.
## 7. Defecte de cobertura de paquet PAY (trobat en aquesta reauditoria)

**Bloqueig de codi de release, NO només prova d'entorn:** l'endpoint PDF/QR corregit a #923 fa autoload de DocumentDownloadId. El manifest **sif/config/pay-domain-deployment.json** conté `public/api/documents/download.php` però **no** `src/Service/DocumentDownloadId.php`. Sense promocionar aquesta dependència, el paquet PAY no contindria la classe i el recorregut de download acabaria amb error de càrrega.

Predicat exacte reexecutat en memòria sobre quatre manifests GitHub, sense accedir a BD ni desplegar: `sifFiles.includes('src/Service/DocumentDownloadId.php')`. **FAIL/absent** en els blobs de main `63ceaac7b7af98a474d58a39c9fb898f425a3ed4`, #923 `9a98b9ca1954be7e94ac27c76c20ec0620cd7940`, #967 `cd658498236ed33fcc86aa3a545c1b289d084822` i #976 `6bdd80cfd87f4387139b6e2a0281017be3ec16d9`. En tots quatre sí que hi és l'endpoint HTTP.

**Sense tocar un fitxer d'un altre front:** #967 i #976 són propietaris concurrents del manifest; defecte i acció coordinada notificats als [comentaris #967](https://github.com/orgmeriemprismacat-del/verifactu/pull/967#issuecomment-6243192423) i [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6243192845). La incorporació selectiva al manifest s'ha de fer **després de disposar de la classe a l'arbre de release**, sense perdre cap entrada concurrent.

**Test propi nou, sense implementació competidora:** `sif/tests/uc036-manifest-coverage.test.cjs` executa aquest predicat amb `node`, i `.github/workflows/uc036-document-id.yml` executa lint PHP + 27 casos purs + check de manifest. **El check de manifest és FAIL al SHA consultat**; workflow GitHub del HEAD nou **NO ACREDITAT/NO EXECUTAT en aquesta reauditoria**. No declarar PASS de CI per haver-ne escrit la YAML. El test fallarà legítimament fins que el propietari integri la dependència.

**Conseqüència:** fins que el manifest del paquet i el codi de #923 es reconciliïn, no afirmar que la descàrrega UC-036 és materialitzable com a release PAY, encara que el parser PHP passi 27/27 casos.

**Execució local addicional del test de paquet (amb dos manifests sintètics controlats):** codi Node i YAML reconstruïts amb **Git blob SHA exactes** (`0cf430676be4d09cf882ca577d96620a7803e9dd` i `e5bd9bc047ca852aef8dfb9818efdbdda8d06114`). `node --check` **PASS**, parse estructural YAML **PASS**, cas negatiu sense classe **exit 1 esperat/PASS de regressió**, cas positiu amb classe **exit 0/PASS**. La inspecció dels manifests remots reals continua mostrant el **FAIL de cobertura 4/4**. L'execució de la CI remota nova es qualifica per separat.

## 8. Relectura de main i CI durant la publicació — 18/10

Mentre es publicava aquesta candidata, main ha avançat de `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6` a **`bdc13ab8cb4e44711b4cda63e5d4a1a9d74cb653`** (1 commit, incorporació UC-051). La comparació dels 39 fitxers inclou `sif/config/pay-domain-deployment.json`; el blob main ha canviat de `63ceaac7b7af98a474d58a39c9fb898f425a3ed4` a **`2baaa37e0c4ff285035df63fb8f01d74091ce966`**, però el validador **continua absent**, mentre l'endpoint continua present. Per tant, l'alerta de paquet PAY **persisteix amb el nou main**. La resta del codi específic UC-036 del delta no ha estat modificat en aquest commit segons compare de fitxers. El nou comparatiu main...#923 indica candidata **16 commits ahead / 1205 behind**, i no és autorització d'integració.

**Workflow UC-036 sobre el HEAD e976c501a50912d94d5ef8accbe2a9d96ba6a60f:** run [39079945982](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39079945982) conclou `failure`; job `117534672619` retorna **steps=[]**. Cap pas de lint, PHP o Node executat resulta acreditat per Actions, i aquest `failure` no es pot atribuir com a error de test funcional. Les **27/27 PASS locals** i els fixtures JS tenen evidència independent; la manca de classe al manifest és **FAIL reproduït per lectura directa** del JSON. CI real i packaging combinat pendents.

**Estat actualitzat:** #923 continua DRAFT i NO MERGED; cap canvis nous del manifest competidor. **NO-GO de paquet** fins a reconciliació coordinada #967/#976 i integració de #923.
