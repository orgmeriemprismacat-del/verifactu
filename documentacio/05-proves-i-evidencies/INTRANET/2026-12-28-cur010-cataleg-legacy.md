# CUR010 · Revisió del catàleg legacy INTRA (28/12/2026)

Tall `d598906f7e9c1f38d05313710a01d4d5b02685c4`, coordenades de l'original abans d'aquesta PR. Es compten referències literals (incloent l'echo de depuració), no endpoints efectivament actius. Les rutes passades al propietari canònic no es reobren.

| Línia | Sentència | Referències | Tractament |
| --- | --- | ---: | --- |
| 1018 | `insertRegInscCanvi` | 2 | Propietari canònic; denegat |
| 1039 | `insertCurs` | 2 | Nova edició; lease |
| 1051 | `updInscCanviCurs` | 3 | Propietari canònic; denegat |
| 1054 | `updInscBaixaCurs` | 3 | Propietari canònic; denegat |
| 1056 | `updInscDadesPersCerca` | 1 | ID matrícula; lease |
| 1059 | `updInscFacturaPrePag` | 1 | Propietari canònic; denegat |
| 1062 | `updGeneratCertificat` | 1 | ID matrícula; lease |
| 1063 | `updInscDadesPersInfo` | 1 | Propietari canònic; denegat |
| 1068 | `updInscDadesPagInfo` | 1 | Propietari canònic; denegat |
| 1075 | `updCertInscr` | 1 | ID matrícula; lease |
| 1078 | `updDataBloqueig` | 1 | Variant exacta ID_CURS; lease |
| 1080 | `updDataQualificacio` | 1 | Variant exacta ID_CURS; lease |
| 1082 | `updDataValoracio` | 2 | Variant exacta ID_CURS; lease |
| 1083 | `updPujadaAO` | 1 | Propietari canònic; denegat |
| 1085 | `updPujadaInsc` | 1 | Propietari canònic; denegat |
| 1088 | `updDataValoracioFISS` | 1 | Variant exacta ID_CURS; lease |
| 1090 | `updInscAnulFact` | 0 | Propietari canònic; denegat |
| 1092 | `updInscAnulFact2` | 0 | Propietari canònic; denegat |
| 1094 | `updInscDataPagAnulFact` | 2 | Propietari canònic; denegat |
| 1096 | `updInscFraccAnulFact` | 2 | Propietari canònic; denegat |
| 1099 | `updInscDadesPers_Pujada` | 1 | ID matrícula; lease |
| 1101 | `updFactRegal` | 1 | Propietari canònic; denegat |
| 1102 | `updPagObsByIdPag` | 4 | Propietari canònic; denegat |
| 1103 | `updDateInscr` | 6 | Propietari canònic; denegat |
| 1104 | `updPayInscr` | 3 | Propietari canònic; denegat |
| 1106 | `updPayInscr2` | 4 | Propietari canònic; denegat |
| 1107 | `updFactInscr` | 1 | Propietari canònic; denegat |
| 1108 | `updPayInscrByIdPag` | 1 | Propietari canònic; denegat |
| 1109 | `updPayInscrByIdPag2` | 3 | Propietari canònic; denegat |
| 1110 | `updDateInscrByIdPag` | 1 | Propietari canònic; denegat |
| 1112 | `updFraccBD` | 3 | Propietari canònic; denegat |
| 1115 | `updFraccBDByFact` | 2 | Propietari canònic; denegat |
| 1121 | `updEdicioCursos` | 2 | ID_CURS; lease |
| 1126 | `updEstatCurs` | 6 | Propietari canònic; denegat |
| 1132 | `updCorreuPendentInici` | 3 | ID matrícula; lease |
| 1133 | `updCorreuPendentIniciGen` | 1 | ID matrícula; lease |
| 1134 | `updCorreuInfoCertificat` | 1 | ID matrícula; lease |
| 1135 | `updCorreuInfoCorreuConf` | 1 | ID matrícula; lease |
| 1136 | `saveObsInsc` | 1 | ID matrícula; lease |
| 1141 | `updCertificat` | 2 | ID matrícula; lease |
| 1142 | `updCorreuCursSuperat` | 1 | ID matrícula; lease |
| 1144 | `updValidDescByInsc` | 2 | Propietari canònic; denegat |
| 1145 | `updValidDescByInscPreu` | 1 | Propietari canònic; denegat |
| 1149 | `updPrimeraReclamacio` | 1 | ID matrícula; lease |
| 1150 | `updClaimDonarBaixa` | 1 | ID matrícula; lease |
| 1151 | `updClaimRecPag` | 1 | Propietari canònic; denegat |
| 1152 | `updInscCursBaixaiMoros` | 1 | Propietari canònic; denegat |
| 1154 | `updReclamatDefaulter` | 1 | Propietari canònic; denegat |
| 9273 | `inlineCourseChangePaymentProjection` | 1 | Propietari canònic; denegat |
| 14012 | echo comentat | 0 | No executable |

**Total:** 49 SQL reals + 1 comentari. 30 de propietari canònic, 19 amb lease (les quatre formes LIKE de metadades només permeten les variants exactes revisades). Contracte `intranet/tests/cur010-legacy-catalogue-no-db.php` verifica el catàleg del fitxer real, les set variants, els dos entrypoints de preparació i la manca de crides directes `connexio->query/prepare` o `mysqli_stmt_execute` a Intranet.php. La prova no connecta MySQL ni acredita que tota la resta del repositori comparteixi el lease.

**Acceptance pendent:** amb dues connexions MySQL DEV i dades de proves autoritzades, provar lock mantingut fins commit/rollback/tancament, marcador orfe, rebind dinàmic, id amb edició canviada, pare inconsistent, absència acreditada de taula i error de permisos; controlar dues edicions independents i parell cursos/curs. Mantenir els flags actuals. No executar aquests casos sobre dades reals sense autorització. Vegeu [la decisió](../../../00-control/01-governanca/DEC-CUR010-CATALEG-LEGACY-INTRA-2026-12-28-01.md).
