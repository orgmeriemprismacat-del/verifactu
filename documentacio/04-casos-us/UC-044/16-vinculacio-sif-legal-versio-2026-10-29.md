# UC-044 — Vinculació a SIF global, normativa i declaració responsable per versió (29/10/2026)

> **Abast:** mapa de dependències normatives i documentals de la UC-044, **sense redactar ni signar una declaració responsable específica**. Tall de codi `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`; estat del document: PR #1412. La documentació fiscal compartida preval sobre qualsevol etiqueta tècnica de la UC en matèria de requisits legals.

## 1. Fonts canòniques comprovades (i estat)

| Font | Ruta | Estat verificat |
|---|---|---|
| Índex dels quatre àmbits | [governança documental](../../00-governanca-documental/README.md) | Classificació integrada a main; **no** dossier de lliurament final |
| Índex de compliment fiscal | [02 — compliment fiscal](../../00-governanca-documental/02-compliment-fiscal.md) | Identifica les peces del dossier global i els punts pendents per versió |
| Compliment AEAT vigent del projecte | [06 — compliment AEAT](../../06-compliment-aeat/README.md) | Documents i decisions amb baselines històrics; no prova global d'entorn |
| Declaració responsable del **sistema** | [esborrany històric](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md) | **BORRADOR 1.0.0, NO SIGNAR**, no hi ha verificació d'instal·lació/versió efectiva |
| Dossier explicatiu tècnic i organitzatiu | [històric pendent](../../../documentacio-pendent-validacio/01-compliment-aeat/documentacio-sif-aeat.md) | Candidat no revalidat per a l'actual main; pot contenir afirmacions superades |
| Governança de decisions | [registre](../../../00-control/01-governanca/registre-decisions.md) i [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md) | Regles aprovades, sense equiparar-les a proves |
| UC044 | [README](README.md), [contracte WEB](../../05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md), [matriu](12-auditoria-documental-i-matriu-2026-10-29.md), [API](14-contracte-api-seguretat-2026-10-29.md), [QA](15-matriu-proves-release-i-recovery-2026-10-29.md) | Codi en main; documentació complementària en PR #1412 |

**Resultat precís:** s'ha verificat l'existència i el contingut inicial de l'esborrany SIF 1.0.0 i l'índex que el qualifica com a **no signable**. **No** s'ha comprovat una declaració responsable signada, publicada al propi SIF per a la versió desplegada o disponible per a clients/Administració. Aquests elements continuen com a dependència global pendent de prova; no equivalen a «ABSENT» de l'esborrany.

## 2. Distinció legal contra contracte UC044

