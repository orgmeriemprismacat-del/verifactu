# PAY-DEV · 409 a confirmarFacturacioPack / UC-088 (16/11/2026)

## Evidència comunicada

- POST a `/confirmarFacturacioPack/` per `IDPAG=2000066`, total que mostra WEB: 135,00 €, pagat segons formulari: 0,00 €.
- PAY: `Recipient checkout denied: RuntimeException`; SIF: `RECIPIENT_CHECKOUT_API_FAIL action=scope http=409`.
- No consta cap intent Redsys creat per aquesta petició. No inferir la inexistència d'altres intents a SIF ni que el saldo WEB sigui el saldo fiscal.
- El branch UC-088 usa `pagina_confirmar_facturacio_receptor.php` i el POST autenticat `/api/redsys/recipient-scope.php`. La petició d'scope només envia `source_type=PACK` i `idpag`; no hi intervé el nom, NIF o import del navegador.
- El codi original convertia qualsevol `SifException::conflict` del scope en `CHECKOUT_REVIEW_REQUIRED` i ometia el motiu del log: `action=scope http=409` no identifica quina invariant ha fallat.

## Reparació estrictament diagnòstica

El logger privat de `RecipientScopedCheckoutEndpoint` afegeix un codi controlat `reason`, `source` i `idpag` al mateix error; manté **la resposta HTTP 409, el JSON públic genèric, el bloqueig d'operació, el SIF, l'AEAT i Redsys inalterats**. No escriu els missatges originals, NIF, titular, cookie, token, snapshot o SQL; causes noves desconegudes reben `OTHER_<sha256 truncat>`.

Amb el codi publicat a PAY-DEV, reproduir **només la confirmació del formulari**, sense forçar un nou pagament, i llegir el log privat:
```text
RECIPIENT_CHECKOUT_API_FAIL action=scope http=409 reason=<CODI> source=PACK idpag=2000066
```

Exemples de classificació:
- `PACK_SNAPSHOT_INCOMPLETE` / `PACK_SNAPSHOT_AMOUNTS`: manca un marcador acceptat o no quadren preu, descompte i total en les inscripcions WEB.
- `COMMERCIAL_OPERATION_CHANGED` / `COMMERCIAL_LINE_CHANGED`: operació o línies SIF congelades diferents de la font WEB actual.
- `BANK_INTENT_UNRESOLVED` / `BANK_EVIDENCE_ORPHAN`: evidència bancària no tancada o desconnectada; exigeix conciliació, no reset.
- `UC130_OWNS_ENROLLMENT`: la matrícula té un propietari comercial UC-130 que no pot cobrar-se amb el circuit legacy.
- `FEATURE_DISABLED`: el flag UC-088 no concorda amb el circuit PAY.
- `OTHER_...`: causa no classificada; investigar sota reserva sense habilitar bypass.

## Consultes de només lectura

Executar en les BDs DEV autoritzades. No enganxar les columnes personals ni snapshots íntegres en un issue o un xat.

```sql
-- WEB-DEV: comprovar la família acadèmica i els marcadors acceptats.
SELECT ID, TIPUS_INSC, `INSC CURS`, A_PAGAR, PAGAMENT,
       OBSERVACIONS LIKE '%PACK|%' AS pack_id_present,
       OBSERVACIONS LIKE '%PACK_ORDINAL|%' AS pack_ordinal_present,
       OBSERVACIONS LIKE '%PACK_BASE|%' AS pack_base_present,
       OBSERVACIONS LIKE '%PACK_DISCOUNT|%' AS pack_discount_present,
       OBSERVACIONS LIKE '%PACK_DISCOUNT_PCT|%' AS pack_discount_pct_present,
       OBSERVACIONS LIKE '%PACK_TOTAL|%' AS pack_total_present
FROM web_dev.inscripcions
WHERE IDPAG = 2000066
ORDER BY ID;

-- SIF-DEV: operació i estat comercial immutable.
SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, STATUS, CLASSIFICATION,
       NET_AMOUNT
FROM sif_dev.commercial_operation
WHERE SOURCE_TYPE = 'PACK_PAYMENT'
  AND SOURCE_ID LIKE 'IDPAG:2000066|PACK:%';

-- SIF-DEV: historial bancari del mateix IDPAG (no equival a pagat).
SELECT i.DS_ORDER, i.SOURCE_TYPE, i.STATUS AS intent_status,
       i.EXPECTED_AMOUNT, n.STATUS AS notification_status,
       n.RESPONSE_CODE, n.SIGNATURE_VALID,
       q.STATUS AS queue_status
FROM sif_dev.redsys_payment_intent i
LEFT JOIN sif_dev.redsys_notifications n
  ON BINARY n.DS_ORDER = BINARY i.DS_ORDER
LEFT JOIN sif_dev.redsys_callback_queue q
  ON q.UUID_INTENT = i.UUID_INTENT
WHERE i.IDPAG = 2000066
ORDER BY i.DS_ORDER;
```

Comprovar `commercial_operation_line` i `payment_transaction` només si el codi del log ho exigeix. En cas de `BANK_INTENT_UNRESOLVED`, validar idempotència, callback signat, cua i `payment_allocation` abans de decidir cap reintent. No eliminar ni modificar `redsys_payment_intent`, notificacions, `payment_transaction`, factures, fons, moviments o cues, i no crear un segon `DS_ORDER` a partir de `importPagat=0`.

## Estats i dependències

