# UC-057 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-057.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-057-mantenir-optimitzar-bd-sif.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 2 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

MigrationRunner inventaria fitxers, compara migracions aplicades amb hashes i executa pendents; inspect revisa esquema esperat; retenció, optimització i verificació de registres fiscals són procediments diferents.

Hi ha 2 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [MigrationRunner::migrate()](../../../sif/src/Database/MigrationRunner.php#L26). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/aeat/operations.php

[Codi local](../../../sif/public/api/aeat/operations.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: read_roles, reconcile_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [23](../../../sif/public/api/aeat/operations.php#L23) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [45](../../../sif/public/api/aeat/operations.php#L45) | `))->authenticate(` |
| [63](../../../sif/public/api/aeat/operations.php#L63) | `(array) ($config['aeat']['read_roles'] ?? [])` |
| [67](../../../sif/public/api/aeat/operations.php#L67) | `(array) ($config['aeat']['reconcile_roles'] ?? [])` |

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
| [MigrationRunner](../../../sif/src/Database/MigrationRunner.php#L5) | [files](../../../sif/src/Database/MigrationRunner.php#L9), [seedFiles](../../../sif/src/Database/MigrationRunner.php#L19), [migrate](../../../sif/src/Database/MigrationRunner.php#L26), [seed](../../../sif/src/Database/MigrationRunner.php#L110), [expectedSchema](../../../sif/src/Database/MigrationRunner.php#L169), [inspect](../../../sif/src/Database/MigrationRunner.php#L195) | `2b8bebe7dce9683dc25d049db7f71e0811a308f8e24835bb1df0b5a18cc90d79` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
