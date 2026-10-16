# UC-087 · Barrera de presència UTF-8 i reauditoria respecte al main actual

**16/10/2026 · ESTAT PARCIAL / NO-GO.** Aquesta addenda es limita a UC-087 i dependències estrictes; no substitueix els dossiers 00–05 ni acredita cap activació fiscal, integració a main o desplegament.

## Baselines i decisions consultades

- Main llegit: **23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c**. AGENTS.md, README.md, documentacio/README.md, sif/README.md, protocol DEC-GOV-2026-10-11-01 i registre de decisions comprovats.
- Branca propietària **#942** revisada inicialment a **f82275f9c16b42c84aaa755711a0b6cca562182d**, amb ancestre e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7; comparació de GitHub respecte al main: **diverged, 69 ahead / 383 behind** abans d'aquest lot. La PR era OPEN/DRAFT/mergeable=false. No s'ha fet rebase ni merge.
- Registre de decisions de main: **no contenia DEC-UC087 ni UC-087** en aquest tall. La decisió parcial DEC-UC087-DADES-FACTURACIO-2026-10-16-01 és a la #942 i no es pot donar per integrada. Es manté país fiscal ES inicial i modificable, independent del tipus i país del document; classificació fiscal internacional i NIF substantiu pendents.
- Caps dependents llegits en aquest tall: #945 036e16993e9e6fb3e2c759052d2ee94671a297d5; #880 6d54db7d71b82061309f7cfb2a6dc301b4ee9884; #944 385f7ce45930cbf2245471bd28ca6b379bd15b64; #852 f2f4227942982356e3f63481d3d7e1eee382c88d; #856 20d6c19006d14aaa048c3996a0fc064a2e4fab66. **Codi de branca, no de main.**

## Incidència de codi resolta dins de #942

El congelador fiscal ja refusava una província ES feta només d'espais Unicode, però exigia els altres camps de factura completa (name, address, cp, city, country) exclusivament amb trim ASCII. Per tant, una adreça, ciutat o CP amb U+00A0 o U+2003 podia passar la barrera d'inalterabilitat. A més, InvoicePayloadValidator acceptava un nom fiscal fet únicament d'aquests blancs i el podia lliurar al congelador.

**Corregit sense alterar llistes de camps, política internacional, quanties ni exceptions F2:**
- sif/src/Aeat/FiscalSnapshotFactory.php: comprovació UTF-8 de caràcter no blanc als camps **ja obligatoris**; manteniment de la regla de província ES existent, de la no imposició de província estrangera i de la via F2.
- sif/src/Service/InvoicePayloadValidator.php: mateixa comprovació per name/nif en l'entrada inicial; els identificadors són després validats pel guard de classificació existent.
- sif/tests/run-uc087-issuance-boundaries-no-db.php: **31 assertions de regressió afegides**, inclosos sis valors nuls semànticament per quatre camps, sis rebutjos precoços del nom i un receptor accentuat legítim.
- sif/tests/run-uc087-unicode-presence-pure.php: mateixa font PHP de 736 bytes executada localment i publicada amb SHA Git blob **cef9148edb9821cc39610981b4c07e5024b50856**; 11/11 PASS en PHP 8.4.24, lint PASS. 
- .github/workflows/uc087-issuance-boundaries-no-db.yml: inclòs el runner pur, lints dels dos fitxers executius i manteniment del runner complet.

**Commits executius publicats:** 0ea0d971a9a33e415f513a85785de3fbcfc3a6bd (factory), a69fa036b7a948526583422e3d4bfd0307868e45 (validator), ba8f6a9c29113ae7c8f08aae0a6f701db3439e94 (runner complet), 00d75d870897a56118569080d78a199e6ba36c96 (runner pur), db50970b40517681dddbb7e9146cd13c216c1220 (workflow). Els canvis s'han rellegit byte a byte després de publicar.

## Recorregut i recuperació: què acredita aquest lot

1. PAY/WEB de #945 captura país del domicili i classificació documental condicional, amb consentiment, sessió, nonce i preflight. Quan no hi ha dades vàlides, el formulari ha de permetre corregir-les; no crear intenció ni cobrament fictici.
2. SIF rep la petició signada, torna a validar amb CourseBillingConfirmationPolicy i congela el billing al snapshot de la intenció de Redsys. La mateixa clau/DS_ORDER no pot substituir el receptor congelat silenciosament.
3. InvoiceService → InvoicePayloadValidator comprova els camps d'identificació; FiscalSnapshotFactory congela les dades abans d'escriptures irreversibles; InvoiceRepository/RegistrationSnapshot → FiscalMapper/XmlCodec → registre, cadena i cua AEAT. Aquest lot només modifica el validador i el congelador, **no** els writers, les transaccions, el mapper, XML, impostos o hashes.
4. PDF/QR/custòdia, outbox i notificacions són consumidors del resultat immutable. Els errors d'emissió/registre no es resolen reescrivint factures o inventant cobraments. Un error postemissió deriva a UC-074/093; els errors de callback a conciliació/incident, sense duplicar DS_ORDER.
5. Dades obligatòries només-blanc/UTF-8 invàlid → 422 abans de congelar; IDOtro amb flag OFF → 409 al guard existent; discrepància d'identitat congelada → conflicte. Aquests resultats són de revisió de codi i fixtures, **no E2E ni prova de transport real**.

