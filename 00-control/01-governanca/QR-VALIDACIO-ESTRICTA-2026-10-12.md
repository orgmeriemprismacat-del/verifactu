# DEC-QR-2026-10-12-01 — Validació estricta del constructor QR

**ACORDADA:** encàrrec explícit de la responsable del 12/10/2026 en aquest xat:
substituir conversions permissives per decimals exactes i validació estricta;
rebutjar subcèntims, notació científica i dates impossibles.

Motiu: `number_format((float) ...)` arrodonia imports i `createFromFormat`
normalitzava dates/hores fora de rang. Alternativa descartada: generar una URL
amb un import o una data corregits silenciosament.

Abast: `sif/src/Service/AeatInvoiceQrUrlBuilder.php`, consumidor documental
`FiscalInvoiceDocumentModelBuilder` i UC-078. No altera criteris fiscals.

Contracte implementat: imports com a cadena decimal o enter, signe negatiu
opcional, entre 1 i 12 dígits enters i com a màxim 2 decimals. Sense exponents,
separadors de milers, espais, signe positiu ni `float` (no conserva la forma
decimal original). Canonicalització exclusivament textual de zeros; `-0.00`
esdevé `0`, `241.40` esdevé `241.4`, `999999999999.99` es conserva exactament.
`1.001`, `1.000` i `1e2` produeixen error 422.

Dates textuals: exclusivament `Y-m-d` o `Y-m-d H:i:s`, sense espais addicionals,
amb any 0001–9999. Es comproven errors/avisos del parser i equivalència exacta
del format. Dates inexistents, hores fora de rang i segons intercalars es
rebutgen amb 422. Es conserva suport per `DateTimeInterface` amb any vàlid;
aquests objectes ja representen una data resolta pel cridador.

DOCUMENTAT i IMPLEMENTAT localment. PROVAT/VERIFICAT: PHP 8.4.26, 13 proves
PASS / 0 FAIL (7 `AeatInvoiceQrUrlBuilderTest`, 6 `VerifactuFiscalPdfRendererTest`),
lint PHP del constructor i `git diff --check` correctes. Bateria dirigida
sense BD; no acredita suite completa, hosting ni CI. DESPLEGAT: no.

Traça: proves a `sif/tests/Integration/AeatInvoiceQrUrlBuilderTest.php`;
registre canònic a [registre-decisions.md](registre-decisions.md).
