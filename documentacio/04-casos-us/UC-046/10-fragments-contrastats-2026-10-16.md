# UC-046 · Fragments funcionals contrastats

**Activar versió i declaració responsable** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-046.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** activate valida rol/actor i replay, construeix preflight, bloqueja estat global i candidata DRAFT, comprova ACTIVE coherent i rellegeix evidència; activa i afegeix journal/auditoria, sense fer desplegament.

**Límit de la lectura:** El servei d'activació existeix amb preflight i comprovació d'evidències. Queda superada la negació general del servei; no acredita autorització de producció ni desplegament efectiu.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC46-PRE-001] [CODI_CONTRASTAT_ACOTAT] activate exigeix actor/rol de gestió, identitat de petició, candidata DRAFT, coherència de versió ACTIVE i preflight vàlid. La verificació es repeteix mentre es manté el lock global d’estat. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC46-OUT-001] [CODI_CONTRASTAT_ACOTAT] El resultat d’activate és ok, reused i activation del journal. La rutina registra una activació amb evidències de runtime ja observat; no transfereix ni desplega fitxers. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC46-FLOW-001] [CODI_PARCIAL] activate valida rol/actor i replay, construeix preflight, bloqueja estat global i candidata DRAFT, comprova ACTIVE coherent i rellegeix evidència; activa i afegeix journal/auditoria, sense fer desplegament. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ
- [UC46-AUD-001] [CODI_CONTRASTAT_ACOTAT] El journal d’activació i appendMutationEvents es registren dins la transacció amb canvi de versió. No s’ha d’atribuir a aquest mètode execució de backup, proves externes o desplegament. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/SifVersionService.php | SHA-256-LF: 4563c67f88fb75e09c1b34b552891e0bb4a30b57aa8b4e279c8fe4ac5f7eeccd | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/SifVersionRepository.php | SHA-256-LF: 506b6f1764bba762471a602a372662f2b1451d3f4c96dda8c38869649cdc65ed | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/src/Repository/SifVersionActivationRepository.php | SHA-256-LF: f5aac9f3bdd057f45825edc2c02ab9dd8b92da77a5a7f147b28f96cdc5c08f27 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-08 · Activar versió no desplega fitxers

**Comportament i límit:** SifVersionService té registre, preflight i activate amb comprovacions/replay i serialització; l’activació registra estat/journal, no copia el paquet al servidor.

**Aplicació al dossier:** Conservar UML DESENVOLUPAT i separar tres proves: paquet desplegat, preflight i activació.

## UML

Classes, seqüència i activitats del fragment DESENVOLUPAT es consulten en peces locals amb SVG i font editable: [classes](04-classes-fragment-desenvolupat.md), [seqüència](05-sequencia-fragment-desenvolupat.md) i [activitats](06-activitats-fragment-desenvolupat.md). FINAL i la resta de l’abast continuen pendents.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-046.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [SifVersionService.php](../../../sif/src/Service/SifVersionService.php#L15) | `4563c67f88fb75e09c1b34b552891e0bb4a30b57aa8b4e279c8fe4ac5f7eeccd` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

**EVIDENCIA PENDENT** · Verificar actor/rol, preflight, replay, evidència de runtime i coherència DRAFT/ACTIVE de la candidata. Activar no desplega fitxers; manca evidència d’entorn del paquet candidat. No es torna a demanar una aprovació genèrica de la regla de versions ja documentada.

- **TP-08 · EVIDENCIA_D_ENTORN:** Completar evidència del runtime, permisos i desplegament del candidat; no promoure com a executada la checklist d’operació.

### Implementació i verificació

**Criteri específic pendent:** Activar candidata amb hash divergent o declaració absent i exigir bloqueig, sense substituir la versió activa.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-046.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
