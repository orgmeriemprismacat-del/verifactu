# UC-008 · Fragments funcionals contrastats

**Gestionar incidència** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-008.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** IncidentLifecycleService comprova actor i acció, consulta/obre o transiciona la incidència i registra accions; cada transició conserva estat i història; reparar el recurs causant exigeix el seu servei específic.

**Límit de la lectura:** Existeixen lifecycle, API i panell; conservar els resultats històrics de proves amb el seu SHA. Tancar una incidència no corregeix automàticament la factura, la cua o el cobrament que l'originen.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC08-FLOW-001] [CODI_PARCIAL] IncidentLifecycleService comprova actor i acció, consulta/obre o transiciona la incidència i registra accions; cada transició conserva estat i història; reparar el recurs causant exigeix el seu servei específic. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/IncidentLifecycleService.php | SHA-256-LF: 9d0b49038e589cf7bc39553912b256f8ad0b7a1ad4377f26e8f9b25b59033914 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/IncidentActionRepository.php | SHA-256-LF: de13baf61a27a6844cdfce3884a22171e9999a1032cdebc33584f825dbe9bd73 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-06 · Panell d’incidències: ruta i servei realment presents

**Comportament i límit:** actions.php exigeix POST, actor de sessió i CSRF abans de les accions; injecta read_roles/manage_roles. El servei comprova permisos de lectura/gestió segons acció. Resoldre una incidència no acredita reparar el recurs causant.

**Aplicació al dossier:** Candidat concret: contracte del panell, accions i separació de permisos; referenciar codi existent en lloc d’una classe conceptual única.

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-008.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [actions.php](../../../sif/public/sif/incidencies/actions.php#L14) | `30c357ccf4b0bc80723e6c07d36434b6447a53039ca182e046306be3e94145aa` |
| [IncidentActionRepository.php](../../../sif/src/Repository/IncidentActionRepository.php#L9) | `de13baf61a27a6844cdfce3884a22171e9999a1032cdebc33584f825dbe9bd73` |
| [IncidentLifecycleService.php](../../../sif/src/Service/IncidentLifecycleService.php#L10) | `9d0b49038e589cf7bc39553912b256f8ad0b7a1ad4377f26e8f9b25b59033914` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-06 · PROVES_I_CONFIGURACIO:** Verificar configuració de rols, peticions directes, CSRF invàlid i transicions/recuperació amb entorn sintètic. No afirmar desplegament des del codi.

### Implementació i verificació

**Criteri específic pendent:** Resoldre sense evidència i repetir una acció amb payload divergent; exigir bloqueig i cronologia coherent.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-008.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
