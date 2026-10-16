# UC-111 · Fragments funcionals contrastats

**Validar docent novell i generar un dret de descompte futur** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-111.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** El servei de concessió opera sobre validació/operació; EvidenceService prepara metadada, escriu i verifica custòdia abans de READY; decisió manual, promoció futura, aplicació i comunicació tenen contractes separats.

**Límit de la lectura:** Ja hi ha concessió, evidència privada i cicle promocional específic. No equivalen a política universal de descomptes; hi ha fronts de secretaria i custòdia encara en PR.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC111-FLOW-001] [CODI_PARCIAL] El servei de concessió opera sobre validació/operació; EvidenceService prepara metadada, escriu i verifica custòdia abans de READY; decisió manual, promoció futura, aplicació i comunicació tenen contractes separats. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/NovicePromotionGrantService.php | SHA-256-LF: 56cdd8f8f62f1431a188672089c09672869bb36dbf3d7579c9123cbbb11488ee | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/NovicePromotionEvidenceService.php | SHA-256-LF: 186c6009030956fedcb9d0159fe7e4d3ddfa786a6dcfe79083d2721d02269080 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-10 · Novells: custòdia existent i handler antic bloquejat

**Comportament i límit:** El handler antic de secretaria retorna 503 UC111_SECRETARY_CUTOVER_PENDING a l’inici, abans del codi posterior. Les classes de concessió/custòdia existents no fan que aquesta ruta estigui activa.

**Aplicació al dossier:** Conservar bloqueig/error com a estat de la ruta i fragments de serveis com a contractes diferents. Reutilitzar DN-111 i DEC116 ja acordades; no reobrir criteri manual ni rols genèrics.

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-111.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [sendMsgValidatProfessorNovell.php](../../../intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php#L5) | `669f34833999152649e08de4672a1c3101b6e9a2fd56c87c512ec8295d020bf6` |
| [NovicePromotionEvidenceService.php](../../../sif/src/Service/NovicePromotionEvidenceService.php#L19) | `186c6009030956fedcb9d0159fe7e4d3ddfa786a6dcfe79083d2721d02269080` |
| [NovicePromotionGrantService.php](../../../sif/src/Service/NovicePromotionGrantService.php#L21) | `56cdd8f8f62f1431a188672089c09672869bb36dbf3d7579c9123cbbb11488ee` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-10 · INTEGRACIO_I_PENDENTS_ESPECIFICS_EXISTENTS:** Reconciliar ruta substitutiva, permís per expedient/bytes, custòdia i proves amb la PR d’UC-116. El règim fiscal i els punts específics de la matriu no ratificats continuen pendents.

### Implementació i verificació

**Criteri específic pendent:** Aprovar una sola vegada amb justificant vàlid i comprovar dret, titular, notificació i replay sense nova concessió.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-111.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
