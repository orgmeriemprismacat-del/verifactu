# UC-030 · Fragments funcionals contrastats

**Anul·lar registre improcedent** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-030.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** FiscalRecordService carrega factura i últim registre amb lock, comprova cua anterior, construeix ANULACIO i clau/hash de petició; reutilitza si coincideix o valida transició i crea corrector, sense baixa acadèmica implícita.

**Límit de la lectura:** Anul·lar un registre fiscal conserva factura i registres anteriors. No és baixa acadèmica ni devolució; la procedència fiscal requereix decisió i evidència específiques.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC30-FLOW-001] [CODI_PARCIAL] FiscalRecordService carrega factura i últim registre amb lock, comprova cua anterior, construeix ANULACIO i clau/hash de petició; reutilitza si coincideix o valida transició i crea corrector, sense baixa acadèmica implícita. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/FiscalRecordService.php | SHA-256-LF: 95202b3a94c8de77287240e6ebb99f1aae5ef699a361e18f182cbe58ee1f24a4 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/FiscalRecordRepository.php | SHA-256-LF: e42729f0b21ec1a7ff370f8c56f055dde03bc13a51cfa63747b447f13a1df0c6 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-030.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [FiscalRecordRepository.php](../../../sif/src/Repository/FiscalRecordRepository.php#L7) | `e42729f0b21ec1a7ff370f8c56f055dde03bc13a51cfa63747b447f13a1df0c6` |
| [FiscalRecordService.php](../../../sif/src/Service/FiscalRecordService.php#L10) | `95202b3a94c8de77287240e6ebb99f1aae5ef699a361e18f182cbe58ee1f24a4` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Repetir anul·lació amb mateixa clau i comprovar un sol registre corrector, cap reescriptura de l'original i cap REFUND implícit.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-030.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
