# UC-130 — Continuació d'auditoria: coherència i buits d'implementació (24/10/2026)

**Naturalesa:** revalidació documental i de fronteres, **NO implementació completa** ni validació de desplegament. Aprovacions funcionals vigents: decisions [01](../../../00-control/01-governanca/DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01.md), [02](../../../00-control/01-governanca/DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02.md), [03](../../../00-control/01-governanca/DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03.md) i [04](../../../00-control/01-governanca/DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04.md), totes encara en [PR #1301](https://github.com/orgmeriemprismacat-del/verifactu/pull/1301), no integrades a main.

## Fonts i SHA fixats en aquest tall

- `main@175bb506144a2b13223f310a83e5a79e8eb4536f`; `AGENTS.md` blob `8ece6077a291e927a528219a3fc70a4564fadaef`. Consultats protocol, registre, README generals i Intranet.
- [PR documental #1301](https://github.com/orgmeriemprismacat-del/verifactu/pull/1301): head previ a aquesta continuació `ffffc95172d41eacc92b14b3246a23a30600b42b`, OPEN/DRAFT, sense merge. Comparació anterior: **38 ahead / 20 behind** de main (merge-base `0393b9b277791c08b3c16e25749151492b6e775a`); tornar a comparar abans d'integrar.
- [PR codi parcial #1310](https://github.com/orgmeriemprismacat-del/verifactu/pull/1310): head `dc06683787b08f1504f64e77abfc2ba3fea75f8e`, OPEN/DRAFT; helper `intranet/Uc130GroupProposalPreview.php` blob `f32c4aecc0dd961561964f4c655601f62d693a8f`; test `intranet/tests/uc130_group_proposal_preview_test.php` blob `c184dbc763c306d0c802461f9fabbc3c63934207`.
- Altres propietaris, tots DRAFT al tall: [#1287 UC-118](https://github.com/orgmeriemprismacat-del/verifactu/pull/1287), [#1099 UC-016](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), [#976 UC-016](https://github.com/orgmeriemprismacat-del/verifactu/pull/976). **No** tocar ni donar per integrat el seu codi.
- A `main`, `intranet/Intranet.php` blob `0d6b91ef0951d6eb0a6877965343b5a526ac960f`; contrast anterior amb `codi-drive` blob `1c264f683a9030c3e9954e0dd69dd6b42aeeef17` i `original` blob `2aa4eeb9ced56f196c6119463623752e74c73356`. No restaurar el monòlit.

## Invariants ja decidits — no reobrir com a preguntes

1. Grup comercial d'una empresa/entitat, mínim una matrícula, exclusivitat d'adscripció **activa**, grup multi-curs només a Intranet; cada curs conserva els seus trams i descomptes.
2. Secretaria **i** Gestió poden operar la UC-130, amb els permisos reals del sistema; això **no** concedeix automàticament atribucions dels serveis econòmics delegats.
3. Pacte excepcional **per matrícula**, amb import, autor, motiu, vigència i historial. Proposta automàtica en canviar membres; pacte efectiu intacte fins a confirmació.
4. Un únic esborrany de membres+preus amb una **confirmació conjunta** (tot-o-res dins del domini comercial); no prometre rollback distribuït de l'alta acadèmica UC-107 ni de PAY/SIF.
5. Des del **primer cobrament confirmat** de qualsevol membre/obligació, inclosa primera fracció, tot l'editor comercial queda bloquejat a UI **i servidor**. Estat SIF incert/PENDING sense conciliació fiable: REVIEW i bloqueig preventiu, però **no** declarar cobrament confirmat. Les fraccions següents del deute legítim es poden gestionar mitjançant les UC econòmiques.
6. Preu comercial, `A_PAGAR` llegat i saldo/cobertura real SIF són conceptes diferents. Un receptor fiscal per pagament. Cap canvi de factura, assignacions, `DS_ORDER`, `IDPAG` o document fiscal des de la UC-130.

## Matriu de buits per recorregut

| Bloc | Evidència del tall | Estat | Condició de resolució |
| --- | --- | --- | --- |
| Governança/UC-130 | Decisions 01–04 a #1301; candidatura contrastada amb catàleg històric de 142 UC | DOCUMENTAT EN BRANCA | Alta canònica sense reescriure fotografia històrica i revisió de PR abans de qualsevol merge |
| P0/P2/P6 cercador, detall, històric | Hi ha rutes legacy, però no s'ha acreditat pantalla UC130 a main | ABSENT/NO ACREDITAT | UI, repositoris de lectura, filtres per empresa i rols, paginació, privadesa |
| Identitat comercial i adscripcions | `Grup` acadèmic i `IDPAG` **no** són clau comercial; no s'acredita esquema UC130 | PENDENT | Model additiu, claus/índexs d'unicitat activa, versions/historial; revisar DDL **sense executar** |
| P1/P3 canvis i UC-107 | Decisions aprovades; no hi ha coordinador comercial verificat | PENDENT | Alta existent/nova, places, concurrència, esborrany i reconciliació de matrícula UC107 persistent no adscrita |
| P4 preus | Helper pur #1310 conserva imports i suma cèntims; **no** calcula tarifes ni autentica | PARCIAL EN PR | Adaptador servidor per tarifa **per curs**, pactes i vigència, preview abans/després de tots els membres |
| Confirmació D130-11 | Només contracte documental | ABSENT | ACL + CSRF, relectura i hash de proposta, locks de BD, idempotència/journal, commit comercial tot-o-res |
| Primer cobrament/bloqueig D130-04 | Només contracte documental; cap lector SIF connectat a editor | ABSENT | Consultar **tots** els ID_INSC/IDPAG/fact_rels/assignacions; fail-closed en incert; bloqueig backend fins i tot amb POST forçat |
| Pagaments i fraccions | Serveis propietaris #1099/#976 i UC-112/021/023/088 externs al front | INTEGRACIÓ PENDENT | Handoff de pagament per receptor i saldo autoritatiu; no crear CHARGE en prémer Preview |
| Postcobrament | Correccions fora UC130; absència de política fiscal completa | PENDENT VALIDACIÓ FISCAL | Reutilitzar les UC econòmiques propietàries; cap edició comercial ni desbloqueig automàtic |

## Riscos de disseny que han de quedar coberts en implementar

- **Cursa SIF vs transacció Intranet:** `SELECT FOR UPDATE` en una BD comercial no bloqueja per si mateix una confirmació bancària a PAY/SIF. La nova confirmació ha de revalidar estats autoritatius i tenir política explícita de bloqueig/reconciliació si un cobrament es confirma concurrentment; no declarar atomicitat entre sistemes. Cobertura mínima: GI-53.
- **Matrícula ja cobrada abans d'agrupar-la:** la proposta no pot servir per adscriure retroactivament un `ID_INSC` ja pagat i després editar-lo com si fos nou; revalidar cobertura en tots els membres **proposats**, no només els actuals. Subcas de GI-47/GI-49 a afegir a la fixture futura.
- **Factura emesa sense pagament:** GI-54 exigeix no confondre factura amb cobrament; la immutabilitat fiscal igualment impedeix reescriure l'obligació ja facturada. Tractar el cas via cobertura i UC fiscal propietària, sense deduir que tot és editable perquè no hi ha pagament.
- **Unicitat d'adscripció activa:** a MySQL 8 no s'ha de donar per existent una restricció parcial sense inspeccionar esquema i índexs; provar dues connexions i els casos de trasllat/històric.
- **Fonts i tests:** el test pur #1310 exercita 28 assercions publicades segons evidència d'aquella PR; això no prova GI-01..GI-54, sessió, CSRF, tarifes, MySQL, pagaments ni estat real del hosting. **No convertir PASS unitari en PASS funcional**.

## Verificació documental i pendents

- Actualitzada la [fitxa de pantalles 03](03-fitxa-funcional-pantalla-2026-10-24.md) perquè no presenti D130-01/02/03/04/05/11 com a pendents vigents; [README](README.md) diferencia el qüestionari 07 històric de les decisions aprovades.
- El [registre de decisions](../../../00-control/01-governanca/registre-decisions.md) conté una entrada única per cadascuna de les decisions 01–04 al capdamunt del tall revisat; text intern històric pendent d'interpretar segons decisions superadores.
- PlantUML: **18 fonts presents; comprovació estructural 18/18 i enllaços 61/61 declarats a** [evidència anterior](../../05-proves-i-evidencies/UC-130/2026-10-24-revisio-documental-uml.md). **Renderització real, revisió visual i proves GI-01..GI-54 NO EXECUTADES** en aquesta continuació.
- No s'ha fet merge, DDL, migració física, FTP, bandera, pagament, notificació, AEAT ni desplegament. No declarar UC-130 completada per aquest document.

**Prioritat següent:** model persistent de grup/adscripcions, lector SIF/guard primer cobrament i adaptador per curs **abans** d'habilitar confirmacions, en una PR acotada sense solapament amb #1287/#1099/#976.
