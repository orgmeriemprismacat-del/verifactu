# UC-078 / UC-087 · Rebuig de dades XML invàlides abans de generar PDF immutable

**17/10/2026 · IMPLEMENTAT A PR PROPIETÀRIA #928, NO FUSIONAT.** Complement al dossier 05 de receptor AEAT immutable, sense canviar la custòdia, URL QR, moneda, imports ni cap factura ja emesa.

**Problema reproduïble:** el renderer només exigia un caràcter visible amb `[^\\p{Z}\\p{C}]`. Un nom/adreça/província amb lletra visible i U+FFFE/U+FFFF podia passar; el render HTML podria substituir el valor silenciosament, generant una representació diferent del snapshot immutable. Tot i que el congelador de #942 ja el rebutja per a noves altes, el lector PDF ha de protegir-se també davant un snapshot històric.

**Codi:** `sif/src/Service/VerifactuFiscalPdfRenderer.php@c7059e309a1aea9e4283ca5739fa712486fc5574`, commit `8ea0e3c583179391498702fd5ecd2c24d8e600ff`: abans de render, tots els camps de receptor F1/R1/R3/R4 exigeixen text significatiu i caracteres XML 1.0 permesos; província ES és obligatòria; no-ES és opcional però un valor present ha de ser XML-safe. F2/R5 segueix exempt de l'adreça completa. Sense noves dependències de codi competidores, tipus IDOtro ni flag.

**Proves:** unit del renderer `VerifactuFiscalPdfRendererTest.php@88158f330ad0c68ebd28c21469b3a49a78caea32`, runner real `sif/tests/run-uc087-pdf-postal-xml-no-db.php@9c0ae2d9b202f20d4aac4e18316d4135a01b5f64` i workflow `uc078-pdf-custody.yml@53741715a4095fd9b1939f6ec49196f5475f30f7`. PHP 8.4.24 local amb mètode **exacte** del renderer (2.027 caràcters; FNV32 `8d0b41aa`) inserit en classe mínima i `SifException` real: **33/33 PASS** amb `php` i **33/33 PASS** amb `php -n`, `php -l` PASS. La suite unit completa amb engine PDF, custòdia privada, SHA i QR òptic és **NO EXECUTADA** al nou HEAD.

No reclassificar IDOtro històric, no canviar dades fiscals després d'emissió. **Pendent integració i proves d'entorn ajornades; no merge, deploy, FTP, BD ni flags.**