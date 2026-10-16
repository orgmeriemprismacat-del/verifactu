# UC-015 · Fragments funcionals contrastats

**Comprar pack** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-015.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** PackPaymentCommercialStager prepara detall comercial de les inscripcions; el servei d'intenció congela el pack; el callback/worker processa el rebut compartit i la cobertura; la suma per participant no multiplica els CHARGE bancaris.

**Límit de la lectura:** El pack conserva múltiples inscripcions i un rebut compartit; no equival a multiplicar el cobrament bancari per les línies. Les invitacions i el cutover WEB tenen dependències obertes.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC15-FLOW-001] [CODI_PARCIAL] PackPaymentCommercialStager prepara detall comercial de les inscripcions; el servei d'intenció congela el pack; el callback/worker processa el rebut compartit i la cobertura; la suma per participant no multiplica els CHARGE bancaris. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/RedsysPackPaymentIntentService.php | SHA-256-LF: 0f4b8df7986ecfd66075cb8fc2a1b68dae7960e814b6f3ad22d86f32938c299c | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/PackPaymentCommercialStager.php | SHA-256-LF: 4c324caa74d0672dab58d017b1683d20630afabaac6ead6180d3be258967e35e | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-05 · Autenticació de la intenció no acredita totes les regles comercials

**Comportament i límit:** create.php autentica POST/HMAC i rol configurat, fixa created_by i només bifurca explícitament PACK cap al wrapper propi; els altres source_type entren al servei genèric.

**Aplicació al dossier:** Documentar aquesta bifurcació i els guards efectius; mantenir contractes CURS/PACK/USOC/REGAL diferenciats.

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-015.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [create.php](../../../sif/public/api/redsys/intents/create.php#L19) | `451e9b8d67d169e0a9a4bf742673721f114e9e736855ed2c5e04d5eb7b1cb66e` |
| [PackPaymentCommercialStager.php](../../../sif/src/Service/PackPaymentCommercialStager.php#L11) | `4c324caa74d0672dab58d017b1683d20630afabaac6ead6180d3be258967e35e` |
| [RedsysPackPaymentIntentService.php](../../../sif/src/Service/RedsysPackPaymentIntentService.php#L10) | `0f4b8df7986ecfd66075cb8fc2a1b68dae7960e814b6f3ad22d86f32938c299c` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-05 · CONTRAST_DE_CALLERS_I_DEPENDENCIES:** Traçar callers i wrappers per producte amb context congelat, preu, titular, flags i recuperació. Reconciliar les PR obertes abans de promoure el checkout complet.

### Implementació i verificació

**Criteri específic pendent:** Contrastar import total, detall per component i suma d'assignacions en primer cobrament, fracció i reintent.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-015.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