**Normativa consultada en fonts oficials el 29/10/2026:**
- [BOE — RD 1007/2023, text consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840): definició de SIF, garanties d'integritat, conservació, accessibilitat, llegibilitat, traçabilitat i inalterabilitat; registres fiscals i art. 13 de declaració responsable.
- [BOE — Orden HAC/1177/2024, text consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138): especificacions de desenvolupament del reglament; art. 15, apartats 1 (contingut obligatori), 2 (annex recomanat), 3 (disponibilitat) i 4 (components de productors diferents).
- [AEAT — modalitats SIF](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html) i [FAQ registre d'esdeveniments](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html) (FAQ actualitzades a 21/10/2026).
- [AEAT — certificació del sistema](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/certificacion-sistemas-informaticos_.html).

**Modalitat prevista** a l'esborrany de producte: **exclusivament VERI*FACTU**, a verificar en instal·lació i versió efectiva abans d'una declaració responsable.

**Precisió normativa de components:** l'article 13 del RD 1007/2023 tracta de la declaració responsable del **SIF i de les versions**, i l'article 15.4 de l'Orden HAC/1177/2024 especifica declaracions per a components o ampliacions **produïts per productors diferents**. Això **no** crea una declaració independent per cada UC interna del mateix productor; tampoc permet ometre declaracions de tercers si hi ha components d'altres productors subjectes a aquell supòsit. L'inventari de components/productors de la versió real és una verificació global pendent. En NO VERI*FACTU hi ha obligacions addicionals de registre reglamentari d'esdeveniments i de signatura/conservació dels registres segons modalitat. El registre intern `sif_audit_event`/ `operational_event` de UC044 **no prova ni substitueix** aquesta obligació en un mode que l'exigeixi.

## 3. Matriu de dependència obligació → UC044 → proves

| Requisit o garantia | Tipus | Aplicació material UC044 | Codi i evidència | Pendent |
|---|---|---|---|---|
| Integritat i inalterabilitat dels registres fiscals SIF | Obligació de sistema, no de nova factura UC044 | Manteniment limitat a mapping WEB, sense tocar `factura`, `factura_registres`, `fiscal_queue`, hash chain, pagaments | [policy](../../../sif/src/Service/FactRelationMaintenancePolicy.php), [store](../../../sif/src/Repository/PdoFactRelationMaintenanceStore.php), [runner MySQL](../../../sif/tests/run-uc044-mysql.php) | Prova de permisos i dades abans/després en entorn |
| Traçabilitat de canvis documentals auxiliars | Garantia general + decisió de projecte | Intenció SIF, rebut immutable WEB, actor, motiu, timestamps, idempotència i correlació | [DDL SIF](../../../sif/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_commands.sql), [DDL WEB](../../../web/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_history.sql), [proves](../../05-proves-i-evidencies/UC-044/2026-10-26-merge-main/native.log) | DDL/GRANT/triggers host, custòdia i retenció efectives |
| Emissió, numeració, registre d'alta i anul·lació, hash/encadenament | Obligació global del motor fiscal quan correspon | **No aplicable com a acció UC044**; dependència de l'emissor SIF | UC044 no els escriu | Mantenir en matriu global per versió, no duplicar implementació |
| Remissió AEAT i tractament d'errors | Segons modalitat i obligacions aplicables | **No aplicable com a transport UC044** | UC044 no produeix XML AEAT ni reintents fiscals | QA i declaració global, fora d'aquesta UC |
| PDF/QR i custòdia documental fiscal | Obligació global de facturació segons mode | **No aplicable com a generació UC044**; el mapping no concedeix dret individual | `individual_invoice_access_authorized:false` en servei i resultat | Verificació UC007/080 i accés documental general |
| Registre d'esdeveniments reglamentari de SIF no VERI*FACTU | Obligació dependent del mode | La UC crea audit trail intern, **no un registre reglamentari acreditat** | `sif_audit_event`, `operational_event` | Només en modalitat aplicable: garantir registre global; no inferir-lo dels logs UC044 |
| Declaració responsable per **versió del SIF** | Obligació del productor del SIF global | La UC és una característica que la versió ha de descriure quan s'instal·la/activa | [esborrany 1.0.0](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md) | Confirmar versió, instal·lació, signatura i disponibilitat; no crear declaració UC |
| Dossier, UML, contractes API i proves | **Control intern d'enginyeria** | Faciliten auditoria i manteniment | Docs UC044 01/12/13/14/15 | Revisar/merge documental, no declarar-los «documents legalment exigits per UC» |

Les obligacions del RD 1007/2023 s'han de verificar segons l'abast subjectiu/temporal i la modalitat efectiva del producte i del contribuent, amb assessorament quan calgui. Aquest annex **no** ratifica terminis ni conclou l'aplicabilitat fiscal individual a l'entitat.

## 4. Fitxa de vinculació a versió i declaració responsable (pendent)

| Camp necessari | Evidència actual | Estat |
|---|---|---|
| Producte i productor | Esborrany històric «SIF PrisMa» | Candidat, no certificat |
| Modalitat | Exclusivament VERI*FACTU a l'esborrany | Candidat; comprovar configuració efectiva |
| Versió del sistema | `1.0.0` a l'esborrany | Candidata; **no** SHA d'instal·lació validada |
| Codi UC044 i SHA | `main@6a92f061ab17` com a **font d'aquesta auditoria** | Integrat a repositori, no identificador de versió productiva |
| Components UC044 | Intranet UI/proxy; endpoint SIF; service/store; DDL SIF/WEB | Integrat en codi; instal·lació no acreditada |
| Proves | 138 PASS focals + 12 del carregador segons #1329 | Locals, sense pass global ni verificació host |
| DDL UC044 i comptes mínims | Fitxers SQL i configuració documentada | Aplicació efectiva no verificada |
| Accessibilitat declaració al propi SIF | Exigida al sistema per versió | No verificable en aquesta auditoria |
| Signatura/autorització responsable de la versió | No constatada | **PENDENT** |
| Versió, data, entorn i evidència d'activació UC044 | No constatats | **PENDENT** |

**Activació d'UC044 no és requisit per signar una versió que no l'inclogui:** però la descripció de funcions i components a la declaració ha de correspondre a la versió **real** del SIF. Si un component es distribueix desactivat, descriure aquesta condició de manera verificable en l'inventari global de la versió, sense atribuir-li funcionament efectiu.

## 5. Dependències de la declaració global, sense duplicació

- **UC044 → producte:** manual operatiu i permisos d'operador només quan s'hagin validat la pantalla i l'entorn; no promoure captures/indicacions TO-BE.
- **UC044 → desenvolupament:** [dossier](README.md), [matriu](12-auditoria-documental-i-matriu-2026-10-29.md), [UML](13-uml-complementari-main-2026-10-29.md), [API](14-contracte-api-seguretat-2026-10-29.md), [QA](15-matriu-proves-release-i-recovery-2026-10-29.md).
- **UC044 → fiscal:** [índex de compliment](../../00-governanca-documental/02-compliment-fiscal.md), [dossier 06](../../06-compliment-aeat/README.md), [esborrany de declaració global](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md), mai un esborrany signat de forma indirecta.
- **UC044 → control:** [decisions](../../../00-control/01-governanca/registre-decisions.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [PR #1329](https://github.com/orgmeriemprismacat-del/verifactu/pull/1329), [PR #1412](https://github.com/orgmeriemprismacat-del/verifactu/pull/1412).

## 6. Punts de validació abans de tancar el compliment global

1. Determinar formalment la versió efectiva del SIF i el seu manifest, incloent si UC044 és instal·lada/activa i la parella WEB/SIF correcta.
2. Revisar el dossier global i l'esborrany 1.0.0 contra la implementació i les versions normatives/tècniques vigents; validar amb responsable de l'entitat i assessorament fiscal quan correspongui.
3. Reproduir proves requerides per a la versió desplegable, inclosos permisos, recuperació i no mutació fiscal, amb logs; registrar FALLA/BLOQUEJAT, no inventar PASS.
4. Generar i subscriure **només quan pertoqui** la declaració global per la versió validada, amb custòdia i accés conforme art. 13. No fer-ho des de la PR documental.
5. Conservar la matriu requisit → component → prova → evidència → versió / entorn, i el seguiment de les desviacions obertes.

**Veredicte de vinculació:** **PARCIAL**: font general existent com a índex i esborrany, enllaç documental preparat; declaració efectiva, signatura i desplegament **NO ACREDITATS**.
