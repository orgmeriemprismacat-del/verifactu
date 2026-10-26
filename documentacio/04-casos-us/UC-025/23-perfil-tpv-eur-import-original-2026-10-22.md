# UC-025 — Perfil EUR i paritat d'imports del CSV TPV

**Data:** 22/10/2026. **Estat:** codi candidat a la mateixa PR #916 DRAFT; no integrat a main, sense deploy o DDL.

## Fonts i contracte
- Main observat en començar: `0f26c771c20e01863a66637d59e715ebeece1566`. Branca #916 abans d'aquest canvi: `38d122c4ae7e82fb0cc2f1a74dda0575f84d5884`. Les PR #927 i #976 mantenen la propietat dels gateways i de release; no s'editen.
- `codi-drive/intranet-actual/ajax/alumnes/analitzarFitxerTPV.php` i el perfil V2 són fonts històriques de comparació, no prova d'una exportació bancària real. La V2 acceptava `EUROS` (columna 9) i ignorava `IMPORTE` i `MONEDA`.
- Risc: un `EUROS` convertit o inconsistent podia coincidir amb el cobrament del SIF sense que el fitxer declarés una operació en EUR. No equival a prova de liquidació bancària.

## Codi C-025-TPV-CURRENCY-SCOPE
- El perfil posicional de 13 columnes passa a `REDSYS13-EXACT-V3`; preserva capçalera, hash de bytes, ordre literal, exclusions, cèntims exactes, dates, 5.000 registres màxim i `review_id`.
- Per a una fila `AUTORIZADA`, només es permet `MONEDA=EUR` després de normalització; `IMPORTE` i `EUROS` han de ser imports vàlids i iguals en cèntims exactes. Quan no concordin, retorna 422 abans de custòdia i comunicació al SIF. Es permeten representacions equivalents `1.234,56` i `1234.56`.
- Aquesta és una **restricció defensiva del perfil sintètic**, no l'aprovació d'una política bancària per altres monedes. Si l'export bancari real inclou variants legítimes, cal versionar un perfil específic verificat amb proves i decisió explícita, no endevinar la conversió.
- La nova versió també separa la clau idempotent generada per `TpvReconciliationUpload` de la V2; no reinterpreta silenciosament diagnòstics immutable ja emesos.

## Proves i estat
- La fitxa de contracte `sif/tests/Contract/Uc025DiagnosticWorkflowTest.php` adapta els casos positius al parell d'imports coherent i incorpora `testParserFailClosedOnUnsupportedCurrencyAndIncoherentEuros`.
- El runner `intranet/tests/uc025-parser-currency-no-db.php` prova el parser complet en un CSV sintètic sense BD. Quan `mbstring` falta al PHP CLI local, només aquest runner declara *shims* mínims de UTF-8 per a proves; no s'instal·len al codi productiu ni acrediten equivalència amb mbstring o export bancari real.
- **NO EXECUTAT** per aquest commit: workflow SQL/HTTP, MySQL8, permisos d'entorn, banc real/format real, HMAC, navegador/DEV/PRE. Es registraran PASS únicament després d'execució confirmada.
- **SUPERADA PARCIALMENT** la interpretació dels dossiers V2 que validava l'import `EUROS` però no comprovava la moneda ni l'import original. Es preserven els documents històrics. No merge, FTP, migració, flags ni pagaments.

## Execució reproduïda sobre els blobs exactes · 22/10/2026

`php intranet/tests/uc025-parser-currency-no-db.php` **13 PASS / 0 FAIL** (3 files EUR vàlides i 10 rebutjos de moneda/import incoherent), `php -l` dels dos PHP: **PASS**. `git hash-object` local coincideix amb GitHub: parser `5ded59113c241bfc2f9d6faee1d16b88de74961f`, runner `66f6757f9354e76c54cc4b96951a67993f81411e`.

PHP CLI 8.4.24 sense `mbstring`: el runner inclou només shims sintètics de validació UTF-8 i `iconv`, sense alterar la classe productiva. No acredita equivalència amb `mbstring` natiu ni format real del banc. [Evidència JSON](../../05-proves-i-evidencies/UC-025/2026-10-22-guard-parser-regressions.json).

## Extensió de regressions del parser complet · 22/10/2026

Sense carregar SIF ni cap base de dades, `intranet/tests/uc025-parser-currency-no-db.php` amplia els 13 casos originals amb 11 comprovacions estructurals: BOM UTF-8, Windows-1252, text CSV citat amb salt de línia, devolució, exclusió de denegada, capçalera reordenada, estat enganyós, ordre fórmula, data impossible, màxim de 5.000 registres i fitxer sense moviments autoritzats. **24 PASS / 0 FAIL** amb PHP CLI 8.4.24 i `php -l` PASS per al parser i el runner.

Classe completa byte-idèntica a GitHub: `5ded59113c241bfc2f9d6faee1d16b88de74961f`. Runner ampliat byte-idèntic: `a47d4c25181db43897cae18ed01a3d9317aba967`. Només el runner defineix shims UTF-8 per manca de `mbstring`; això no substitueix proves amb l'extensió real ni un export bancari acreditat. [Evidència](../../05-proves-i-evidencies/UC-025/2026-10-22-parser-v3-24-regressions.json). **SUPERADA PARCIALMENT** la fotografia de 13 casos, conservada.
