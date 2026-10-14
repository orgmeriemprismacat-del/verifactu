# Conciliació segura de callbacks Redsys legacy — WEB/PAY/SIF

Data de revisió: **2026-10-14**. Àmbit: primera prioritat WEB–PAY–SIF (GRUP, CURS, REGAL; TALLER té custòdia V1 pròpia). **No és una autorització de desplegament.**

**Ampliació SIF:** `sif/public/api/redsys/callback.php` verifica la MAC abans d'escriure a la nova taula `redsys_signed_callback_evidence` (migració `2026_10_14_000001`). Aquest registre append-only confirma el rebut abans de la transacció de negoci i conserva també ordres sense intent SIF, intents contradictoris i imports incompatibles. Només la verificació amb clau actual pot entrar al circuit d'intent canònic; una signatura V1 verificada exclusivament amb la clau retirada queda a `REVIEW_REQUIRED`, sense worker, factura ni pagament. El reintent després del commit reutilitza la prova única `DS_ORDER + SHA256(paràmetres signats)`.

**GRUP V1:** es conserva el receptor específic de `main` (`GroupLegacyCallbackVerifier` i `GroupLegacyReviewInbox`), amb el seu secret històric i directori privat `SIF_GROUP_LEGACY_REVIEW_DIR`. Les notificacions no autoritzen cap cobrament ni alta fiscal. PACK no s'ha d'assimilar automàticament a GRUP: inventariar els seus DS_ORDER i el receptor real, sense confiar en `GET.tipusInsc`. L'inspector SIF accepta el format privat `GRUP_REDSYS_V1_REVIEW/1` per a una comparació de només lectura, i imposa `REVIEW_BANK_CONFIRMATION_REQUIRED`: la clau històrica va aparèixer al codi i una MAC vàlida NO acredita per si sola la liquidació bancària.


## Defecte que substitueix aquest circuit

`web/realitzaPagamentGrupAutomatic.php` calculava la MAC de Redsys però **no la comparava** amb la signatura rebuda. Executava correus, insercions a `factures` i canvis a `inscripcions.PAGAMENT` utilitzant `idPag`, `dni`, `order` i `import` sense vincle fiscal immutable. La numeració de factura `MAX + 1` i les actualitzacions des de diverses connexions tampoc protegien concurrència o replay.

CURS/REGAL ja comparaven signatures, però les entrades legacy mantenien insercions a l'esquema antic, sense ser la font fiscal central. TALLER ja disposa de `TallerLegacyCallbackVerifier` i `TallerLegacyReviewInbox` (proves i política independents). En aquesta PR es corregeix també el rebuig d'un banc signat quan el GET `order`/`import` està alterat: ara es conserva l'import signat i s'anota la discrepància, sense efectes econòmics.

## Decisió tècnica aplicada

- **Cap nova ordre Redsys** es pot generar per les pàgines legacy de GRUP, CURS i REGAL. Les noves compres han d'utilitzar la confirmació fiscal i els intents SIF, amb callback `/api/redsys/callback.php` del PAY corresponent.
- Els endpoints `realitzaPagamentGrupAutomatic.php`, `realitzaPagamentAutomatic.php` i `realitzaPagamentRegalAutomatic.php` es mantenen per rebre notificacions de comandes **ja iniciades**. No retornen 410 a un POST signat pel fet d'haver-se confirmat el drenatge; una resposta 410 perdia l'evidència d'un cobrament tardà.
- Els receptors CURS/REGAL admeten signatures V1 i V2; el receptor GRUP històric específic només V1. Les signatures es verifiquen abans de cap efecte de negoci. Es comproven `DS_ORDER`, MAC en comparació constant, comerç, terminal, moneda, tipus de transacció, resposta i import en cèntims exactes. La clau històrica V1 es configura únicament com a secret de l'entorn (`REDSYS_LEGACY_MERCHANT_KEY`), mai al codi.
- Si una URL antiga conté `idPag`, `order`, `import` o `tipusInsc` alterats, **l'evidència signada es conserva** (GRUP V1: camps de consulta no fiables; CURS/REGAL: `legacy_query_mismatches`); aquestes variables no decideixen el pagador ni l'import a comptabilitzar.
- La custòdia CURS/REGAL utilitza `canal + DS_ORDER + SHA256(paràmetres signats)`; GRUP V1 manté un nom equivalent propi del seu receptor; publicació atòmica via fitxer temporal i hard link, `0600`, directori privat `0700`. Un replay idèntic confirma la mateixa evidència, no genera factura ni pagament. Diversos missatges signats diferents del mateix ordre es conserven per a revisió.
- La caducitat i revocació de l'enllaç **aturen nous intents i liquidacions automàtiques**; no justifiquen descartar una notificació ja signada pel banc. Un callback tardà/cancel·lat/revocat queda en **REVIEW_REQUIRED**. Tampoc s'han de reactivar les inscripcions per la sola recepció.
- Els callbacks legacy no fan servir `WEB_DB_NAME`, `web.fact_rels`, `gestio.factures` ni cap connexió de dades. WEB separat és comercial/acadèmic; **SIF.factura, SIF.fact_rels, SIF.payment_transaction i SIF.payment_allocation són l'autoritat fiscal/econòmica**. No es crea cap registre redundant a WEB ni es torna a emetre una factura històrica.

