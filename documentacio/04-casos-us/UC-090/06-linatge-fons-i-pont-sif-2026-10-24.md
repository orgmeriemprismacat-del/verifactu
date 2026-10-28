# UC-090 — Linatge econòmic per inscripció i enllaç WEB–SIF (24/10/2026)

**Estat:** codi implementat en la branca de [PR #1295](https://github.com/orgmeriemprismacat-del/verifactu/pull/1295), **sense merge, DDL executat, flags, diners ni desplegament**. No es declara completa la UC.

## Origen i canvis concrets

Tall de main consultat: `175bb506144a2b13223f310a83e5a79e8eb4536f`. No se sobreescriu `original/`, `codi-drive/` ni cap fitxer propietari de #1296 (UC074) o UC116/019/020.

- `sif/src/Service/LateDiscountFundLineageReader.php`, blob Git `5cc0014bba238acbea5051774293cb8bb872d41b`. Consulta les atribucions de `enrollment_fund_movement` per `ID_INSC_ORIGEN/DESTI`, les seves reversions (encara que la fila inversora tingui un ID_INSC diferent), i els `payment_transaction` corresponents. Exigeix transacció SIF prèvia, sentències preparades, bloquejos i límits de files. Només admet EUR i imports decimals exactes. Rebutja duplicacions, reversions dobles o incompletes, pagaments no confirmats o del tipus incorrecte, assignacions a una mateixa transacció per sobre de l'import confirmat. Retorna en **cèntims** els totals de fons externs atribuïts, REFUND_EXIT registrats, CREDIT_CREATE registrats i transferències internes netes, separadament. Compensacions o altres consumicions mantenen revisió.
- `sif/tests/Unit/LateDiscountFundLineageReaderFakePdoTest.php`, blob `bbcc372fbc5eacbe60f1036b16e0316ff97909df`. Nou runner sense MySQL real, amb escenaris posititius, reversions, sumes incoherents, fracccions, PDO false i exclusió d'autorització econòmica; **versionat però NO EXECUTAT al PHP sobre aquest SHA**.
- `sif/src/Service/LateDiscountWebSifEvidenceBridge.php`, blob `3aabc14ce6d467f63f430873f0f0cfae262d3dee`. El pont de lectura ara invoca també el lector de moviments en la **mateixa transacció SIF** i adjunta `funds_review`, fingerprint del ledger i un hash compost que incorpora WEB, factures SIF i fons. La composició passa per `bindFundEvidence()`, que verifica tipus, identitats, signatures i prohibició explícita d'efectes, sense generar drets.
- `sif/tests/Unit/LateDiscountFundBridgePureTest.php`, blob `fc380290cae421a53489b9d08192549fb7ee3e2f`: comprova cèntims, hash, denegació de superàvit o pagador imaginats, bank proof no acreditada i entrades malformades; **versionat però NO EXECUTAT al PHP**.

## Garanties i límits

El `LateDiscountFundLineageReader` i el `LateDiscountWebSifEvidenceBridge` retornen **sempre** `reconciliation_complete=false`, `payer_party_key=null`, `available_surplus_cents=null` i `financial_effect_authorized=false`. El primer retorna també `bank_refund_verified=false`. Cap `REFUND_EXIT` ni `ESTAT=CONFIRMED` demostra per si mateix l'execució de la devolució al banc: el servei de sortida és propietat d'UC006/028/029/105, no del lector.

**No s'acredita encara**: estat immutable de l'aprovació tardana sobre factura ja emesa (la projecció UC116 és prepagament i rebutja casos fiscals), identificació real i legitimació del pagador, retorn bancari verificat, compatibilitat fiscal UC074 (#1296), assignació global a tots els participants d'un mateix pagament, traça completa de moviments revertits d'altres fonts, atomicitat WEB/SIF, canvis de preu retroactius, idempotència de sortida econòmica, captures de tria del client, outbox i recuperació.

El codi del lector no pot alimentar directament un `LateDiscountChoiceJournal::openCase()`: aquest exigeix un superàvit positiu **verificat per un altre reconciliador autoritzat** i una prova del pagador, mentre que els resultats nous són estrictament d'evidència i revisió.

## Comprovacions

- **17/17 comprovacions estàtiques PASS** sobre els blobs de branca: bloquejos, límits SQL, confirmació de tipus, reversiones, coherència de quanties, fingerprint i incapacitat d'executar diners. No equivalen a tests PHP.
- Runner `LateDiscountFundLineageReaderFakePdoTest.php` i runner `LateDiscountFundBridgePureTest.php` **NO EXECUTATS** en aquesta continuació, malgrat estar publicats. No inferir CAP PASS PHP d'aquests tests.
- **NO EXECUTATS:** PHP lint dels fitxers nous, PDO MySQL8 real, locks concurrent, WEB/SIF coherent, provisió de permisos, Redsys, AEAT, banca, SMTP, browser o E2E.

En aquesta sessió les fonts remotes s'han revisat via el connector GitHub, però el contenidor no pot accedir a raw.githubusercontent.com (DNS bloquejat). No confondre la comprovació estàtica amb execució física.

**Veredicte:** bloc de lectura econòmica i encaix read-only **implementat en branca**, desenvolupament UC090 **incomplet** fins a reconciliació final per pagador i circuits fiscals/econòmics.
