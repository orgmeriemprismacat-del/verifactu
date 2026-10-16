# UC-083 · Fragments funcionals contrastats

**Registrar i activar versió i declaració** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-083.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** SifVersionService registra runtime/declaració amb identitat i replay, preflight valida correspondència i activate serialitza activació; journal conserva hashes i evidència. Cap d'aquests mètodes copia codi al servidor.

**Límit de la lectura:** Hi ha registre de versió, declaració i activació amb preflight. Les classes de disseny amb altres noms no justifiquen continuar afirmant absència total del flux.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC83-OUT-001] [CODI_CONTRASTAT_ACOTAT] El registre de candidata/declaració i l’activació retornen recursos i indicadors de reús propis. El journal fixa hashes i evidència de runtime; no prova que el servei hagi fet un desplegament. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904 | Bloqueja tancament complet: SÍ
- [UC83-FLOW-001] [CODI_PARCIAL] SifVersionService registra runtime/declaració amb identitat i replay, preflight valida correspondència i activate serialitza activació; journal conserva hashes i evidència. Cap d'aquests mètodes copia codi al servidor. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904 | Bloqueja tancament complet: SÍ
- [UC83-AUD-001] [CODI_CONTRASTAT_ACOTAT] L’activació rellegeix estat/replay i preflight sota lock global i registra journal més events dins la transacció; les proves i restauració citades com a evidència són verificades, no executades per activate. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/SifVersionService.php | SHA-256-LF: 4563c67f88fb75e09c1b34b552891e0bb4a30b57aa8b4e279c8fe4ac5f7eeccd | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/SifVersionRepository.php | SHA-256-LF: 506b6f1764bba762471a602a372662f2b1451d3f4c96dda8c38869649cdc65ed | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/src/Repository/SifVersionActivationRepository.php | SHA-256-LF: f5aac9f3bdd057f45825edc2c02ab9dd8b92da77a5a7f147b28f96cdc5c08f27 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-904 | sif/src/Repository/SifDeclarationRepository.php | SHA-256-LF: 4e98e1242b713ee9662f0e722b3a9d0d1c10e640bd440fbfe81c64596f0c9540 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-08 · Activar versió no desplega fitxers

**Comportament i límit:** SifVersionService té registre, preflight i activate amb comprovacions/replay i serialització; l’activació registra estat/journal, no copia el paquet al servidor.

**Aplicació al dossier:** Conservar UML DESENVOLUPAT i separar tres proves: paquet desplegat, preflight i activació.

## UML

Classes, seqüència i activitats del fragment DESENVOLUPAT es consulten en peces locals amb SVG i font editable: [classes](04-classes-fragment-desenvolupat.md), [seqüència](05-sequencia-fragment-desenvolupat.md) i [activitats](06-activitats-fragment-desenvolupat.md). FINAL i la resta de l’abast continuen pendents.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-083.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [SifVersionRepository.php](../../../sif/src/Repository/SifVersionRepository.php#L9) | `506b6f1764bba762471a602a372662f2b1451d3f4c96dda8c38869649cdc65ed` |
| [SifVersionService.php](../../../sif/src/Service/SifVersionService.php#L15) | `4563c67f88fb75e09c1b34b552891e0bb4a30b57aa8b4e279c8fe4ac5f7eeccd` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

**EVIDENCIA PENDENT** · Completar evidència de registre, declaració, runtime i activació del candidat amb rol autoritzat, preflight i recuperació. El registre/journal no demostra còpia ni desplegament del paquet. Compartir aquest contracte amb UC-010/046; no inventar un segon circuit d’activació.

- **TP-08 · EVIDENCIA_D_ENTORN:** Completar evidència del runtime, permisos i desplegament del candidat; no promoure com a executada la checklist d’operació.

### Implementació i verificació

**Criteri específic pendent:** Registrar mateixa candidata amb artefacte divergent i comprovar conflicte i cap activació no autoritzada.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-083.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
