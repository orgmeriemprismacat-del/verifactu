# UC-124 · Fragments funcionals contrastats

**Reconciliar accés acadèmic i certificat amb baixa, deute i pagador de grup** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-124.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** El lector econòmic resol inscripcions/factures/fons i el writer d'estats registra transicions; aplicar regla de Moodle/certificat segons deute, baixa i pagador de grup necessita contracte i adaptador acadèmic propis.

**Límit de la lectura:** Ja hi ha writer d'estats i lectura econòmica. No acrediten la regla universal de certificat/accés per baixa, deute o pagador de grup; la política s'ha de conservar pendent on manca.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC124-FLOW-001] [CODI_PARCIAL] El lector econòmic resol inscripcions/factures/fons i el writer d'estats registra transicions; aplicar regla de Moodle/certificat segons deute, baixa i pagador de grup necessita contracte i adaptador acadèmic propis. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Repository/AcademicEconomicStateEventRepository.php | SHA-256-LF: f85b55e4c573b83a5e1a03d1d50eace09745c74d6002f11784da707eb37222ce | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/StudentEconomicReadService.php | SHA-256-LF: bb48cf7fec0e85416604015a970b10f30f95dce156198b0f55a909c21a70a885 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-124.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [AcademicEconomicStateEventRepository.php](../../../sif/src/Repository/AcademicEconomicStateEventRepository.php#L8) | `f85b55e4c573b83a5e1a03d1d50eace09745c74d6002f11784da707eb37222ce` |
| [StudentEconomicReadService.php](../../../sif/src/Service/StudentEconomicReadService.php#L10) | `bb48cf7fec0e85416604015a970b10f30f95dce156198b0f55a909c21a70a885` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Comparar certificat i accés de membre amb pagador d'empresa sense atribuir-li automàticament tot el deute del grup.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-124.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
