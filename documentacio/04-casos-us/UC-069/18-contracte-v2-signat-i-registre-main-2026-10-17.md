# UC-069 / UC-087 / UC-128 — Contracte V2 signat i registre canònic (17/10/2026)

> **Consolidació selectiva de la PR propietària #944, no un merge.** El registre i la decisió UC069 ja són a `main` via #1065, mentre els serveis runtime #944 encara són DRAFT. Aquest dossier **SUPERA PARCIALMENT** les notes de les auditories antigues que deien que DEC-UC069 encara no constava a main; no canvia les seves conclusions sobre desplegament i proves.

## Fonts, versions i propietaris

- `main` consultat: `489c2bcff4a1dae1b95c369c171e817f199a1142`; registre canònic `1d524fe2f35e9ee732654266e356f7df650265e0`.
- #944, INTRANET UC004 operador: `SifUc004IssueRequestValidator`, `SifUc004IssueCommand`, proxy HTTP amb gate OFF, SIF `InvoiceBeforePaymentHttpInputValidator`, `InvoiceBeforePaymentFiscalConfirmation`, preparació i emissor. Contracte aprovat `DEC-UC069-CONFIRM-2026-10-16-01` idèntic ara a main, blob `c855e80b451976442129cd7805826953220ee944`.
- [#1064](https://github.com/orgmeriemprismacat-del/verifactu/pull/1064) ha separat el client signador UC004-V2 de #852 (escola/F-03). Fitxer candidat `intranet/SifInternalApiClient.php@abca0a669daa2ba9f1c7c645135f26cd7ed5e360`, exposa `UC004_RECIPIENT_CONTEXT_VERSION=2`. **No copiar #852 sencer ni substituir el client compartit de main**.
- #1063 ha portat a main el nucli pur UC087 i el catàleg AEAT; #942 continua amb mappers/dossiers, #945 PAY/confirmació, #856 guard multireceptor. #1065 ha portat el **registre de decisions UC069/087/088**, però **no** el codi de les PR citades.
- Decisions complementàries: #945 proposa la decisió UC128 confirmada de **fase mínima amb geonormalització ajornada**; el seu registre l'afegirà sobre la base canònica quan es pugui promoure, sense crear una decisió geogràfica o internacional implícita.

## Defecte de compatibilitat resolt en codi a #944

A la font anterior `SifUc004IssueCommand.php@f1b14f3a37a75daa35d44e4d7b9ac850eeeb0eb4`, el despatxador acceptava client `UC004_RECIPIENT_CONTEXT_VERSION=1` quan portava `billing_country`, `billing_id_type`, `billing_id_country` o una confirmació sense document explícit; només reclamava V2 quan hi havia `billing_document`. Un client V1 podia rebre arguments PHP nous que la seva versió antiga descartava silenciosament, donant la impressió que les dades de receptor estaven dins el cos HMAC.

**Nou contracte al propietari #944:** `intranet/SifUc004IssueCommand.php@51090ba91cdae8ccfaeeffc2a5f7226332d7c6e6`, commit `7826b9de708f1e0b9bf9a10a2b781b1fd8478051`. Exigeix capacitat `>=2` per qualsevol camp de receptor V2 o per tota acció `confirm`, encara que no s'hagi escrit `billing_document`. Manté previsualització V1 només amb província i sense consentiment, que no emet ni congela factura. Amb client insuficient retorna **503 abans de signar o trametre**, mai fa un fallback silenciós a V1.

**Regressió nova sense infraestructura:** `intranet/tests/test-uc069-recipient-v1-gate.php@4a5dd774d3b0722f2cb446d8dc7ce0828a81d439` valida sis casos (preview V1 província permesa; quatre camps V2 rebutjats abans del client; confirmació V2 rebutjada). Workflow #944 inclou `php -n` del runner, lint i trigger. No s'ha canviat la comprovació de signatura real del client #1064, ni el receptor SIF propietari de #944: tots dos ja representen V2 amb `billing_country`, `billing_province`, `confirmed_fiscal_snapshot === true`, tipus documental i fingerprint.

## Traça del recorregut, errors i recuperació

1. Operador INTRA autentificat, rol i sessió/CSRF de l'entrada #944; selecció d'inscripcions i entitat reconstruïda pel servidor, no pel navegador.
2. `SifUc004IssueRequestValidator`: país explícit, província declarada si escau, ID/document explícit, `inscription_ids` llista real i `confirmed_fiscal_snapshot === true` només a confirmació. Una vista inicial llegat pot seguir en mode preview.
3. `SifUc004IssueCommand` comprova **capacitat client V2**. Sense la versió correcta, **503 sense transport**. Amb V2, passa exactament els camps normalitzats al client #1064.
4. Client V2 genera JSON signat HMAC d'acord amb actor/rol/camí/body/hash; receptor #944 autentica HMAC i torna a validar país, documents i consentiment, abans de llegir/preparar dades i persistir acceptació. Una petició alterada ha de fallar 401, una falta de rol 403, una dada/versió invalidada 422, una acceptació canviada o obsoleta 409 segons etapa.
5. El `fingerprint` versionat del preview i l'actor autoritzat entren a l'ordre de factura; cap reintent no altera `BILLING_*` ni PDF; errors postemissió segueixen la classificació fiscal/rectificativa. L'entrada HTTP INTRANET resta OFF fins al cutover autoritzat.
6. L'outbox SMTP, PDF/QR, XML/AEAT i l'estat del cobrament són conseqüències d'altres serveis, **no verificades** en aquest lot.

## Proves i límits

**PASS ESTÀTIC:** blobs publicats, nova condició de capacitat abans de la crida, proves preparades, decisió principal idèntica a main. L'antic contracte era capaç de perdre `billing_country` sense vetar V1, mentre que el nou el bloqueja.

**NO EXECUTAT AL NOU HEAD:** els sis casos del nou runner (`php -n intranet/tests/test-uc069-recipient-v1-gate.php`), la suite conjunta `#1064` signer HMAC + proxy real `#944` + receptor SIF `#944`, `php -l` complet, GitHub Actions de HEAD, HTTP/TLS, MySQL, banc, documents/AEAT i SMTP. Les proves anteriors en cada PR continuen com a evidència vinculada als seus SHA; no se sumen com E2E. [Evidència JSON acotada](../../05-proves-i-evidencies/UC-069/2026-10-17-capability-v2-cross-pr.json).

## Dependències i no-GO

El codi receptor/signador no és una única versió fusionada a main. Primer cal comparar els deltes de #944 amb main; integrar selectivament #1064 quan s'autoritzi i verificar la mateixa versió V2 exacta. IDOtro segueix OFF; la política CP no-ES, tipus 07, NIF semàntic i elegibilitat d'emissió internacional són **PENDENT VALIDACIÓ FISCAL**. PACK/GRUP de múltiples receptors exigeix productor de consentiment real per inscripció i un executor N F1/1 CHARGE que #856 encara no incorpora. No confondre DEC-UC088 funcional amb autorització fiscal d'aquell executor.

**Cap merge, rebase, FTP, migració, flag, dades personals reals o desplegament. UC069/087/128 global: NO-GO.**