## Comparació selectiva de procedència i propietats

| Grup necessari | Estat |
| --- | --- |
| InvoiceService, InvoiceRepository, XmlCodec, orquestració, PDF/QR i cua | Infraestructura **ja consolidada en main**, sense certificació de circuit UC087 complet. No substituir. |
| FiscalMapper, RegistrationSnapshot, InvoicePayloadValidator, FiscalSnapshotFactory | **Adaptats a #942, pendents de promoció/integració**. Preservats decimals exactes del mapper de main; els dos últims reendurits en aquest lot. |
| FiscalRecipientIdentificationBoundary i AeatRecipientCountryCatalog | **Nous en branca #942**; encara absents de main. Còpies deliberades exactes a #945/#880; no fer promoció competitiva. |
| WEB/PAY confirmadors, quatre formularis, confirmació signada/preflight | **Adaptats i pendents de promoció a #945**; no editats aquí. |
| ManualRectificationPayloadBuilder i proxy | **Adaptats i pendents de promoció a #880**; recuperen NIF/IDOtro original immutable. No editats aquí. |
| Operador UC004, confirmació V2 i HMAC | **Adaptats a #944/#852**, main manté 503 d'operació. No editar gates ni activar. |
| PACK/GRUP multi-receptor | **Pendent** de materialització del contracte complet segons #856; claus basades només en NIF no validen IDOtro. |
| original i codi-drive, documents UML històrics | **Substituïts o pendents de determinar** segons ruta. Mai restauració literal ni promoció documental automàtica. |

**Procedència verificada:** original/web/pagina_confirmacio_inscripcio_automatic.php i codi-drive/web-actual/pagina_confirmacio_inscripcio_automatic.php comparteixen blob 63dd6b3dba3c8ed887990d58cb54125cde05fa4c; WEB canònic diferent 8aeea6f0af50b9feb4aee144ffa38b9fc3bad77c. Client PAY codi-drive 81b6a19ce97c2f03a161fc4fe894abb2c1cc044b → WEB canònic 5d448ab6b97cc2a29b5bbb4fba683176072099b6. Entrada INTRA codi-drive 11bd88665214e41d3aa16d03608e12311fe7c60c → main e68b876180456466fe96e76fa7bbcd866f3477d6. L'evolució és deliberada, no error per divergència. Arbres original/codi-drive intactes.

## Defecte detectat en dependència compartida; no crear implementació competidora

**UC087-IDOTRO-WHITESPACE-01 (pendent de correcció coordinada abans de cap GO internacional):** FiscalRecipientIdentificationBoundary::toAeatIdentifier usa trim ASCII i una regex XML que encara admet un IDOtro fet només de NBSP, amb una longitud de 1–20. Un probe PHP 8.4.24 ha reproduït l'acceptació per les comprovacions de forma internes. Amb el gate OFF l'emissió d'IDOtro continua bloquejada; si s'activés sense corregir això, la dada invisible seria admissible pel filtre de forma. 
- Fitxers propietaris: sif/src/Service/FiscalRecipientIdentificationBoundary.php a #942, còpia SIF/WEB a #945 i còpia SIF a #880. **El mateix blob b83f70603bc935ead72e357b34b1b40fb2ab7f5b** es manté en els quatre emplaçaments llegits; no s'ha editat ni creat una implementació rival.
- Prova de regressió pendent: document amb només U+00A0/U+2003 sota entorn local sintètic amb gate ON ha de ser 422, sense arribar a mapatge, congelació ni intenció. Cal sincronitzar les còpies i reexecutar la paritat abans de qualsevol merge.
- Independents d'aquest defecte: verificació real de NIF/NIE/CIF, admissibilitat de IDOtro 02–06/07 per jurisdicció, receptor estranger UC004 i multireceptor: **PENDENT DECISIÓ / VALIDACIÓ FISCAL**. No presumir-los aprovats.

## Proves i estats independents

- **PASS EXECUTAT:** PHP 8.4.24, lint i 11/11 valors del runner pur byte-identificat a GitHub; vegeu l'evidència del mateix lot.
- **REVISIÓ ESTÀTICA:** fitxers abans/després comprovats contra blobs reals de #942 i comparacions de procedència; 31 assertions noves preparades al runner integrat. No són PASS executats.
- **NO EXECUTAT:** runner integrat exacte amb autoload, suites mapper/XML/XSD i regressions conjuntes al HEAD final, MySQL, rollback/replay, HTTP TLS/HMAC, navegador, Redsys, PDF/QR, correu, AEAT, DEV/PRE/PROD. Les dades i els secrets d'entorn es validaran en la fase ajornada.
- **CI:** al HEAD anterior f82275f9 no constaven runs associats ni status checks. La mera presència del workflow no acredita resultats del nou HEAD.

**SUPERADA PARCIALMENT** la comprovació de presència amb trim dels camps fiscals de factura completa descrita al tall 05; es mantenen la prova executable no integrada i totes les altres limitacions d'aquell dossier. No fusionar ni desplegar automàticament; #942 necessita reconciliació selectiva amb main actual i decisions de validació pendents.
