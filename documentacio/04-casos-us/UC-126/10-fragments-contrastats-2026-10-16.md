# UC-126 · Fragments funcionals contrastats

**Resoldre identitat i dades de contacte en conflicte entre sistemes** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-126.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Només dependències/limitacions observades; el flux propi d’aquest cas continua en disseny parcial.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

### TP-04 · Petició de canvi no és canvi aplicat

**Comportament i límit:** StudentProfileService autoritza vista/proposta i desa REQUESTED/propagation_status PENDING; compara subjecte, actor, changeset i correlació en reús. No aplica aquí canvis a WEB/Moodle ni fusiona persones.

**Aplicació al dossier:** Reutilitzar el contracte REQUESTED i la decisió interna ja documentada d’UC-042. Corregit UC120-DEC-001 per no tornar a demanar un segon aprovador genèric.

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-126.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [PersonalDataChangeRepository.php](../../../sif/src/Repository/PersonalDataChangeRepository.php#L7) | `924bbedec534cab54d6318b4fde5c5d51b4d6f77e7fe2c401f4929ca9b936df0` |
| [StudentProfileService.php](../../../sif/src/Service/StudentProfileService.php#L10) | `b6bbbf08a45cbd39f09bfd2c5732d93e3e64b7a0d80c01b53216cfaf7cb8e322` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-04 · DECISIO_EXISTENT_REUTILITZADA; IMPLEMENTACIO_I_PENDENTS_ACOTATS:** Completar permisos per camp/inscripció, writer, estat de propagació i recuperació; delimitar peticions d’altres canals. UC126-DEC-001 sobre identitat/fusions continua separat. L’absència de writer en aquesta classe no prova absència global.

### Implementació i verificació

**Criteri específic pendent:** Detectar dues persones amb contacte compartit i mantenir recursos separats fins a resolució amb evidència.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-126.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
