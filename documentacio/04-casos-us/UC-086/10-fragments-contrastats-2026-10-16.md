# UC-086 · Fragments funcionals contrastats

**Auditar qualsevol acció sobre un pagament** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-086.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** PaymentActionGateway desa REQUESTED, executa operació i terminal dins transacció i intenta FAILED en error; si falla aquesta última auditoria conserva l'error original, sense garantir event FAILED o incidència sempre presents.

**Límit de la lectura:** El gateway registra REQUESTED i terminal, i intenta FAILED després del rollback. Si l'escriptura FAILED falla, preserva l'error original; no prometre auditoria sempre completa sota qualsevol fallada.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC86-FLOW-001] [CODI_PARCIAL] PaymentActionGateway desa REQUESTED, executa operació i terminal dins transacció i intenta FAILED en error; si falla aquesta última auditoria conserva l'error original, sense garantir event FAILED o incidència sempre presents. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/PaymentActionGateway.php | SHA-256-LF: c57e4869a7ba1b8c5b5fdfcbba952c5d2507b93977be7cf5bc2d87beeb5556f4 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/PaymentActionEventRepository.php | SHA-256-LF: b68fde38b26ddc86de562f3a25cc0929ab00635910effe968dcc95b3d8285da2 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-086.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [PaymentActionEventRepository.php](../../../sif/src/Repository/PaymentActionEventRepository.php#L8) | `b68fde38b26ddc86de562f3a25cc0929ab00635910effe968dcc95b3d8285da2` |
| [PaymentActionGateway.php](../../../sif/src/Service/PaymentActionGateway.php#L8) | `c57e4869a7ba1b8c5b5fdfcbba952c5d2507b93977be7cf5bc2d87beeb5556f4` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Fer fallar event terminal i després event FAILED, comprovant rollback i diagnòstic de traça incompleta.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-086.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
