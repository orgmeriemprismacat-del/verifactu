# Contracte tècnic pendent del pont documental històric WEB / UC011

**Data:** 04/11/2026. **Estat:** HANDOFF TÈCNIC PER REVISIÓ.
L'inventari privat del lot de 65 documents està contrastat amb les fonts.
La política d'aplicació històrica i la seva implementació al writer existent
continuen pendents. Aquest document no aprova una regla funcional nova,
no acredita dades aplicades a DEV i no activa cap circuit.

## Què falta després de la importació SIF

Importar una factura amb UC011 conserva el document a SIF, les línies,
l'àlies històric, la reclamació única d'identitat i, quan correspon,
la rectificació. Aquest recorregut no completa la projecció documental
`WEB.fact_rels`. Tampoc l'implementa el preparador de dades no fiscals,
que exclou expressament aquesta taula dels seus lots.

El pont WEB associa un **grup documental original** amb un UUID SIF.
No és una línia fiscal, una assignació de diners, un rebut ni una concessió
individual de factura o PDF. Aquesta distinció permet preparar el traspàs
de les referències originals sense fabricar `INSCRIPCIO/ORIGIN` al SIF.

Les dues confirmacions de [C43](../../00-control/01-governanca/EXEC-MIGRACIO-PERMIS-HISTORIC-ACOTAT-I-CRONOLOGIA-RECTIFICATIVES-2026-11-04-43.md)
delimiten cronologia i coexistència del lot SIF; no converteixen el writer
de documents nous en un aplicador històric WEB. El contracte d'aquesta
projecció s'ha de revisar i versionar abans d'habilitar-ne l'aplicació.

## Eines existents i responsabilitats

