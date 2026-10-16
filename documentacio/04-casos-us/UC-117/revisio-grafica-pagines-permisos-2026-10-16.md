# UC-117 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-117.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-117-cicle-vida-codi-dret-futur.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 2 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

Els serveis de regal/novell gestionen reserva, aplicació i alliberament dels seus drets; validar titular/preu i preview d'un codi promocional personal exigeix contracte específic i no un motor universal inferit.

Hi ha 2 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [NovicePromotionRedemptionService::reserve()](../../../sif/src/Service/NovicePromotionRedemptionService.php#L30). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/gifts/redemption/redeem.php

[Codi local](../../../sif/public/api/gifts/redemption/redeem.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: manage_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [27](../../../sif/public/api/gifts/redemption/redeem.php#L27) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [49](../../../sif/public/api/gifts/redemption/redeem.php#L49) | `))->authenticate(` |
| [66](../../../sif/public/api/gifts/redemption/redeem.php#L66) | `(array) (($config['gift_redemption'] ?? [])['manage_roles'] ?? [])` |

### sif/public/api/novice-promotion/manage.php

[Codi local](../../../sif/public/api/novice-promotion/manage.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: manage_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [17](../../../sif/public/api/novice-promotion/manage.php#L17) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [39](../../../sif/public/api/novice-promotion/manage.php#L39) | `))->authenticate(` |
| [53](../../../sif/public/api/novice-promotion/manage.php#L53) | `(array) (($config['novice_promotion'] ?? [])['manage_roles'] ?? [])` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [CommercialEntitlementRepository](../../../sif/src/Repository/CommercialEntitlementRepository.php#L10) | [unclaimedGiftHolderKey](../../../sif/src/Repository/CommercialEntitlementRepository.php#L16), [findByCodeHash](../../../sif/src/Repository/CommercialEntitlementRepository.php#L26), [claimGiftHolder](../../../sif/src/Repository/CommercialEntitlementRepository.php#L45), [reserve](../../../sif/src/Repository/CommercialEntitlementRepository.php#L123), [consume](../../../sif/src/Repository/CommercialEntitlementRepository.php#L175), [release](../../../sif/src/Repository/CommercialEntitlementRepository.php#L233), [appendEvent](../../../sif/src/Repository/CommercialEntitlementRepository.php#L278), [isExpired](../../../sif/src/Repository/CommercialEntitlementRepository.php#L309) | `0df84618254365426073f0e11cfa1973a604d36e4ad3bce8285dd2291a942388` |
| [NovicePromotionRedemptionService](../../../sif/src/Service/NovicePromotionRedemptionService.php#L24) | [reserve](../../../sif/src/Service/NovicePromotionRedemptionService.php#L30), [confirmApplied](../../../sif/src/Service/NovicePromotionRedemptionService.php#L253), [release](../../../sif/src/Service/NovicePromotionRedemptionService.php#L449) | `b1b2d50b611f65c86f16f4d5d9a3debdbb068b7a186c267e20f09c83b2895e1e` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
