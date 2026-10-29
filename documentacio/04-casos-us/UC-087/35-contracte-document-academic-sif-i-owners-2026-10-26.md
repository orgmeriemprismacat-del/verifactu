# UC087 · Contracte pendent: capacitat del document acadèmic a SIF

> **SUPERADA PARCIALMENT PER [dossier38](38-tres-pendents-pack-grup-capacitat-sif-2026-10-26.md):** corregits a la mateixa branca els tres defectes de codi de composició PACK, confirmació acadèmica GRUP i capacitat SIF. Es conserva aquesta fotografia històrica. Migracions, proves natives/entorn i fiscalitat propietària continuen pendents.

26/10/2026. Revisió read-only; **cap canvi de producció, DDL o execució nativa**.

Baseline UC087 `575f20227d06c35308c08a8db44a8fa2ef32020f`; main nou `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`; tall local reconciliat `0535247e631076138a50cf99b12d5fb47bb18ccc`.
L'evidència JSON adjacent fixa hashes de 15 fonts i 19 comprovacions textuals/exemple. Això no simula MySQL ni acredita cap checkout.

## Defecte acreditat a les fonts

WEB admet 30 caràcters acadèmics. La columna compartida `commercial_operation_party.NIF_CIF` segueix `VARCHAR(20) NULL`: migració `2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql:91`, bootstrap històric `sif_dev_full_2026-10-11.sql:960`. No s'ha localitzat una migració posterior que l'ampliï.

| Productor | Assignació acadèmica real | Rol / persistència |
| --- | --- | --- |
| `CoursePaymentCommercialStager.php:278` | `$nif = inscription.DNI` | PARTICIPANT, insert `nif_cif=>$nif` a 313; snapshot només source/source_id a 319 |
| `UsocCommercialStager.php:581` | `inscriptionParty` recupera DNI | PARTICIPANT a 356; mateix writer `nif_cif=>$nif` a 417, snapshot només origen/leg/id_insc/idpag/role |
| `PrismaStudentCourseCheckoutService.php:612` | `enrollment.DNI` complet | PARTICIPANT; snapshot només source/source_id a 618 |
| `CommercialOperationPartyRepository.php:20` | bind complet | INSERT NIF_CIF, sense truncament explícit ni guard de capacitat |

Exemple acadèmic: PASSAPORT, FR, `ABCDEFGHIJKLMNOPQRSTUVWXY12345`,30 ASCII; derivació històrica USUARI=12345, dins INT signat. Receptor fiscal diferent: `Receptor independent`, NIF `12345678Z`, domicili ES. Per tant aquest cas no queda justificadament bloquejat per USUARI ni IDOtro. La persistència del **participant acadèmic** de 30 pot fallar en SQL estricte o truncar segons l'SQLmode real, que no s'ha comprovat. Això és un pendent d'implementació executable, no només una prova d'entorn. Cap alta, cobrament o factura s'ha executat amb aquest exemple.

## Frontera i propietaris fixats en consulta actual

- #1096 OPEN, merged=false, HEAD `bb888f1ad602427516e4ec8df9f362eab66903e2`: propietari explícit de CoursePaymentCommercialStager/congelació CURS. La documentació UC112/52 ho confirma; PR reconsultada actualment, no només la capçalera històrica.
- #976 OPEN, merged=false, HEAD `cc78ab8038091a57aabd55bfd0ee62a2570aa3f6`: llista de fitxers actual inclou UsocCommercialStager i runtime compartit.
- #1099 OPEN, HEAD `701d17a22eb9cf5f3315e412dcbe052151b95132`: la llista actual no modifica aquests tres stagers CURS/USOC/AP; no s'importa el seu staging GRUP/PACK.
- La composició AP #1181 està MERGED. No s'ha identificat un nou front independent de capacitat AP; cal coordinar-lo amb el contracte compartit i UC020/112.
- #1320 MERGED, head `cc2c96abe2daac12a54aa211cddd588adfd2da1e`, merge main `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`: la nova via UC130 consumeix `Uc130CourseCheckoutContext` i `RedsysCoursePaymentIntentService::createForUc130Checkout`; el context SQL no transporta TIPUS_DOCUMENT/PAIS_EMISSOR_DOCUMENT. Aquesta lectura és un contracte futur de l'owner UC130, no es duplica en aquesta PR.

El camp compartit també conté el rol fiscal històric **PAYER**. `SharedCheckoutFiscalRecipientPreflightGuard.php` el selecciona expressament i no l'ha de substituir el pagador bancari. `factura.BILLING_NIF_CIF` continua 20; límit AEAT IDOtro 20, NIF 9 i flag IDOtro OFF intactes. Una ampliació eventual del suport físic d'un participant **no aprova** identificadors fiscals de 30.

No truncar ni posar NULL a aquest participant per esquivar el límit; els snapshots actuals no retenen el document original com a alternativa immutable. UC116 omet expressament document en cru (`NIF_CIF=NULL`) per la seva política de prova específica; no és un precedent per canviar silenciosament aquests stagers.

## Contracte d'acceptació per al front propietari (preparat, NO EXECUTAT)

1. Verificar el layout real i preparar la migració selectiva de suport acadèmic sense canviar dades/collation/default/NULL/indexos ni taules fiscals. Cap DDL operatiu sense autorització.
2. Validar capacitat/escriptibilitat abans del primer nou INSERT comercial o intenció bancària; absència d'esquema, resultat parcial o error de metadades falla tancat. No considerar un error SQL absència de participant.
3. Casos de 20, 21 i 30 ASCII; preservar els 30 bytes del participant exactes amb receptor legal NIF independent; DNI/NIE històrics intactes. Cap retall, hash alternatiu o identitat acadèmica nova.
4. Replays ja congelats respecten els valors originals i propietat/rol; esquema antic no autoritza una reescriptura. Provar desajust, col·lisió, concurrència, rollback i fraccions sota locks existents.
5. PAYER/factura: cap afluixament NIF/IDOtro, cap classificació a partir d'alumne/pagador. IDOtro OFF ha d'aturar el cobrament independentment de capacitat acadèmica.
6. UC130/lectorCURS: transportar/revalidar les metadades acadèmiques declarades quan l'owner ho integri, sense convertir-les en receptor fiscal ni modificar consentiments/snapshots signats ja congelats.

Només documentat el contracte; **no implementat**, no native/MySQL/HTTP/entorn/desplegament.
