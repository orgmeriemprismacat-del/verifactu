# UC-112/56 · Reús directe CURS/USOC amb custòdia bancària · 19/10/2026

**Àmbit:** defecte de la UC-112/55, resolt com a candidat **dins el front propietari [#1098](https://github.com/orgmeriemprismacat-del/verifactu/pull/1098)**, sense implementació competidora a #1096 i **sense merge a main**. Codi nou revisat a partir de `main@2e896a69ed75921cf65d157b1264f8590341eec5` i del servei CURS de la branca #1098 (HEAD base `60f961d057124579574c72e267450fd81bf35636`).

## Defecte i recorregut

`RedsysCoursePaymentIntentService::existingIntentResult()` (CURS) i `reuseUsocIntent()` (USOC_ALUMNE) podien retornar `idempotency_reused=true` després de comprovar només la notificació legacy. Això no cobreix la seqüència journal signat -> notificació -> cua i pagament. El productor genèric de `main`, en canvi, ja disposa de `assertNoBankEvidenceForReuse()` que consulta en mode `FOR UPDATE` les cinc fonts de custòdia.

## Implementació selectiva

- **`sif/src/Service/RedsysPaymentIntentService.php`**: es preserva el blob complet de `main` (que ja té F-03, parser i guard genèric). S'hi afegeix només la frontera pública `assertNoBankEvidenceForCourseReuse(PDO,array)`. Exigeix transacció, `DS_ORDER` literal vàlid i UUID, rellegeix l'ordre `FOR UPDATE`, compara 11 camps de la fila rellegida amb la congelada (UUID, DS_ORDER, IDPAG, origen, import, moneda, terminal, JSON, expiració i estat), restringeix a PENDING CURS/USOC i **reutilitza el mètode privat existent de les cinc fonts**, sense copiar-ne les consultes.
- **`sif/src/Service/RedsysCoursePaymentIntentService.php`**: el codi propietari #1098 es conserva i afegeix exactament una crida al guard dins de **cadascun dels dos retorns** `existingIntentResult()` i `reuseUsocIntent()`, abans del resultat `idempotency_reused=true`. Ambdues vies arriben sota la transacció existent de checkout i l'intent bloquejat per `findByUuid(..., true)`.
- **Test `sif/tests/run-uc112-specialized-bank-reuse-no-db.php`**: PDO sintètic amb consultes originals del repositori de bank intent, cinc fonts i errors SQL. Cobreix per CURS i USOC: cas net; una prova a cadascuna de les cinc fonts; error SQL; canvi d'IDPAG, JSON, UUID i estat; manca de transacció i ordre invàlida. Dos controls de font addicionals comproven el cablejat dels dos mètodes. **Només és un test sense BD real.**

La ruta de resposta no fa nous INSERT, no genera una segona `DS_ORDER`, no retira intents, ni altera `payment_transaction`, `factura` o les decisions fiscals. L'error tècnic no equival a absència d'evidència bancària. Un cas amb journal/claim/queue deixa de ser reutilitzable i requereix conciliació; la política `DEC-UC112-RENEWAL-2026-10-16-01` continua exigint ordre bancària definitivament tancada i impagada per preparar-ne una de nova.

## Integració i proves pendents

**EN PR #1098, NO A MAIN:** la seva branca d'UC-116 és extensa i divergeix de `main`; aquest lot no la reconcilia ni recomana fusionar-la sencera. La promoció correcta és un lot selectiu posterior que porti aquests deltes (no l'antic arbre complet) a la candidatura UC-112 i revalidi `main`.

- **Revisió estàtica:** les dues crides i el guard compartit són presents al codi proposat, sense duplicar les cinc consultes del genèric.
- **NO EXECUTAT aquí:** lint PHP i runner complet del nou test sobre checkout propietari, MySQL8 amb dues sessions, intercalació de callback signat, evidència bancària, CHARGE/worker, facturació AEAT, PDF/SMTP, DEV/PRE/PROD, migracions i E2E. No convertir una prova de fonts en PASS funcional.
- **Decisions mantingudes:** DEC-UC106 matrícula persistent; UC-115 PAUSADA; F-01 multireceptor i F-03 activació no s'inclouen ni s'activen. Les comprovacions postcobrament són de les seves UC propietàries.
- **Autorització:** no s'ha fet merge a main, desplegament, FTP, DDL, flags ni cap operació bancària.

**Acceptació pendent per tancar la UC global:** executar i corregir proves PHP reals de les classes completes (amb PDO de prova), afegir un test que injecti journal signat abans de la notificació dins de tots dos recorreguts reals, comprovar la concurrència MySQL8/callback sota locks i integrar selectivament amb autorització. Fins aleshores la UC-112 continua PARCIAL.
