# ENROLLMENT: diagnòstic del lector econòmic existent

Continuació de #1410 segons l'[acord 12](../../00-control/01-governanca/EXEC-MIGRACIO-PREFLIGHT-CANONIC-I-DESTI-COMPLET-2026-10-29-12.md).
Estat: implementat i provat localment amb dumps sintètics, sense connexió a BD.
No és una transformació de dades ni una nova regla d'importació UC011.

## Evidència i abast exacte

`StudentEconomicReadRepository::findInvoiceUuidsForEnrollments()`, línies
107–129, consulta tant `fact_rels` com `factura_linia` amb
`UPPER(SOURCE_TYPE) IN ('INSCRIPCIO', 'ENROLLMENT')` i `SOURCE_ID` contra les ID
rebudes. `StudentEconomicReadService`, línies 53–76, obté aquestes ID de les
matrícules i aplica l'autorització de matrícules abans de consultar-les. Les
factures retornades continuen sent candidates: passen després per
`InvoiceQuery->view`, línies 84–90.

Aquestes fonts, intervals, anchors i SHA consten al manifest versionat
[`reference_relationship_evidence.json`](../../scripts/migration/4bd-2026-10-29/reference_relationship_evidence.json),
amb la clau `student_economic_enrollment_reader`. El compositor comprova el
manifest i els bytes dels dos PHP abans i després del diagnòstic. Una font,
anchor o digest divergent impedeix emetre el report.

L'evidència acredita **READER_CANDIDATE_REFERENCE_ONLY**. No declara una
equivalència universal `ENROLLMENT = INSCRIPCIO`, una FK física, origen WEB
autoritzat, titularitat econòmica, dret a veure una factura o elegibilitat
d'importació. El lector existent no filtra `RELATION_TYPE` ni canal; aquests
filtres tampoc s'inventen en aquest diagnòstic. Un ID existent no resol si un
canal ha reutilitzat un identificador amb una altra semàntica.

El camp comercial `OPERATION_TYPE='ENROLLMENT'` pertany a un altre contracte i
no es consulta. El builder/adaptador UC011 de la ref propietària 126b54e3
continua emetent `INSCRIPCIO` per als seus vincles acreditats; aquesta
continuació no en modifica fonts, classificadors, writers o criteris.

El valor històric de `mode`, `OFFLINE_SELECT_EQUIVALENT_AGGREGATES`, es conserva
per compatibilitat. `legacy_mode_name_is_not_mysql_equivalence_proof=true`
explicita que aquell nom no certifica equivalència exacta amb MySQL.

## Composició amb els instruments existents

| Existent | Ampliació a #1410 | Límit conservat |
| --- | --- | --- |
| `audit_existing_bridges.audit()` | Sis comptadors separats per taula per al discriminador ENROLLMENT del lector | Els comptadors INSCRIPCIO, parelles grup/UUID i comparació exacta d'UUID es conserven |
| `canonical_enrollment_id()` | Reutilitzat sense canvis | Només enters positius canònics de 64 bits; zeros inicials, espais, fraccions, booleans i fora de rang queden en revisió |
| `reconcile_current_references.py` | Compon el scope nou, les proves PHP i els comptadors d'anomalia | Inputs amb SHA explícits, cobertura CREATE/INSERT i gates globals falsos |
| Lector econòmic PHP i UC011 | Cap canvi runtime o writer | No s'executa el lector; no es generen permisos, relacions, cobrament o registres fiscals |

La política de comparació passa de 2 a 3 per identificar l'ampliació d'abast.
`inscription_comparison_policy_unchanged=true` explicita que no es canvia el
tractament anterior d'INSCRIPCIO. Els reports de la política 2 es conserven
amb el seu tall i l'exclusió d'ENROLLMENT anterior.

## Comptadors nous

Per cadascuna de `fact_rels` i `factura_linia`, el prefix és
`<taula>_enrollment_reader_`:

| Sufix | Significat |
| --- | --- |
| `candidate_refs` | Files amb el tag ENROLLMENT, inclosos tags amb espais que només són candidats de revisió |
| `source_type_review` | Tag amb espais; no es comprova una coincidència d'ID ni es compta com orfe |
| `source_id_review` | Tag sense espais però ID no canònic; no es compta com matrícula absent |
| `valid_refs` | Tag sense espais i ID canònic, amb independència de l'existència de la matrícula |
| `matched_refs` | Referència vàlida amb ID present al conjunt de matrícules WEB del dump |
| `orphan_refs` | Referència vàlida amb ID absent; absència en aquest conjunt del lector, no violació d'una FK demostrada |

Els comptadors són per fila: duplicats i aparicions a totes dues taules no es
dedupliquen. Sempre s'emeten zeros explícits per als sis comptadors de totes
dues taules. Un tag amb espais es classifica primer en `source_type_review`;
el seu ID no es converteix ni es compta novament com `source_id_review`.

Es reconeix la forma ASCII sense espais ignorant majúscules/minúscules, d'acord
amb l'UPPER del consumidor. Els tags amb espais es compten com a candidats de
revisió per no perdre'ls, sense assumir el TRIM o les equivalències de tipus i
col·lació de MySQL. La comparació estricta d'IDs també és conservadora respecte
de les coercions de SQL: una dada no canònica continua en revisió.

Per cada taula es compleix:

```text
candidate_refs = source_type_review + source_id_review + valid_refs
valid_refs = matched_refs + orphan_refs
```

UUID, grup, IDPAG i curs no es normalitzen ni s'utilitzen com a substituts de
SOURCE_ID. La manca de la factura segueix comptant-se separadament, encara
que l'ID de matrícula existeixi. Els tipus fora d'aquest scope continuen sense
avaluar; la llista antiga `source_type_aliases_not_assessed` buida no certifica
tots els discriminadors possibles.

## Resultat i proves

`orphan_refs`, `source_id_review` o `source_type_review` activen
`current_reference_anomalies_observed` al compositor. Un report sense aquestes
anomalies continua mantenint `application_allowed=false` i
`full_reference_orphan_postflight_complete=false`; no acredita frescor,
identitat de servidor, conciliació material o integritat global.

Les proves locals cobreixen comptadors separats, minúscules, duplicats,
referències presents/absents, tags amb espais, IDs no canònics, UUID exactes,
separació de grup/IDPAG i absència de tags. També exerceixen el contracte PHP
real pinat i rebutgen canvis d'anchor o SHA abans d'emetre el report.
Les proves MySQL del collector físic no s'executen per provar aquesta ampliació
offline; no s'han consultat ni modificat les quatre BD DEV o producció.

L'ús continua sent el del
[compositor existent](MIGRACIO-POSTFLIGHT-REFERENCIES-2026-10-29.md), amb exports
privats i SHA explícits. La preparació completa i els recomptes dels dumps
originals es regeneren després de congelar totes les implementacions; aquesta
nota no atribueix resultats nous a paquets anteriors.
