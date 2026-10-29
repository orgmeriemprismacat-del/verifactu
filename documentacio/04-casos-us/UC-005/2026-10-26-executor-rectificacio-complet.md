# UC-005 — cobertura tècnica del circuit executor, 26/10/2026

**IMPLEMENTAT EN CANDIDATES i PROVAT LOCALMENT el circuit posterior a una aprovació UC074 vàlida. No integrat a main, no verificat amb MySQL/hosting i no desplegat.** La classificació jurídica/general UC074 continua sent una dependència real; aquest document no declara tota UC074 ni totes les causes de negoci implementades.

## Fonts i abast revalidat

Main fixat `cf062bcf0260d551f0c0f2d6dfd4471adfbc718c`. Fonts propietàries abans d'aquest increment: #880 `a565d4e3c4a6a158896f66ce94ed458f298d2b63`; #1296 `b5043da18d8606cb1fcf8df1dedcc3c78a2fcdff`; #1322 `5a18ad25f0c0b3986ef4be356637b253ffe85513`; #1333 `c98f7388d4f7d4d823066f674ad9b86e7502d0c6`. Cada commit contenidor fixa les correccions noves; cap PR es dona per integrada.

Es consulten AGENTS, registre/protocol, DEC-SIF-2026-10-12, política R/subsanació/anul·lació i contracte negoci→mapper del 10/10, matriu de tipus, exclusions F3/R2/R5 i decisions de rols/abast/circuit comú dels seus fronts. La matriu tècnica no aprova automàticament una causa jurídica R1/R3/R4. No s'han modificat original/ ni codi-drive/, ni promogut documents històrics sense revalidar.

La còpia local de composició manté el tall anterior del checkout, però els **fitxers PHP realment carregats durant confirm** es fixen amb get_included_files i blob Git: components canònics confrontats amb main cf062bcf, deltes exactes dels propietaris i candidats explícits. [Inventari i logs](../../05-proves-i-evidencies/UC-005/2026-10-26-executor/). Això prova les fonts executades, no un merge complet ni un paquet desplegable.

## Defectes de codi corregits

### UC005-STRICT-SOURCE-03 — el preview perdia l'evidència exigida en confirm

El resolver estricte retornava source_fingerprint però `RectificationCommandService::prepare` el descartava en tornar a projectar la classificació amb el guard de forma. El callback de confirm amb requireSourceFingerprint=true rebutjava tota emissió com a font absent. La contraprova executa el servei complet i reprodueix **1 PASS/13 FAIL**, amb la resta d'asserts del cas no assolits després del primer error.

Correcció **dins #1322**: conservar l'evidència de font validada pel servidor després del guard, validar-la com a hash de 64 hex i incloure-la en el fingerprint del preview. La relectura i comparació sota lock de confirm es mantenen. No s'accepta una font triada pel navegador. S'afegeix regressió d'integració MySQL, preparada però NO EXECUTADA perquè TestDatabase::fresh migra/trunca.

### UC005-OPDATE-05 — faltava FechaOperacion al registre final

`ManualRectificationPayloadBuilder` no establia operation_date. Correcció **al propietari #880**: data del snapshot immutable `FechaOperacion`; si s'omet, data d'expedició original congelada. Es compara DATA_OPERACIO si existeix; discrepància → 409, data invàlida/null explícit → 422. El camí CLI sintètic preexistent, sense AEAT, conserva la data original emmagatzemada o d'expedició, sota els seus guards existents. No es pren la data de la nova R ni una entrada del client.

La prova pura amb el builder publicat abans del canvi falla; el candidat passa 8/8. La prova d'emissió compara tipus, mode i FechaOperacion del registre natiu final amb els aprovats i la font original.

### UC005-UI-DRAFT-04 — buidar fets no permetia tornar a navegar

