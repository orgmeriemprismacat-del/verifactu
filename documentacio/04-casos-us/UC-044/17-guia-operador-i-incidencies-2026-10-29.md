# UC-044 — Guia d'operador, recuperació i classificació d'incidències

**Tall verificat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10/2026). **Estat:** guia documental preparada a la PR #1412; **NO és un manual d'un servei desplegat ni una autorització d'ús**. Els flags romanen desactivats per defecte; les migracions i l'host no estan acreditats. No donar instruccions a personal operatiu per executar canvis reals abans de verificar la release.

**Per a:** personal amb permisos específics de consulta o manteniment de relacions documentals WEB↔SIF, un cop desplegada i validada la funció.

**Fonts canòniques:** [contracte API](14-contracte-api-seguretat-2026-10-29.md), [matriu de proves/release](15-matriu-proves-release-i-recovery-2026-10-29.md), [UML de seqüència/activitat existent](01-manteniment-mapping-web-2026-10-16.md), [UML d'estats](13-uml-complementari-main-2026-10-29.md), [codi de la pantalla](../../../intranet/facturacio-relacions.php), [servei](../../../sif/src/Service/FactRelationMaintenanceService.php), [política](../../../sif/src/Service/FactRelationMaintenancePolicy.php) i [persistència](../../../sif/src/Repository/PdoFactRelationMaintenanceStore.php).

## 1. Per a què serveix exactament

UC044 **consulta** les relacions d'origen d'una factura registrada al SIF i, quan ja existeix un vincle documental WEB, permet **marcar-lo per revisar**, **verificar-lo** o **corregir-ne el número de grup**, sota comprovació de l'origen. La funció treballa sobre `WEB.fact_rels`, NO sobre les relacions fiscals `SIF.fact_rels`. **Mai no crea o altera una factura**, ni actua sobre pagaments, rectificatives, hash, PDF/QR, AEAT o permisos individuals de l'alumne.

**Conseqüència essencial:** un grup `FACTURA_RELACIONADA` pot relacionar diversos documents i inscripcions; **no** acredita per si sol que una persona sigui destinatària fiscal o pugui descarregar la factura. Les pantalles d'alumne i autoritzacions documentals segueixen UC007/080.

## 2. Abans de començar (només quan la funció estigui activada formalment)

1. Confirmar l'entorn correcte i que la persona operadora disposa d'ACL de `/alumnes/factura/` + rol UC044. El dret de consulta no equival al de confirmació.
2. Disposar de l'**UUID de la factura SIF**, no d'un ID de matrícula, DS_ORDER, codi de cobrament o número de grup com a substitut.
3. Verificar que el motiu de la intervenció és **documental**: relació de grup i document; si és una factura fiscal errònia, un moviment de diners o una baixa/canvi de curs, tramitar-la al cas d'ús propietari.
4. No obrir finestres múltiples de confirmació del mateix vincle ni canviar dades en paral·lel; la revalidació del backend pot detectar-ho i bloquejar correctament.

## 3. Circuit d'ús de la pantalla

La pàgina `intranet/facturacio-relacions.php` presenta: cercador per UUID de factura, taula de **fonts SIF**, taula de **vincles WEB**, formulari de manteniment amb **acció, grup destí i motiu**, **preview amb abans/després** i historial.

1. **Consultar:** introduir UUID de factura; llegir estat del document, `SOURCE_TYPE/SOURCE_ID`, grup, línia i si la relació és directa o resolta. Si no hi ha vincles WEB, **UC044 no pot crear-los**; registrar incidència de projecció/writer/outbox i escalar.
2. **Classificar:** distingir **discrepància del pont WEB** d'una **inconsistència a l'origen SIF**. No utilitzar `VERIFY_LINK` per «forçar verd» quan no hi ha grup explicitat o el scope de la inscripció no coincideix.
3. **Seleccionar el vincle WEB existent** i una acció adequada (taula següent). Introduir el motiu estructurat ofert a la UI, i el grup destí només en `REPAIR_GROUP`.
4. **Previsualitzar:** comparar UUID, estat i grup *abans/després*. Si el sistema denega la política o l'origen és incert, **no** corregir la BD manualment.
5. **Confirmar:** marcar expressament la casella i confirmar **una vegada**. El navegador desa la intenció abans d'enviar-la. Si l'emmagatzematge del navegador falla, no s'envia una ordre nova.
6. **Reconsulta:** un resultat terminal informa què es va registrar. Per verificar el **mapping actual**, fer una consulta nova i comprovar el vincle; no assumir que el resultat històric d'un replay prova l'estat actual.

| Acció | Quan és adequada | Què pot canviar | Quan no usar-la |
|---|---|---|---|
| `MARK_REVIEW` | Link existent dubtós, desfasat o històric que cal posar en quarantena | Només `SYNC_STATE=REVIEW_REQUIRED` i traça | Link absent; no serveix per inventar origen/grup |
| `VERIFY_LINK` | Grup actual i fonts SIF/WEB, tipus documental, línia i àmbit congruents | Només estat `VERIFIED` i traça | Grup mixt NULL/conegut, històric/no VERI*FACTU, identificadors incomplets |
| `REPAIR_GROUP` | Link existent amb grup WEB incorrecte; existeix **un grup candidat avalat per fonts SIF explícites i inscripcions WEB** | Només `FACTURA_RELACIONADA`, `SYNC_STATE` i traça | Canvi de factura fiscal, receptor, imports, relació SIF o document nou |

Si un vincle existent és **estructuralment incomplet** (p. ex. `FACTURA_RELACIONADA=NULL`), la política actual `FactRelationMaintenancePolicy::link()` rebutja també el seu manteniment, inclòs `MARK_REVIEW`. No presentar l'acció de quarantena com a reparació universal; classificar i derivar el cas al front propietari de la projecció/origen.

Un resultat `NO_CHANGE` és una operació legítima sense UPDATE del link, però amb comanda/rebut/auditoria. `REVIEW_REQUIRED` de l'**ordre SIF** és terminal i vol dir que el canvi no s'ha aplicat; no confondre amb `WEB.fact_rels.SYNC_STATE`, que també pot valer `REVIEW_REQUIRED` després d'un `MARK_REVIEW` **aplicat correctament**.

## 4. Mapa de diagnòstic i derivacions

| Símptoma / evidència | Què significa i què fer | Front propietari |
|---|---|---|
| UUID no existeix al SIF | No hi ha base fiscal acreditada per a la consulta d'aquest document; verificar UUID i origen, sense crear factura | Consulta SIF / UC007; emissió segons UC corresponent |
| `links=[]` però hi ha orígens SIF | Projecció WEB absent; no és permís per fer INSERT manual a `fact_rels` | Writer/outbox integrat per #838; incidències de projecció UC053/082 |
| `MIXED_SIF_GROUP_EVIDENCE` / `UC044_ORIGIN_SCOPE_CONFLICT` | Mateix SOURCE_ID amb grup absent i conegut, o font/àmbit contradictori: **no marcar VERIFIED**, deixar en revisió i investigar procedència | UC053/082, UC074 si origen fiscal és incorrecte |
| `UC044_RECTIFICATION_SOURCE_LINK_MISSING` | Document R sense vincle explícit de rectificativa; el grup heretat no substitueix l'origen R | UC074 / flux de rectificació propietari |
| `UC044_DOCUMENT_REQUIRES_CLASSIFICATION` | Document migrat/històric o estat incompatible: verificació/correcció fora d'abast | UC011 i conciliació històrica |
| `UC044_ORIGIN_LINE_CONFLICT` | ID de línia no correspon a factura/origen de matrícula | Investigació d'origen SIF/UC074 |
| `UC044_DUPLICATED_GROUP_DOCUMENT` | Ja existeix un altre vincle del mateix grup/document; no forçar nou vincle | UC053/082, revisió de projecció |
| `UC044_PREVIEW_STALE` | Alguna dada o política ha canviat respecte del preview | Consultar de nou, valorar origen i crear **nova** previsualització només si no hi ha cap ordre en curs |
| `UC044_IDEMPOTENCY_CONFLICT` | Mateixa clau/actor per dades materials diferents | Aturar i investigar; no superar amb escriptura manual |
| `UC044_DATABASE_PAIR_INVALID` / `UC044_INNODB_SCHEMA_REQUIRED` | Entorn/taules no corresponen al contracte | Equips de desplegament/DBA; no activar ni canviar comptes a l'atzar |
| `UC044_RECEIPT_CONFLICT` o `UC044_STORED_RESULT_CONFLICT` | Rebut/comanda persistent no són coherents | Incidència d'integritat; conservar tots els registres i escalar |
| UI mostra «resultat encara no confirmat» | HTTP/commit ambigu; **no** inferir èxit o fracàs | Recuperació exacta del comandament, §5 |

**Important:** els codis interns de SIF no sempre arriben al navegador. El proxy amaga detalls i pot respondre `UC044_REQUEST_UNAVAILABLE`; els responsables autoritzats els han de consultar mitjançant registres operatius segurs, sense credencials a captures ni tickets.

## 5. Recuperació segura quan no hi ha ACK

1. **No crear una segona ordre** ni seleccionar un altre grup mentre hi hagi una confirmació incerta. L'aplicació conserva la intenció a `sessionStorage` per actor/entorn/destí.
2. Si el navegador ofereix **«Reintentar la mateixa operació»**, fer servir aquesta acció després de comprovar sessió, permisos i disponibilitat, sense canviar el payload material ni la clau.
3. El SIF localitza la comanda per actor + clau, i pot recuperar el rebut `WEB.fact_relation_maintenance_event` pel mateix `UUID_ITEM` **abans de rellegir orígens** si el commit WEB ja es va produir. No hi ha rollback entre servidors.
4. Un resultat terminal `APPLIED` o `NO_CHANGE` amb `replayed`/`result_is_historical` o `recovered_from_web_receipt` acredita el **resultat anterior**; executar una **consulta nova** per comprovar l'estat actual.
5. Si s'ha perdut l'estat del navegador (neteja sessionStorage, canvi d'usuari/destí, nova pestanya, política de navegador), **no recrear el comandament a cegues**. Escalar amb UUID de factura, hora, actor, correlació si existeix i cercar de manera autoritzada `SIF.fact_relation_maintenance_command` i `WEB.fact_relation_maintenance_event`.
6. `PREPARED` persistent sense rebut pot requerir reintent **exacte** del comandament original. `REVIEW_REQUIRED` persistent és terminal, requereix una nova revisió de dades; no és una ordre aturada que s'hagi de reenviar indefinidament.
7. Cap pas d'aquest protocol autoritza `DELETE` d'historials ni `UPDATE` manual de factures, moviments, hash, origen SIF, rebut WEB o terminal SIF.

## 6. Informació mínima d'una incidència i custòdia

Registrar l'identificador de cas, entorn declarat i verificat, versió/commit del servei instal·lat (si consta), acció, motiu, UUID de factura, `UUID_RUN`/`UUID_ITEM` i correlació **quan existeixin**, estat terminal, hora i font del resultat, actor autoritzat i diferència abans/després; adjuntar log anonimitzat sota control d'accés. **Mai** enganxar HMAC, secrets, claus de BD, dades bancàries o documents fiscals de tercers a un issue públic.

Separar: **(a)** defecte de link documental WEB, **(b)** error d'origen fiscal SIF, **(c)** divergència històrica/conciliació de projecció, **(d)** fallada d'autenticació/entorn, **(e)** incertesa de transport o commit. Registrar si el problema és observat per usuari o reproduït en host; la presència d'un test no significa que l'incident estigui resolt.

## 7. Acceptació operativa i limitacions

La pantalla no té ruta de menú integrada demostrada i la seva disponibilitat efectiva al hosting no està acreditada. Tampoc s'han verificat aplicació DDL, `SHOW GRANTS`, triggers de WEB, sessió real, HMAC sobre la xarxa d'entorn, evidència de recuperació entre hosts ni una versió release validada. Vegeu [matriu T01–T22](15-matriu-proves-release-i-recovery-2026-10-29.md) i [vinculació al SIF global](16-vinculacio-sif-legal-versio-2026-10-29.md).

**Estat actual:** guia interna preparada. Ús real, desplegament i permisos encara requereixen verificació i aprovació separades.
