# UC-055 · Fragments funcionals contrastats

**Generar, reintentar i custodiar documents fiscals** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-055.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** FiscalDocumentJobProcessor recupera publicació prèvia abans de netejar lease, reclama job i verifica snapshot/bytes; PrivateDocumentWriter publica i rellegeix hash; només després es pot completar metadada/job com disponible.

**Límit de la lectura:** Hi ha processador i publicació privada amb verificació de bytes. Els límits de renderer i qualitat del document s'han de contrastar al tall, sense repetir la negació general d'infraestructura documental.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC55-FLOW-001] [CODI_PARCIAL] FiscalDocumentJobProcessor recupera publicació prèvia abans de netejar lease, reclama job i verifica snapshot/bytes; PrivateDocumentWriter publica i rellegeix hash; només després es pot completar metadada/job com disponible. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/FiscalDocumentJobProcessor.php | SHA-256-LF: 380d25f9561ab7bd7b2f4b5167e4cfb897ed5ecb6300dbcb13085c4ad1c896c4 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/PrivateDocumentWriter.php | SHA-256-LF: 463ef1517cda19abbac7de5352bf0f1f7c2927db9861d6de6d216db6d1a7480a | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-055.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [FiscalDocumentJobProcessor.php](../../../sif/src/Service/FiscalDocumentJobProcessor.php#L14) | `380d25f9561ab7bd7b2f4b5167e4cfb897ed5ecb6300dbcb13085c4ad1c896c4` |
| [PrivateDocumentWriter.php](../../../sif/src/Service/PrivateDocumentWriter.php#L8) | `463ef1517cda19abbac7de5352bf0f1f7c2927db9861d6de6d216db6d1a7480a` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Recuperar després de publicar bytes i abans de commit, preservant l'artefacte immutable i sense sobreescriptura.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-055.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
