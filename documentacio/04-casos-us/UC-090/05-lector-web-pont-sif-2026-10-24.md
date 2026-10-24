# UC-090 · Lector comercial WEB i pont d'evidència WEB/SIF — 24/10/2026

**Estat:** codi **EN BRANCA** #1295, sense merge, flags, DDL, FTP ni desplegament. Aquesta continuació avança la **lectura de l'evidència comercial**, però encara **no** acredita una diferència econòmica liquidable ni autoritza devolució/saldo.

## Baselines i procedència

- `main@175bb506144a2b13223f310a83e5a79e8eb4536f`, PR #1295 des de `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`.
- `sif/src/Service/LateDiscountWebEnrollmentEvidenceReader.php` blob **`256473004c4b6524e6ea8b1fa6e6c7242a8be0a1`**.
- `sif/tests/Unit/LateDiscountWebEnrollmentEvidenceReaderFakePdoTest.php` blob **`079cc065f7d240b61f92073275c5e04c0514a7da`**.
- `sif/src/Service/LateDiscountWebSifEvidenceBridge.php` blob **`b0ab5aff357cb11f4e5384d5f81b66e13534544f`**.
- `sif/tests/Unit/LateDiscountWebSifEvidenceBridgePureTest.php` blob **`c5ca4d2d4ff35d38167734675f8f82fa248318bb`**.
- Model WEB llegit de `web/database/bootstrap/web_dev_2026-10-10.sql`, `web/database/migrations/2026_10_17_000116_discount_documentary_projection.sql`, `...000117_uc116_documentary_acceptance.sql`, `2026_10_14_course_enrollment_pricing_snapshot.sql`, migracions UC019/UC020c. No s'ha modificat cap fitxer d'aquests fronts ni `original/` ni `codi-drive/`.
- Contracte de negoci acordat: `DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01`.

## Recorregut de lectura implementat

`LateDiscountWebEnrollmentEvidenceReader::inspect(PDO $web, int $idInsc)` exigeix una transacció prèvia. Primer comprova al `information_schema` que `inscripcions` i `discount_documentary_projection` existeixen i són **InnoDB**; no assumeix que haver versionat un DDL significa haver-lo instal·lat.

En lectura preparada i bloquejada:

1. Llegeix només els camps comercials de `inscripcions`: `ID`, `IDPAG`, `TIPUS_DESC`, `VALID_DESC`, `A_PAGAR`, `PAGAMENT` i `FACTURA_RELACIONADA`. No retorna DNI, emails ni justificants.
2. Revalida membres del mateix `IDPAG`; no descompon un pagament compartit en cobrament individual ni pressuposa un pagador.
3. Consulta la projecció UC-116, si n'hi ha: origen `ID_INSC/IDPAG`, identificador de validació, preu inicial i final, categoria, estat i decisió. Només exposa `DOCUMENTARY_APPROVAL_RECORDED` quan la prova de tipus **5–8** és coherent, `DECISION=APPROVED`, `STATE=APPLIED`, `VALID_DESC=1`, tipus i import actual coincideixen i `ORIGINAL_AMOUNT >= TARGET_AMOUNT`. Això acredita una projecció comercial aprovada, **no** que pugui modificar una factura ja emesa.
4. La resta de casos retornen `REVIEW_REQUIRED` o `OTHER_DISCOUNT_SOURCE_REVIEW`. **No** reconstrueix un preu antic a partir de `preu` o `descomptes` actuals, ni infereix elegibilitat de `VALID_DESC` per si sol.
5. Normalitza el marcador històric `FACTURA_RELACIONADA` amb la decisió vigent NULL/buit/0 = absència i valors invàlids = error, però no considera l'absència com a prova de no-facturació en SIF.
6. Retorna hash de la instantània WEB i `reconciliation_complete=false, payer_party_key=null, available_surplus_cents=null, financial_effect_authorized=false`.

