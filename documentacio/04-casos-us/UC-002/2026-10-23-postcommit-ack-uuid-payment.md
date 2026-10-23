# UC-002 — vinculació del CHARGE confirmat amb la projecció WEB (23/10/2026)

**Abast:** exclusivament registre ordinari sobre factura existent, amb assignacions i postcommit. No implementar el circuit de «Passar pagaments» (#1233), primera F1 privada UC-023 (#1235), avisos SMTP ni canvis a UC-047/UC-058. **DRAFT / NO-GO**, 503/410 i flags desactivats.

## Defecte observat

Al HEAD anterior, Uc002WebPaymentProjectionRuntime::afterCommit comprovava que el resultat transportat tingués ok=true i un uuid_payment string, però projectava directament la factura treta del payload. El projector OrdinaryEnrollmentPaymentProjection reconstruïa correctament els imports a partir del ledger total de la factura, però **no verificava que l'ACK concret que havia provocat el callback pertanyés a la mateixa factura/comanda** abans d'obrir l'escriptor WEB. Una resposta desfasada o un caller amb un UUID aliè podia atribuir-se a una projecció aparentment reeixida sobre una factura legítima però no relacionada.

## Correcció al front propietari #903

El runtime ara executa **abans de writerConfig, connexió WEB i BEGIN de projector** una comprovació SELECT-only a SIF de la relació física:
- payment_transaction.UUID_PAYMENT = uuid_payment del resultat;
- payment_transaction.IDEMPOTENCY_KEY = idempotency_key ORIGINAL del payload;
- TIPUS_MOVIMENT=CHARGE, ESTAT=CONFIRMED, SOURCE_CHANNEL=INTRANET;
- una sola fila de payment_allocation, UUID_FACTURA exactament la factura sol·licitada;
- import confirmat del CHARGE, import imputat a factura i import del payload coincidents en cèntims exactes;
- idempotency_reused del resultat és boolean; si retorna uuid_factura opcional, no pot contradir la factura.

Absència d'assignació, fila duplicada, UUID aliè, clau alterada, import incorrecte o estat inconsistent retornen exclusivament **PENDING / WEB_PROJECTION_PENDING_OR_REVIEW / retry_payment=false**; no creen CHARGE, no poden fer cap UPDATE WEB i no converteixen un cobrament confirmat en un error fiscal ni ordenen un reintent bancari. Els estats de SIF continuen sent autoritatius, i la CLI de recuperació projecta el ledger íntegre ja confirmat sense repetir el pagament.

## Evidència i SHA

- **Owner #903**: classe Uc002WebPaymentProjectionRuntime.php blob final `45bfd28c40bedd33dd5cc6b207186ca30f3292cb`, test ampliat run-uc002-web-projection-offline.php blob `57ab3beb1469beec6f0061fae3c4c393004d8c61`, abans de l'addició d'aquest dossier. Aquesta modificació no introdueix classes/repositoris/taules noves.
- **Comprovació estàtica dels blobs reals GitHub:** 16/16 predicats PASS (ordre després de commit/abans d'escriptura WEB, SELECT per UUID_PAYMENT, correlació idempotent, factura, import exacte i absència de mutador).
- El runner PHP existent s'ha ampliat amb fixtures d'ACK absent, duplicat, factura/clau/import aliens, estats incorrectes i contradiccions del resultat. **No executat nativament en aquest tall**: ni PHP lint del fitxer complet, ni runner PHP del checkout, ni MySQL8/dues sessions, builder, HTTP/HMAC, navegador o E2E. Cap PASS anterior no s'extrapola al nou SHA.

## Decisions de continuació

Conservar els guards del cobrament existent, la recuperació per factura i tots els errors amb resultat incert. La **projecció de resum WEB es pot repetir** reconstruint des del ledger confirmat; **no es repeteix mai el CHARGE** per un error de projecció. El flux de primera F1 manual UC-023 té el seu emissor i les seves regles; no reutilitzar aquest runtime genèric en la seva ruta. Regles vigents DEC-FRAC-2026-10-11-01 i protocols; sense nova decisió fiscal.

**Integració conjunta pendent:** revalidar sobre #1218 i qualificar PHP/SQL/HTTP abans del GO. No merge, FTP, DDL, flags, SMTP ni cobrament real.


## Correcció additiva del tipus d'assignació persistent

La primera comprovació d'identitat només contrastava UUID_PAYMENT, UUID_FACTURA, IDEMPOTENCY_KEY i imports. **Faltava exigir el TIPUS_ASSIGNACIO durador de payment_allocation.** El projector ordinari podria reportar PROJECTED després d'un rebut tipat com INSTALLMENT_PAYMENT, encara que el payload digués INVOICE_PAYMENT. La via de fraccions pertany al projector de família UC-023 i no s'ha d'inferir des del JSON de la comanda.

El SELECT de verificació ara inclou TIPUS_ASSIGNACIO i només accepta literalment INVOICE_PAYMENT. Tota altra assignació, inclòs valor absent o una fracció, retorna el resultat postcommit PENDING/REVIEW, sense obrir l'escriptor WEB ni crear o repetir diners. No es canvia cap moviment ni cap factura.

**Blobs de codi d'aquesta addenda:** runtime `73c29758a77e102c053889debef9d83ca52ed646`, runner de regressions `60bfdb84679cee4adabeeb0c5ed04862a13ee62e`. Publicats al front propietari #903 i incorporats a la candidata #1218, commit `f1c501953bcf3e6ac110d8fce537c3e1cdd007c3`. La suite amplia les fixtures originals amb assignació INSTALLMENT_PAYMENT i tipus absent.

**Evidència d'aquest tall:** lectura estàtica del JOIN, del tipus persistent, de l'ordre anterior al writer i de les fixtures; **no s'ha executat nativament** el runner PHP del nou HEAD ni una transacció MySQL. La prova de contracte font de #1218 cobreix també que el replay reutilitza el lot original de fons i rebutja backfill. Cap GO, merge, flag, migració o deploy.
