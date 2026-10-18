# UC-112/55 · Reús bancari directe CURS/USOC: bloqueig propi de #1098 (19/10/2026)

**Estat:** DEFECTE DE CONTRACTE DE FONT DOCUMENTAT I REGRESSIÓ NO BLOQUEJANT PUBLICADA A #1096. La correcció productiva **NO** s'ha implementat en aquesta PR perquè el fitxer és propietat del front obert [#1098](https://github.com/orgmeriemprismacat-del/verifactu/pull/1098). UC-112 **PARCIAL / NO-GO E2E**.

## Traça i SHA

- Baseline \`main@2e896a69ed75921cf65d157b1264f8590341eec5\`; \`sif/src/Service/RedsysCoursePaymentIntentService.php@f648618e9255a8a7a27aba44d4fe32b8328ff205\`.
- Front propietari \`#1098@60f961d057124579574c72e267450fd81bf35636\` (OPEN/DRAFT): mateixa ruta \`@7c6a287268362e550a429fd50e189ae34827bb55\`, tampoc incorpora el guard directe en aquest tall.
- \`createForPayCheckout()\` → \`findUnnotifiedBySource()\` → \`createUsingTrustedContext()\` → \`CoursePaymentCommercialStager::stage()\` → \`existingIntentResult()\`. Una operació USOC amb intenció vinculada passa per \`createUsocIntent()\` → \`reuseUsocIntent()\`.
- \`findUnnotifiedBySource\` filtra notificacions legades i retirades verificades, però **no** totes les fonts bancàries. \`PaymentLinkSourceBlockGuard\` protegeix revocacions d'enllaç/persona-escola, no el journal signat de Redsys.
- Als dos retorns directes només consta la consulta \`notifications->findByDsOrder()\` (projectada), comprovacions de snapshot, PENDING i expiració. A diferència de \`RedsysPaymentIntentService::reuseExistingIntent()\` a main, no hi consta un guard verificat per les cinc fonts bancàries abans de \`idempotency_reused=true\`.

## Regla no negociable

Si existeix evidència durable en qualsevol de: \`redsys_signed_callback_evidence\`, \`redsys_notifications\`, \`payment_transaction\`, \`payment_external_receipt_claim\` per \`RECEIPT_KEY='DS_ORDER|...'\`, o \`redsys_callback_queue\` per \`UUID_INTENT\`, cap reintent CURS/USOC pot reutilitzar l'ordre bancària com a payable sense reconciliació. La verificació ha d'estar associada a DS_ORDER literal, UUID i IDPAG actuals, sota bloqueig de l'intent i transacció. Una taula absent, error SQL, ordre no concordant o evidència no projectada **no** és absència de pagament. La caducitat i el silenci de callback tampoc permeten reemissió: [DEC-UC112-RENEWAL](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md) exigeix tancament bancari definitiu, sense càrrec, verificat i auditat.

Aquest contracte és **dependència de #1098**; no s'ha intentat aprofitar una altra PR o afegir un guard incomplet a \`CoursePaymentCommercialStager\`.

## Prova additiva executable, sense codi competidor

Nou diagnòstic no bloquejant \`sif/tests/run-uc112-course-bank-evidence-contract-no-db.php@91e2124291ecb2a4cf08de654040885fe238383e\`, commit [\`f0defd60\`](https://github.com/orgmeriemprismacat-del/verifactu/commit/f0defd60dca63f8e81c3df938c6820349e566980):

- PHP 8.4.24: \`php -l\` **PASS**, \`--self-test\` **6 PASS / 0 FAIL**, \`exit 0\`.
- Fonts dels dos mètodes de \`main\` recuperades textualment del connector GitHub, longitud i fingerprints independents verificats (\`existingIntentResult\`: 2.982 caràcters/FNV-1a \`cacd106e\`; \`reuseUsocIntent\`: 2.646/\`6b0e1ca8\`). Executant el diagnòstic PHP amb \`--stdin\`: **0 SOURCE PASS / 2 GAP**, \`exit 1\`, \`stderr\` buit. Els dos mètodes contenen **0/5 noms directes** de fonts; la notificació legada s'accedeix indirectament a través del repositori, però no resol les altres fonts.
- També comprovat sobre el blob #1098 amb extracció estàtica: 0/5 fonts directes per mètode.
- La prova per defecte sobre el **checkout parcial local** retorna \`exit 2 / NO EXECUTAT\` per manca del fitxer complet. \`--stdin\` evita falsejar un checkout complet. **No és un test de banc/SQL funcional.**
- **Limitació explícita:** la presència de noms literals als mètodes no garanteix locks ni ordre; una implementació futura delegada en un guard compartit pot ser correcta sense aquests noms. En aquest cas, l'owner ha d'actualitzar/verificar el diagnòstic d'acord amb el nou recorregut real.
- Aquest test **NO** s'ha connectat a l'esquema de 34 subprocessos de #1096 perquè el runtime és de #1098 i la falla seria esperada fins a integració del seu front.

[Evidència JSON, blobs i resultats](../../05-proves-i-evidencies/UC-112/2026-10-19-cur-usoc-bank-reuse-source-gap.json).

## Criteris d'acceptació a la PR propietària

Cal una regressió amb PDO de prova i, posteriorment, MySQL real per a les dues vies \`existingIntentResult()\` i \`reuseUsocIntent()\`: injecció de cada font de prova amb notificació legada absent ⇒ no reús; ordre PENDING sense proves i termini vigent ⇒ reús verificable; ordre caducada/retinguda o error SQL ⇒ denegació; comparar DS_ORDER literal i la mateixa \`UUID_INTENT\` amb \`FOR UPDATE\`. Validar també l'entrada PAY, callbacks tardans i l'absència de duplicació de pagament/factura. Sense aquestes proves no hi ha GO per aquesta part de la UC.

**SUPERADA PER aquest dossier** qualsevol inferència històrica que «PENDING + cap \`redsys_notifications\`» és suficient per declarar reús segur CURS/USOC. Es mantenen els PASS CURS del stager propi de #1096, sense confondre'ls amb la custòdia completa. UC-115 continua PAUSADA; no s'han fet merge, DDL, flags, FTP, dades, Redsys ni desplegament.
