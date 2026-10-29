# UC-069 — Receptor explícit, contracte V2 i consolidació amb els fronts fiscals

**Main revisat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Pares inicials: #944 `1b78b15697d1d029b7ae01a473f2a7e66669cd31`; #852 `44cb3587f1f4a549317f51611f82d0e535c4e0fe`. **Reconciliació final per fitxer:** #944 `e98e248b72fad40668926d84f45f5465604be24d` (presència Unicode i fixtures conservades), #852 `1add568874580e5fdd287662d0e344de9dbefbdb` (reconnexió GRUP conservada via arbre pare). Sense merge/rebase de branques. Fonts combinades: #942 `6904acab761c5d378ad7c766a31d7da28de05f94`, #871 `a0704acd9bbe533e1d621c8165d2dc0d55d7b4db`, #945 `06b8515994f54e8af0fc84c29173d2bcc098867e` (reconsultada després de la millora Unicode).

**Implementació acotada completada en candidates:** acceptació de l'operador INTRANET UC004 amb país explícit, tipus documental declarat, snapshot, HMAC, evidència atòmica i bloqueig de callers directes. Inclou domicili ES i domicili estranger amb NIF espanyol quan la política propietària #942 està instal·lada. **No és UC-069 global acabada**, ni main integrat, ni funció activada o desplegada.

## Regles aplicades, sense nova aprovació fiscal

Es mantenen DEC-UC069-CONFIRM-2026-10-16-01, el contracte de dades de DEC-UC087-DADES-FACTURACIO-2026-10-16-01 i la priorització mínima de DEC-UC128-MINIM-2026-10-16-01. Domicili fiscal, document de l'entitat i document de l'alumne no són intercanviables. ES és un valor inicial visible i modificable; el valor llegat per defecte no és evidència d'acceptació. El proveïdor postal avançat continua ajornat i no es converteix en bloqueig universal.

**SUPERADA PARCIALMENT** la manca de captura de país/tipus documental descrita als dossiers 03/04. El lector llegat encara proporciona una proposta ES, però ara l'operador pot modificar-la i ha de confirmar el país efectiu de la fotografia fiscal. No es modifica `entitats`, cap inscripció ni una factura ja emesa.

## Recorregut de codi completat en aquest lot

1. **UI #944:** país fiscal ES per defecte, tipus d'identificació i país documental separat. Canviar país o entitat esborra classificacions heretades; qualsevol canvi invalida l'acceptació. La selecció d'un tipus estranger s'indica pendent d'habilitació fiscal. No s'activa cap flag.
2. **Proxy #944:** normalització tipada de `billing_country`, `billing_id_type` i `billing_id_country`. El dispatcher requereix `UC004_RECIPIENT_CONTEXT_VERSION=1`; client antic amb només suport de província/consentiment → 503 abans del transport.
3. **Signador #852:** captura exclusivament els camps admesos, normalitza codi/forma i signa el JSON exacte. **Confirm sempre usa `UC004-V2` i exigeix país explícit i consentiment true.** Preview antiga sense aquests camps pot continuar amb V1 i no autoritza una emissió.
4. **API SIF #944:** V1 queda només per a previews llegats; confirm V1 → 422. V2 exigeix país explícit. Un servidor V1 antic rebutja V2 abans de llegir dades legacy: no pot ignorar el país nou i convertir una declaració FR en ES. No s'aplica fallback a V1 quan falla V2.
5. **Preparació #944:** reemplaça només país/identificació de la proposta per valors declarats i hi afegeix procedència `OPERATOR_DECLARED`. Després de l'assembler compartit, incorpora `id_type/id_country` a billing per evitar que es perdin. **No es modifica l'assembler de #871 ni el seu càlcul d'imports.** Builder i hash inclouen els camps i la procedència.
6. **Confirmació:** exigeix país amb procedència. No-ES o tipus no NIF exigeixen la dependència fiscal #942; si no està instal·lada, falla tancat. Amb ella, es reutilitza `FiscalRecipientIdentificationBoundary::assertReadyToIssue`: FR + NIF propi espanyol és diferent de FR + document estranger. Els tipus 02..06 es poden conservar en draft, però **IDOtro amb flag OFF → 409**, sense emissió. Tipus 07 continua rebutjat; no s'ha aprovat política nova.
7. **Preview del servidor:** `fiscal_confirmation_ready` i `fiscal_confirmation_error` separen una proposta llegible d'una proposta emetable. La UI impedeix l'acceptació si el servidor exigeix dades/revisió o falta permís. Aquesta comprovació pura no registra cap acceptació, factura o pagament.
8. **Emissió i recuperació:** es conserven els wrappers transaccionals de #944/#852. El perfil fiscal guarda el payload exacte, incloent país/tipus/procedència. Reintents equivalents reutilitzen evidència; canviar tipus, jurisdicció o país produeix un hash diferent i no reescriu la versió anterior. No s'afegeixen dades retroactivament a perfils antics.

**Documents i notificacions:** el lot no emet PDF ni CHARGE ni correu independent. Conserva la cua/document per UUID i la recuperació idempotent ja descrites. El 503 de pàgina, proxy i documents es manté. No hi ha rutes fiscals antigues restaurades.

## Contrast amb codi-drive i original

Es manté el manifest per fitxer del dossier 03. Els fitxers ja adaptats de UI/proxy continuen sobre el codi modern, preservant rutes relatives, CSRF, polling documental i guards. `InvoiceBeforePaymentRecipientInput`, el dispatcher i els runners són peces noves sense homòleg fiscal equivalent que calgui promocionar des de codi-drive. El client continua únicament al seu front propietari #852. Els nous camps viuen al JSON/versionat existent: no es crea ni s'aplica una migració.

