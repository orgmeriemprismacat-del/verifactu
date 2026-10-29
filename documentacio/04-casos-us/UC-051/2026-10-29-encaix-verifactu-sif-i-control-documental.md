# UC-051 — Encaix amb Veri*Factu / SIF i control documental (sense certificació)

**Tall documental:** 29/10/2026, \`main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7\`. Annex de **traçabilitat d'impacte fiscal indirecte** de la [PR documental #1421](https://github.com/orgmeriemprismacat-del/verifactu/pull/1421); no substitueix la documentació del SIF global ni una validació tributària o de l'entorn.

**Documents compartits per reutilitzar, NO duplicar:** [índex fiscal vigent](../../06-compliment-aeat/README.md), [classificació documental fiscal del SIF](../../00-governanca-documental/02-compliment-fiscal.md), [contracte Redsys caducat](../../03-contractes-i-integracions/REDSYS-CALLBACKS-CADUCATS-2026-10-12.md), [UC-086 auditoria de pagaments](../UC-086/02-workers-exportacions-i-productors-2026-10-26.md), [matriu de proves UC-051](2026-10-29-criteris-acceptacio-matriu-proves.md).

## 1. Fonts oficials verificades

- [BOE — RD 1007/2023, text consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840), especialment requisits de registres de facturació, hash i art. 13 de declaració responsable. El BOE mateix adverteix que el consolidat és informatiu: les publicacions oficials són la font jurídica.
- [AEAT — FAQ registre d'esdeveniments SIF](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html), actualitzada a 21/10/2026. L'obligació específica de registre d'esdeveniments de l'art. 8.3 és dels sistemes **NO VERI*FACTU**, no de la modalitat VERI*FACTU. No confondre això amb el journal privat Redsys.
- [AEAT — FAQ declaració responsable](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/certificacion-sistemas-informaticos-declaracion-responsable.html), actualitzada a 21/10/2026. La declaració s'estableix sobre el **SIF i les seves versions**, no una per cada UC.
- [AEAT — portal de normativa SIF / Veri*Factu](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu.html), per a annexos, actualitzacions i modalitat aplicable.
- [Ordre HAC/1177/2024 — BOE](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138), desenvolupament tècnic i funcional. Acreditar la versió aplicable al SIF desplegat a l'expedient general.

**Límit de la consulta:** no s'ha inspeccionat una instal·lació efectiva ni certificat mode VERI*FACTU/NO VERI*FACTU del SIF de PrisMa a DEV/PRE/PROD. Tampoc es determina en aquest annex el termini d'obligatorietat general ni es considera signada una declaració esborrany.

## 2. Classificació fiscal exacta

**Impacte UC-051: INDIRECTE.** El callback qualifica l'entrada d'un **rebut bancari** i evita que el treball fiscal posterior arranqui quan hi ha un problema d'identitat, caducitat, contradicció o revisió. **No** crea un registre de facturació d'alta/anul·lació, factura F1/F2/R, PDF/QR ni cua AEAT.

| Element | Nature / requisit | Responsable | Evidència i acció |
| --- | --- | --- | --- |
| Emissor/destinatari, IVA/exempcions, numeració/sèrie/data factura | Regla fiscal del productor de factura quan s'emet | UC de facturació/checkout, SIF global | UC-051 no escriu aquests camps; comprovar només que REVIEW no travessa cap emissor |
| Registre fiscal d'alta/anul·lació | Obligació segons reglament per operació fiscal real | Emissor SIF compartit | No generar a partir d'un callback REVIEW; cap prova E2E actual acreditada |
| Empremta fiscal i encadenament | Controls del registre de facturació SIF | Nucli fiscal | \`redsys_signed_callback_evidence.PAYLOAD_HASH\` **no** compleix aquesta funció |
| Tramesa AEAT i respostes, rebutjos/reintents | Obligació i funcionament segons modalitat SIF | Front AEAT compartit | Ni el callback ni l'incident Redsys donen d'alta una factura a l'AEAT |
| PDF/QR i custòdia de factura | Documents de facturació segons modalitat | UC-036 i productores fiscals | No requerir PDF per una notificació REVIEW; comprovar E2E després de liquidació legítima |
| Registre d'esdeveniments exigit al SIF NO VERI*FACTU | **Condicional a modalitat**; art. 8.3 RRSIF | Sistema SIF global | \`payment_action_event\` i \`redsys_signed_callback_evidence\` **no es poden declarar automàticament equivalents** |
| Declaració responsable | **Per sistema i versió**, no per UC | Productor/responsable del SIF global | Esborrany a \`documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md\`; no presentar com a signat ni certificat |
| Dossier UC-051, UML i matriu de proves | **Documentació interna de qualitat/enginyeria** | Projecte | Necessaris per a la governança interna, no un annex legal autònom obligatori per cadascuna de les UC |
| Redsys signed journal i DS_ORDER idempotent | Control tècnic de custòdia bancària i prevenció de duplicats | Receptor UC-051 | No és per ell mateix un registre d'alta/anul·lació de facturació |
| Conciliació manual d'ingressos eventualment cobrats | Control econòmic, acció operativa autoritzada | UC de conciliació i Secretaria/equip autoritzat | REVIEW **no és** una devolució, anul·lació fiscal ni rectificativa automàtica |

## 3. Matriu requisit compartit → frontera UC-051 → prova i risc

| Punt de control | Evidència localitzada | Què **no** queda acreditat | Gate |
| --- | --- | --- | --- |
| Cap factura/CHARGE per REVIEW | \`RedsysCallbackService\`, journal i cap enqueue; testes offline i tests de domini existents | Absència d'efecte fiscal en tots els handlers/branches i en concurrència real | #1085 i UCs consumidores |
| No doble feina fiscal per callback equivalent | \`recordReceived\`, \`findByNotificationId\`, incident canònic | Dues DS_ORDER per mateixa inscripció, fraccions, cobertura d'empresa o registre bancari real | UC-003/014/015/016/021 |
| Persistència/alteracions sobre rebut signat | \`redsys_signed_callback_evidence\` i COMMIT independent | Permissions real DB, backups, retenció, observabilitat de hosting | Security/runbook/QA |
| Caducitat no PENDING / clau retirada | \`intentExpired\`, \`quarantine\`, \`assertWorkerMaySettle\` | Recuperació formal/manual d'un ingrés bancari i confirmació amb banc | UC-013/052/025 |
| Traçabilitat d'auditoria de pagament | \`PaymentActionGateway\` UC-086 + \`errors_verifactu\` | Equivalent jurídic del registre d'esdeveniments específic de NO VERI*FACTU | SIF global, segons mode |
| Declaració de la versió efectiva | Esborrany i índex de compliment global | Declaració aprovada, versió instal·lada, firma i accessibilitat del document | Dossier global SIF |

## 4. Documents i decisions transversals pendents

1. **Font de veritat del SIF instal·lat:** identificar modalitat efectiva, versió, components/instal·lació, traçabilitat de release i entorn. Sense això, no completar el paquet de declaració responsable.
2. **Matriu fiscal global:** vincular els requisits obligatoris que pertoquin amb el productor fiscal real, migració/servici/worker, proves i evidència d'operació; UC-051 és una **frontera impeditiva indirecta**, no un productor fiscal.
3. **Declaració responsable:** document global per versió, amb validació i signatura quan pertoqui; preservar esborrany històric sense presentar-lo com a aprovat.
4. **Separació d'events:** no substituir el registre legal d'esdeveniments (si mode no VERI*FACTU) amb events d'auditoria de cobrament sense acreditar els requisits normatius de la modalitat.
5. **Validació E2E:** la cadena banc→SIF→factura→registre fiscal→PDF/QR→AEAT correspon a UCs consumidores. No atribuir-la a la presència de codi de callback.

**Veredicte fiscal UC-051:** **encaix indirecte documentat**, controls tècnics identificats; **compliment fiscal global NO CERTIFICAT** en aquesta PR. No es crea una declaració independent d'UC-051 ni s'alteren registres, AEAT, factures, migracions, scripts, modes o activació.
