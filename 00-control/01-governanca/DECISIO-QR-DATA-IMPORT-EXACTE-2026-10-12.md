# Decisió tècnica — QR AEAT: import exacte i data estricta

- **Data:** 2026-10-12
- **Estat:** aprovada per requisit explícit; pendent de validació de la PR i d'evidència E2E
- **Abast:** `sif/src/Service/AeatInvoiceQrUrlBuilder.php` i productors de PDF/QR que el consumeixen
- **Motiu:** no permetre que dades fiscals invàlides esdevinguin vàlides per arrodoniment o normalització silenciosa.

## Contracte

1. El total de la factura arriba al constructor del QR com un **decimal exacte** (`string` de DECIMAL SQL o enter). Els valors `float` es rebutgen, encara que siguin aparents valors de dos decimals.
2. Només s'accepta una quantitat decimal plana: signe negatiu opcional, 1–12 dígits enters i com a màxim dos dígits decimals separats per punt. No s'accepten subcèntims, notació científica, separadors de milers, comes, signes positius ni text afegit.
3. La canonicalització es fa **sense operacions en coma flotant**: es treuen zeros no significatius, es manté el signe negatiu de rectificatives amb valor no nul i `-0.00` esdevé `0`. No es canvia la representació RFC3986 de la URL.
4. La data és `YYYY-MM-DD` o `YYYY-MM-DD HH:MM:SS` amb camps zero-padded; `DateTimeInterface` és admès. Es validen data calendària (incloent anys de traspàs), any 0001–9999 i hora 00–23:00–59:00–59; no es retallen ni es normalitzen entrades invàlides.
5. Qualsevol entrada invàlida causa `SifException::validation` (**HTTP 422**) abans de generar URL, QR o PDF; el worker documental ha de gestionar la fallada del job, **sense reemetre la factura**.
6. El constructor conserva els paràmetres `nif`, `numserie`, `fecha`, `importe`, la codificació `PHP_QUERY_RFC3986` i l'etiqueta/nivell/cota QR vigents.

## Evidència i límits

- Proves dirigides: `sif/tests/Integration/AeatInvoiceQrUrlBuilderTest.php`.
- Runner sense BD: `php sif/tests/run-pdf-fiscal-unit.php` (incorpora les proves del constructor).
- És una política d'entrada de dades, **no** una verificació visual/decodificació del QR incrustat al PDF final.
- Abans de producció: executar PHP lint, proves dirigides i regressions del pipeline documental; revisar factures F/R i PDF final (lector QR extern, URL exacta).
- Aquesta decisió no autoritza desplegament ni substitueix gates AEAT, preproducció o publicació fiscal.

## Extensió de la frontera PDF (2026-10-12)

El registre fiscal immutable carrega `PAYLOAD_JSON`; la propietat `payload.totals.total` ha de ser **string decimal**. `VerifactuFiscalPdfRenderer::render()` rebutja explícitament un `float`, un `int` o un valor absent **abans** de passar-lo a `AeatInvoiceQrUrlBuilder`. No es permet convertir prèviament l'import a `string`, perquè una conversió `(string) 120.0` faria desaparèixer el tipus original i el validador estricte no podria detectar-lo.

**Prova de regressió:** `sif/tests/Unit/VerifactuFiscalPdfRendererTest.php` (total fiscal immutable `120.0` o `120` ha de fallar amb 422; el valor canònic `'120.00'` continua vàlid).

**Estat:** codi implementat en branca; prova real i promoció subjectes a les evidències pertinents. Aquesta extensió no modifica imports fiscals, factures persistides ni registres AEAT.
