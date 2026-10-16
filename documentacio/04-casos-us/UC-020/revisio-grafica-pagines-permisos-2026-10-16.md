# UC-020 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-020.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-020-aplicar-alumne-prisma.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 1 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

La policy avalua historial d'Alumne PrisMa; el checkout prepara oferta i intenció amb preu autoritatiu; els canvis de tarifa/fallback necessiten conservar versió i estat de validació; les PR de denegació no s'incorporen per citar-les.

Hi ha 1 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [PrismaStudentCourseCheckoutService::stageAndCreateIntent()](../../../sif/src/Service/PrismaStudentCourseCheckoutService.php#L57). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/redsys/course-intent.php

[Codi local](../../../sif/public/api/redsys/course-intent.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Rol PAYMENT_CHANNEL explícit després de HMAC. Abast i coherència del recurs al servei invocat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [28](../../../sif/public/api/redsys/course-intent.php#L28) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [51](../../../sif/public/api/redsys/course-intent.php#L51) | `))->authenticate(` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [PrismaStudentCourseCheckoutService](../../../sif/src/Service/PrismaStudentCourseCheckoutService.php#L28) | [stageAndCreateIntent](../../../sif/src/Service/PrismaStudentCourseCheckoutService.php#L57) | `fc2d2e0247c11a529434e1a6cd1984e5fce486f14061413d6021da1fd7dea96e` |
| [PrismaStudentDiscountPolicy](../../../sif/src/Domain/PrismaStudentDiscountPolicy.php#L13) | [evaluate](../../../sif/src/Domain/PrismaStudentDiscountPolicy.php#L17) | `56c65fd0966ceb5aab6afac094204d22ceece60b28295a17484085ac19bcd30a` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