La regressió HTTP real ha reproduït que el JS de workflow sempre marcava dirty=true en rebre input, encara que s'haguessin buidat els fets. Ara compara els camps amb el destinatari inicial i els fets actuals. Es conserva el país real de la factura en lloc de substituir-lo sempre per ES, i s'ignoren respostes de components ja retirats perquè no alterin l'esborrany d'una altra factura. La fixture Playwright espera la factura/criteri nous i passa el UUID com a argument del context de navegador. Correcció al mateix #1333.

## UC005-APPROVED-CONTEXT-V1 — executar tota la superfície ja aprovada

La pantalla ja no queda limitada al productor de destinatari. Acció expressa **Revisar rectificació ja aprovada per UC-074**:

1. Intranet rep `load_approved` amb només factura i CSRF; no imports, tipus, mode, event o JSON fiscal del navegador.
2. `rectify.php`, action `approved_rectification_context`, exigeix flag UC005 i `InternalRectificationScopeResolver`, separat de l'aprovació UC074. El classificador propietari recupera l'aprovació persistent, en comprova factura/entorn/resultat/snapshot, i usa el resolver estricte actual de política/font/tipus/fingerprint més el builder real. Consultar una classificació històrica al read model no salta aquesta frontera.
3. SIF retorna `context_kind=APPROVED_RECTIFICATION`, estat APPROVED i snapshot només al canal intern. `approval_context_uuid` i `decision_event_uuid` són iguals a l'aprovació original; no s'inventa una nova proposta ni aprovació. Billing/totals/fets disponibles són projeccions de l'aprovació/font canòniques.
4. El canal guarda identificador i snapshot a sessió privada, mostra resum i exigeix preview nou + confirmació expressa. El navegador no pot seleccionar un altre event. Status reprèn l'event seleccionat, no l'últim d'una altra persona. Execució ja auditada SUCCEEDED/REUSED → COMMITTED, també després d'un canvi de política; no autoritza nova emissió. Sense execució terminal, la política/font vigents continuen obligatòries.
5. Un executor UC005 sense permís d'aprovar UC074 pot inicialitzar el context aprovat; el fallback 403 de consulta de proposta conserva l'event incert de la sessió quan n'hi ha. No concedeix permisos d'aprovació ni canvia rols/configuració.
6. `preview/confirm` passen pels serveis existents: resolver → RectificationCommandService → ManualRectificationService → InvoiceService → repositoris, snapshot/mapper/RecordFactory. Dins la transacció, vincle R→original, estat RECTIFIED, evidència de totes les fonts, audit i job PDF canònic. La cua AEAT no implica acceptació ni cobrament. No es crea pagament/refund.

El productor específic de destinatari UC074, la seva aprovació de 15 minuts i la recuperació entre operadors continuen disponibles. L'altre mode de consum recupera una aprovació **ja existent i revalidada**, no classifica causes des d'una pantalla.

## Cobertura d'implementació i proves

| Tram/requisit del recorregut | Estat de codi | Evidència executada / límit |
| --- | --- | --- |
| R1/R3/R4, I/S des d'aprovació persistent | Implementat en candidats | 38 PASS de context; la qualificació jurídica no la fa aquesta prova |
| Ajust positiu/negatiu; substitució que augmenta/disminueix el total final | Implementat | Camí confirm real dels serveis amb persistència en memòria |
| Desglossament mixt i imports exactes | Implementat | Dues línies explícites fins al registre AEAT final; diners111/identitat30/proxy44 PASS |
| Tipus/mode i data efectiva de l'original al registre final | Corregit | Comparacions natives dins runner de confirm + data8 PASS |
| Numeració, hash chain, registre/control/cua, relació i estat original | Implementat canònic, reutilitzat | Serveis/repositoris reals amb SQL en memòria; no prova de motor MySQL |
| PDF únic, replay i recuperació d'execució exacta | Implementat | 183 PASS de camí complet; job canònic únic, mateix UUID en replay |
| Error d'audit terminal i reintent | Implementat | TransactionRunner real demana rollback; fixture restaura graf; no prova de durabilitat/locks reals |
| ACL, CSRF, destí HMAC, tokens de vista, UNKNOWN i no reintent cec | Implementat | Canal35, HTTP64, DOM19, Chromium20 PASS |
| Consulta, família i descàrrega després d'esborrar fets | Corregit | HTTP/Chromium lectura65 PASS |
| R2/R5/F2/F3/R→R/total zero fora de política acreditada | Guard/exclusions preservats | No s'habiliten per completar l'allowlist tècnica |

