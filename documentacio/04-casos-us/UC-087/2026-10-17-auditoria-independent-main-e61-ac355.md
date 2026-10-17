# UC-087 · Auditoria independent de main i dependències de promoció (17/10/2026)

> **ESTAT: PARCIAL · NO-GO FUNCIONAL.** Aquest dossier és una auditoria nova sobre les fonts actuals, no una declaració de completitud, una aprovació fiscal ni una autorització d'activació. **Cap runtime modificat**: els deltes que falten tenen PR propietàries obertes, i reimplementar-los aquí crearia competència. S'ha executat i versionat evidència PHP real sobre blobs exactes i s'han revalidat procedència, conflictes i recuperació. Cap merge, deploy, FTP, DDL, flags, ni dades reals.

## Tall i fonts llegides

- **main primer tall:** \`e61fb18b00840cf59219fb6d20077e73304e186c\`.
- **main reconsultat abans de publicar:** \`ac3558285aa6c37c4125fd9b18f0358f644b980f\`. Compare GitHub: **19 commits ahead / 0 behind**, només fitxers de **UC-107** modificats; cap fitxer del recorregut UC-087 revisat s'ha alterat entre els dos SHAs. Branca documental creada des d'aquest segon SHA.
- **#1063** (nucli pur UC-087) i **#1065** (decisions UC-069/087/088) **MERGED**; els blobs dels seus fitxers verificats existeixen a main.
- **#942** \`6850eb349c9c1f521920d765205ebb3fbd6adce9\` (**OPEN/DRAFT**, mergeable=false): propietària del mapper AEAT, freeze, guards finals, regressió Unicode i fitxes UC-087.
- **#945** \`10022160e8ca47c076b248e470a33402af5e31ec\` (**OPEN/DRAFT**, mergeable=false): captura/confirmació WEB/PAY i preflight UC-128.
- **#880** \`ce3f64160f71cb7ff30f89475e36744d76fcb600\` (**OPEN/DRAFT**, mergeable=false): rectificació UC-005 i classificació del receptor original.
- **#928** \`8cf7871fb97b282d39ab9d0343b995140aee2c04\` (**OPEN/DRAFT**): PDF/QR/custòdia i paritat UC-087.
- **#1067** \`fbb2d4c189d056abbc1ea62135d13d01150f1fa7\` (**OPEN/DRAFT**), **#1073** \`cc8606d2754e7f7327b98d3bfd38cdda26475ff5\` (**OPEN/DRAFT**), **#1083** \`43c963231580817a296e66056b9331cdd9a8b4d0\` (**OPEN/DRAFT**, apilada sobre #1073): operador UC004-V2/UC-069, consentiment, autenticació HMAC i guards transversals. Les candidates **no** estan integrades a main.
- **#856** \`622a653e53f15e000f0f438577165c8aa4d9c9ab\` (**OPEN/DRAFT**): guard monoreceptor/multireceptor PACK. **#962 MERGED**: el worker compartit rebutja explícitament múltiples receptors no suportats.
- Fonts de governança revalidades: \`AGENTS.md\`, \`README.md\`, \`documentacio/README.md\`, \`sif/README.md\`, \`00-control/01-governanca/registre-decisions.md\` (blob \`3bec19bac4effc3b2b12569475ad79b7a05c624a\`), \`PROTOCOL-DECISIONS-2026-10-11.md\` i \`DEC-UC087-DADES-FACTURACIO-2026-10-16.md\` (blob \`a97ca51809a5f91bc0251b89917af76af070d49a\`).
- Dossiers històrics **00–15 de #942** llegits selectivament; [dossier 13 integrat](13-integracio-nucli-pur-2026-10-17.md), [dossier final #942/15](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc087-foreign-recipient-boundary-20261016/documentacio/04-casos-us/UC-087/15-guard-final-aeat-i-dependencies-2026-10-17.md), [criteris internacionals proposats #942/14](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc087-foreign-recipient-boundary-20261016/documentacio/04-casos-us/UC-087/14-criteris-internacionals-pendents-2026-10-17.md). No es promociona cap fitxa històrica sense revalidació.

**Decisió vigent:** país fiscal de domicili **ES per defecte**, modificable, però **país de domicili ≠ país/tipus documental**. Captura de document, nom fiscal, adreça, població, província i país; subjectes **participant, pagador, receptor fiscal i contacte** diferents si escau. Una persona domiciliada a FR amb **NIF espanyol explícit** no és per això un \`IDOtro\`; sense \`id_type\` no se li inventa classificació. La representació tècnica \`IDOtro\` 02–06 no equival a suport fiscal internacional autoritzat. \`SIF_UC087_IDOTRO_ISSUANCE_ENABLED\` **OFF**. Tipus 07, cens, política de CP no-ES, matriu internacional i receptor múltiple: **PENDENT DECISIÓ / VALIDACIÓ FISCAL**. No reinterpretar des d'una proposta de PR com si fos aprovada.

## Recorregut verificat i errors

1. **Captura/confirmació.** WEB té \`web/inc/CourseBillingConfirmation.php\` i formularis CURS/GRUP/PACK/REGAL; main confirma dades, pagador i nonce però el contracte \`id_type/id_country\`, la província ES estricta i el rebuig prepagament d'IDOtro tenen millores **a #945**, no a main. Una confirmació no pot moure's a un nou \`DS_ORDER\` o reusar-se amb receptor/import diferent sense reconfirmació i reconciliació.
2. **PAY → SIF.** \`RedsysCoursePaymentIntentService::createForPayCheckout\` consumeix \`CourseBillingConfirmationPolicy::normalize\`, compara la dada congelada amb un intent existent i ha de denegar declaracions incompatibles **abans de Redsys**. A main, aquesta política encara accepta NIF de 5–20 caràcters i no transporta la classificació nova; #945 n'és propietària. El client WEB canònic afegeix HMAC i \`billing_confirmation\`; no copiar el client antic de codi-drive.
3. **Emissió central.** \`InvoiceService\` valida la factura i \`InvoiceRepository::createInvoiceGraph\` construeix \`FiscalSnapshotFactory::freeze\` → \`RegistrationSnapshot::invoice\` → \`FiscalMapper\` / \`RecordFactory\`. **Main encara no invoca \`FiscalRecipientIdentificationBoundary::assertReadyToIssue\` als tres límits** ni fa la selecció NIF/IDOtro al mapper. A #942, el mateix guard s'executa en normalització i abans del freeze i del primer SELECT de cadena AEAT, inclòs un \`fiscalSnapshot\` introduït per una altra entrada. Rebuig tècnic **422** abans de segellar, \`IDOtro\` OFF **409**; sense crear registres fiscals ficticis.
4. **Persistència.** Si supera validació i el servei és autoritzat, la transacció del SIF escriu \`factura\`, \`factura_linia\`, \`factura_registres\`, \`fiscal_chain_state\`, \`fiscal_queue\` i relacions/outbox condicionats; el resum del destinatari i la identificació fiscal són immutables. No afirmar que la BD/taules estan desplegades: no hi ha lectura MySQL/host en aquest lot.
5. **Registre AEAT i documents.** \`FiscalMapper\` construeix el choice \`Destinatarios.IDDestinatario.NIF\` o, a #942, \`IDOtro\`; \`XmlCodec\` valida XML i XSD versionats. PDF/QR es renderitza de l'\`fiscal_snapshot\` congelat, no del perfil actual; la paritat de text postal i formats pertany a #928, encara candidata. \`fiscal_queue\`, documents i outbox/notificacions són consumidors posteriors; **no** acrediten per si sols legitimitat del receptor abans de l'emissió.
6. **Intranet.** El proxy \`intranet/ajax/alumnes/sifFacturaAbansPagar.php\` de main comença amb \`http_response_code(503); return;\` (límit real, no una UI activada). La V2 signada, consentiment literal, rol/actor/evidència i client HMAC es reparteixen entre #1067/#1073/#1083; cap \`flag\` per si sol obre aquests endpoints. V1 consultiva no es pot interpretar com una confirmació V2.
7. **Rectificació i recuperació.** #880 ha incorporat en branca la lectura de tipus/país de la identificació original immutable per a rectificatives; **main no** pot recuperar íntegrament la classificació de #942 de manera general. Corregir dades **abans** d'intenció/efectivació requereix una nova confirmació. Després d'emissió, utilitzar UC-005/074/093, traça i criteri fiscal; **mai** \`UPDATE\` silenciós sobre factura/registre AEAT, reescriptura de \`DS_ORDER\` ni devolució bancària fictícia. Si s'ha cobrat i falla la factura, reconciliar el pagament sense fingir un nou cobrament. Entrades d'operador no activades retornen **503**, sense suposar que s'ha executat la cadena.

### Matriu de consolidació i procedència

| Fitxer / frontera | SHA main o origen | Classificació | Acció i propietari |
| --- | --- | --- | --- |
| \`sif/src/Aeat/AeatRecipientCountryCatalog.php\`, \`FiscalRecipientIdentificationBoundary.php\`, \`SpanishNifControlDiagnostic.php\` | \`9a52221e\`, \`18baaabd\`, \`7c58ccee\` | **Ja consolidats** #1063 | Preservar, no duplicar; diagnòstic NIF no és cens |
| \`sif/src/Service/FiscalTextXmlGuard.php\` | main \`c1ef7bff\`; #942 \`e909bb94\` | **Consolidat parcial / adaptat en branca** | #942 rebutja \`Cf\` incrustats; 4 regressions negatives reproduïdes en main |
| Quatre runners purs \`run-uc087-(recipient,country-xsd,xml-text,nif-control)\` | main \`8d42fba\`, \`3254b704\`, \`099d37fc\`, \`dfc859b3\` | **Ja consolidats** | #1063; revisió local d'XML/NIF acotada; altres dos runners no executats |
| \`sif/src/Aeat/FiscalMapper.php\` | main \`a57f8938\`; #942 \`fa439b16\`; #1067 \`a0b56530\` | **Adaptats / pendent promoció selectiva** | #942 \`NIF/IDOtro\`, #1067 longitud UTF-8 sense mbstring: combinar ambdós, no copiar fitxer complet |
| \`sif/src/Service/InvoicePayloadValidator.php\` | main \`5d479ef1\`; #942 \`5291d8e2\`; #1067 \`bbab9fe1\` | **Adaptats / pendent promoció selectiva** | #942 XML+identificador, #1067 metadades actor/rol UTF-8: combinar hunks |
| \`sif/src/Aeat/FiscalSnapshotFactory.php\`, \`RegistrationSnapshot.php\` | main \`e8aa13be\`, \`5fc0cbe0\`; #942 \`b6436987\`, \`add111be\` | **Adaptats en #942** | Revalidar destinatari abans de freeze i abans de PDO; propietat #942 |
| \`sif/src/Repository/InvoiceRepository.php\`, \`InvoiceService.php\`, \`XmlCodec.php\` | \`5b988e6b\`, \`c3fa4183\`, \`098def05\` | **Ja consolidats com a infraestructura, UC incompleta** | Preservar transacció, registre fiscal, hash, cua; no reintroduir writer legacy |
| \`web/inc/CourseBillingConfirmation.php\`, \`sif/src/Service/CourseBillingConfirmationPolicy.php\`, formularis PAY | \`23de856a\`, \`7ef1d698\` | **Adaptats en #945, pendent promoció** | Captura, CSP, nonce, país/document, Unicode i província ES |
| \`intranet/ajax/alumnes/sifFacturaAbansPagar.php\`, client/confirmació UC004 | \`e68b8761\` | **Adaptació de main amb hard 503 / altres deltes en #1067** | Conservar 503; no habilitar sense autorització ni evidència HMAC/actor |
| \`sif/src/Service/ManualRectificationPayloadBuilder.php\` | \`c914d23d\` | **Pendent promoció des de #880** | Recuperar identificació del registre original immutable |
| \`sif/src/Service/VerifactuFiscalPdfRenderer.php\` | \`62c65ba0\` | **Adaptació pendent #928** | Paritat destinatari postal/fiscal, custòdia/QR, sense re-render fiscal |
| \`codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php\` → \`web/SifRedsysCourseIntentClient.php\` | \`81b6a19c\` → \`5d448ab6\` | **Substituït/adaptat** | Main afegeix client modern signat i confirmació |
| \`codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php\` → \`web/pagina_efectuar_pagament_automatic.php\` | \`a3a56208\` → \`361cfe89\` | **Adaptat** | No restaurar cap via de pagament antiga |
| \`codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagar.php\` → canònic | \`11bd8866\` → \`e68b8761\` | **Substituït/limitat** | 503 expressament mantingut; no ressuscitar endpoint anterior |
| \`original/web/PagamentCursAutomatic.php\`, \`original/web/pagina_efectuar_pagament_automatic.php\` | \`8d319194\`, \`8f3487a2\` | **Substituït, històric immutable** | No promocionar escriptures fiscals legacy |
| \`billing_profile_history\` / \`sif_audit_event\` d'operador | #1067/#1083, sense comprovació de BD | **Pendent de determinar en entorn** | Evidència atòmica i esquema MySQL han de verificar-se abans de confirmació |

**No confondre diferència amb origen i defecte:** les millores HMAC, immutabilitat, gates 503, imports exactes i PDFs fiscals són evolució volguda respecte de codi-drive/original. Els blobs abreujats de la matriu són traçadors; els complets dels fitxers crítics figuren a l'evidència.

### Defecte reproduït, propietat i prova

**UC087-XML-CF-01 (main; corregit només en #942):** \`FiscalTextXmlGuard::hasMeaningfulXmlCharacters\` de main accepta text visible que inclou \`U+200B\` (zero-width), \`U+202E\` (bidi override) o \`U+FEFF\` (BOM), i \`isAbsentOrMeaningful\` també accepta província estrangera que els inclou. No prova que cap factura real sigui afectada.

- Font exacta main \`c1ef7bff110ba6864bebb650fbf64ee992d69808\`: **7 PASS / 4 FAIL** en 11 probes sintètics (4 acceptacions indegudes, codi de sortida 1).
- Font exacta de #942 \`e909bb94bb1af4f41c6726bfd42cf699ac527ef8\`: **11 PASS / 0 FAIL** en la mateixa prova (sortida 0).
- Runner natiu main \`099d37fcc2adde301bd2cba5e727c953734f3b96\` **32/32 PASS**, però sense els 3 vectors incrustats; runner owner #942 \`3912793070469d7ad69f14ad0f2d30a0a9aaf316\` **35/35 PASS**.
- **No s'edita aquesta classe ni el runner** perquè ja són deltes de la PR propietària #942. L'acceptació per \`main\` no és un \`PASS\` del nou requisit; cal promoure selectivament la correcció owner.

**UC087-UC069-MAPPER-01 (col·lisió pendent):** el \`FiscalMapper\` de #942 \`fa439b16...\` incorpora mapatge NIF/IDOtro però **no** incorpora el fallback de longitud Unicode sense \`mbstring\` de #1067/#1073/#1083 \`a0b56530...\`. I \`InvoicePayloadValidator\` de #942 \`5291d8e2...\` incorpora guards UC087 però no el fallback de la identitat actor/rol de #1067 \`bbab9fe1...\`. Defecte **d'integració candidata**, no una prova d'error E2E. **Dependència:** combinar les modificacions respectant els dos propietaris, després executar regressions conjuntes per a NIF ES, NIF espanyol i domicili FR, IDOtro OFF, Unicode, receptor d'empresa i F2.

## Execució de proves i límits d'evidència

**Entorn:** \`PHP 8.4.24 CLI\`, \`php -n\`, reconstrucció **parcial** de les fonts i runners natius extrets de GitHub; \`git hash-object\` de cada fitxer local concorda amb el Git blob publicat. \`php -l\` dels fitxers reproduïts **PASS**. Proves reexecutades el 17/10, no PASS heretats d'un altre HEAD.

| Comprovació real | Resultat |
| --- | --- |
| \`php -n sif/tests/run-uc087-xml-text-pure.php\` sobre main | **PASS 32/32** |
| \`php -n sif/tests/run-uc087-nif-control-diagnostic-no-db.php\` sobre main | **PASS 28/28**, cens **NO COMPROVAT** |
| \`php -n sif/tests/run-uc087-xml-text-pure.php\` sobre #942 | **PASS 35/35**, només branca |
| Probe independent de 11 vectors sobre guard main | **FAIL esperat 4 casos** (7/11 PASS) |
| Mateix probe sobre guard #942 | **PASS 11/11** |
| Inspectors de blobs i diffs \`FiscalMapper\` / \`InvoicePayloadValidator\` | **Revisió estàtica**, incompatibilitat de composició demostrada |
| Altres runners purs integrats \`recipient\` i \`country-xsd\`, suite completa / checkout íntegre | **NO EXECUTAT** |
| MySQL/transaction, HTTP/TLS/HMAC, concurrència i Redsys | **NO EXECUTAT** |
| PDF/QR, XML/XSD end-to-end, AEAT/cens, SMTP i DEV/PRE/PROD | **NO EXECUTAT** |

[Evidència versionada amb SHAs, vectors, ordres i resultats](../../05-proves-i-evidencies/UC-087/2026-10-17-auditoria-main-vs-942-exact-blobs.json). **No s'interpreta GitHub Actions amb jobs sense passos com un FAIL funcional PHP.** Tampoc es converteixen proves amb dobles en emissió real.

## Accions, propietat i gates de sortida

1. **Ja consolidat en main:** quatre classes/runners purs #1063 i decisions aprovades #1065. No copiar-los de nou, no editar ni forçar cap merge.
2. **Pendent de promoció selectiva propietària:** #942 mappers/freeze/registre/Unicode; #945 formularis/PAY/confirmació; #1067/#1073/#1083 contracte signat d'operador i guards de longitud; #928 PDF; #880 rectificatives; #856 multi-receptor. No obrir patches duplicats.
3. **Pendent de decisió i comprovació fiscal:** classificació IDOtro i habilitació, tipus 07, cens NIF, CP exterior/consistència PDF-XML, regles per N receptors reals amb 1 CHARGE. Mantenir OFF/fail-closed. **Cap decisió nova declarada aprovada.**
4. **Pendent de proves d'entorn quan s'autoritzi:** dades i esquema de PAY/SIF i operador, proves de replays i concurrència MySQL, HTTP autenticat, Redsys i refund/reconciliació, generació PDF/QR immutable, XML/XSD complet/AEAT, enviaments SMTP i DEV/PRE. Configuracions, permisos i certificats sense lectura ni modificació en aquest lot.
5. **GO UC-087:** només després de codi integrat i traçable, política fiscal resolta, regressions conjuntes executades, comprovació de documents i dades reals d'entorn, i decisió separada de desplegament.

**Actualització històrica:** al [dossier 13](13-integracio-nucli-pur-2026-10-17.md), l'afirmació «candidata pendent de merge» queda **SUPERADA PER #1063 MERGED** quant als vuit fitxers purs; es conserven la procedència i els avisos de no activació. Els dossiers 00–12 i 14–15 de #942 són antecedents en branca; les seves afirmacions de codi «no a main» només estan **superades parcialment** pel nucli pur #1063 i la decisió #1065, **no** pels serveis fiscals pendents. Aquest nou dossier no reclassifica en bloc \`documentacio-pendent-validacio/\`.

**Lliurament d'aquest lot:** auditoria i evidència executable documentades en PR independent; **cap implementació competidora i cap fitxer executable de producció alterat**. UC-087 **NO FINALITZADA**.