## Conciliació TPV de rebuts signats sense intent

El servei `TpvReconciliationService` ara consulta la taula `redsys_signed_callback_evidence` si manca `redsys_notifications` per al mateix `DS_ORDER`. Si només hi ha rebuts signats compatibles, genera un item `PENDING / SIGNED_CALLBACK_AWAITING_BANK_CONFIRMATION` i l'acció `REVIEW_BANK_AND_LEGACY_SCOPE`. Si hi ha respostes/imports contradictoris o un cobrament SIF existent sense notificació canònica, genera `CONFLICT`. **No converteix mai la signatura en un assentament, factura o assignació.** La comprovació independent de l'adquirent, l'atribució del pagador i les factures històriques continuen sent passos administratius necessaris.

## Barrera definitiva abans de liquidar: concurrència i revocació

El receptor SIF i `RedsysCallbackWorker` comparteixen `RedsysOrderCriticalSection` (MySQL `GET_LOCK/RELEASE_LOCK`) pel mateix `DS_ORDER`. Això impedeix que l'ingrés d'una segona evidència signada s'intercali entre la comprovació del worker i els seus efectes econòmics. Amb el lock pres, `assertWorkerMaySettle` exigeix **una sola** evidència signada compatible amb la notificació validada: import, resposta i hash exacte, sense estat `REVIEW_REQUIRED`. Si apareixen dues respostes o hashes per un ordre, el worker no factura ni registra un nou pagament: obre incidència. Les ordres de cua anteriors a la migració (sense filera al nou journal) conserven compatibilitat i han de validar-se igualment amb `redsys_notifications`.

Si un intent ja és `CANCELLED`, `REVIEW` o té una fila a `redsys_payment_intent_revocation`, el worker no pot liquidar encara que el callback hagués quedat en cua. La font `PaymentLinkSourceBlockService` ja rebutja la cancel·lació quan existeix una notificació/charge; aquest guard és una segona capa per estats discrepants. **Caducitat:** es valida en la recepció inicial del callback canònic; no cal anul·lar una autorització bancària legítima només perquè el worker s'executi després de l'expiració temporal de l'intent. Tot rebut signat tardà es conserva per conciliació.

Les MAC Redsys es comparen com a bytes binaris amb Base64/Base64URL estrictes. La representació textual o l'absència de padding no canvia l'autenticitat del mateix MAC.

**Límit conscient:** si una resposta contradictòria arriba després d'una factura/pagament ja confirmats, no es desfà ni es duplica automàticament l'operació; es preserva el nou rebut i es deriva a revisió bancària i comptable. El bloqueig és per concurrència actual, no una prova de liquidació real de l'adquirent.

## Replays equivalents i conciliació sense falsos positius

Una MAC autenticada es conserva en representació Base64URL canònica, tant a SIF com als receptors legacy CURS/REGAL/GRUP V1. Els paràmetres Redsys **signats** originals no es modifiquen. Canvis de padding o representació Base64 no generen un segon rebut ni una col·lisió falsa; un hash diferent dels paràmetres signats continua generant evidència distinta.

El reconciliador TPV ja no es limita a comparar l'única fila canònica `redsys_notifications` amb el cobrament. Si existeix evidència a `redsys_signed_callback_evidence`, verifica que n'hi hagi una sola i que import, resposta autoritzada, hash, estat i notificació coincideixin. Si una denegació o notificació contradictòria arriba **després** del registre original, el resultat és `CONFLICT / SIGNED_EVIDENCE_DISAGREES_WITH_CANONICAL_NOTIFICATION`, mai un nou `MATCHED` automàtic. Això no desfà cap factura ni cobrament existent: exigeix revisió de l'adquirent i conciliació financera.

## Configuració i permisos

Al procés PHP que serveix els callbacks antics, establir **fora de la carpeta pública**:

```ini
SIF_REDSYS_LEGACY_REVIEW_DIR="/ruta/absoluta/htdocs/private/legacy-redsys-receipts"
SIF_GROUP_LEGACY_REVIEW_DIR="/ruta/absoluta/htdocs/private/group-v1-receipts"
SIF_GROUP_LEGACY_REDSYS_KEY="<secret històric GRUP V1, segregat>"
SIF_GROUP_LEGACY_REDSYS_MERCHANT_CODE="<comerç històric>"
SIF_GROUP_LEGACY_REDSYS_TERMINAL="<terminal històric>"
REDSYS_MERCHANT_KEY="<secret Redsys actual>"
REDSYS_LEGACY_MERCHANT_KEY="<només si hi ha comandes V1 amb clau anterior>"
REDSYS_MERCHANT_CODE="<identificador del comerç>"
REDSYS_TERMINAL="1"
```

