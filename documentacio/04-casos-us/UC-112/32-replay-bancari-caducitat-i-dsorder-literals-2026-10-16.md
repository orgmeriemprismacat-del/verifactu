# UC-112/32 · Recuperació segura: replay, venciment explícit i DS_ORDER literal

**Tall de revalidació:** main `8de7182483d30fae0b4a469e4826575542841a6d` (16/10/2026), després del merge #860. Els fitxers de producció UC-112 rellevants continuen amb els blobs antics de main; el codi nou està **EN BRANQUES PROPIETÀRIES, NO INTEGRAT A MAIN**. No s'ha fet merge, FTP, desplegament, execució de migracions, activació de flags, operació bancària ni facturació.

## Decisió vigent i límits de negoci

[DEC-UC112-RENEWAL-2026-10-16-01](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md): un nou intent requereix evidència bancària positiva de tancament definitiu i **absència de cobrament** de l'ordre anterior. No n'hi ha prou amb el callback absent, el TTL acabat o un KO del navegador. La matrícula de DEC-UC106 persisteix sense pagament i **UC-115 segueix PAUSADA** per a reserva universal de places. Es preserven DEC-FRAC, snapshots fiscals immutables i la separació de cobrament, factura, matrícula, documents i notificacions. No s'aprova emissió fiscal multireceptor, escolar ni una reoferta automàtica amb termes diferents.

## Recorregut i code owners: implementació efectiva

**Recorregut verificat de codi:** WEB/conducte autenticat → PAY SIF `course-intent.php`, `group-intent.php` o `intents/create.php` → stager i operació comercial congelada → `redsys_payment_intent` (import, termini, receptor/instant, DS_ORDER, snapshot) → Redsys signat/journal → notificació/cua/worker → liquidació fiscal i econòmica → consulta de status i sortides (PDF/outbox). Una intenció caducada sense notificació és REVIEW; no obre un segon càrrec per si sola. La retirada administrativa CLI només s'aplica amb evidència externa final impagada, locks i transacció; després cal passar pel creador habitual i revalidar tot el contracte.

| Contracte | Main al tall | Implementació publicada / propietari |
| --- | --- | --- |
| Relectura immutable pre-retirada, 5 termes | Absent de la relectura antiga | #976 `VerifiedIntentRetirementService.php@698585c38ab158ac98e9f1f7cb609c59b2ae238a`; rebutja deriva de `SNAPSHOT_JSON`, `EXPECTED_AMOUNT`, `CURRENCY`, `TERMINAL` i `EXPIRES_AT` |
| Replay d'una retirada quan arriba evidència bancària tardana | Comprovació del journal posterior al ram de replay; accepta indegudament reús anterior | #976 mateix blob. Consulta journal signat, notificacions, `payment_transaction`, claims i cua **abans de retornar reús**. Valida igualment tots els camps d'identitat del ledger |
| Reús GRUP | Sense filtratge de retirades verificades, format de data/ordre lax en registres antics | #976 creador `RedsysGroupPaymentIntentService.php@6cf9ef904872ebe141eead5340bf7cbee13e54c0`; conserva hook opt-in de retirada, UTC només amb `NULL` històric i DS_ORDER bancari literal 4–12 |
| Reús PACK fraccionat | SELECT pendent directe sense filtre de retirada | #856 `RedsysPackPaymentIntentService.php@032574ecf55c74b2710b76d1ba38ab136421bcb4`; filtra retirada amb IDPAG i `FOR UPDATE`, UTC explícit i DS_ORDER literal |
| Reús genèric | `trim` sobre EXPIRES_AT existent feia equivalents buit i NULL | #852 `RedsysPaymentIntentService.php@dc3de2f4a4bc32c457e48853860bb92fe2bcb3d5`; només un SQL `NULL` històric queda exempt de TTL de reús |
| Package PAY amb motor/dues CLI/migració preparada | Manifest amb 857 `sifFiles`, falten vuit paths de retirada | #976 manifest amb 879 paths i les vuit dependències. **Empaquetar DDL no l'executa** |
| Consulta status identitat/notification | Journal/TTL ja a main; identitat de notificació té front separat | #1019 és l'únic owner del DS_ORDER/IDPAG literal a consulta status; no s'ha creat una versió competidora |
| Notificacions, PDF i fiscalitat posterior | Productor GRUP #862 i bridge #962 integrats; consumer SMTP complet no acreditat | #1017 consumer GRUP apilat sobre #902; no és un bloqueig per tornar a implementar UC-112 dins del worker |

No es copia `original/`, ni `codi-drive/` ni vies fiscals antigues. Les PR #852 (escola F-03) i #856 (F-01 plural) no han de fusionar-se en bloc com a «UC-112 completa»: contenen més decisions i proves pendents. #976 és una candidata ampla i desfasada respecte de main; necessita reconciliació controlada dels seus serveis/manifest sense perdre el codi recent ni els altres fronts.

