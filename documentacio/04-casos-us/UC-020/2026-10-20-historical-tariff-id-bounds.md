# UC-020a · Identificador de tarifa històrica AP: límit enter i origen USOC denegat

**Tall 20/10/2026.** Repositori `orgmeriemprismacat-del/verifactu`. Base `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`; implementació exclusivament a la [PR #1162](https://github.com/orgmeriemprismacat-del/verifactu/pull/1162) (DRAFT, sense merge). Governança contrastada amb `AGENTS.md`, el registre de decisions i els dossiers UC-020; **no s'aprova cap política comercial/fiscal nova**.

## Defecte demostrable a la frontera de preu

`sif/src/Service/LegacyPrismaStudentPriceSnapshotResolver.php` resol la tarifa que era vàlida a la data de matrícula, compara el preu amb `A_PAGAR` i congela imports del descompte Alumne PrisMa. La ruta especial de denegació USOC exigeix una oferta congelada de secretaria, no la tarifa d'avui.

El mètode `positiveInt` original convertia un decimal arbitràriament llarg directament a `(int)`. Amb PHP 8.4 de 64 bits, `9223372036854775808`, `18446744073709551615` o `0009223372036854775808` es **saturen a `9223372036854775807`**, i es podria consultar o comparar un identificador de tarifa diferent del que constava al context. La ruta USOC denegada també feia una conversió `(int)` independent abans de comparar `ID_PREU` amb l'oferta. No s'ha reproduït cap tarifa errònia amb una BD real: el problema és de tipus PHP i queda demostrat offline.

## Correcció selectiva (cap SQL ni decisió canviats)

| Peça | SHA Git verificat |
| --- | --- |
| Resolvedor AP de la branca #1162 abans | `5a4fe6ad7cbd590bc73a72d1588b8fe683495047` |
| Resolvedor corregit, mateixa ruta canònica `sif/` | `2eda2cef8e9e93d2de567f2accf1e2140abb29f1` |
| Regressió nova `sif/tests/run-uc020a-historical-tariff-id-bounds-offline.php` | `6d198f6880269ec91d3975798ad36cbe1d9c85cd` |
| Excepcions SIF no modificades | `666b776e462322f5112b52908a178e9a026cc979` |

El mètode normalitza els zeros inicials i **compara la longitud i els dígits amb `PHP_INT_MAX` abans de convertir**. Rebutja zero, signes, decimals no enters, notació científica i desbordaments amb `SifException::validation(422)`. El cas `0005` continua resolent l'ID 5. La comprovació es fa **abans de qualsevol consulta**, tant per a la tarifa AP històrica ordinària com per al cas d'USOC denegat, que reutilitza el mateix ID numèric validat. No es modifica l'algorisme de tarifes, imports, snapshots, SQL ni el contracte fiscal existent.

**Procedència:** ADAPTAT del fitxer SIF canònic de #1162; no s'ha promocionat ni modificat `original/`, `codi-drive/`, els fitxers WEB (#963/#1052/#1156/#973) ni el checkout compartit (#1060). Les anteriors millores PDO fail-closed queden intactes.

## Evidència executable i estat

[Regressió i resultats amb hashes exactes](../../05-proves-i-evidencies/UC-020/2026-10-20-ap-price-id-boundary-22-pass.md). Prova **sobre el fitxer PHP complet de producció**, amb `PDO/PDOStatement` sintètics i sense connexió MySQL:

- PHP CLI **8.4.24**, classe abans byte-idèntica `5a4fe6ad...`: **16 PASS / 6 FAIL**, exit 1. Les fallades cobreixen casts saturats en el mètode i absència de rebuig precoç a les dues rutes `resolve`.
- Classe corregida byte-idèntica `2eda2cef...`: **22 PASS / 0 FAIL**, exit 0. Inclou preu base 120 €, tarifa AP 90 € i descompte 30 € per `ID_PREU='0005'`.
- **`php -l` de classe, test i `SifException`: PASS**; `git hash-object` local coincideix amb GitHub per als fitxers executats.

**NO EXECUTAT i ajornat:** MySQL real, dues sessions, Carnet Jove SOAP, WEB/PAY HTTP, proves de pagament Redsys, facturació SIF/PDF/QR/AEAT, CI amb passos, DEV/PRE/PROD i migracions. **Aquest lot es pot provar localment però no certifica l'UC completa**. Cap merge, DDL, secrets, flags, FTP ni desplegament.
