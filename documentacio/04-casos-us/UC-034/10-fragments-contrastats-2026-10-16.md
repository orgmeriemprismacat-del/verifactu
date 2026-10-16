# UC-034 · Fragments funcionals contrastats

**Consultar dashboard** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-034.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** L'endpoint dashboard exigeix POST, autentica HMAC i resol acció; summary comprova read_roles i consulta DashboardMetricsRepository; notificacions, mark_read i publish tenen servei/política propis.

**Límit de la lectura:** Hi ha endpoint dashboard amb POST, HMAC i política de rol, i resum de diverses fonts. L'UML que només reconeix mètriques de cua fiscal és parcialment obsolet; no és encara prova de salut global.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC34-IN-001] [CODI_CONTRASTAT_ACOTAT] L’endpoint rep POST JSON signat amb action=summary/notifications/mark_read/publish. summary no passa paràmetre de període a snapshot; no inventar un filtre que la consulta no implementa. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC34-RUL-001] [CODI_CONTRASTAT_ACOTAT] Els SELECT agrupen comptatges per tipus/estat. Els moviments financers no es poden equiparar a rectificatives fiscals; el mateix resultat declara que no agrega imports monetaris ni JOIN entre dominis. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC34-OUT-001] [CODI_CONTRASTAT_ACOTAT] summary retorna comptadors de factures, estats de cobrament, tipus/estat de moviments, intents/cua Redsys, incidències i AEAT, amb basis.no_monetary_totals=true. No és suma monetària de vendes ni salut universal. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC34-FLOW-001] [CODI_PARCIAL] L'endpoint dashboard exigeix POST, autentica HMAC i resol acció; summary comprova read_roles i consulta DashboardMetricsRepository; notificacions, mark_read i publish tenen servei/política propis. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC34-NOT-001] [CODI_CONTRASTAT_ACOTAT] Consultar summary no envia SMTP ni crea una factura. Les accions de feed/publicació passen per DashboardNotificationService i no són prova de lliurament de correu. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Repository/DashboardMetricsRepository.php | SHA-256-LF: 1aa549a7d3b3fcb895b4d7c9507bc5a791b5c12c79e2445e0dbbbf7d906cc756 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/DashboardAuthorizationPolicy.php | SHA-256-LF: 0d9418d54f7089751258c593f9109fb0c77b65648224e51af3d83e7c615551fa | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/public/api/dashboard/index.php | SHA-256-LF: 6c540a3be69f91d4e572fe2105cebac915638d6404f8493f8ebe29e60366a0af | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

Classes, seqüència i activitats del fragment DESENVOLUPAT es consulten en peces locals amb SVG i font editable: [classes](04-classes-fragment-desenvolupat.md), [seqüència](05-sequencia-fragment-desenvolupat.md) i [activitats](06-activitats-fragment-desenvolupat.md). FINAL i la resta de l’abast continuen pendents.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-034.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [DashboardMetricsRepository.php](../../../sif/src/Repository/DashboardMetricsRepository.php#L5) | `1aa549a7d3b3fcb895b4d7c9507bc5a791b5c12c79e2445e0dbbbf7d906cc756` |
| [DashboardAuthorizationPolicy.php](../../../sif/src/Service/DashboardAuthorizationPolicy.php#L7) | `0d9418d54f7089751258c593f9109fb0c77b65648224e51af3d83e7c615551fa` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

**VERIFICACIO PENDENT** · El fragment acredita comptadors i autorització, no mètriques monetàries/per període ni visibilitat de tots els canals. Verificar configuració de rols i consultes; si es volen mètriques addicionals, definir-ne fórmula, font i abast. No s’identifica una nova decisió fiscal a partir d’aquesta lectura del dashboard.


### Implementació i verificació

**Criteri específic pendent:** Denegar rol inadequat i comparar cada comptador amb la seva font sense convertir absència de dada en zero saludable.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-034.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
