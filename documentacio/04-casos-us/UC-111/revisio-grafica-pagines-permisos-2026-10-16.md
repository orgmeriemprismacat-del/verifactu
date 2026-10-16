# UC-111 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-111.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-111-casos-us-actual-final.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 2 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

El servei de concessió opera sobre validació/operació; EvidenceService prepara metadada, escriu i verifica custòdia abans de READY; decisió manual, promoció futura, aplicació i comunicació tenen contractes separats.

Els serveis novell/evidència existeixen i l’API interna té HMAC i rols específics. sendMsgValidatProfessorNovell.php retorna 503 abans de sessió/CSRF; la via antiga no s’activa amb una bandera.

**Fragment PHP localitzat:** [NovicePromotionGrantService::issueForOperation()](../../../sif/src/Service/NovicePromotionGrantService.php#L30). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### intranet/LegacyNoviceDecisionWriter.php

[Codi local](../../../intranet/LegacyNoviceDecisionWriter.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### intranet/LegacyNoviceValidationLookup.php

[Codi local](../../../intranet/LegacyNoviceValidationLookup.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### intranet/NoviceValidationRequestMemo.php

[Codi local](../../../intranet/NoviceValidationRequestMemo.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [31](../../../intranet/NoviceValidationRequestMemo.php#L31) | `&#124;&#124; !hash_equals($entry['fingerprint'], $fingerprint)` |

### intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php

[Codi local](../../../intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 503.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [5](../../../intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php#L5) | `http_response_code(503);` |
| [38](../../../intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php#L38) | `if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {` |
| [59](../../../intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php#L59) | `LegacyInvoiceMutationAuthorization::assertSameOrigin();` |
| [61](../../../intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php#L61) | `$csrfSessio = (string) ($_SESSION['csrf_validar_descomptes'] ?? '');` |
| [62](../../../intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php#L62) | `$csrfRebut = (string) ($_POST['csrfToken'] ?? '');` |
| [63](../../../intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php#L63) | `if ($csrfSessio === '' &#124;&#124; $csrfRebut === '' &#124;&#124; !hash_equals($csrfSessio, $csrfRebut)) {` |

### sif/public/api/novice-promotion/manage.php

[Codi local](../../../sif/public/api/novice-promotion/manage.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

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
| [NovicePromotionGrantService](../../../sif/src/Service/NovicePromotionGrantService.php#L21) | [issueForOperation](../../../sif/src/Service/NovicePromotionGrantService.php#L30) | `56cdd8f8f62f1431a188672089c09672869bb36dbf3d7579c9123cbbb11488ee` |
| [NovicePromotionEvidenceService](../../../sif/src/Service/NovicePromotionEvidenceService.php#L19) | [store](../../../sif/src/Service/NovicePromotionEvidenceService.php#L28) | `186c6009030956fedcb9d0159fe7e4d3ddfa786a6dcfe79083d2721d02269080` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
