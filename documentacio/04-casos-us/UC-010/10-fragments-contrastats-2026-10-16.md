# UC-010 · Fragments funcionals contrastats

**Gestionar configuració i versió** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-010.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** SifVersionService consulta runtime, registra candidata i declaració i construeix preflight; activate serialitza l'estat de versió, revalida evidències, activa i afegeix journal/auditoria, sense desplegar fitxers.

**Límit de la lectura:** El servei de versions i les rutes del panell existeixen. Registrar runtime, adjuntar declaració, comprovar evidències i activar són passos diferents; una activació en BD no prova el codi servit al hosting.

### TP-08 · Activar versió no desplega fitxers

**Comportament i límit:** SifVersionService té registre, preflight i activate amb comprovacions/replay i serialització; l’activació registra estat/journal, no copia el paquet al servidor.

**Aplicació al dossier:** Conservar UML DESENVOLUPAT i separar tres proves: paquet desplegat, preflight i activació.

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-010.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [RuntimeVersionInspector.php](../../../sif/src/Service/RuntimeVersionInspector.php#L7) | `daaf966283e75b8ee0bbf3bbe437500c2c7a6b917029615fb36774df29df89a9` |
| [SifVersionService.php](../../../sif/src/Service/SifVersionService.php#L15) | `4563c67f88fb75e09c1b34b552891e0bb4a30b57aa8b4e279c8fe4ac5f7eeccd` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-08 · EVIDENCIA_D_ENTORN:** Completar evidència del runtime, permisos i desplegament del candidat; no promoure com a executada la checklist d’operació.

### Implementació i verificació

**Criteri específic pendent:** Comparar hash de runtime i manifest i rebutjar activació amb declaració o evidència de recuperació no vàlides.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-010.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
