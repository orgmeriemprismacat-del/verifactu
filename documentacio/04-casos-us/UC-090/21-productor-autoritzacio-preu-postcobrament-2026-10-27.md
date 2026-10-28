# UC-090 — Productor autenticat del preu postcobrament

**27/10/2026 · PR #1295 DRAFT / NO-GO global.** Increment del dossier 20.

## Nou codi integrat en branca

LateDiscountPostpaymentPriceAuthorizationJournal: rep una proposta humana del nou preu net en cèntims. Verifica l'actor i rol signats, permís revocable UC090_AUTHORIZE_PRICE per REQUEST_ID, norma comercial aprovada vigent per la data del cobrament, invoice F1 original, matrícula, CHARGE, hash del preu anterior, reducció positiva i límit de retroactivitat. Desa la decisió amb fingerprint immutable i una fila única per cas. Reintents amb el mateix net reutilitzen la fila; import, versió de norma, factura o actor diferents es rebutgen.

**Separació d'accions:** UC090_AUTHORIZE_PRICE no equival a UC090_APPROVE_POSTPAY ni a UC090_REVIEW_PROOF. La migració existent 000095 disposa de codis d'acció específics i caducitat/revocació per persona. L'actor que fixa el preu no obté automàticament autorització de concessió, fiscalitat o diners.

Migració nova preparada i NO aplicada: sif/database/migrations/2026_10_27_000098_uc090_price_authority.sql. Inclou FK a intake i regla versionada, imports exactes i estat AUTHORIZED, sense seeds ni efectes.

**Protecció d'acumulació:** una F1 de línia única no prova que el seu net original no incorpori descomptes anteriors. S'ha corregit LateDiscountPostpaymentApprovedPriceReader i LateDiscountPostpaymentPriceAuthorizationJournal perquè, fins a disposar de la prova històrica addicional, **només una regla amb allows_stacking=true expressament aprovada** pugui passar pel subflux simple. La mateixa prohibició s'aplica a la previsualització HTTP. No s'inventa una compatibilitat de descomptes.

## Canal complet de preu (no concessió final)

- SIF: nou endpoint POST HMAC /api/late-discount/price.php, flag SIF_UC090_PRICE_DEV_ENABLED=1 i només SIF_ENV=development, rol configurat SIF_UC090_PRICE_ALLOWED_ROLES, i permís per expedient UC090_AUTHORIZE_PRICE. OFF per defecte.
- Acció preview: comprova fonts sota lock, retorna import original, hash i norma, sense desar res.
- Acció authorize: rep una proposta explícita de nou net en cèntims i el hash de l'F1, revalida amb el journal SIF, persisteix el preu autoritzat i retorna PRICE_AUTHORIZED_REVIEW_PENDING. Cap factura, refacturació, AEAT, saldo o devolució.
- Intranet: UC090SecretaryPriceAccess, SifInternalLateDiscountPriceClient, ajax/uc090-autoritzar-preu.php, uc090-autoritzar-preu.php i js/uc090-autoritzar-preu.js. Sessió/rol/CSRF independents de l'aprovació final; firma HMAC amb host fix PAY-DEV. Formulari amb previsualització de factura/norma, nou import net i confirmació humana. JS converteix decimals euros a cèntims amb BigInt, sense float; URL i imports no provenen de valors HTTP sense comprovar.
- Nou LateDiscountPostpaymentTrustedPreparationFactory: connecta la font de preu autoritzat ja emmagatzemada al preparador atòmic del dossier 20. La revisió documental és una altra font, independent i obligatòria; no es substitueix per cap camp de formulari.

## Proves natives efectuades

PHP CLI 8.4.24 i PDO simulat; fitxers versionats i SHA contrastats amb els locals:

| Runner | Resultat |
|---|---:|
| LateDiscountPostpaymentPriceAuthorizationFakePdoTest.php | **20 PASS** |
| LateDiscountPostpaymentPriceActionIsolationTest.php | **11 PASS** |
| LateDiscountPostpaymentApprovedPriceReaderFakePdoTest.php | **27 PASS** |
| LateDiscountTrustedPreparationFactoryPureTest.php | **9 PASS** |
| Uc090InternalPriceClientPureTest.php | **12 PASS** |
| LateDiscountPostpaymentEvidencePreparationFakePdoTest.php | **21 PASS**, runner local encara no versionat |

**Total: 100 PASS / 0 FAIL.** 79 PASS provenen de tests versionats en la PR; 21 d'un test local de preparació. Lints PHP de serveis i tests executats: PASS. El codi PHP dels endpoints/AJAX i el nou JS no tenen encara lint/check sobre els blobs finals acreditat en aquest tall: cal verificar-los abans d'activar DEV. PDO simulat no demostra transaccions ni índexs MySQL reals.

SHA de les classes/tests principals:
- PriceAuthorizationJournal: 9f39c4ebb7a591e2a0a4e760db27cb96c536a28c
- PriceAuthorizationFakePdoTest: 0ebee506394c61ad0c8721f1afa3005484b5cc6c
- PriceActionIsolationTest: de829b834a0cecd7697765cda93cd366cfe7102c
- ApprovedPriceReader: 5296d3e268de56c56e2ad347ddefc9210d50bf0f
- ApprovedPriceReaderFakePdoTest: d805168b24e8c09a7a1ef791dcf7717b0f69801b
- TrustedPreparationFactory: 7a0686adfa1ff0ab8b4c4e1e6a07ffed06c71710
- TrustedPreparationFactoryPureTest: 6580ec9be5e76a48fa9e1b97a92ad2c0127a231e
- SifInternalLateDiscountPriceClient: 756e70dd2e3544ae0356925d087b0da62aa7a6fc
- Uc090InternalPriceClientPureTest: fa149ca72bbca7f2908e66816a0d61561bf31121

## Pendents reals

**P0-A parcial:** productor de preu manual ja en codi, però falten la font de vinculació del document privat a la matrícula i l'autorització humana de revisió del justificant, més la connexió efectiva amb la concessió. Per a regles sense acumulació cal una font comercial històrica de descomptes previs abans d'obrir el subflux.

P0-B/C/D/E encara pendents: guards dels canals WEB/PAY, conciliació liquidable multipagador/multifactura, classificador/rectificació UC074/005, consentiment verificat del pagador, refund/credit canònics, outbox i recuperació completa.

**Sense MySQL8/DDL aplicat, FTP, flags, HTTP a DEV, AEAT, Redsys, SMTP, moviment bancari, saldo ni merge a main.**
