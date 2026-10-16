# UC-014 · Fragments funcionals contrastats

**Comprar curs normal per Redsys** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-014.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** El checkout de curs prepara operació i confirma dades; RedsysCoursePaymentIntentService crea intenció congelada; callback i worker processen l'ingrés validat; el handler de curs emet o assigna segons cobertura, amb projecció llegat posterior.

**Límit de la lectura:** La compra ordinària crea una intenció amb dades comercials congelades; autorització, factura i sincronització posterior no neixen de la tornada del navegador.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC14-FLOW-001] [CODI_PARCIAL] El checkout de curs prepara operació i confirma dades; RedsysCoursePaymentIntentService crea intenció congelada; callback i worker processen l'ingrés validat; el handler de curs emet o assigna segons cobertura, amb projecció llegat posterior. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/RedsysCoursePaymentIntentService.php | SHA-256-LF: d3266dce7a76376e84eae46229230b1333cecda228ec6ced2b32c365254119a1 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/CoursePaymentCommercialStager.php | SHA-256-LF: e0dac9a7e4bfd9620560c282cbcc0018a9d23f86c11c96d0f8f5ea83b6fa6600 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-05 · Autenticació de la intenció no acredita totes les regles comercials

**Comportament i límit:** create.php autentica POST/HMAC i rol configurat, fixa created_by i només bifurca explícitament PACK cap al wrapper propi; els altres source_type entren al servei genèric.

**Aplicació al dossier:** Documentar aquesta bifurcació i els guards efectius; mantenir contractes CURS/PACK/USOC/REGAL diferenciats.

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-014.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [create.php](../../../sif/public/api/redsys/intents/create.php#L19) | `451e9b8d67d169e0a9a4bf742673721f114e9e736855ed2c5e04d5eb7b1cb66e` |
| [CoursePaymentCommercialStager.php](../../../sif/src/Service/CoursePaymentCommercialStager.php#L11) | `e0dac9a7e4bfd9620560c282cbcc0018a9d23f86c11c96d0f8f5ea83b6fa6600` |
| [RedsysCoursePaymentIntentService.php](../../../sif/src/Service/RedsysCoursePaymentIntentService.php#L15) | `d3266dce7a76376e84eae46229230b1333cecda228ec6ced2b32c365254119a1` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-05 · CONTRAST_DE_CALLERS_I_DEPENDENCIES:** Traçar callers i wrappers per producte amb context congelat, preu, titular, flags i recuperació. Reconciliar les PR obertes abans de promoure el checkout complet.

### Implementació i verificació

**Criteri específic pendent:** Canviar import o receptor després de confirmar i comprovar rebuig abans del TPV i en el replay.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-014.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
