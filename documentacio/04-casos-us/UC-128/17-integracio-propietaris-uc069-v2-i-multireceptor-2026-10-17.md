# UC-128 · Conciliació de propietaris UC069-V2, identificació i multireceptor (17/10/2026)

> **Estat verificat: codi integrat selectivament a la CANDIDATA CONJUNTA [#1067](https://github.com/orgmeriemprismacat-del/verifactu/pull/1067), NO a main.** La PR #1064 està **TANCADA SENSE MERGE / SUPERADA PER #1067**. El document no autoritza activar UC004, IDOtro, multireceptor ni PAY. Es conserva la procedència històrica i les decisions vigents.

## Tall i propietat del contracte

- Main observat: `489c2bcff4a1dae1b95c369c171e817f199a1142`, registre `1d524fe2f35e9ee732654266e356f7df650265e0`.
- #1067 conjunta DRAFT, HEAD comprovat `a05ec91dbf3c55618b9286ba67da7ec0f799d891`, base igual al main consultat: signador UC004-V2, receptor/servis i persistència/auditoria atòmica UC-069, UI protegida per **503 incondicional** abans de dependències. Sense activació o verificació d'entorn.
- #944 segueix DRAFT propietària històrica de UC069 en branca; #852 conserva F-03 escola i font HMAC original, sense promoure el client escolar a UC069. #942 és candidata dels mappers identificació, el nucli pur UC087 ja està a main per #1063. #945 implementa la confirmació PAY/SIF mínima; #856 és la candidata fail-closed multireceptor, **sense productor de consentiment individual ni executor N F1/1 CHARGE**.
- #1065 ha incorporat DEC-UC069, DEC-UC087 i DEC-UC088 a main. #945 preserva el registre canònic i hi afegeix només DEC-UC128, amb històric de branca separat. **No** hi ha una nova aprovació de política fiscal internacional.

## Comparació SHA i no-solapament

| Frontera | Main | Candidates i interpretació |
| --- | --- | --- |
| `sif/src/Service/FiscalRecipientIdentificationBoundary.php` | `18baaabd999c65a31ad5f10d9cb248bd982a3b3b` | #942 i #945 **mateix blob**, ja integrat pur a main #1063; no copiar dues vegades |
| `sif/src/Aeat/AeatRecipientCountryCatalog.php` | `9a52221e441f0cf5f36d7eec1af5ab4cbb5a2180` | #942 i #945 **mateix blob**, ja a main |
| `sif/src/Repository/RedsysPaymentIntentRepository.php` | `735edecb4cd2247693c1fd6e1a6786937d054204` | #852 i #856 **mateix blob** del main; solapament de PR no és delta funcional divergent |
| `intranet/SifInternalApiClient.php` | `fbca76559595e4649167b1caaa06c81fd45c4cb5` | Client V2 conjunt #1067, guard de província XML equivalent a #852; **sense** mètode escolar F-03 |
| `intranet/SifUc004IssueCommand.php` | absent | #944/#1067 mateix guard: la confirmació i qualsevol identificació fiscal V2 exigeixen signador `UC004_RECIPIENT_CONTEXT_VERSION >= 2`, mai degradar silenciosament al V1 |
| Polítiques PACK/GRUP de SIF | Rutes monoreceptor actuals | #856 rebutja mapes plurals no acreditats, sense obrir nou executor ni inferir receptor de participant |
| Registre de decisions | DEC069/087/088 canonitzades | #942/#944 alineades amb main; #945 preserva main i afegeix l'única DEC128 amb geonormalització **AJORNADA** |

El bloc `uc004FiscalContext` de #1067 és idèntic en lògica al de #852 actual per al contracte fiscal V2, incloent protecció U+FFFE/U+FFFF. A #1067, `SifUc004IssueCommand.php@51090ba91cdae8ccfaeeffc2a5f7226332d7c6e6` i `test-uc069-recipient-v1-gate.php@4a5dd774d3b0722f2cb446d8dc7ce0828a81d439` ja hi són; no crear una implementació competidora al front de #945. La prova HTTP V2 encara és dependent de host/config/claims reals i gates.

## Recorregut combinat i recuperació

1. WEB/PAY sol·licita i confirma receptor fiscal real editable, pagador declarat separat; amb token, CSRF, identificació, abast i caducitat. #945 congelarà `confirmed_billing` i el SIF el tornarà a validar. PACK depèn del confirmador #1006, no del històric #1003.
2. INTRANET UC004 amb actor/rol/sessió comprovats: V1 previsualització llegat; V2 confirmació expressa, `billing_country`, document i província tipats, hash de preview, **client signador de #1067**, verificació HMAC, receptor i consentiment fiscal al SIF. HTTP 503 bloqueja les sis entrades fins autorització posterior.
3. SIF guarda resultat canònic sota transacció amb procedència i auditoria; els reintents han de ser immutables. Emissió/AEAT/PDF/outbox són postcondicions que requereixen regressions del seu servei, no acreditades per la presència de la classe.
4. Data postal o consentiment contradictori abans de congelar: 422 corregible només amb CSRF/autenticació; identificació/abast/HMAC incompatible: 401/403/409/503 segons el guard; després de `DS_ORDER` o factura emesa, no hi ha UPDATE de `BILLING_*`, PDF o registre. UC-120/074/005 classifiquen la correcció.
5. PACK/GRUP multireceptor: #856 només comprova que no es descarti consentiment plural ni s'estadiïn receptors no provats. Falta capturar/validar fiscalment cada receptor per inscripció, materialitzar `BILLING_RECIPIENT` i efectuar liquidació atòmica N F1 / un CHARGE real amb `payment_allocation`, fons, fact_rels, auditories, PDF/AEAT i replays.

## Proves executades i límits

- **PASS 12/12** al checker Python natiu de #945 (SHA idèntic a GitHub), més **1.332/1.332 línies canòniques** comprovades per lectura de GitHub, 1 capçalera DEC128. Aquesta prova **no avala contractes PHP**.
- **PASS 8/8** al contracte PHP 8.4 aïllat de caràcters XML invàlids de província. Comparació estàtica de `uc004FiscalContext` entre #1067 i #852: mateixa lògica. **NO són runners complets del client signador**.
- **PASS 8/8** aïllat de calendari UTC congelat del guard multireceptor #856; runner de repositori integrat al workflow però **NO EXECUTAT** al nou HEAD.
- #945 conserva **239/239 PHP PASS** del checkout reduït amb fonts SHA-exactes, però el catàleg UC087 de test és parcialment sintètic. #1067 té proves de HMAC/consentiment en codi, **CI amb failure/steps=[]** històric, no una acreditació funcional de les proves. E2E i proves d'entorn encara no executades.
- **NO EXECUTAT:** MySQL8 amb concurrència/transaccions, HMAC/TLS/CSRF/sessió d'entorn, Redsys real, N factures i únic CHARGE, PDF/QR/XML/AEAT, SMTP i PRE/PROD.

## Decisions PENDENTS DE VALIDACIÓ FISCAL

[Matriu UC087/14](../UC-087/14-criteris-internacionals-pendents-2026-10-17.md): (1) CP no-ES, (2) país de domicili vs país del document, tipus IDOtro (OFF)/07/censal, (3) actor i evidència de confirmació, (4) N receptors fiscals legítims per operació/IVA/exempció, (5) discrepància després d'intent/factura. L'AEAT documenta que a la seva aplicació gratuïta la província i el CP del destinatari no són obligatoris si el domicili és fora d'Espanya; això **no decideix automàticament** totes les validacions del nostre SIF, XML, PDF o contracte fiscal. No canviar només una capa.

**Conclusió:** la reunió selectiva de signador i receptor existeix com a candidata #1067, mentre l'UC128 completa segueix **PARCIAL / NO-GO**. Cap merge, rebase, FTP, DDL, deploy, flags ni dades reals.
