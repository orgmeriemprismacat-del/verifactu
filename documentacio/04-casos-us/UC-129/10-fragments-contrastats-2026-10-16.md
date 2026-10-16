# UC-129 · Fragments funcionals contrastats

**Reconciliar inscripcions, usuaris, cursos i matrícules entre Prisma i Moodle** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-129.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Només dependències/limitacions observades; el flux propi d’aquest cas continua en disseny parcial.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

### TP-12 · Alta, identitat, consentiment i campus no es poden tancar junts

**Comportament i límit:** Les fitxes ja separen alta gratuïta, confirmació, matrícula, consentiment i reconciliació. InscripcioTastet només acredita una part de la superfície; una classe o una ordre Redsys no resol tots els duplicats.

**Aplicació al dossier:** Reutilitzar DEC-108 vigents i els límits existents; mantenir UC-113 separat de pujada Moodle. La matriu no certifica totes les pàgines d’aquests casos.

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-129.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [AcademicEconomicStateEventRepository.php](../../../sif/src/Repository/AcademicEconomicStateEventRepository.php#L8) | `f85b55e4c573b83a5e1a03d1d50eace09745c74d6002f11784da707eb37222ce` |
| [LegacySyncService.php](../../../sif/src/Service/LegacySyncService.php#L8) | `9366283528f5aa01976c7c2d3d775003a6b7d8322ec84a51f8229b859494001e` |
| [InscripcioTastet.php](../../../web/InscripcioTastet.php#L3) | `bcc25f7dd92ea5755bc4c8926f04b0f6ae25d747584bc9474faffe080e3d867c` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-12 · RECONCILIACIO_DE_DECISIONS_I_DEPENDENCIES:** UC-107: reconciliar primer #983/#990 i decisions del seu dossier abans de tractar la pregunta antiga com a no resolta. UC-125/129: completar finalitat/versionat i autoritat per dada/recuperació segons les decisions pendents. Respectar l’exclusió de proves Moodle/correus del lot de pantalla UC-042.

### Implementació i verificació

**Criteri específic pendent:** Contrastar IDs Prisma i Moodle, matrícula i dret acadèmic després d'error parcial, sense repetir pagament ni alta.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-129.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
