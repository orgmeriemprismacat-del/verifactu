# UC-020b — Staging WEB→SIF: errors PDO de lectura, sense operació fantasma (24/10/2026)

**Propietària:** PR #973; baseline de main `62755589d449ea8ba2ce49a43f37bf2987e4bd74`. Aquest lot no desplega ni activa endpoints.

## Defecte reparat

`SensitiveDiscountPendingCommercialStager::one/all()` ja comprovava `prepare` i `execute`, però convertia `fetchAll()=false` en una llista `[]` i `fetch()` excepcional en error no normalitzat. En la ruta que revalida `web_dev.inscripcions`, el rebut acadèmic i l'esquema InnoDB abans de crear/reutilitzar `SIF.commercial_operation`, una lectura tècnicament fallida **no pot comptar com absència legítima** ni continuar fins a una creació alternativa.

**Canvi publicat dins la PR propietària:**
- `sif/src/Service/SensitiveDiscountPendingCommercialStager.php@5d83edaf8dbdefa4868d9a202b0f0b7cbcf5d45e`: `one()` i `all()` mapegen excepcions PDO de fetch a `SifException::unavailable`; `fetchAll` no-array falla tancat; no canvia l'algoritme del mutex, la idempotència o la classificació pendent sense dret fiscal.
- `sif/tests/run-uc020b-web-commercial-stager-fakepdo.php@eead7f71c28a623c52bc4faa8530e96d59dffe72`: injecta error de `fetch` de la connexió SIF i error de `fetchAll` de WEB, exigeix 503 i absència d'operació SIF escrita.
- `sif/tests/uc020b_stage_fetch_failclosed_source.test.cjs@d00b08843f61b42d0d968b76e80a917ce9759573`: 11 invariants de codi i regressió.

**Proves executades:** 11/11 PASS V8 estructural amb `node:fs/path/assert` simulats i fonts de GitHub de la branca. **NO EXECUTAT:** PHP FakePDO nou en checkout, `php -l` exacte, MySQL dues connexions, HTTP/HMAC, WEB/PAY/Secretaria, Redsys, factura i AEAT. No atribuir PASS dels commits anteriors de #973 al codi actual sense reexecució.

**Recuperació:** en error de lectura, resposta d'indisponibilitat i cap nova operació comercial; un reintent legítim amb la mateixa request immutable haurà de revalidar des de WEB i SIF. Un COMMIT SIF incert s'ha de reconciliar, mai assumir «no existeix». `IDPAG=0`, `PAGAMENT=0` i absència de dret fiscal es mantenen fins a aprovar la política documental.

**Pendents funcionals no substituïts per aquesta correcció:** categories 5–8, rols/grants, retenció, proveïdor privat de consentiment, tanca de pagaments a tots els canals i integració selectiva de #973 amb main/UC116. Sense merge, DDL, flags, FTP ni desplegament.