Runners actuals: `run-uc005-confirm-path-no-db.php` **183 PASS**, context **38**, recipient compost **20**, productor recipient **22**, snapshot **26**, resolver **14**, guards **27**, proxy **44**, PDF **8**, diners **111**, identitat **30**, data **8**, canal **35**, HTTP **64**, DOM **19**, Chromium **20**, lectura HTTP **65 PASS**. Els runners poden compartir casos; no sumar com a casos únics. La fixture SQL es va adaptar a fetchAll(FETCH_COLUMN) i projeccions multiline SELECT abans dels PASS finals; no es presenta com a motor real.

El canvi de source_fingerprint/operation_date invalida previews anteriors. Una R emesa amb un payload antic pot donar conflicte d'idempotència amb el nou payload corregit: cal reconciliació, no una nova referència per reemetre-la ni backfill/UPDATE fiscal. Els replays creats amb la mateixa versió reutilitzen factura/PDF.

## Consolidació i propietaris

- #880: builder/data original, runner pur i CI offline. No es duplica el builder a #1322.
- #1296: recuperació del context canònic d'aprovació i cablejat d'acció a l'API existent. No es toca classify-correction.php (#1313), el guard compartit ni serveis UC075/076.
- #1333: consumidor i resum, privadesa de snapshot, scopes separats, navegació i proves.
- #1322: source_fingerprint a prepare, prova completa amb persistència sintètica i prova MySQL preparada. Els nous PHP Support són de test, no runtime PAY ni vies paral·leles.

**SUPERADA PARCIALMENT PER aquest increment:** la limitació del consumidor a destinatari, la manca de prova de confirm complet de serveis i els defectes source/data/esborrany. Es conserven els dossiers i talls previs. No queda superada l'absència de prova MySQL real, integració o entorn.

## Què no es pot donar per tancat

- Integració selectiva dels candidats a main: no autoritzada i no executada. No s'importen branques en bloc.
- **Dependència UC074:** generació/classificació jurídica general de causes i càlcul des de fonts de negoci. La matriu vigent continua PENDENT VALIDACIÓ FISCAL en els punts indicats; s'ha demanat la font d'una decisió posterior aprovada. Consumir R3 aprovada no converteix una morositat en R3 ni aprova una regla causa→tipus. No es pot declarar UC074 general ni tota UC005 global tancades per aquest lot.
- Baixa/canvi/economia, anul·lació/subsanació i incidències són dels seus UC. La comunicació fiscal UC079 és condicional al procés d'origen: aquest executor no afegeix un nou correu automàtic; no s'acredita un productor genèric de notificació de rectificatives ni SMTP per la presència de l'outbox compartit.
- **NO EXECUTAT / AJORNAT:** MySQL/constraints/locks/concurrència/rollback real, sessió/ACL/HMAC real contra SIF, PDF final amb QR òptic, AEAT/SMTP/banc i crash ajornat. Prova d'integració estricta afegida però no executada; TestDatabase::fresh migra/trunca. Les proves d'entorn es faran quan la responsable pengi el codi, sense confondre-les amb programació pendent.
- Preparació posterior de configuració/dades: fonts originals coherents simples/mixtes, DATA_OPERACIO contrastada amb el registre immutable, política i rols específics, HTTPS/signed path/HMAC, cURL i pin de context, numeració/issuer/versió documental i esquema existent. No es publiquen valors secrets. Gates OFF, sense activació, merge, FTP, deploy ni migració.
