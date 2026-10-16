# UC-120 · Fragments funcionals contrastats

**Tramitar una sol·licitud de canvi de dades personals i la seva propagació** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-120.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Decisió interna ja documentada (UC-042):** per als canvis habituals de la pantalla interna, la mateixa persona de l’equip amb accés a intranet decideix sense segon aprovador intern. [Font i abast](../../../documentacio-pendent-validacio/07-uml-integrat/01-tancament-documental-pantalla-alumnes-consulta-modifica-2026-09-23.md#L245). Cal verificar permisos per camp/inscripció; aquesta regla no activa un writer ni resol peticions d’altres canals.

**Flux contrastat:** proposeChange normalitza camps i autoritza, compara request existent i desa REQUESTED amb PROPAGATION_STATUS=PENDING; no aprova ni executa propagació, ni reescriu factures històriques.

**Límit de la lectura:** Hi ha proposta persistent de canvi personal i comparació de request; la propagació a altres sistemes i l'aplicació final no queden acreditades per registrar la petició.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC120-FLOW-001] [CODI_PARCIAL] proposeChange normalitza camps i autoritza, compara request existent i desa REQUESTED amb PROPAGATION_STATUS=PENDING; no aprova ni executa propagació, ni reescriu factures històriques. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/StudentProfileService.php | SHA-256-LF: b6bbbf08a45cbd39f09bfd2c5732d93e3e64b7a0d80c01b53216cfaf7cb8e322 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/PersonalDataChangeRepository.php | SHA-256-LF: 924bbedec534cab54d6318b4fde5c5d51b4d6f77e7fe2c401f4929ca9b936df0 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-04 · Petició de canvi no és canvi aplicat

**Comportament i límit:** StudentProfileService autoritza vista/proposta i desa REQUESTED/propagation_status PENDING; compara subjecte, actor, changeset i correlació en reús. No aplica aquí canvis a WEB/Moodle ni fusiona persones.

**Aplicació al dossier:** Reutilitzar el contracte REQUESTED i la decisió interna ja documentada d’UC-042. Corregit UC120-DEC-001 per no tornar a demanar un segon aprovador genèric.

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-120.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [PersonalDataChangeRepository.php](../../../sif/src/Repository/PersonalDataChangeRepository.php#L7) | `924bbedec534cab54d6318b4fde5c5d51b4d6f77e7fe2c401f4929ca9b936df0` |
| [StudentProfileService.php](../../../sif/src/Service/StudentProfileService.php#L10) | `b6bbbf08a45cbd39f09bfd2c5732d93e3e64b7a0d80c01b53216cfaf7cb8e322` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-04 · DECISIO_EXISTENT_REUTILITZADA; IMPLEMENTACIO_I_PENDENTS_ACOTATS:** Completar permisos per camp/inscripció, writer, estat de propagació i recuperació; delimitar peticions d’altres canals. UC126-DEC-001 sobre identitat/fusions continua separat. L’absència de writer en aquesta classe no prova absència global.

### Implementació i verificació

**Criteri específic pendent:** Proposar un canvi i comprovar REQUESTED amb propagació PENDING, sense atribuir a la proposta una modificació de factura o dades mestres. A la pantalla interna UC-042 no afegir una segona aprovació; provar autorització efectiva i el circuit d’aplicació/recuperació separat.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-120.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
