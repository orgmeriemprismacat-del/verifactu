# UC-009 — Evidència de preflight AEAT local a PAY-DEV (10/10/2026)

**Origen de l'evidència:** resultat JSON de `aeat-check.php` executat a `pay-dev.prisma.cat` i comunicat per l'operadora el 10/10/2026. Aquesta acta transcriu **només indicadors no sensibles**. No conté secrets, tokens, certificat, clau privada, rutes físiques, NIF personal ni XML fiscal.

**Abast:** verificació local PHP/configuració AEAT amb certificat instal·lat al runtime PAY-DEV de Comvive. **No equival a prova de connexió, remissió ni acceptació per l'AEAT.**

## Resultat comunicat

| Check | Resultat |
| --- | --- |
| `ok` | `true` |
| `runtime_secrets_loaded` | `true` |
| `sif_environment` | `development` |
| `aeat_mode` | `test` |
| `certificate.inspected` | `true` |
| `certificate.valid_to_utc` | `2027-11-17T15:16:00+00:00` |
| `certificate_usable` | `true` |
| `certificate_readable` | `true` |
| `certificate_password_present` | `true` |
| `openssl_extension`, `curl_extension`, `dom_extension` | `true` |
| `endpoint_https` | `true` |
| `test_endpoint_allowed` | `true` |
| `endpoint_allowed_for_mode` | `true` |
| `bundled_schemas_readable` | `true` |
| `bundled_schemas_integrity` | `true` |
| `evidence_directory_private` | `true` |
| `issuer_nif_present`, `system_id_present`, `system_version_present`, `installation_id_present` | `true` |
| `system_id_xsd_length` | `true` |
| `production_release_gate_ready` | `true` amb mode `test`, **no** habilita producció |
| `network_request_sent` | `false` |
| `database_query_sent` | `false` |

Els checks detallats `release_gate_*` són majoritàriament falsos per ser l'entorn de desenvolupament, sense aprovació productiva. `wsdl_https=false` i `xsd_readable=false` són comprovacions opcionals en el transport actual amb cURL i esquemes locals; no invaliden `ok=true`.

## Conclusions i controls pendents

- **PASS reportat**: càrrega de secrets, certificat PKCS#12 vigent i usable, configuració AEAT TEST, extensions i paquet XSD/WSDL local íntegre al runtime de PAY-DEV.
- **No provat**: autenticació TLS mútua davant AEAT, confiança/revocació/representació remota del certificat, consulta MySQL, estat de migracions, preparació de cua, resultats reals de SOAP ni emissió de factures.
- **No inferir** que la PR #457 estigui integrada o desplegada només a partir del JSON: falta identificar el commit exacte que hi ha a PAY-DEV.
- **Higiene obligatòria**: després de conservar l'evidència no secreta, retirar `htdocs/public/aeat-check.php` i `htdocs/private/config/aeat-check.token`; el token anterior comunicat al xat no es pot reutilitzar.
- **Següent gate**: verificar schema/migracions `sif_dev` i el flux UC-009 de la cua sense habilitar enviaments productius; després, prova controlada a AEAT TEST per la via del worker/transport i amb evidències request/response.
- **Producció**: NO-GO, sense autorització de release.
