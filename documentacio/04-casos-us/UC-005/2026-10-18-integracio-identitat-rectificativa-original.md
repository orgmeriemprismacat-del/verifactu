# UC-005/UC-087 · Rectificativa amb identificació fiscal de l'ALTA original (18/10/2026)

> **SUPERADA PARCIALMENT PER LA REVALIDACIÓ 26/10:** [nou tall](2026-10-26-auditoria-consolidacio.md). Els quatre PHP i regressions d’aquesta promoció ja existeixen a main, així com PDF/custòdia i descàrrega segura de #1170/#1177. Els runners d’imports i identitat s’han reexecutat (111 i 30 PASS). La nota següent conserva l’estat històric de la candidata, no el main actual. MySQL/entorn continuen NO EXECUTATS / AJORNATS.

> **ESTAT: CODE PROMOGUT EN CANDIDATA; NO A MAIN NI DESPLEGAT.** Abast acotat a conservar l'elecció immutable AEAT NIF/IDOtro, evitar suplantacions de receptor i validar imports monetaris exactes en el builder, CLI i proxy INTRANET. No implementa devolucions bancàries, cap nova figura fiscal ni autoritza emissió internacional. **IDOtro OFF** per defecte, prova integral PHP/MySQL/AEAT/entorn ajornada.

## 1. Font canònica, decisió i SHAs