## Errors, recuperació i invariants de prova

- Reús amb `PENDING` caducat, termini en blanc/padded/absent, ordre bancària invàlida, snapshot canviat o destinatari/import divergent: **409 i cap nou checkout**. Una data SQL `NULL` continua sent la compatibilitat històrica només on s'ha aprovat.
- Callback tardà signat després de CANCELLED, notificació contradictòria, claim extern, cua o moviment econòmic: **reconciliació humana / REVIEW**, no un replay de retirada que presenti l'ordre com a impagada segura.
- Replay amb `DS_ORDER`, UUID_OPERATION, IDPAG, SOURCE_TYPE/SOURCE_ID o digest de snapshot diferents: **409**, sense tocar cobrament, factura, matrícula, descompte, cap registre AEAT o outbox. Replay exactament equivalent i sense nova evidència: idempotent.
- Fraccions GRUP/PACK conserven cobertures F1 i assignacions històriques; no emetre ni repetir `CHARGE` per provar una retirada.

## Proves realment executades en aquesta continuació

**PHP CLI local 8.4.24:** 214 execucions **PASS / 0 FAIL** de quatre extractes de mètodes/fragments rellegits del codi de les branques: 30 casos del predicat genèric de caducitat (3 zones), 60 de GRUP/PACK (3 zones), 64 del ram de replay amb PDO fals (4 canals) i 60 de `DS_ORDER` literal (2 canals, 3 zones). Els quatre scripts passen `php -l`. **Aquests resultats NO acrediten les classes completes**, les dades MySQL ni que s'hagin executat les suites originals; les repeticions per zones no són nous requisits.

**Proves versionades però encara NO EXECUTADES sobre les classes completes:** 34 mètodes CURS/USOC i 29 GRUP/PACK de retirada, 10 de reús GRUP, 11 de reús PACK i runner genèric de 30 casos. Les classes/test files són exactes als blobs esmentats a [evidència JSON](../../05-proves-i-evidencies/UC-112/2026-10-16-replay-null-bankorder-offline.json).

**GitHub CI:** [run 38971841103](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38971841103) i [38972607081](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38972607081), jobs `failure` amb `steps=null`/logs absents. Estat **CI_BLOCKED / execució PHP no acreditada**; no FAIL de comportament acreditat.

**Ajornades expressament a fase de proves:** MySQL8/dues transaccions, sessió i grants, migració preparada sense aplicar, evidència bancària real, CLI `--apply`, HMAC/HTTP i callback Redsys real o sandbox, worker/postcommit, integritat de factura i assignacions, canvis de preu/receptor, correus SMTP, PDF/QR/AEAT i verificació DEV/PRE. Proves d'entorn no són un motiu per no versionar el codi ara.

**Estat:** DOCUMENTAT i CODI IMPLEMENTAT en branques propietàries; la integració canònica a main i la qualificació d'entorn **NO** estan completades. No declarar UC-112 acabada ni desplegada a partir d'aquests extractes.


## Verificació amb el main posterior al lot (16/10/2026)

**Main reconsultat** `f5adf29c7ba5ca2d3a0beacd797b966ae80b827c`. Han canviat el worker/classificador/queue de UC-003/052, però els blobs del motor de retirada, creador GRUP/PACK i genèric segueixen sense els enduriments nous; no declarar-los integrats. El nou `pay-domain-deployment.json` main (blob `02210f2c193f8c5b01c25821233b65c373288302`, **862 sifFiles**) encara omet les vuit peces UC-112. El manifest del propietari #976 conserva 879 paths i els vuit UC-112, però li manquen **dos scripts que sí declara el main**: `scripts/inspect-redsys-callback-queue.php` (no existeix a la branca antiga) i `scripts/verify-redsys-callback-queue-health.php` (existeix amb blob `406dcb8356e207b9b6932a3b4ab6c8b5dfb6d6d1`, diferent del main `54eed805c12b96a0ea3f6350096c9a80ded28aee`). **No promocionar una simple entrada de manifest sense el runtime i proves del front UC-003/052**. Aquestes dues dependències es documenten per a la reconciliació del paquet; no es crea una implementació competidora. El lector UC-112 continua exigint job real `PROCESSED` amb UUID_PAYMENT i UUID_FACTURA, coherent amb el classificador main, però no hi ha E2E provada.

**Estat d'UC-112:** correccions de codi preparades a #976/#856/#852 i contractes estàtics 19/19 en composició; encara manca integració autoritzada i verificació real. Cap merge, package build, FTP, DDL, flags ni deploy executats.