`original/` i `codi-drive/` intactes; el generador fiscal original continua substituït. Ni les dades de l'alumne ni el text d'entitat original es reutilitzen com a prova documental del receptor.

## Proves executades i abast real

[Evidència amb comandes, resultats i blobs](../../05-proves-i-evidencies/UC-069/2026-10-16-receptor-v2-conjunt.json). PHP 8.3.6 amb mbstring i Node 24.19.0; fonts selectives de les candidates, **no checkout complet**.

| Suite | Resultat |
| --- | --- |
| Sis runners SIF de confirmació/gates/persistència/preparació/HTTP/província | **80 PASS**; inclou dobles PDO i d'assembler en la suite seam |
| Preparació amb repositoris de font simulats però assembler/builder/hash/confirmació/comanda reals | **9 PASS**, també reexecutats amb assembler #871 i política #942 |
| Mètodes unit de tot el validador HTTP | **11 PASS**, múltiples vectors interns |
| Validador INTRANET / client antic | **67 PASS / 1 PASS** |
| Signador aïllat / signador + dispatcher | **22 PASS / 25 PASS**; els casos conjunts inclouen els aïllats |
| Receptor HMAC/ACL/validador real sobre JSON del client | **15 PASS**, inclou vectors Unicode reconciliats; transport i claim de nonce simulats |
| Entrada central UC004 | **6 PASS** per Reflection abans de dependències; no emet factura |
| JavaScript executiu / comprovacions estàtiques | **17 PASS / 12 PASS**, sense DOM real |
| Suite monetària propietària #871 | **13/13 mètodes PASS**, inclou cèntims, subcèntims, floats i guards |
| Sintaxi | **50 PHP PASS**, parse JS/CJS i YAML PASS |

Vectors nous: país explícit amb procedència; ES per defecte no acceptat silenciosament; FR + NIF espanyol; FR + document d'un altre país amb flag OFF; país/doc modificats durant una preview; jurisdicció diferent en replay; persistència de metadades; V1 només preview; confirmació sense país/downgrade rebutjada; servidor antic rebutja V2. Les assercions històriques que esperaven només província o confirm V1 queden **SUPERADES PER aquest contracte V2**, conservant-ne els vectors d'IDs, consentiment, imports i fingerprint.

No sumar reexecucions com a E2E diferents. **NO EXECUTAT:** SQL/nonce únic/locks/dues sessions, emissió transaccional MySQL real, HTTP/TLS/sessió/CSRF/navegador, Redsys/worker, PDF/QR/XML/AEAT/SMTP, dades/hosting/PRE/PROD. Es mantenen les verificacions ajornades; no es fa cap migració ni activació.

## Defecte de dependència encara reproduït a #945

**UC069-WEB-IDTYPE-945 — FAIL reproduït a la combinació de branques, no corregit amb una implementació competidora.**

- Fitxer propietari: `sif/src/Service/CourseBillingConfirmationPolicy.php::normalize`, #945 blob `2dc9ead86bc858822a8f07011152fadd80205ccf` al tall.
- Entrada sintètica vàlida per forma: país FR, NIF espanyol propi i `billing.id_type=NIF`.
- El normalitzador reconstrueix billing amb una llista que **descarta id_type/id_country**. El resultat no conserva `id_type`.
- Alimentant aquell resultat a la política real #942, `assertReadyToIssue` retorna **422**, perquè un domicili estranger no permet inferir el tipus documental.
- Diagnòstic executable `sif/tests/diagnostics/uc069-web-recipient-contract.php` (exit 1 mentre persisteixi el defecte). Prova executada amb els dos blobs exactes: `id_type retained: no; Consumer UC087 denies: 422`. No és una emissió ni un cobrament; no extrapolar a totes les variants.
- Depèn del front #945 conservar i validar la identificació condicional en els seus confirmadors/formularis i fer el preflight abans del cobrament, amb #942. No se n'han modificat els fitxers en aquest lot. Aquest defecte impedeix certificar **UC-069 global WEB/PAY** encara que el tram INTRANET ja sigui implementat.

## Què resta i què ja no és un pendent de codi propi

**Implementat per al recorregut INTRANET UC004:** acceptació explícita, captura de província/país/identificació, HMAC V2, validació, snapshot/hash/procedència, evidència atòmica, guard central, replay i bloqueig d'incompatibilitats. La compatibilitat de l'assembler de #871 està provada localment sobre la candidata; no consta integrat a main.

**Dependències de codi:** el defecte concret de #945 anterior i el consentiment multireceptor de #856 mantenen els seus fronts propietaris. No s'utilitza l'estat global d'UC-014/#885 com a substitut d'una troballa de confirmació fiscal; cada dependència s'ha d'acceptar per la seva frontera. No es reimplementen aquests fronts.

**Decisió/validació fiscal:** habilitació dels identificadors estrangers i política de tipus 07 continuen pendents; el seu bloqueig no és una exclusió comercial aprovada ni un flag autoritzat. **Integració/entorn:** consolidar #944/#852 amb #942/#871/#945 i el registre de decisions, després verificar configuració efectiva, dades i proves d'entorn amb autorització. Un codi en branca no acredita desplegament.

**UC-069 global continua PARCIAL.** El present lot completa el codi acotat d'INTRANET i documenta amb prova el bloqueig WEB que correspon a un altre front. Cap merge, deploy, FTP, migració, flag ni diners/dades reals.
