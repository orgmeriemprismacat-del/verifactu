# UC-019 · Implementació tancada i integrada a main · 17/10/2026

**ESTAT VIGENT:** **IMPLEMENTADA I INTEGRADA A `main`** per al recorregut UC-019/UC-019a/UC-019b, mitjançant el [merge #1076](https://github.com/orgmeriemprismacat-del/verifactu/pull/1076), SHA `013171efcc02ba0974211900107cf104375399a1`, verificat després de fusionar. Implementació original #1060 i canvis propietaris selectius #996/#978 preservats. **Validació de PHP/Node integrats, dades, entorn DEV/PRE, Redsys i fiscalitat: PENDENT**. **Desplegament, activació de flags i DDL real: NO EXECUTATS**.

Aquesta actualització és un **tancament d'implementació**, no un GO de producció. Els fragments històrics inferiors que diuen «en branca» o «merge pendent» són fotografies anteriors, **SUPERADES PER #1076**, conservades per auditoria. Els tests que GitHub Actions no ha arribat a executar NO es presenten com a superats.

---

**Estat de codi:** **IMPLEMENTADA EN BRANCA D'INTEGRACIÓ** per al recorregut UC-019/019a/019b revisat. **Estat d'integració a main:** PENDENT de merge de [#1076](https://github.com/orgmeriemprismacat-del/verifactu/pull/1076), no es pressuposa integrada. **Estat de validació en entorn:** PENDENT. **Estat de desplegament:** NO DESPLEGAT / FLAGS OFF.

Aquest és un canvi de **criteri d'informe**, no una aprovació fiscal, canvi comercial, autorització de desplegament ni resultat de proves inexistents. No es pot mantenir «IMPLEMENTACIÓ PARCIAL» **només** perquè faltin tests de servidor/host, migracions aplicades, SMTP, Redsys, AEAT o acceptació per l'usuària. Aquests són gates diferents que es gestionaran després de pujar el codi. Si es descobreix un error o falta un camí funcional concret, reobrir l'estat d'implementació amb fitxer i prova del defecte, en lloc de dir genèricament «encara no validada».

## Per què el codi es considera codificat

1. **Matrícula ordinària afiliada:** entrada WEB, autorització de tarifa per servidor incloent tipus4 amb pricing general OFF, mateix pany/commit UC107, snapshot de base/descompte/net per matrícula, lector SIF immutable i factura amb discount d'afiliació. El helper falla tancat en manca d'esquema/InnoDB/valor dubtós.
2. **Curs finançat per USOC (potes alumne/entitat):** classificació separada `ENTITY_FINANCING`, tarifa contractual a `descomptes.PREU`, quote congelada, pagador alumne i obligació d'entitat diferenciats; els serveis d'emissió/cobrament i factura d'entitat ja són al nucli i es preserven, no es reemplacen.
3. **Validació de secretaria i recuperació:** sessió i HMAC; estat pendent/aprovat/denegat; journal SIF i oferta WEB immobilitzada; outbox idempotent i accés `usoc2`, sense tractar el token com a autorització de cobrament.
4. **Denegació d'afiliació:** oferta ordinària (tipus0, descompte0) o AP (tipus1, descompte acreditat), `VALID_DESC=2` sense falsejar l'aprovació, alumne assumeix el 100% del net i USOC 0; prova WEB + darrera decisió COMMITTED SIF; UI, POST i consumers interns, acceptació expressa de preu, nonce de facturació vinculant. DS_ORDER i saldo/factura protegits per guards existents.
5. **Reintents/seguretat i release:** controls de concurrència Redsys, font única IDPAG, lector de curs únic, cèntims exactes, manifest complet de fonts, SQL de migració preparada i tests offline escrits.

**No queda identificat en el recorregut revisat cap hook UC-019 pendent d'escriure o classe de negoci pendent d'incorporar a #1076.** Les antigues frases «guard #996 pendent de codificar», «writer #978 pendent de connectar» són **SUPERADES PEL commit d'integració** `16eefcae2894f11316d4e248d5e9ae9ac2774ca1`; no vol dir que #978/#996 s'hagin fusionat a main ni que la resta de les seves UC estiguin integrades.

### Correccions de codi trobades després de compondre la branca

- `sif/src/Service/PrismaStudentCourseCheckoutService.php`, blob actual `b9d6f71770e36272ddc2b60cf04f6cc3d9fb78b6`: `ANY` escapada com a columna SQL al SELECT d'AP. Per a la **nova denegació USOC**, el caller intern conserva els bytes exactes de `DS_ORDER`, sense `trim()` i amb el patró Redsys del productor públic. Per a **UC-020/AP ordinària**, preserva el comportament heretat i les proves d'integració que fan servir ordres sintètiques `UC020ORDER...`: no s'ha modificat aquesta altra UC.
- `sif/tests/uc019-integration-code-ownership.test.cjs`, blob `fb1614c96a1853a6f6d2c7695c80475b815b03d2`: dues regressions afegides. Verificació estàtica del text GitHub exacte **5 PASS/0 FAIL** (quotes SQL, valors raw, regex i test); no inventar una execució de la suite Node/PHP sencera.

### Evidència de codi vs validació ajornada

- **Comprovació estructural feta sobre el primer commit compost:** 34/34 punts de connexió de WEB/PAY/SIF i existència física de 904 SIF + 124 WEB + 653 WEB runtime del manifest.
- **Evidència dels últims canvis:** 5/5 verificacions estàtiques de la correcció SQL/DS_ORDER i existència de regressions versionades. Les execucions offline prèvies de les PR originals consten en els seus dossiers; no es transfereixen automàticament a aquest nou HEAD.
- **Preparades però NO EXECUTADES en aquest HEAD:** `node sif/scripts/preflight-uc019-integration-offline.cjs` (PHP lint i suites PHP/Node) i `.github/workflows/uc019-integrated-offline.yml`. GitHub Actions `completed/failure` abans de registrar steps i els logs no són accessibles; és un **bloqueig de prova/CI**, no una absència de funcionalitat codificada.
- **A validar després de pujar el codi:** execució autoritzada de DDL/grants/triggers i conversió de les taules WEB a InnoDB si la BD real ho requereix; proves de sessions/dades, SMTP sink, Redsys test i recuperació, AEAT/PDF/QR, actors i fiscalitat per entitat, i E2E DEV/PRE. Sense aquestes verificacions no hi ha GO operatiu ni certificació tributària.

### Definició general aplicable a totes les UC

`IMPLEMENTADA` descriu només que el recorregut de producció, alternatives, recuperació, models, serveis, persistència prevista, permisos/guards i proves offline raonables estan **programats i connectats**. `PROVADA LOCALMENT`, `VALIDADA EN ENTORN`, `INTEGRADA A MAIN` i `DESPLEGADA` són camps independents. Una prova pendent en un hosting encara no accessible no rebaixa l'implementació. Una dependència funcional realment incompleta sí; documentar-la amb la classe/ruta exacta.

**No executat ni autoritzat:** merge a main, DDL/dades, flags, FTP/deploy, SMTP real, Redsys, emissió fiscal ni cap operació d'entorn.
