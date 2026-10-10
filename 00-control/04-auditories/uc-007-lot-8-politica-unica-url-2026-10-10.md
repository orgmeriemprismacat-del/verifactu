# UC-007 · Lot 8 — política de lectura única per URL (10/10/2026)

**Abast:** correcció de seguretat *fail-closed* independent, només autorització de lectura de `/alumnes/factura/`. Sense cutover, sense migrar AJAX ni activar flags, sense escriure a `original/`, `codi-drive/` o `sif/`.

## Fonts i quatre estats

- **BASE `main` a l'inici:** `d2f361a75d02f614915fb9db4f1d2b7a24b5816f`. `intranet/LegacyInvoiceReadAuthorization.php` blob `3ca78423c89e1f9f102aafa42264dc72f2b1ed97`, línies 15–24: `WHERE URL = ? LIMIT 1` i només rebutja zero files.
- **ORIGINAL:** `original/` immutable; aquesta és una classe preparada a `intranet/` per PR #339, no una prova de la versió històrica.
- **ACTUAL PRODUCCIÓ:** **NO VERIFICAT**. No s'han consultat artefactes de desplegament o la BD real `apartats`.
- **DESENVOLUPAT:** es conserva la classe de PR #339 a `intranet/`, amb canvi mínim `LIMIT 2` + `num_rows() !== 1`, sense executar altres operacions. Classe candidata blob `72501505b15b5f8588584688f952959dbc50b6bb`.
- **FINAL:** exactament una política d'autorització per URL, consulta SQL parametritzada i denegació 403 quan n'hi ha cap o diverses; autorització per factura independentment al SIF.

## Problema i prova reproductible

`LIMIT 1` pot amagar polítiques duplicades, amb rols idèntics o contradictoris, i concedir accés segons la primera fila retornada. En la prova amb fake de BD que respecta el `LIMIT` SQL, el codi de base ha donat **3/5 PASS**: els dos casos amb URL duplicada concedien accés. La correcció ha donat **5/5 PASS** en PHP CLI 8.4.24, amb `php -l` de classe i test sense errors; el blob del test executat és `df324b4e911724e92823c9db211ffdfbea229679`.

Casos: una fila autoritzada, cap fila, rol buit, duplicat idèntic, duplicat contradictori. El runner canònic `intranet/tests/run-uc007-read-boundary.sh` incorpora el test nou sense eliminar el test original de PR #339. **Aquesta evidència cobreix només la prova dirigida, no implica haver executat el runner complet al servidor de GitHub.**

## Traçabilitat mínima

| Requisit / risc | Component / línia candidata | Dades | Prova | Estat |
|---|---|---|---|---|
| URL sense política | `LegacyInvoiceReadAuthorization::assertCanView()` :15–25 | `apartats.URL` | `no policy` | PROVAT amb fake |
| URL amb 2 polítiques | Id. `:16–25` | `apartats.ROLS_VISUALITZAR` | `duplicate identical/contradictory` | PROVAT amb fake |
| URL única i rol vàlid | Id. `:15–34` | `apartats` | `single valid policy` | PROVAT amb fake |
| Objecte factura aliè | `sif/src/Service/InvoiceQueryService.php` | `factura`, `fact_rels` | MySQL/HTTP cross-actor | PENDENT |
| Polítiques reals amb duplicats | Migració BD `apartats` | Índex/duplicats per URL | Preflight SQL de només lectura | PENDENT |

## Integració amb altres PR i bloquejos

- **#301**: rols FULL/MINIMAL a SIF i fitxa canònica. No es modifica ni es duplica.
- **#321**: paginació post-policy, rectificatives en cadena; no es modifica.
- **#409**: bootstrap de sessió i HMAC; l'IV llegat no queda autenticat. No es modifica.
- **#417**: context de lectura dependent de #409; encara no es consumeix.
- **#219**: PR extensa divergent, no fusionar directament.
- **#339 / #379**: autorització i substitució de rols ja en main; es preserven.

Abans de merge/desplegament: validar si `apartats.URL` és únic realment, identificar duplicats en preproducció, executar test original + nou sobre checkout real, CI, MySQL, sessió, HTTP 401/403/503, autorització a nivell de factura i regressions contra altres UC. Si existeixen duplicats legítims, aclarir model de polítiques abans d'activar el gate. No hi ha cap comprovació de producció ni desplegament d'aquest lot.

**Veredicte:** canvi acotat preparat per revisió en PR draft. **NO-GO de cutover i de lliurament funcional UC-007.**
