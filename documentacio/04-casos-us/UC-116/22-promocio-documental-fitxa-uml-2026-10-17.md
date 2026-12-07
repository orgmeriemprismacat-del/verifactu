# UC-116 · Registre de promoció documental selectiva (17/10/2026)

**Acció:** revisar documents específics de `documentacio-pendent-validacio/` i consolidar versions vigents a `documentacio/`, sense esborrar ni modificar els originals ni convertir assercions de setembre en estat actual. **Base Git de lectura:** `main@f76463b7fedddbd566518c9fcb2b9967f3ba12f6`; canvis proposats en branca de documentació. **No hi ha cap canvi de codi, BD, procés o entorn**.

## Matriu de procedència (blob SHA de les fonts)

| Font històrica revisada | Blob SHA | Resolució |
| --- | --- | --- |
| [Fitxa funcional v2.2](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-116.md) | `e4eb68a90be247b28f7b685fa12cc44a227b6c1d` | Reescrita selectivament com a [fitxa vigent v3](../../06-fitxes-funcionals/uc-116.md); correcció de l'estat `IMP NO COMPLETA` de setembre |
| [UML original](../../../documentacio-pendent-validacio/07-uml-integrat/uc-116-custodiar-evidencies-descompte.md) | `8df4b9466649b469514ebeb69b143400edac9d88` | Consolidat en [UML vigent](../../07-uml-integrat/uc-116-custodiar-evidencies-descompte.md), amb casos d'ús, classes/responsabilitats, seqüències, estat, components i dades |
| [Activitats P01–P03 ACTUAL/FINAL de setembre](../../../documentacio-pendent-validacio/07-uml-integrat/uc-116-activitats-pagines-justificants-actual-final.md) | `9a4e58e3d8569fc72e136e150a71de493a5fa947` | Reconstruïdes segons `main` actual a [P01–P04 ACTUAL main/FINAL](../../07-uml-integrat/uc-116-activitats-pagines-justificants-actual-final.md); P04 incorpora visibilitat històrica |
| [Auditoria del lot 05 del 22/09](../../../documentacio-pendent-validacio/07-uml-integrat/00-auditoria-casos-pendents-lot-05-uc-116-2026-09-22.md) | `f110e56d460e2b6e1639998f8d5f822adcc2e16e` | **No copiar**: auditoria immutable del llegat i d'una baseline diferent; conservar com a evidència/procedència, i consultar [reauditoria postmerge](20-revisio-postmerge-dependencies-2026-10-17.md) |

**Criteri aplicat:** documentació antiga ≠ codi actual ≠ productiu. El text de setembre `ACTUAL` descrivia un endpoint d'upload públic/SMTP i la manca de custòdia privada; la documentació del 17/10 reconeix la contenció i els serveis integrats, sense inferir-ne desplegament. La revisió de fitxes/UML **no** esborra antecedents que puguin tenir valor per a incidències i privadesa.

## Evidències actualitzades de `main`

- `AGENTS.md`, `documentacio/README.md` i protocol/registre de decisions consultats.
- PR [#1117](https://github.com/orgmeriemprismacat-del/verifactu/pull/1117) **merged=true**, SHA `5e201bf307a53944bf8139250bd1d4f06792aa26`, integra serveis WEB–SIF, revisió, guard de checkout, lectura/visibilitat històrica i manifests sense copiar fronts en bloc.
- PR [#1118](https://github.com/orgmeriemprismacat-del/verifactu/pull/1118) **merged=true**, SHA `5995d68476e151098c13d90f8e215aa3d5812d1d`: MIME abans de matrícula; el PHP manté `finfo`.
- PR [#1119](https://github.com/orgmeriemprismacat-del/verifactu/pull/1119) **merged=true**, SHA `c2082d981f7520846b4a1c17286139a3be7a3457`: correcció d'estat i tests de consulta històrica preparats. **No acreditats com executats.**
- Fitxers directament comprovats a `main`: `web/ajax/uc116-submeter-justificant.php` (blob `a3b772475bb7fa6b3c97ce73097ed960439a5fce`), `sif/public/api/discount-evidence/enrollment.php` (`342986cd66ba15a5d667773dac44e440c33b6feb`), `sif/public/api/discount-evidence/manage.php` (`7fa925d3ffe843427e4110d36d38db2fa6a43fb5`), `web/js1619773569/mostrarInscripcions.min.js` (`3307e2969fadf30e960c036af24ce7ac2dadb71e`) i `intranet/js/uc116-descompte-consulta.js` (`5bddcbebbdfb77a6c4e67f93351677a55a53fdec`).
- **Absent en el canal canònic inspeccionat:** `intranet/js/general_v5.js`, `intranet/js/alumnes-mostrar-alumne.js`, `intranet/ajax/alumnes/mostraModalConsultaInformacio.php`. El cercador/editor/modal general de Consulta alumne és una dependència d'Intranet, no un motiu per restaurar directament `codi-drive` o un PUT GET llegat.
- **Decisió vinculada:** [DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17](../../../00-control/01-governanca/DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17.md): lectura de metadades per Gestió/Facturació/Secretaria; històric 5–8 sense `UC116_DOC`; sense accés als bytes ni autorització fiscal/econòmica.

## Estat verificable després de la promoció

| Dimensió | Estat |
| --- | --- |
| **DOC** | Fitxa v3, UML integrat, activitats de pàgina i índexs elaborats; traçabilitat a fonts històriques conservada |
| **IMP** | Nucli de codi UC116 integrat en `main`; Consulta alumne general encara parcial |
| **TEST** | **No s'han executat suites ni E2E en aquesta revisió documental**; cal campanya global |
| **VERIFICAT** | GitHub/paths/SHAs revisats estàticament; no hosting ni dades reals |
| **DESPLEGAT** | **No acreditat / cap autorització d'activació** |

**Pendents de política, dades i release:** retenció final de mes i excepcions, evidència admissible exacta 5–8, configuració de permisos/flags, `inscripcions` InnoDB i migracions WEB/SIF, ACL/grants amb usuaris reals, asset/modal Intranet propietari, HTTP/HMAC, projector/projecció/ofertes/checkout, SMTP, purga física i E2E DEV/PRE. No inventar permisos, decisions fiscals ni estats de prova.

## Control de modificacions

- Destins canònics: `documentacio/06-fitxes-funcionals/uc-116.md`, `documentacio/07-uml-integrat/uc-116-custodiar-evidencies-descompte.md`, `documentacio/07-uml-integrat/uc-116-activitats-pagines-justificants-actual-final.md`.
- Enllaços de descobriment: `documentacio/README.md`, README de fitxes, README d'UML, README dossier UC-116.
- Fonts originals a `documentacio-pendent-validacio/`: **sense canvis, sense move/delete**.
- Fora d'abast d'aquest canvi: `original/`, `codi-drive/`, PHP/JS/SQL, AEAT, nous permisos, canvis de PR funcionals i desplegament.

Aquest registre evita que les fitxes històriques es considerin dues fonts canòniques competidores.
