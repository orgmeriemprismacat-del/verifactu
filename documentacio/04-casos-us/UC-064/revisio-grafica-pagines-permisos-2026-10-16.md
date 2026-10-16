# UC-064 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-064.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-064-reconciliar-candidata-codi-actual.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 3 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

Inspeccionar manifest/runtime i esquema i contrastar evidències per candidata són controls locals; comparar amb hosting i seleccionar fitxers promocionables continua requerint un tall i verificació remota.

Hi ha 3 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [RuntimeVersionInspector::inspect()](../../../sif/src/Service/RuntimeVersionInspector.php#L19). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/payments/register.php

[Codi local](../../../sif/public/api/payments/register.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [29](../../../sif/public/api/payments/register.php#L29) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [53](../../../sif/public/api/payments/register.php#L53) | `))->authenticate(` |
| [93](../../../sif/public/api/payments/register.php#L93) | `(array) ($config['payments']['write_roles'] ?? [])` |

### sif/public/api/redsys/callback.php

[Codi local](../../../sif/public/api/redsys/callback.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i RedsysSignatureValidator::decodeAndVerify. Signatura del proveïdor, no sessió d’usuari ni HMAC de l’API interna.

**Sessió/CSRF:** Callback de proveïdor: integritat de notificació signada, sense sessió/CSRF de navegador.

**Abast/autorització:** Coherència amb intenció i DS_ORDER al servei, evidència i serialització separades del worker. Retorn de navegador no prova cobrament.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [4](../../../sif/public/api/redsys/callback.php#L4) | `if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {` |
| [46](../../../sif/public/api/redsys/callback.php#L46) | `$payload = $validator->decodeAndVerify($_POST);` |
| [62](../../../sif/public/api/redsys/callback.php#L62) | `->decodeAndVerify($_POST);` |

### sif/public/sif/versions/actions.php

[Codi local](../../../sif/public/sif/versions/actions.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** Panell amb sessió pròpia i llançament autenticat; el servei aplica els rols de lectura/gestió.

**Sessió/CSRF:** actions.php comprova POST i X-CSRF-Token contra sessió; index.php gestiona el llançament.

**Abast/autorització:** No atribuir el TTL de VersionPanelSession a IncidentPanelSession. Comprovar rol per acció al servei.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [23](../../../sif/public/sif/versions/actions.php#L23) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [37](../../../sif/public/sif/versions/actions.php#L37) | `$actor = $session->actor();` |
| [38](../../../sif/public/sif/versions/actions.php#L38) | `$session->assertCsrf((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [RuntimeVersionInspector](../../../sif/src/Service/RuntimeVersionInspector.php#L7) | [inspect](../../../sif/src/Service/RuntimeVersionInspector.php#L19) | `daaf966283e75b8ee0bbf3bbe437500c2c7a6b917029615fb36774df29df89a9` |
| [SifVersionEvidenceVerifier](../../../sif/src/Service/SifVersionEvidenceVerifier.php#L8) | [verify](../../../sif/src/Service/SifVersionEvidenceVerifier.php#L18) | `0ca9ebd2ee2727bd36f75414846c42d6941e95b382cdf4315c5d2c86b2484a59` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
