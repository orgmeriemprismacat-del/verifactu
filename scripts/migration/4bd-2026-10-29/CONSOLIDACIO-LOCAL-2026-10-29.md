# Consolidació local WEB / SIF — 29/10/2026

## Procedència i límits

Continuació de #1410, sense reinstal·lar ni substituir les migracions existents.
Base de main consultada: `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`.
Codi de #1410 recuperat fins a `229892026` i reconciliat amb `852390eab`
(avenços concurrents de lineage i revisió de claus sense PK); es conserva el treball previ.
PR #870 consultada com a front propietari independent: no s'importa el seu writer,
CLI ni reconciliador. La migració inicial informada com efectuada no es reobre.

Aquest entorn no conté els sis dumps privats ni els deltes de les sessions anteriors.
Per tant **no hi ha nou recompte de dades reals, ni auditoria completa reproduïda dels
81 esquemes d'origen, ni validació del hosting**. Els recomptes del dossier anterior
són evidència històrica atribuïda, no resultats d'aquesta execució.

Autorització: encàrrec exprés de consolidar #1410 amb proves locals, sense merge,
SQL a les BD DEV/productives, DROP/TRUNCATE, ledger manual ni circuits fiscals.
Governança: AGENTS.md, DEC-GOV-2026-10-11-01, DEC-GOV-UC-DEV-2026-10-16-01,
registre de decisions i contracte UC090 postpagament vigents. Aquesta continuació
implementa les garanties demanades, sense nova política de negoci/fiscal.

## Canvis i diferències d'esquema

| Peça consolidada | Inicial de referència | Final preparat | Evidència local nova |
|---|---|---|---|
| WEB taules additives | 21 absents segons dump anterior | 21 CREATE existents de #1410 | 21 taules reconstruïdes amb SQL 01–03 en MySQL 8.4 |
| WEB columnes | 9 absents segons dump anterior | 9 columnes + ampliació DNI, SQL 04 | fixture InnoDB poblada; ID i IDPAG compartit preservats; camps històrics NULL |
| SIF panell | cinc taules sense vuit CHECK segons dump anterior | correcció canònica additiva existent | vuit CHECK recuperats; replay correcte; fila divergent refusada sense correcció |
| SIF resta | 58 registrades / 146 fitxers / 88 pendents segons inventari | runner i SQL canònics preservats | lint PHP; **no replay complet** de les 146 migracions |
| GESTIO/INTRA | fonts privades absents localment | generadors privats i candidats preservats | proves offline; cap import real |

`01_schema_catalog_readonly.sql` exporta motors/collations, tipus/defaults/nullabilitat,
índexs (ordre, unicitat, prefix i expressió), FK (regles UPDATE/DELETE), CHECK i triggers.
S'ha executat en l'esquema de laboratori; és SELECT-only i compatible amb phpMyAdmin
MySQL 8.0.16+. No utilitza TABLE_ROWS com si fos un recompte exacte.
Conservar els exports privats: defaults i cossos de triggers poden ser sensibles.

## Preflight de lots i divergències

`nonfiscal_batch_runner.py --mode dry-run --bundle /privat/lot` comprova els mateixos
SHA, PK físics, columnes, motors i modes SQL que apply, consulta totes les files i
retorna `missing`, `already_present`, `divergent`, `inserted=0` i `review_required`.
Una divergència retorna exit 2 / `ok=false`; no s'ha de convertir en GO. El journal
privat rep DRY_RUN, mai COMMITTED/RESUME_VERIFIED. No escriu a la BD; sí al journal
privat. Cal PyMySQL i credencials de només lectura amb capacitat de named lock.
**Aquest comandament no s'ha executat contra DEV en aquest encàrrec.**

Apply continua INSERT-only, amb readback i rollback del lot davant una divergència.
Ara torna a validar PASSWORD/VALOR inerts en el moment de consumir el paquet, encara
que algú en recalculi el SHA; rebutja PK NULL i layouts amb columnes duplicades.
Cap recompte del lot substitueix la conciliació de totes les files compartides que el
generador ja va separar com a divergents; cal revisar també `delta_report.json`.

## Matriu de dependències

| Front | Contracte preservat | Integració posterior / bloqueig |
|---|---|---|
| UC-011 #870 | `uc011_handoff_nonfiscal_contract.json`, exports SELECT; IDs/IDPAG i claus compostes intactes | snapshots coherents i SHA; reconciliació material a #870/#737/#561; cap factura nova ni reemissió |
| UC-090 a main via #1407 | preu/descompte i snapshot comercial; camps històrics no reclassificats | no convertir imports legacy en CHARGE/REFUND/saldo; postpagament exigeix conciliació i tria confirmada del pagador segons decisió vigent |
| UC-014/015/088/091 | inscripció/curs/PACK/GRUP, IDPAG compartible | preservar membres i pagador; cap índex UNIQUE afegit a inscripcions.IDPAG |
| UC-087 | DNI i tipus de document; NULL històric | fixture InnoDB compatible provada; motors legacy divergents requereixen revisió, sense conversió automàtica |
| UC-111 | SOURCE_SNAPSHOT_JSON nullable | no fabricar snapshots ni projectar preus retroactivament |
| INTRA/RBAC/UC130 | generadors i candidats existents | ACL desconegudes, significat READ, zero dates i aprovació propietària continuen pendents |