| Peça existent | Què resol | Límit actual | Propietari / acció necessària |
| --- | --- | --- | --- |
| [`HistoricalInvoiceMigrationService`](../../sif/src/Service/HistoricalInvoiceMigrationService.php#L68) | Importació històrica, identitat, rectificació i auditoria dins SIF | No escriu WEB ni encola aquesta projecció | UC011 / #870: conservar l'importador històric existent; vincular el seu resultat real al handoff documental |
| [`WebSifInvoiceBridgeReadService`](../../sif/src/Service/WebSifInvoiceBridgeReadService.php#L59) i CLI `preview-web-sif-invoice-projection-uc011.php` | Preview històric amb SIF/WEB llegits explícitament | Parell DEV fix; exigeix `INSCRIPCIO` directes; no resol per si sol R→original; mai autoritza escriptura | UC011: incorporar al contracte de preview la prova documental original adequada, sense fingir orígens SIF |
| [`WebSifInvoiceBridgePlanner`](../../sif/src/Service/WebSifInvoiceBridgePlanner.php) | Candidats, identitat, membres de grup i àmbits | El pla sempre és de revisió; no és un writer ni una autorització individual | Conservar les millores de main sobre grups contradictoris i `ENTITAT=NULL` |
| [`WebInvoiceRelationProjectionPlan`](../../sif/src/Service/WebInvoiceRelationProjectionPlan.php#L96) | Forma d'una projecció candidata | `requires_historical_approval`; `ready_to_write=false` | Revisar el contracte històric; no confondre generar candidats amb tenir un aplicador |
| [`WebInvoiceRelationWriter`](../../sif/src/Service/WebInvoiceRelationWriter.php#L41), outbox i `sync-web-invoice-relations.php` | Writer canònic, locks WEB, claus, replay i resultat postcommit | Rebutja `HISTORICAL`, `NO_VERIFACTU` i `MIGRACIO` | UC011 coordinat amb el propietari del writer compartit: preparar un recorregut històric acotat dins aquestes peces, sense segon writer |
| [`FactRelationMaintenancePolicy`](../../sif/src/Service/FactRelationMaintenancePolicy.php#L23) / UC044 | Marcar i mantenir vincles WEB existents | No crea el vincle absent; verificar/reparar documents històrics exigeix classificació separada | Conservar els límits UC044; no utilitzar manteniment manual com a substitut de migració |
| [`audit_existing_bridges.py`](../../scripts/migration/4bd-2026-10-29/audit_existing_bridges.py#L57) i [`reconcile_current_references.py`](../../scripts/migration/4bd-2026-10-29/reconcile_current_references.py#L169) | Diagnòstics de parelles i referències presents als exports | No reconstrueixen totes les expectatives ni validen tot el contingut del pont | #1410: completar el postflight existent d'acord amb el contracte revisat |
| Perfil extern `afcda` de l'[històric econòmic](../../scripts/migration/4bd-2026-10-29/uc011_student_history_handoff_contract.json) | Cinc CSV i reconstrucció privada de lectura | Emet JSONL econòmic i incidències `GROUP_INVOICE_NOT_AN_ENROLLMENT_LINK`; no ordres de relació ni moviments econòmics | UC011: mantenir-lo separat del pont documental i del perfil d'importació |

El camp corresponent de la [matriu econòmica](../../scripts/migration/4bd-2026-10-29/audit_components/economic.json#L1417)
continua en `REVIEW`: l'auditor indicat és de lectura. Tenir una disposició
de taula coneguda al catàleg no acredita tenir implementada aquesta migració.
Els [límits UC044](../04-casos-us/UC-044/08-consolidacio-main-i-proves-natives-2026-10-26.md#L95)
deriven l'històric a UC011 i la projecció absent al writer/outbox.

## Què signifiquen les referències dels originals

S'han revisat els 50 noms de columna originals d'`inscripcions` al catàleg
físic. No hi ha un camp `ID_FACTURA`, `FACTURA_ID` o `INVOICE_ID` ocult
pel CSV. La referència documental és `FACTURA_RELACIONADA`; `IDPAG` és
una identitat diferent. `inscripcions.ANY` és un INT d'edició i no un filtre
implícit sobre l'any fiscal de `factures`.

Els predicats i assignacions de l'original són verificables:

| Referència immutable | Predicat o assignació real | Implicació per al traspàs |
| --- | --- | --- |
| [`buscarInscFactRel`](../../original/intranet/Intranet.php#L184) | `FROM inscripcions WHERE FACTURA_RELACIONADA = ?` | La consulta documental original recupera els membres del grup sense filtrar ANY, mes, curs o estat actiu |
| [`buscarInfoFactInsc` / `buscarInfoFactInsc2`](../../original/intranet/Intranet.php#L419) | `f.factura_relacionada=i.FACTURA_RELACIONADA WHERE f.ID LIKE ?`; la segona agrupa per IDPAG | El punt de partida és la factura original identificada; el grup no es confon amb el seu PK ni amb el número visible |
| [`buscarLastFact`](../../original/intranet/Intranet.php#L360) | Últim `factura_relacionada`, sense partició per ANY | El generador assigna grups documentals independents de la numeració fiscal |
| [`generarFacturaElectronica_Alumnes`](../../original/intranet/Intranet.php#L13333) | Nou grup `MAX+1`, INSERT de factura i UPDATE dels IDs explícitament seleccionats a `$inscripcions` | La generació manual pot agrupar seleccions de diferents edicions; no hi ha filtre fiscal/edició ANY en aquesta assignació |
| [`cnsInscsPack`](../../original/intranet/Intranet.php#L632) i [assignació PACK](../../original/intranet/Intranet.php#L12018) | Lectura per `IDPAG`; el grup es conserva o es crea; `UPDATE inscripcions ... WHERE IDPAG=?` | Un PACK comparteix grup i IDPAG entre les seves edicions; el codi de factura PACK s'escriu com `P` + ID del PACK |
| [Pagament d'inscripció](../../original/intranet/Intranet.php#L12323) | Reutilitza `$factRel` i actualitza per `IDPAG` | Un document posterior pot conservar el grup documental anterior |
| [`insertRegInscCanvi`](../../original/intranet/Intranet.php#L1008) i [crida del canvi](../../original/intranet/Intranet.php#L8774) | Insereix una altra edició conservant `$factRel` i `$idPagBD` | Un canvi pot deixar història de dues edicions amb el mateix grup i IDPAG; no reconstruïm un esdeveniment sense prova pròpia |
| [`anularFactura`](../../original/intranet/Intranet.php#L14955) i [INSERT R](../../original/intranet/Intranet.php#L15025) | Llegeix l'original per ID i conserva `$factRel` a la R | La R requereix la identitat original comprovada; no s'infereix només d'un import o d'un grup |

Aquests camins expliquen el sentit de les columnes. No proven una assignació
fiscal individual ni permeten inventar quines línies o imports corresponen
a cadascun dels membres. La còpia documental ha de conservar el conjunt
original i la seva procedència; no seleccionar membres comparant l'any
fiscal de la factura amb l'any de l'edició.

Els selectors de pagament originals [`PagamentCursAutomatic`](../../original/web/PagamentCursAutomatic.php#L30)
i [`PagamentGrupAutomatic`](../../original/web/PagamentGrupAutomatic.php#L49)
utilitzen `IDPAG` i estats d'inscripció per preparar el pagament; no són
un aplicador del pont històric. Les referències comparades a `codi-drive/`
es mantenen com a comparació immutable, sense promoció en bloc.

## Resultat contrastat del lot de 65

| Comprovació | Resultat |
| --- | ---: |
| Documents i grups originals diferents | 65: 64 A i una R coneguda |
| Referència de grup de cada input igual a l'original | 65/65 |
| Membres de context als originals i al WEB exportat del laboratori | 79/79 |
| Camps ID, grup, ANY, MES, CURS i IDPAG preservats | 474/474; zero diferències |
| Grups amb un membre / diversos membres | 53 / 12 |
| Grups amb un mateix IDPAG positiu per grup | 65/65 |
| Grups que contenen dues ANY d'edició | 4 |
| D'aquests quatre: factura amb codi PACK / mateix codi de curs | 3 / 1 |
| Files originals `facts_rels` i relacions directes `INSCRIPCIO/ORIGIN` dels inputs | 0 / 0 |
| Vinculacions ajornades fora del lot | 6; continuen desconegudes, sense classificació de factura manual |

Els quatre grups amb ANY diverses **no es classifiquen com a errors**.
Els tres PACK tenen dues edicions/cursos i un mateix IDPAG; l'altre té
el mateix curs en dues edicions i conserva també l'IDPAG. Això és compatible
amb els camins originals descrits. Encara no converteix aquests contextos
en relacions individuals noves del SIF.

`num_comanda` continua com a metadada original: 51 documents tenen un valor
informat i cap d'aquests valors coincideix amb l'IDPAG del seu context.
No es converteix en IDPAG o `DS_ORDER`, ni acredita un intent signat,
un cobrament o una devolució.

La comprovació de WEB correspon a un export fresc de la còpia aïllada
després de l'assaig C41, no a una lectura del hosting. S'han utilitzat
el paquet de fonts ja preparat, el CSV existent i el parser compartit;
la projecció WEB ha tingut un límit de 192 MiB i un màxim mesurat de
16.508 KiB. No s'ha executat SQL ni obert connexions. Les 372 comprovacions
són d'inventari/procedència i preservació, no 372 proves d'un writer.

## Handoff privat i contracte pendent d'aplicació

El handoff privat conserva els 65 casos, les 24 columnes originals per
document, els SHA dels inputs, els 79 membres de context i la prova R→original
ja revisada. No conté ordres d'aplicació. El nou UUID de cada factura es deixa
pendent de contrast amb el resultat/claim SIF real; no es calcula des del
número, grup, nom o substring d'una clau.

| Camp del contracte a revisar | Contingut requerit |
| --- | --- |
| Procedència | Versió de política, SHA extern del paquet, snapshot original i material de cada cas; reconstrucció reproduïble |
| Identitat | `legacy_invoice_id` i claim canònic `SOURCE_TYPE/SOURCE_ID → UUID_FACTURA`, únics i contrastats amb el document SIF immutable |
| Referència documental | Grup literal de la factura original i conjunt complet de membres originals; IDs, IDPAG i edicions conservats |
| Destí actual | UUID real de servidor/esquema i exports frescos; membres del grup WEB revalidats sota els locks existents |
| Document WEB | Parella grup/UUID, `INVOICE` o `RECTIFICATIVA`, clau canònica existent i política explícita de l'estat de sincronització |
| Metadades | Preservar les existents; cap traducció no acreditada de forma de pagament, cobrament o visibilitat |
| Rectificació | Enllaç original exacte i grup d'origen acreditat; reutilitzar la resolució existent sense copiar línies ni crear `INSCRIPCIO` fictícies |
| Represa | Pla privat revisat, abans/després, rebut durable i mateixa clau davant resposta/commit ambigu; contingut divergent en revisió |

Per a aquest lot, els 65 grups documentals originals estan identificats;
la política històrica pendent ha de distingir aquesta conservació documental
de l'autorització individual. Les quatre ANY diverses són una propietat
del conjunt original a conservar, no una instrucció per relaxar el planner
ordinari. Un altre lot s'haurà de qualificar de nou. Les altres set R de C43
no s'incorporen implícitament al permís o al handoff dels 65.

La implementació futura s'ha de preparar dins el writer/planner/outbox
existents, amb un recorregut històric explícit i denegació per defecte.
Cal conservar les millores de main: distinció de `ENTITAT=NULL`, evidència
de grup contradictòria, literal `RECTIFICATIVA`, locks, col·lisions,
claus anteriors i relectura. No reutilitzar UC044 per crear el vincle absent
ni produir un SQL autònom que esquivi aquests controls.

## Postflight: què detecta avui i què falta

L'auditor actual incorpora qualsevol parella de `SIF.fact_rels` amb grup
no NULL i calcula la diferència amb WEB. **Els 65 inputs conserven el grup
no NULL**: després d'una importació nova, el recompte directe pot veure
les parelles WEB absents. No és cert que només compti orfes WEB→SIF.

La seva cobertura continua limitada:

- Un origen sense grup directe no genera una expectativa derivada des
  de la inscripció o de la font original.
- No resol la R a través de `factura_rectificacio`. Un pont R legítim
  que hereti el context pot aparèixer com a diferència directa en revisió.
- Compara grup/UUID; no valida `TIPUS_DOCUMENT`, `FORMA_PAGAMENT`,
  `SYNC_STATE`, `IDEMPOTENCY_KEY` ni el rebut d'una aplicació.

S'ha de completar el reconciliador existent amb expectatives qualificades
per lot i amb categories separades: present conforme, absent, divergent,
referència no aplicable i context en revisió. L'herència R→original i les
exclusions s'han de verificar explícitament. Zero orfes no tanca aquest pas.

## Criteris d'acceptació de la implementació futura

1. Política històrica i propietat del canvi versionades; font, pla i target
   pinats. El mode ordinari continua rebutjant document històric.
2. Cada candidat es contrasta amb el claim i document SIF real; una altra
   identitat o contingut impedeixen l'aplicació. Cap UUID nou deduït.
3. Conjunt documental original complet i membership WEB revalidats, inclosos
   els grups PACK i la història de canvi; cap filtre fiscal ANY inventat.
4. Sobre WEB poblat: absent s'insereix segons contracte; present conforme
   es reutilitza; divergent queda en revisió sense sobreescriure IDs o camps.
5. Proves natives de locks, concurrència, pausa, commit ambigu i replay amb
   el mateix writer, rebuts i outbox; sense transacció distribuïda fingida.
6. Postflight complet del pont i preservació de factures, línies, origen SIF,
   comptadors/cadena, pagaments, AEAT i permisos individuals.
7. Les sis vinculacions desconegudes i qualsevol cas no qualificat conserven
   la revisió. L'aplicació DEV i el tall definitiu són actuacions posteriors.

Aquests criteris descriuen el treball pendent; aquest document no els marca
com a implementats o provats.

## ERD lògic del contracte

Les línies discontínues representen correspondències documentals del
contracte. No proposen FK entre BD ni acrediten noves relacions fiscals.
Els noms són àlies de les taules indicades; només es mostren camps rellevants.

```mermaid
erDiagram
    GESTIO_FACTURES ||..o| SIF_COVERAGE : "ID original i claim comprovat"
    SIF_COVERAGE ||..|| SIF_FACTURA : "UUID existent"
    GESTIO_FACTURES }o..o{ WEB_INSCRIPCIONS : "referencia documental original"
    SIF_FACTURA ||..o{ WEB_FACT_RELS : "projeccio pendent de contracte"
    WEB_INSCRIPCIONS }o..o{ WEB_FACT_RELS : "context de grup, sense dret individual"
    SIF_FACTURA ||..o{ SIF_RECTIFICACIO : "document original"
    SIF_FACTURA ||..o{ SIF_RECTIFICACIO : "document rectificatiu"
    GESTIO_FACTURES {
        INT id PK
        INT factura_relacionada
    }
    WEB_INSCRIPCIONS {
        INT ID PK
        INT FACTURA_RELACIONADA
        INT IDPAG
        INT ANY
        VARCHAR CURS
        VARCHAR ENTITAT
    }
    SIF_COVERAGE {
        VARCHAR SOURCE_TYPE PK
        BIGINT SOURCE_ID PK
        CHAR UUID_FACTURA
    }
    SIF_FACTURA {
        CHAR UUID_FACTURA PK
        VARCHAR NUM_VISIBLE
        VARCHAR ESTAT_FACTURA
        VARCHAR ESTAT_AEAT
        VARCHAR SOURCE_CHANNEL
    }
    SIF_RECTIFICACIO {
        CHAR UUID_FACTURA_RECTIFICATIVA
        CHAR UUID_FACTURA_RECTIFICADA
    }
    WEB_FACT_RELS {
        BIGINT ID PK
        BIGINT FACTURA_RELACIONADA
        CHAR SIF_UUID_FACTURA
        VARCHAR TIPUS_DOCUMENT
        VARCHAR SYNC_STATE
        VARCHAR IDEMPOTENCY_KEY
    }
```

`SIF_COVERAGE` correspon a `historical_invoice_legacy_coverage`;
`SIF_RECTIFICACIO` a `factura_rectificacio`. El diagrama no és el DDL
autoritatiu ni representa una execució al hosting.

## Ancoratges de l'evidència

L'[evidència agregada pública](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation43-historical-web-documentary-bridge-context-verification.json)
només conté recomptes, SHA i límits. Les files, IDs de casos, membres de grup,
valors d'entitat i factures concretes es conserven fora de Git.

| Font immutable revisada | SHA256 |
| --- | --- |
| `original/intranet/Intranet.php` | `99c08b27a1ea1a44c58106e477cf8035cfca5f34bd3e20d27910d80857c99096` |
| `codi-drive/intranet-actual/Intranet.php` | `68174809c8e5b01888325401cc1e3804ae44ac365e30cfa5481bedc76111e99c` |
| `original/web/PagamentCurs.php` | `f94521c293e4f5932d2fac0f031a796927c8f2955dcc67e36988f89d7fb67147` |
| `original/web/PagamentCursAutomatic.php` | `db81eec9944fd0c56393e86e80bd366760fc3235ef4e755ceab23a72f11aca0c` |
| `original/web/PagamentGrupAutomatic.php` | `be14a44150d91c55dd740065df7015276f8a6ee823d7746d0e8cd69d5632b2ca` |

Les comprovacions d'aquest handoff no substitueixen la qualificació del
futur aplicador, el postflight conjunt ni la revisió del traspàs complet.