`LateDiscountWebSifEvidenceBridge` invoca el lector WEB i el lector SIF existent (tots dos PDO amb transaccions del caller), encreua `ID_INSC` i fingerprints i assigna un estat **de revisió** segons evidència comercial, cobertura fiscal i origen compartit/ambigu. Sempre prohibeix l'efecte econòmic; un hash compost **no** equival a una instantània atòmica entre dues BDs. Un futur executor ha de revalidar propietari, pagaments, devolucions, reversions i versions **dins la seva frontera de transacció/reconciliació**.

## Errors i recuperació

- Taula no instal·lada, MyISAM, manca de transacció, `prepare/execute=false`, fila absent/duplicada, categoria/estat invàlid o vinculació `ID_INSC/IDPAG` contradictòria: error fail-closed; cap fallback al checkout antic.
- Lector SIF i WEB discordants o sense prova: `COMMERCIAL_APPROVAL_REVIEW`, `SHARED_SOURCE_REVIEW`, `FISCAL_COVERAGE_REVIEW` o `PAYER_AND_FISCAL_REVIEW`, **mai** una autorització monetària.
- Sense prova de titular real del pagador, descompte comunicat posterior al cobrament i fiscalitat classificada, `LateDiscountChoiceJournal` no pot obrir un expedient reemborsable. Cap correu ni saldo es crea.

## Proves d'aquest lot i límits

- **Revisió estàtica executada: 16/16 comprovacions PASS** de contractes estructurals, denegacions, camps de retorn, no mutació, absència d'inferència de pagador, cobertura de casos de test i coherència dels SHA consultats. No és una prova PHP.
- S'han **versionat** `LateDiscountWebEnrollmentEvidenceReaderFakePdoTest.php` i `LateDiscountWebSifEvidenceBridgePureTest.php`, però **no s'han executat a PHP contra els SHA finals d'aquest lot**. No se'ls atribueix PASS.
- **NO EXECUTAT:** MySQL 8, dues sessions concurrent, esquemes/engines/grants físics, snapshot coherent inter-BD, HTTP/HMAC, Redsys, fiscal/AEAT, outbox, browser, desplegament.
- [Evidència estàtica i pla de proves](../../05-proves-i-evidencies/UC-090/2026-10-24-web-sif-binding-static.md).

## Pendents reals de desenvolupament

1. Associar la validació tardana —que pot arribar després d'una factura o pagament i no figurar a la projecció UC-116 prepagament— a un expedient específic amb norma/versionat i snapshot original. No fer passar aquest cas pel projector UC-116 dissenyat per una operació `NON_BILLABLE` anterior al cobrament.
2. Completar tipologies UC-019/020, promocions, PACK/GRUP, més d'una factura/fracció, descomptes anteriors o cumulatius amb les fonts comercials immutables i les decisions aprovades, sense duplicar-ne els owners.
3. Reconciliar fons SIF per pagador real i `ID_INSC`: càrrecs, assignacions, `REVERSAL`, `REFUND_EXIT`, `CREDIT_CREATE`, moviments de tercers i factures corregides. Això és necessari abans de construir una prova `reconciliation_complete=true`.
4. Connectar el canal autenticat de resposta del pagador, l'outbox, els checkpoints i el contracte fiscal de UC-074 (#1296) amb els executors UC-028/029/105.
5. Integració verificable amb els punts reals de generació d'enllaços abans del pagament, preservant guards d'altres PR.

**Veredicte:** lector WEB i pont de dades en branca. **Desenvolupament complet UC-090: PENDENT, NO-GO**. La integració al hosting no s'ha intentat ni autoritzat.

## Addenda d'execució — 24/10/2026

**Pont WEB/SIF executable:** PHP `LateDiscountWebSifEvidenceBridgePureTest.php` **23/23 PASS**, els dos `php -l` del pont i la seva prova PASS, verificats amb `git hash-object` idèntic a GitHub. Vegeu [l'evidència ampliada](../../05-proves-i-evidencies/UC-090/2026-10-24-web-sif-binding-static.md). Aquest test comprova la unió pura d'evidències per `ID_INSC`, no la consulta real a dues BDs. **El test PHP del lector WEB encara NO EXECUTAT.**
