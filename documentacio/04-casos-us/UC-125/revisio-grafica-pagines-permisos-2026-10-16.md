# UC-125 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-125.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-125-consentiment-comunicacions-separat.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `DISSENY_PARCIAL`. Lectura estàtica parcial, 1 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

Capturar finalitat i estat de subscripció, processar baixa i preservar-la davant replay són requisits; la regla particular de tastet no acredita tots els canals ni permet reactivar mailing per reintent.

El consentiment transversal continua essent requisit. El handler de tastet actual respon 503 i no prova alta ni canvi de subscripció. La presentació InscripcioTastet no acredita un ledger de consentiment ni baixa preservada davant replay.

**Fragment PHP localitzat:** [InscripcioTastet::mostrar()](../../../web/InscripcioTastet.php#L88). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.

## 3. Pàgines i permisos per frontera

### web/InscripcioTastet.php

[Codi local](../../../web/InscripcioTastet.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### web/ajax/enviarInscripcioTastet.php

[Codi local](../../../web/ajax/enviarInscripcioTastet.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 503.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [5](../../../web/ajax/enviarInscripcioTastet.php#L5) | `http_response_code(503);` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [InscripcioTastet](../../../web/InscripcioTastet.php#L3) | [mostrar](../../../web/InscripcioTastet.php#L88), [mostrarSelect](../../../web/InscripcioTastet.php#L116) | `bcc25f7dd92ea5755bc4c8926f04b0f6ae25d747584bc9474faffe080e3d867c` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
