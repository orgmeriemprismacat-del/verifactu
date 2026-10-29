# UC-051 — Reauditoria independent postmerge i evidència PHP actual (18/10/2026)

**Abast exclusiu:** callback Redsys signat denegat/tardà/duplicat/contradictori, custòdia, quarantena/replay, intents i frontera del worker; dependències UC-003/052/063/016/019 només com a consumidors/propietaris. Sense canvi de regla econòmica/fiscal.

**SHA de lectura inicial:** `main@f6bb6fc926494f4ce4bb77bff9c37a749f186116`. **Reconsulta abans de publicar:** `main@b1b9acfac895a47557c546e4523c90d322a1cde6` (7 commits per davant, cap per darrere). Els canvis intermedis són d'altres UC, inclosos serveis creadors d'intents; no s'han modificat els fitxers UC-051 de callback, quarantena, validador, manifest ni aquestes proves. No s'infereix una qualificació d'entorn des de la nova base.

**Governança llegida:** `AGENTS.md`, els tres README de repositori/documentació/SIF, `registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, contracte `REDSYS-CALLBACKS-CADUCATS-2026-10-12.md`, dossier UC-051 i PR afectades. Regles vigents: `DEC-REDSYS-2026-10-12-01`, `DEC-REDSYS-REVIEW-FIRST-2026-10-12-01`, `DEC-GOV-2026-10-11-01`, `DEC-FRAC-2026-10-11-01/05`. Aquesta auditoria no modifica decisions aprovades.

## Implementació i propietat real

| Element | Git blob a main | Estat i procedència |
| --- | --- | --- |
| `sif/public/api/redsys/callback.php` | `9f9f95b3a0851f1847fb673dec18ba3057570de7` | Ja consolidat #968 |
| `sif/src/Service/RedsysSignatureValidator.php` | `d61a1cbcd7d5dd35697ed7859f6b73cacb60b889` | Ja consolidat #968 |
| `sif/src/Service/RedsysSignedCallbackReviewService.php` | `14e98d9f262d1111ee537e4f27583c0ee9e58078` | Ja consolidat #968; dependència declarada selectivament des de #976 |
| `sif/src/Service/RedsysCallbackService.php` | `fbbbe4430615c08f9d7e659bae877c82e54a1221` | Ja consolidat: REVIEW/ERROR/VALIDATED i control de primera autorització |
| `sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php` | `b96637a22f49f4252aff313ed9676ae888a46671` | Ja consolidat: custòdia independent i guard del worker |
| `sif/src/Repository/RedsysNotificationRepository.php` | `f3b36682c0ef3013c0392319ba9341e898ac4e92` | Ja consolidat: unicitat de notificació i contradicció |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `2d46056012135c5a491ce6d4b0ce82dbe69f9042` | Ja consolidat: encolament i estat job; UC-003/052 propietàries del worker |
| `sif/src/Service/RedsysCallbackWorker.php` | `0d87c9cdd9c360778e6c5481c5d7be4b359e51ca` | Ja consolidat: lock/guard; proves d'efecte final altres UC |
| `sif/public/api/redsys/intents/create.php` | `1b64fdab5f1cc029dc0626d135e8c196148c97c2` | Ja consolidat #1057, no duplicat |
| `sif/src/Service/RedsysGenericIntentSourceGuard.php` | `5094e460c066267700684370f57664d29baa756e` | Ja consolidat #1057, no duplicat |
| `sif/config/pay-domain-deployment.json` | `2baaa37e0c4ff285035df63fb8f01d74091ce966` | Ja consolidat #968; **963 SIF / 124 WEB / 673 WEB-runtime**, 4/4 rutes UC-051 i sense duplicats de `sifFiles` |
| Funcionalitat GRUP/compartida de #976 | No classificada com a main per aquesta PR | **En branca aliena**, #976 oberta/draft; el seu manifest concret és byte-idèntic a main |

## Traça de l'entrada, persistència i recuperació

1. `POST /api/redsys/callback.php`: només POST; comprova forma/mida de l'envelope, bootstrap, configuració i MAC HMAC V1/V2 (o clau V1 retirada exclusivament per evidència de revisió). Signatura invàlida, ordre/merchant/import/divisa/terminal incoherents: no són acceptació bancària automàtica.
2. `RedsysOrderCriticalSection`: lock de sessió de `DS_ORDER`, compartit amb worker. `RedsysSignedCallbackEvidenceRepository::archiveVerified`: commit propi a `redsys_signed_callback_evidence`, independent de la transacció econòmica. No és creació de factura, cobrament ni notificació a alumnes.
3. `RedsysCallbackService`: cerca intenció sota lock i compara literalment `DS_ORDER`, import, moneda i terminal. Autorització primera vigent/PENDING -> `redsys_notifications.VALIDATED` i una feina `redsys_callback_queue`; denegació -> `ERROR` sense feina. Primera autorització tardana/non-PENDING -> `REVIEW` amb incidència canònica i **zero job**. `EXPIRES_AT=NULL` no caduca per si sol; data no nul·la malformada impedeix primera autorització automàtica.
4. Replay idèntic ja `VALIDATED`: consulta el job existent sense recrear-ne un altre; no es degrada per caducitat posterior. Replay `REVIEW`: journal signat -> mateixa incidència canònica si coincideixen ordre/hash/identitat, no un segon assentament. Contradicció, ordre desconeguda o mismatch -> quarantena.
5. `RedsysSignedCallbackReviewService::quarantine`: primer `markReview` amb commit independent; després cerca o repara `errors_verifactu` i el journal d'accions amb idempotència. Si la segona fase falla, la custòdia roman `REVIEW_REQUIRED` i una nova notificació pot reparar la incidència sense tornar a encolar. Si falla la primera fase, no es declara quarantena durable. Una incidència resolta no rehabilita l'ordre.
6. La resposta JSON es publica després del `RELEASE_LOCK`; errors interns s'exposen com a 5xx sense detalls de claus/SQL. Sense garantia de recepció per Redsys real fins a sandbox/HTTP.
7. Consumidor: `process-redsys-callback-queue.php` -> `RedsysCallbackWorker` -> guard `assertWorkerMaySettle` -> dispatcher/handlers de canal -> pagament/assignació/factura, outbox/notificacions, documents i AEAT **només sota UC propietàries i amb acceptació econòmica/fiscal pròpia**. No inferir PDF, QR, correu o AEAT només del callback. No s'executa aquí cap worker.

## Contrastos amb referències històriques

| Fitxer/circuit | Origen i SHA | Main i SHA | Classificació |
| --- | --- | --- | --- |
| Creació d'intent de curs | `codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php` `81b6a19ce97c2f03a161fc4fe894abb2c1cc044b` | `web/SifRedsysCourseIntentClient.php` `5d448ab6b97cc2a29b5bbb4fba683176072099b6` | **Adaptat**; no retornar a l'origen |
| Callback antic curs | `codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php` `ac472b2073243441d1a74fcc7b7eb26e115da42d`; `original/web/realitzaPagamentAutomatic.php` `16400aaf2cd450391629a27af55cbbd1011a5bed` | `web/realitzaPagamentAutomatic.php` `25dec43354acb7d369650c93e8800129b2ee87d4` | **Adaptat amb tall/drenatge legacy condicionat**; original substituït com a autoritat SIF però no afirmar tall productiu activat |
| Retorn navegador TPV | `codi-drive/pay-prisma-cat-canvis-verifactu/respostaOkPagamentAutomatic.php` `237cfb477a7f474595111d7b8057dba76a44daf4` | `web/respostaOkPagamentAutomatic.php` `cceb8dc3f434d7c5797298f16b5252b76f3fe74f` | **Adaptat**; el retorn OK no prova liquidació |
| Receptor de confiança PAY/SIF | Sense homòleg verificat/promocionable a `original/` o `codi-drive/` | `sif/public/api/redsys/callback.php` i serveis indicats | **Ja consolidat**, no copiar callback fiscal antic |

**Pendent de determinar en entorn, no pendent de copiar:** configuració efectiva de claus/terminal, drenatge V1, vigència dels flags de tall WEB, conciliació del banc i qualsevol egress de canals associats. Les diferències de fitxers legacy no impliquen errors del main. `original/` i `codi-drive/` no s'han modificat.

## Proves reexecutades ara (NO heretades)

**PHP CLI 8.4.24**, `PDO` i `OpenSSL` disponibles, **sense `pdo_mysql`**. Set fitxers obtinguts individualment de `main@f6bb6fc`, copiats literalment a un directori temporal i contrastats 7/7 amb `git hash-object`; `php -l` **7/7 PASS**. Runners originals sense alterar:

- `php sif/tests/run-uc051-generic-intent-source-no-db.php` — **10/10 PASS** (9 variants + ordre d'invocació del guard en l'endpoint original).
- `php sif/tests/run-uc051-canonical-review-replay-no-db.php` — **15/15 PASS** (PDO/journal/incident simulats; replays exactes, reparació, conflictes i errors tancats).
- Comprovació estàtica directa a GitHub de `sif/config/pay-domain-deployment.json` — **4/4** rutes requerides presents i declarades, llista SIF sense duplicats. No és un `php` del contracte ni un build físic.

**TOTAL reexecutat en PHP:** **25/25 PASS, 0 FAIL**. [Evidència JSON d'aquest tall](evidencia-php-postmerge-f6bb6fc-2026-10-18.json). **No comptar com a reexecutats** els 120/120 PASS de vuit runners del 17/10/2026, conservats a [evidència històrica](evidencia-php-8-runners-2026-10-17.json). La comparació d'arbre entre el merge #968 i `main@f6bb6fc` mostra només canvis documentals UC-051, cap canvi del codi d'entrada; la reconsulta fins `b1b9acfa` només ha mogut altres UC.

**NO EXECUTAT expressament:** launcher complet 9/9 incloent UC-063; runner MySQL potencialment destructiu, InnoDB amb dues connexions, replay real/HTTP Redsys sandbox, banc, fraccionaments, factura prèvia, processament downstream, outbox SMTP, PDF/QR, AEAT, CI verda, build físic PAY `--require-complete`, permisos i PRE/PROD. No hi ha evidència de FAIL funcional nou, ni es transforma un NO EXECUTAT en PASS.

## Propietat, promoció i conclusió del lot

- **#968 MERGED** (`bdc13ab8cb4e44711b4cda63e5d4a1a9d74cb653`): receptor, servei de quarantena, validador i manifest. **#1057 MERGED** (`7c26dde0f0887350b9d6a53cdb06354c2c826316`): guard genèric. **#1148 MERGED** (`055e37d75ff5981290f998a5560f0a9eaeb0a670`): dossier postmerge.
- **#917 CLOSED sense merge**: font històrica conservada amb advertència `SUPERADA PER` als dossiers. **#976 OPEN/DRAFT**, propietari de GRUP/PAY compartit; cap codi seu addicional portat en aquesta auditoria. La paritat del manifest no acredita la resta de #976.
- **Aquest lot no detecta cap fitxer executable UC-051 absent de main que sigui segur de promocionar**. Per això no s'ha creat un segon servei/worker/callback ni s'ha reescrit cap component que ja porta un altre front. La feina nova és revalidació PHP byte-exacte i evidència documental d'estat/postmerge.
- **Segueix #1085 com a tasca operativa diferida**. No hi ha autorització de merge, migració, flags, FTP, desplegament, prova MySQL operativa ni liquidació/devolució manual. **IMPLEMENTAT EN CODI CANÒNIC ≠ VERIFICAT/DESPLEGAT; NO-GO PRE/PROD**.

**Precedència:** completa sense substituir [l'estat postmerge de #1148](2026-10-18-estat-postmerge-main.md). Les descripcions prèvies que situaven #968 només en branca queden **SUPERADES PER** la integració #968 i el dossier postmerge; els resultats anteriors es conserven com a històric, no esborren les decisions ni la procedència.
