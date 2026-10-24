> **REVALIDACIÓ A MAIN · 17/10/2026 · SUPERADA PARCIALMENT LA FOTO DE CANDIDATA:** #1063 ja està **MERGED** i les quatre classes i quatre runners purs indicats més avall ja són a `main@ac3558285aa6c37c4125fd9b18f0358f644b980f`. L'afirmació històrica «candidata / pendent de merge» d'aquest dossier només és **SUPERADA PER #1063** quant a aquests fitxers. **NO** estan integrats els deltes finals del mapper/guard/freeze de #942, els confirmadors #945 ni la cadena d'operador #1067/#1073/#1083. **IDOtro continua OFF; UC-087 PARCIAL / NO-GO.** [Auditoria independent de main i evidències executades](2026-10-17-auditoria-independent-main-e61-ac355.md). L'històric que segueix es conserva sense reescriure'l.

# UC-087 — Integració selectiva del nucli pur compartit (17/10/2026)

## Objectiu i límits

Candidata construïda **sobre main@ecaa987c6ee7a8b7fef177315af3bf7335e78b36** després del merge #871. Absorbeix una part **exacta, sense reimplementació** de la PR propietària [#942](https://github.com/orgmeriemprismacat-del/verifactu/pull/942), que també coordina el contracte amb [#945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945). No substitueix les PR d'origen ni autoritza encendre IDOtro, executar emissions internacionals o modificar els wrappers HTTP.

## Fitxers promovibles i procedència (SHA Git blob)

| Fitxer | Blob verificat idèntic a #942 |
|---|---|
| `sif/src/Aeat/AeatRecipientCountryCatalog.php` | `9a52221e441f0cf5f36d7eec1af5ab4cbb5a2180` |
| `sif/src/Service/FiscalRecipientIdentificationBoundary.php` | `18baaabd999c65a31ad5f10d9cb248bd982a3b3b` |
| `sif/src/Service/FiscalTextXmlGuard.php` | `c1ef7bff110ba6864bebb650fbf64ee992d69808` |
| `sif/src/Service/SpanishNifControlDiagnostic.php` | `7c58ccee07ae73fe7e8cf7ee73f387bc2ee47113` |
| `sif/tests/run-uc087-recipient-no-db.php` | `8d42fba11a520887846b8d8b19b49cc019e26ffe` |
| `sif/tests/run-uc087-country-xsd-no-db.php` | `3254b704caab01814673ac1e3bcecde4ae25e0f8` |
| `sif/tests/run-uc087-xml-text-pure.php` | `099d37fcc2adde301bd2cba5e727c953734f3b96` |
| `sif/tests/run-uc087-nif-control-diagnostic-no-db.php` | `dfc859b3f90b541c55949e7b61a38bd48b84bc42` |

Cada fitxer s'ha rellegit després de crear-lo; contingut i blob coincideixen exactament amb #942. No es modifica cap fitxer d'implementació existent al main.

## Compatibilitat comprovada

- El catàleg AEAT referencia l'XSD local `sif/resources/aeat/SuministroInformacion.xsd`, ja present a main amb blob **`4f1dff055944561b500db64d4a31921ae15a31d4`**.
- `sif/src/autoload.php` de main és `90a706911186688d3f4e81cdcd3ef137dddadbd8` i resol les classes sota `Prisma\\Sif`.
- `SifException.php` de main és `666b776e462322f5112b52908a178e9a026cc979`, amb 422 i 409.
- #942 i #945 tenien el **mateix blob** del guard fiscal al tall. Aquesta promoció facilita la futura integració de les dues propietàries; **no** certifica el contracte end-to-end.
- `SpanishNifControlDiagnostic` és només diagnòstic i **no** autoritza rebutjar automàticament identificadors vàlids sense decisió fiscal.

## No inclòs

No es promouen encara els canvis al `FiscalMapper`, `FiscalSnapshotFactory`, `RegistrationSnapshot`, `InvoicePayloadValidator` de #942 ni els formularis/confirmadors de #945, ni les rutes UC004-V2/#944 i client HMAC/#852. Aquestes peces requereixen resolució semàntica i regressions conjuntes, especialment `id_type/id_country`, CP no-ES, província opcional, XML i PDF.

**IDOtro OFF**; tipus 07 i validesa censal de NIF **PENDENT VALIDACIÓ FISCAL**. No hi ha cap executor multireceptor (front #856) ni s'ha modificat un worker Redsys.

## Proves

Els quatre runners purs s'incorporen **com a codi**, amb les ordres reproduïbles:

```bash
php -n sif/tests/run-uc087-recipient-no-db.php
php -n sif/tests/run-uc087-country-xsd-no-db.php
php -n sif/tests/run-uc087-xml-text-pure.php
php -n sif/tests/run-uc087-nif-control-diagnostic-no-db.php
```

**En aquest tall no s'han executat** en un checkout complet ni a CI; no es donen per PASS aquí. Els resultats previs de #942 es conserven atribuïts al seu SHA, no es reciclen com a resultats d'aquesta candidata. Abans d'autoritzar emissió: tests integrats, MySQL, HTTP/TLS, Redsys, PDF/QR, XML/XSD oficial, AEAT/SMTP i entorns amb gates OFF.

## Estat

**Codi pur consolidat en candidata, sense activació.** El merge de codi (si és aprovat i supera revisió) no és GO per UC-087/069/088, ni prova d'emissió internacional o cobrament multireceptor.
