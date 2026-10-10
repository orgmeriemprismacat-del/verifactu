# UC-007 · Lot 5 — model d'usuari i revocació efectiva de rols (09/10/2026)

**Canvi acotat:** preparar `intranet/Usuari.php` a partir del codi desenvolupat i provar que l'actor SIF no conserva rols revocats. **No es migra `inc/comprovarSessio.php`, cap AJAX ni cap fitxer `Intranet.php`; no desplegar.**

## Baseline i comparació ORIGINAL / DESENVOLUPAT / FINAL

- **ORIGINAL immutabilitzat:** `original/intranet/Usuari.php`, blob `2cf8fc924a4c4eb04c64cbed74c68d946f1457f6`, 186 línies. `setRols($rols)` *acumula* rols i no revoca cap concessió existent.
- **DESENVOLUPAT de contrast:** `codi-drive/intranet-actual/Usuari.php`, blob `1b24e7839b3950be3ec9449f7a32bfa79a143e91`, 203 línies. Conserva la interfície existent i afegeix `replaceRols($rols)` (línies 189–199), que substitueix l'array, normalitza amb `trim`, omet buits i duplicats.
- **PROMOGUT a la branca:** `intranet/Usuari.php`, **mateix blob Git** `1b24e7839b3950be3ec9449f7a32bfa79a143e91`; no s'ha copiat un `Intranet.php` d'1,48 MB ni s'ha modificat l'original.
- **CAMÍ DE SESSIÓ NO PROMOGUT:** `original/intranet/inc/comprovarSessio.php` (`4077aeff9d2a63a5071a579abe7ef59434b66728`) invoca `setRols`; `codi-drive/intranet-actual/inc/comprovarSessio.php` (`43cd0fe69ff80a89de3120091bf1a60dc82538d5`) invoca `replaceRols`. La correcció aïllada de la classe **no revoca els rols en producció** fins que el flux real de sessió cridi `replaceRols` en el moment adequat i autentiqui credencials vigents.
- **FINAL proposat:** recarregar i substituir els rols de BD després de validar credencials/session; denegar quan la sessió no és vàlida; autoritzar el menú amb `LegacyInvoiceReadAuthorization` i l'objecte factura amb el SIF; conservar el `setRols` històric només per compatibilitat en fluxos no de refresc.

## Prova reproduïble amb PHP real (no fake de la classe)

`intranet/tests/test-uc007-role-revocation.php` (blob `8aba0e2e1c3cae68e7f743f09d67e928049ce91e`) inclou el **fitxer promogut exactament**, un `Text` de prova i el `intranet/SifAuthenticatedActor.php` ja present a main (blob `74f5970bf8bb12ff68cf00cce93b71d19b10f4b7`).

```bash
bash intranet/tests/run-uc007-role-revocation.sh
```

- **PHP 8.4.24 CLI: 12/12 PASS, 0 failed.** Comprovats `php -l` dels tres PHP: 0 errors sintàctics.
- Blobs de la classe, actor i test verificats amb `git hash-object` contra GitHub: `1b24e783...`, `74f5970b...`, `8aba0e2e...`, respectivament.
- Cobreix: rols originals absents, `setRols` additiu (contrast), reemplaçament que elimina permisos anteriors, lectura denegada de rols revocats, rols nous autoritzats, normalització/deduplicació, revocació total, serialització d'objecte amb allowlist `Usuari/Text` i actor SIF amb només rols vigents.
- No executa `comprovarSessio.php`, consulta mysqli, SMTP, HMAC, HTTP ni flux de navegació. La serialització de l'usuari **no** prova que la sessió de producció sigui segura.

## Dades contrastades d'Intranet.php (rectificació del lot 4)

La lectura d'arxius grans havia retornat falsament contingut buit. Amb metadades de GitHub i consulta de contingut REST s'ha confirmat:

| Arxiu | SHA Git | Mida real |
|---|---|---:|
| `original/intranet/Intranet.php` | `1d7ffcab5eaf13231f262520d7f75ad6979cbf13` | 1.475.034 bytes |
| `codi-drive/intranet-actual/Intranet.php` | `daf685915414f923cec6becf07a20b127d52ee2f` | 1.484.356 bytes |
| `codi-drive/intranet-nova-canvis-verifactu/Intranet.php` | `85ba427e683281a9649163cf1dc225be7ae098bb` | 1.414.883 bytes |

Els mètodes fiscals/legacy principals consten a l'original i al desenvolupat: `consultaRolsEdiicio`, `mostrarTotesFacturesUsuari_Factures`, `modalConsultaInformacio_Factures`, `guardarDadesFactura_Factures` i `anularFactura`. **Pendent de comparar cada cos**, no fer translació massiva.

## Gates fins a lliurament

1. Contrastar `original/intranet/Intranet.php` vs `codi-drive/intranet-actual/Intranet.php` per acció i mètode, no per absència suposada.
2. Preparar adaptació de sessió `comprovarSessio.php` amb dependències completes `ConnexioIntranet`, `ConnexioWeb`, `Text`, `Usuari`, missatges i objectes `Intranet`, sense promoció prematura.
3. Un cop en entorn real, **provar revocació** amb rol retirat a BD després d'iniciar la sessió, renovació del rol, actor SIF i accés a dues factures amb polítiques FULL/MINIMAL.
4. Revisar `LegacyInvoiceReadContext::open()`: gestió de `ob_start()` quan el `require` falla, `chdir`, `unserialize` amb classes allowlisted i reserialització; provar errors 401/403/5xx.
5. Coordinar amb PR [#301](https://github.com/orgmeriemprismacat-del/verifactu/pull/301) i [#321](https://github.com/orgmeriemprismacat-del/verifactu/pull/321), encara DRAFT, i amb UC-001/UC-042/UC-080 per a AJAX i documents.

**Estat:** fitxer nou preparat + tests PHP passats en entorn aïllat; integració de sessió, CI, MySQL i producció **pendents**. Aquest lot per si sol **no autoritza cutover**.
