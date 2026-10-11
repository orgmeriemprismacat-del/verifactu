# UC-007 · Lot 8 — política de lectura única per URL (10/10/2026)

> **Port sobre `main` (11/10/2026):** l'evidència de 15/15 PASS pertany al checkout històric de #418; no demostra execució del HEAD integrat, MySQLi real ni validació de permisos de producció.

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

## Reauditoria 10/10 — compatibilitat efectiva amb MySQLi i nou main

Després del primer lot s'ha detectat un defecte anterior també en `main` de la PR #339: `LegacyInvoiceReadAuthorization::assertCanView()` cridava `$stmt->num_rows()`, **mètode inexistent de `mysqli_stmt`**; l'API real exigeix la propietat `$stmt->num_rows` després de `store_result()`. Els dos fakes històrics ocultaven l'error perquè implementaven el mètode inventat. Aquest lot el corregeix i canvia els dos tests a **propietat pública num_rows**, calculada a `store_result()`, per imitar MySQLi.

### Prova local exacta sobre els fitxers de la PR

- PHP CLI **8.4.24**, amb fitxers copiats al banc de proves amb **blobs Git identics**.
- `bash intranet/tests/run-uc007-read-boundary.sh`: **10/10** en el test històric + **5/5** en duplicats, **15/15 PASS**; `php -l` dels tres PHP **PASS**.
- Hashes de la correcció: classe `a3b88a836e5799ef581e4667abfab29532283acc`, test inicial adaptat `ba228c541446bdbdb5e70527e75efea589a859d1`, regressió duplicats `98185ec58e44f832cce00cfe1a93a774ea106750`, runner `4d5ba863645095c0e0ffcb2c2e69fc19096e498a`.
- **Límit essencial:** el PHP CLI local **no disposa de l'extensió `mysqli`**. Aquestes proves validen la classe real amb fakes més fidels, **no una connexió MySQLi real ni una base de dades**. La política d'unicitat `apartats.URL` tampoc s'ha confirmat a dades reals.
- `main` ha avançat al commit `b0e78ccddde6be4e216fa4e75a60441e480bd65e`. [PR #423](https://github.com/orgmeriemprismacat-del/verifactu/pull/423) d'UC-001 ja fusionada modifica `intranet/alumnes-factura.php`: GET-only, mode lector separat d'UC-005 i revalidació del dret de lectura. **És consumidor potencial de la classe corregida**; cal mantenir la compatibilitat de les autoritzacions i executar la prova real conjunta abans de merge.
- La candidata de [PR #301](https://github.com/orgmeriemprismacat-del/verifactu/pull/301), no fusionada, s'ha executat separadament en PHP CLI 8.4.24: els 4 blobs originals (classe `9b684ed9da47c893265ac65fc1ebaf107f480f27`, test `879aece6581b21d3a85f2a9f63e293df89d88587`, `SifException` `666b776e462322f5112b52908a178e9a026cc979` i `Assert` `d0d2e652fd7129cc9009d9fd1091e0ef1230721f`) coincideixen amb el banc de proves; **5/5 mètodes unit PASS**, sense MySQL/HTTP. Aquesta evidència **no aprova** encara el merge de #301.

**Revisió de control:** no fer merge ni desplegar només per aquests PASS; comprovar `apartats.URL` i connexió MySQLi real, la revocació de rols i integració del lector UC-001 abans de publicar.