Crear el directori prèviament, propietat de l'usuari PHP i amb mode `0700`. No incloure les claus, rebuts signats, logs ni còpies del directori dins el paquet FTP públic o a Git. El host no ha de publicar-lo per HTTP. Si falla la verificació, resposta HTTP **403**; si falla la persistència privada, **503** perquè el banc pugui reintentar; el **200** només acredita custòdia durable, no cobrament assignat. Verificar que els notificadors Redsys històrics apunten a l'endpoint correcte durant el drenatge.

## Conciliació d'una ordre antiga

`sif/scripts/inspect-legacy-redsys-receipts.php` és un inspector CLI **només SELECT**, amb `SIF_DB_DSN` i accés al directori de rebuts privat. Si WEB i SIF estan en servidors/ubicacions de fitxers diferents, traslladar-hi una còpia custodiada per un canal administratiu privat, preservant-la íntegra. No publicitar aquest fitxer.

L'inspector recalcula la MAC amb una clau configurada, contrasta `DS_ORDER` i import amb `redsys_notifications`, `payment_transaction`, `payment_allocation` i `fact_rels` de SIF i retorna `MATCHED_EXISTING_PAYMENT_AND_ALLOCATION`, `REVIEW_*` o `CONFLICT_*`. **No registra, no factura, no rectifica i no assigna fons.** És obligatori revisar també l'evidència històrica a `gestio_dev`/antic `gestio` (segons entorn) quan SIF no tingui la vinculació. No substituir automàticament `gestio` per `web_dev` o `web_pre`: són esquemes diferents.

Si ja hi ha una factura o un pagament per `DS_ORDER`, mantenir el vincle i comparar imports i assignacions. Si no existeix una vinculació indubtable entre ordre, pagador, deute i factura històrica, obrir revisió financera; **NO crear per aproximació** `redsys_payment_intent`, `factura` o `payment_transaction`. Utilitzar després el circuit de conciliació autoritzat del SIF amb idempotència i prova de l'estat fiscal original. Una notificació antiga d'un intent caducat/revocat mai autoritza crear un segon enllaç ni una factura nova.

## Matriu d'acceptació pendent de proves en servidor

| Cas | Resultat obligatori |
| --- | --- |
| Signatura incorrecta / V1-V2 no suportada | Rebuig abans de correu/SQL; 403 |
| Comerç, terminal, moneda, tipus de transacció incorrectes | Rebuig; 403 |
| Import o ordre alterat a GET, notificació signada correcta | Evidència custodiada amb incidència; sense facturar/cobrar |
| Signed `DS_ORDER` desconegut o antic | Custòdia; classificació REVIEW_REQUIRED; no efecte WEB |
| Replay del mateix POST | Mateix rebut; ni segon pagament ni segona factura |
| Dues notificacions signades contradictòries del mateix ordre | Custòdia de totes; classificació CONFLICT; sense autorització |
| Concurrència de dos processos amb mateix POST | Publicació atòmica única, ACK idempotent |
| Revocació, caducitat o baixa de curs | Evidència custodiada; cap reactivació ni liquidació automàtica |
| Crash després de publicar el rebut però abans del 200 | Retry posterior detecta evidència completa; no duplica |
| SIF ja té CHARGE confirmat i `payment_allocation` coherent | Inspector = MATCHED; cap nova escriptura |
| SIF té factura sense pagament o ordre sense intenció canònica | REVIEW; inspecció en GESTIO/SIF sense inventar correspondències |
| WEB separada, `web.fact_rels` migrada | Sense dependència de taula fiscal a WEB; només SIF és l'autoritat |

Proves de codi: `php web/tests/legacy_redsys_callback_contract_test.php` i `php -l` dels endpoints/classes nous. Posteriorment verificar navegació, PHP, MySQL, dues notificacions concurrents, devolució/revocació i caiguda post-commit a DEV/PRE després del desplegament FTP. **No declarar GO sense aquesta evidència.**

## Estat documental

Aquest fitxer **substitueix només la conducta insegura del callback legacy**, no aprova exclusions comercials de PACK/GRUP ni elimina les fitxes antigues. Les referències d'antigues ordres, factures i casos PACK/GRUP s'han de conservar amb anotació **SUPERADA PER: custòdia i conciliació legacy WEB–PAY–SIF (2026-10-14)** quan descriguin emissió directa des del callback. Els circuits econòmics no coberts continuen sent decisió/implementació/prova pendent, no es consideren automàticament resolts.