- **Base:** `main@de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b` després de la promoció PDF/QR #1170 (el seu propi estat d'operació continua NO-GO).
- **Propietari:** [#880](https://github.com/orgmeriemprismacat-del/verifactu/pull/880), HEAD `ce3f64160f71cb7ff30f89475e36744d76fcb600`, encara OPEN/DRAFT. No s'ha modificat ni fet rebase de la seva branca.
- **Regles ja documentades a main:** [rectificativa/subsanació/anul·lació](../../06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md), [precisió monetària sense floats](../../06-compliment-aeat/decisio-precisio-monetaria-fiscal-2026-10-12.md), [receptor UC-087](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md). No s'aprova política fiscal nova; la factura original immutable no es modifica i una rectificativa **NO ÉS** una devolució.
- `sif/src/Service/FiscalRecipientIdentificationBoundary.php@18baaabd999c65a31ad5f10d9cb248bd982a3b3b` i `sif/src/Aeat/AeatRecipientCountryCatalog.php@9a52221e441f0cf5f36d7eec1af5ab4cbb5a2180` eren **ja idèntics a main** per #1063 i #1146; no s'han duplicat ni alterat.

| Runtime afectat | Blob main anterior | Blob #880 promogut exacte |
| --- | --- | --- |
| `sif/src/Service/ManualRectificationPayloadBuilder.php` | `c914d23d1d310454fb4a61c2e7c47fbcc0009478` | `f8e4ca27f4505986587ab8a4737076a78d2622fc` |
| `sif/scripts/preview-manual-rectification.php` | `6841956b67b504d320c0d1c79500e3863152230a` | `7e701e2b685a5b94c9a446ade0aa6f8b6b41b0f4` |
| `sif/scripts/process-manual-rectification.php` | `30fb8a26ead5a6d51aba48d81da39596437ea952` | `e0495acea2d6164662605e5da1eacf57698b9aa4` |
| `intranet/ajax/alumnes/sifRectificarFactura.php` | `f285aecfa988a923f3a0dfb441368cd737e3ae43` | `28e95b284d4a40dbc6f2f74425572ab4c9ce5854` |

## 2. Recorregut, errors i recuperació

1. **INTRANET → selecció d'original:** l'operador tria la factura original i formula `DIFERENCIES` o `SUBSTITUCIO`. El proxy existent valida tipus i imports, preserva `billing.id_type` i `billing.id_country` de la correcció **expressa**; no els dedueix de `BILLING_PAIS` ni de l'alumne.
2. **Contracte monetari abans de tocar DB:** el proxy rebutja arrays, floats, notació científica, imports amb més de dos decimals i valors fora del format pactat amb 422. Els CLI `preview` i `process` parsegen i validen imports en cèntims amb `DecimalAmount` **abans de carregar `config/sif.php`**. `iva_pct` és percentatge, no s'hi aplica la limitació de decimals monetaris com si fos una quantitat d'euros.
3. **Builder i ALTA congelada:** `ManualRectificationPayloadBuilder::forOriginalInvoice(..., $originalAeat)` llegeix un `RegistroAlta` original amb `Destinatarios.IDDestinatario`; exigeix un receptor (no N), i exactament una alternativa NIF o IDOtro. Compara número, identitat i referència original amb la factura SIF, i rebutja discrepàncies 422.
4. **País del domicili separat del país del document:** NIF espanyol declarat explícitament pot correspondre a domicili FR. Si l'original és IDOtro, preserva `IDType`, `CodigoPais` i `ID` exactes. Si la classificació original no hi és, el builder **no inventa** un tipus a partir del domicili. El gate UC-087 continua bloquejant nova emissió IDOtro amb 409 fins a decisió fiscal.
5. **Correcció d'identitat:** `DIFERENCIES` manté receptor original; `SUBSTITUCIO` pot portar document nou **només expressament declarat i validat**. Substituir per `NIF` retira un `id_country` estranger anterior quan no es torna a declarar. Codis Cf invisibles/U+200B/FEFF i registres NIF+IDOtro simultanis són invàlids.
6. **Emissió central:** una R té sèrie i numeració pròpies, referència a original i matriu d'impostos. Passa per `InvoicePayloadValidator`, `FiscalSnapshotFactory`, `RegistrationSnapshot`, `FiscalMapper`, `RecordFactory`; els registres són nous i encadenats. **No** s'edita la factura original, no s'assigna ni es retorna cap pagament i no es reconstrueixen dades fiscals a partir d'un import comercial sol.
7. **Error, replay i recuperació:** 422 per imports o identificació incorrectes abans d'emetre; 409 per IDOtro desactivat o identitat congelada discordant. Reintentar una entrada corregida exigeix recomprovar original i idempotència, no fer UPDATE sobre `fiscal_snapshot`. La verificació de concurrence/rollback i el circuit de devolucions pertanyen a proves/UCs separades.

## 3. Regressions importades, no-resultats i dependències

- **Imports exactes:** `sif/tests/run-uc005-money-boundaries-no-db.php@847842216870c6303cc6208c556ef177ae459843`, més workflow propietari `uc005-money-boundaries.yml@2ae97885bcdd8782a19f80b539988c8215011057`.
- **Receptor original immutable:** `sif/tests/run-uc087-rectification-identity-no-db.php@652b399d1b05a979548631dba2d90a60c8e8d7ad`, amb casos NIF domicili FR, IDOtro històric, límits gate OFF, format Cf i originals ambigus. Workflow `uc087-rectification-identity-no-db.yml@7309ce8b3bdf08366f301c5f57bcf6abf0a8c26f`.
- **22/22 controls ESTÀTICS de la candidata PASS**: entrada original immutable, exactitud de cèntims, rebuig floats, camps tipats i Unicode. No és una execució PHP. Els 12/111 PASS anteriors del propietari són evidències històriques de SHAs antics; **no transferir com a PASS** del HEAD actual.
- **NO EXECUTATS / AJORNATS:** runners PHP complets al checkout nou, PDO/MySQL, INTRANET HTTP/CSRF/HMAC, concurrència, idempotència real, PDF/QR actual, XML/XSD i AEAT, Redsys/devolucions, SMTP, DEV/PRE/PROD.
- **Dependències globals:** #1006 PACK, #856 multi-receptor, #928 PDF ja promocionat selectivament per #1170 però #876/#921/#923 segueixen pendents de descàrrega segura. La decisió de fiscalitat internacional no està aprovada.

**Resultat tècnic:** correcció UC-087 d'identificació original i precisió UC-005 reproduïda com a codi en aquesta candidata, encara sense merge/DDL/FTP/flags/deploy o declaració de UC-005 completa. [Font històrica i proves propietàries #880](https://github.com/orgmeriemprismacat-del/verifactu/blob/fix/uc005-audit-exact-money-20261014/documentacio/04-casos-us/UC-005/2026-10-16-uc087-identificacio-original.md).
