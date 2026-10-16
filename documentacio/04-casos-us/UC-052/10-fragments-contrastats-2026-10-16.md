# UC-052 · Fragments funcionals contrastats

**Operar la cua Redsys** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-052.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** El worker recupera locks, reclama job i assertClaimOwned; executa processor i exigeix resultat complet abans de marcar PROCESSED; errors permanents o intents esgotats passen a incidència, la resta a RETRY.

**Límit de la lectura:** Claim, recuperació de bloquejos i execució tenen estats propis. Processar un job no acredita el resum llegat ni permisos d'un panell d'operació.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC52-FLOW-001] [CODI_PARCIAL] El worker recupera locks, reclama job i assertClaimOwned; executa processor i exigeix resultat complet abans de marcar PROCESSED; errors permanents o intents esgotats passen a incidència, la resta a RETRY. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/RedsysCallbackWorker.php | SHA-256-LF: ec445377b87d2d93bf2cc4291d3208313fbeb159ec3fd0f91ac3b7dd25eeec07 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/RedsysCallbackQueueRepository.php | SHA-256-LF: 90241f62cf3384b1d95fc92cf7d4b3c59ca67a43c1ef52672cf083d0a8d78699 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-052.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [RedsysCallbackQueueRepository.php](../../../sif/src/Repository/RedsysCallbackQueueRepository.php#L10) | `90241f62cf3384b1d95fc92cf7d4b3c59ca67a43c1ef52672cf083d0a8d78699` |
| [RedsysCallbackWorker.php](../../../sif/src/Service/RedsysCallbackWorker.php#L11) | `ec445377b87d2d93bf2cc4291d3208313fbeb159ec3fd0f91ac3b7dd25eeec07` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Simular worker antic després de recuperar un lock i comprovar que no duplica efectes ni oculta una incidència.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-052.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