**DOCUMENTAT / CODI EN BRANCA.** Prova pura `sif/tests/run-uc088-recipient-scope-diagnostics-no-db.php` preparada; PHP natiu, MySQL 8, HTTP PAY-DEV, OTP, Redsys, worker i FTP encara no verificats en aquesta incidència. No consta correcció funcional de l'operació ni desplegament. La reparació final dependrà del `reason` real.

Decisions vigents: `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01` i `DEC-PAY-SUPORT-I-CONTINUITAT-2026-11-15-01`. No és una decisió nova ni substitueix la custòdia de `DEC-FRAC`.


## 16/11/2026, 13:53 · causa del 409 identificada: API SIF sense bootstrap privat

**Evidència posterior a PR #1844:** `RECIPIENT_CHECKOUT_API_FAIL action=scope http=409 reason=FEATURE_DISABLED source=- idpag=-`. El `source=- idpag=-` és esperable: el guard s'executava **abans** de validar/autenticar i descodificar el JSON d'entrada; no indica pèrdua d'identitat de matrícula.

La responsable confirma `SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=1` als fitxers de runtime privats WEB/PAY/SIF. El defecte és de **seqüència de càrrega** en l'endpoint SIF independent de `pay-web.php`:
- `sif/public/api/redsys/recipient-scope.php` només carrega `src/autoload.php` i crida `RecipientScopedCheckoutEndpoint::run('scope')`.
- L'endpoint cridava `RecipientScopedPaymentRuntimePolicy::assertEnabled()` (que fa `getenv`) **abans** de `require config/sif.php`. Aquest config és qui carrega `config/load-runtime-secrets.php` i importa `private/config/runtime-secrets.ini` amb `putenv`.
- El front PAY-DEV passa abans per `pay-web.php`, que **sí** fa el bootstrap privat. Per això WEB/PAY pot tenir el flag efectiu i l'API SIF directa retornar `FEATURE_DISABLED` tot i disposar de la configuració privada correcta.

**Fix estrictament d'inicialització:** executar `require_once dirname(__DIR__, 2) . '/config/load-runtime-secrets.php'` dins del `try` de `RecipientScopedCheckoutEndpoint::run()` **abans** del guard de UC-088, reutilitzant l'únic carregador privat existent. El guard continua **abans de PDO, autenticació HMAC/nonce, lectura comercial, staging i qualsevol intent Redsys**. El carregador no dona per activat cap flag absent, rebutja configuracions privades ambigües i no consulta la BD.

**Regressió sense BD:** `sif/tests/run-uc088-recipient-runtime-bootstrap-no-db.php` comprova per font la seqüència carregador → guard → config → PDO i executa el loader real amb un INI **sintètic temporal**, verificant activació DEV i bloqueig quan flag=0 o entorn PRE/PROD. Prova afegida al workflow UC-088.

**Dades econòmiques comprovades per la responsable:** `IDPAG=2000066` correspon a dos `TIPUS_INSC=P` elegibles, `PACK=10018`, ordinals 1/2; totals 90+45=135 EUR, bases 90+90=180, descompte 45. WEB afirma pagat 0. Consultes read-only a SIF: notificacions Redsys, pagaments, relacions de factures, línies fiscals i operacions IDPAG, totes 0; cap intent `redsys_payment_intent` per IDPAG; cap membre UC130 actiu. Aquestes evidències no acrediten encara una preview E2E correcta; el SIF pot fer staging comercial en la preview, però no inicia un càrrec bancari.

### Publicació i acceptació acotades a PAY-DEV

1. Publicar **només** `sif/src/Http/RecipientScopedCheckoutEndpoint.php` a `/furanet/sites/pay-dev.prisma.cat/web/htdocs/src/Http/RecipientScopedCheckoutEndpoint.php`; no desplegar cap PHP a WEB ni modificar secret o flag existents. Confirmar que `htdocs/config/load-runtime-secrets.php` existeix i que `htdocs/private/config/runtime-secrets.ini` es resol al runtime SIF. No pujar secrets a Git ni a public.
2. Fer `php -l` del nou PHP, executar el test no-DB en un checkout autoritzat i confirmar que el fitxer publicat té el mateix hash que el versionat. Si OPcache serveix fitxer antic, aplicar el procés controlat de refresh a DEV.
3. Repetir **una sola vegada** la confirmació del PACK, sense arribar a la targeta ni generar un `DS_ORDER`. Esperat: la preview retorna saldo SIF (HTTP 200) o un nou `reason` precís diferent de `FEATURE_DISABLED`; només HTTP 200 + conciliació acredita la reparació del 409.
4. Si persisteix `FEATURE_DISABLED`, verificar **a la petició API SIF efectiva** (no al navegador o `pay-web.php`) que el carregador resol l'INI correcte i que `SIF_ENV=development` i el flag=1. No imprimir el contingut de secrets en cap log/HTML. Un flag absent continua bloquejant.
5. PRE/PROD, Redsys, worker, factures, AEAT i qualsevol actualització de BD manual segueixen **NO-GO**. Cap bypass d'autorització ni de conciliació. L'objectiu és recuperar la preview autoritzada, no forçar un cobrament.

**Estats a data de la correcció:** CAUSA IDENTIFICADA per codi + log; IMPLEMENTAT en branca; PROVA no-DB afegida, execució/acceptació natives i HTTP segons evidència efectiva; no s'afirma cap desplegament FTP. Aquesta reparació implementa la decisió UC-088 ja aprovada; no canvia regles fiscals ni l'abast del feature flag.