## Recomptes: procedència explícita

| Àmbit | Origen / destí segons dossier anterior | Absents | Divergents / revisió | Orfes |
|---|---|---|---|---|
| WEB | 68 taules destí al tall; total de files no reexecutat | 287 PK | 120.060 compartides divergents, incloses 118.621 TELEFON; 7 sense PK | no reexecutat |
| GESTIO | 14 taules destí; total de files no reexecutat | 945 PK | 42 compartides divergents segons #1410; 5 sense PK | no reexecutat |
| INTRA | 1.896 origen; destí sense INSERT al dump | 1.825 negoci + 32 usuaris inerts + 39 params candidats | ACL desconegudes i dates zero | no reexecutat |
| Fiscal UC011 | 64.472 files GESTIO; 63.977 factures SIF | 499 claus només GESTIO; 18 només SIF | 13 claus conflictives | pont WEB/SIF: 0 parelles absents segons dossier anterior |

No es presenta cap d'aquests totals com una nova comprovació. Per completar el recompte
calen els dumps privats amb SHA coincidents amb `source_snapshots_2026_10_29.json`.
Les cinc proves MySQL utilitzen exclusivament fixtures sintètiques.

## Proves executades

- Python 3.12.14: 16 proves offline del directori 4bd PASS; 2 del ledger SIF PASS; 11 RBAC PASS.
- MySQL 8.4.13 en Docker `--network none`: **5/5 PASS**, incloent reconstrucció de
  21 taules, incremental sobre fixture poblada, replay INSERT-only, correcció CHECK
  idempotent i rebuig de dades incompatibles. Consultes del catàleg executades.
- `validate_static.py`: PASS, 146 SQL SIF detectats, cap incidència.
- PHP 8.4 en contenidor sense xarxa: `php -l` de MigrationRunner i
  SifUnregisteredDashboardSchemaGuard, **2/2 PASS**.
- CI MySQL afegit al workflow existent; **no s'afirma cap resultat remot de CI**.
- No provat: runner PyMySQL amb BD real, migració SIF completa via MigrationRunner,
  reconstrucció completa WEB/SIF/INTRA amb dumps, concurrència real, hosting,
  Redsys/AEAT/SMTP/FTP o validació funcional WEB→PAY.

Reproducció del laboratori: crear un contenidor MySQL 8.4 amb `--network none`,
`MYSQL_ALLOW_EMPTY_PASSWORD=yes` i nom propi. Quan `mysqladmin ping` respongui:

```sh
PRISMA_MYSQL_LAB_CONTAINER=migration-lab-1410 PYTHONDONTWRITEBYTECODE=1 \
  python3 scripts/migration/4bd-2026-10-29/test_mysql_lab.py -v
```

El runner de proves verifica NetworkMode=none, usa només `migration_lab_<uuid>`,
rebutja els noms de BD protegits i DROP/TRUNCATE. No crea ni modifica el ledger.

## Ordre per a DEV (preparació, no ordre d'execució en aquest encàrrec)

1. Fixar commit revisat, backup, còpia privada coherent i nous exports de catàleg.
2. Regenerar els deltes fora de Git amb els generadors existents; revisar divergències,
   orfes, autoritat per columna, dates zero i contractes UC011/UC090.
3. Reproduir **tot** el paquet sobre un clon privat descartable amb noms de laboratori;
   completar les proves pendents anteriors abans de cap GO operatiu.
4. Triar canònic individual o compilat WEB, mai tots dos. Els SQL 01–04 són un
   candidat lligat al snapshot, **no un runner DDL idempotent**: SQL 04 repetit dóna
   error 1060. Qualsevol objecte preexistent o estat parcial exigeix comparació completa
   de definició; CREATE IF NOT EXISTS no acredita compatibilitat. No reprendre a cegues.
5. SIF exclusivament amb MigrationRunner canònic i hash/guard/dependències compatibles;
   cap escriptura manual del ledger. No executar l'antic bootstrap sobre dades existents.
6. Lots: prepare → dry-run → revisió → apply limitat → verify → postflight i comparació
   del catàleg. Si `review_required` o error, STOP; no sobreescriure files divergents.
7. RBAC, triggers, índexs REVIEW i UC130 tenen fase propietària separada. Cap activació
   de serveis fiscals/econòmics ni backfill de factures o cobraments històrics.

**Estat final d'aquest lot:** correccions i proves locals implementades; sense merge
ni desplegament. **No es certifica encara la completitud global/reproduïble de les
migracions**: resten DDL WEB amb reprès idempotent controlat, dumps originals,
recompte complet d'orfes i replay integral SIF. Aquests són límits de desenvolupament/
validació pendents, no una migració real executada.
