# Traspàs controlat de les migracions WEB/GESTIO/INTRA/SIF — C43

Aquest document ordena el lliurament de #1410. El paquet privat prepara
estructura i dades dels snapshots identificats; no acredita l'estat actual
del hosting, una migració DEV executada o el tancament de totes les dades
històriques. No executar ara SQL, activacions, desplegaments o merges a BD
reals. Els assaigs indicats són exclusivament de laboratori.

## Peces que s'han de conservar juntes

- Checkout revisat de #1410, amb els SQL canònics i els executors existents.
- Paquet privat `continuation43-prepared-r1`, amb el report externament pinat
  `e9eb72bc6338bf6490e3a4b9d9fa39fe7f0e4030616a383eada0b2aea399187d`.
- Suplement de la R coneguda i de les altres set R confirmades, amb els seus
  manifests i evidències; les set no amplien el permís de 65.
- Preparació de coexistència **UNBOUND**, per generar posteriorment un
  permís sobre el perfil físic real revisat. Un permís de laboratori no
  serveix a DEV.
- Dossiers de divergències, exclusions, rols en quarantena, vinculacions
  ajornades i contracte documental WEB. No perdre'ls en copiar només SQL.

Els dumps, deltes i dades personals es conserven fora del repositori i del
webroot. El ZIP de transport no és una segona aplicació PAY ni substitueix
el checkout canònic. Els 148 SQL anteriors es preserven; C43 afegeix el149.

## Comprovació offline inicial

Des del checkout revisat, amb el paquet en una carpeta privada externa:

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py \
  --mode verify-package \
  --prepared-dir "$MIGRATION_C43_PREPARED_DIR" \
  --expected-report-sha256 e9eb72bc6338bf6490e3a4b9d9fa39fe7f0e4030616a383eada0b2aea399187d
```

El resultat qualificat és `PREPARED_PACKAGE_VERIFIED_NOT_APPLIED`:
860 fitxers,63 directoris,60 lots,3.075 files i37 taules de lots. Verifica
90 fonts runtime i58 contractes. No obre connexions, executa propietaris
externs ni certifica dades aplicades. El SHA s'ha de contrastar amb el
lliurament extern; no obtenir-lo només del mateix fitxer que es valida.

## Ordre d'una futura aplicació autoritzada

| Pas | Eina existent / actuació | Condició de pas |
| --- | --- | --- |
| 1 | Export coherent i còpia de seguretat dels quatre destins | Identificar servidor UUID, esquema físic, versió i canvis parcials; no tractar els laboratoris com a exports del hosting |
| 2 | Preflight estructural i diagnòstics SELECT-only | Revisar columnes, índexs, FK, CHECK, triggers i registres; no assumir esquemes buits ni omplir el ledger |
| 3 | `prepare_idpag_sequence_schema.py` i `additive_schema_runner.py` per WEB/GESTIO/INTRA | Preparar plans nous amb SHA/UUID externs; crear `idpag_sequence` canònica buida si falta; divergent implica REVIEW |
| 4 | Prefix SIF pel MigrationRunner i ledger existents | Revisar els 148 predecessors i les transicions; les autoritzacions destructives de LAB no autoritzen DEV. Si el guard denega, conservar el rebuig; no editar-lo ni reexecutar SQL a mà |
| 5 | `nonfiscal_batch_runner.py`: dry-run, UPDATE C37, INSERT, represa i verify | Fonts aprovades, abans/després exactes i selecció completa.976 UPDATE/2.790 camps i3.075 INSERT; cap sobreescriptura de divergències històriques protegides |
| 6 | Migrador INTRA/RBAC i finalització IDPAG existents | Permisos dels rols coneguts; referències10/11/12/72 en quarantena. Revisar el ROLLBACK per defecte. IDPAG monotònic sense reservar-ne cap de nou |
| 7 | Còpia administrativa de65 factures absents a GESTIO | Mateixos IDs i24 camps originals; existents divergents en revisió; no és una importació SIF |
| 8 | Fase149 `--coexistence-hold-schema` del mateix runner | Exigir els148 predecessors exactes, pla físic revisat, postflight i registre natural. Crea estructura inactiva, sense seed ni activació |
| 9 | Preparador de coexistència dins `process-historical-invoice-migration.php` | Perfil real pinat,65 materials exactes, expiry UTC futura i quiescència operativa acreditada. Activació del hold separada, explícita i revisada |
| 10 | Importador UC011:65 acotades i7 R ordinàries, amb replay | No emetre ni renumerar; comptador/cadena exactes, HISTORICAL/NO_VERIFACTU, cap cobrament, devolució o registre AEAT nou |
| 11 | Contracte documental històric WEB/UC011 | Handoff de grups originals i context. El writer històric i la comprovació completa del pont continuen pendents; el worker corrent rebutja històrics |
| 12 | Exports frescos i postflight amb manifest V2 i SHA extern | Recomptes exactes, absents, divergents, orfes i exclusions; preservar contingut preexistent. REVIEW no es converteix en PASS perquè una eina hagi sortit correctament |

Les confirmacions, flags i noms exactes dels plans són a la
[guia consolidada existent](../05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
i al [procediment de coexistència C43](../05-bases-de-dades/MIGRACIO-PERMIS-HISTORIC-ACOTAT-UC011-2026-11-04.md).
No executar aquesta taula com una ordre indiscriminada: cada pas consumeix
un pla actual revisat i ha de superar els seus guards.

## Fitxer exacte del preparador de coexistència

`--ordinary-report-file` rep el report específic
`invoice_source_archive_candidates/source-archive-candidates-report.json`,
amb el SHA que el report general vincula a aquell artefacte. **No rep
`preparation_report.json`.** El CLI rebutja aquest últim amb zero connexions.
Primer verificar el paquet complet; després preparar el lot amb el report
intern correcte i el manifest de la R coneguda, cadascun pinat externament.
El preparador conserva tots65 inputs i genera una plantilla no admesa fins
que es vinculi a un destí revisat i s'acrediti el hold efectiu.

L'expiry limita l'admissió; no allibera el hold. La quiescència dels writers,
workers i comunicacions AEAT es comprova separadament: els triggers només
bloquegen l'assignació de numeració. El compte de manteniment ha de superar
el contracte `CURRENT_USER()`/`DEFINER` i la visibilitat de metadades. Els
comptes i permisos del hosting no estan acreditats pel laboratori.

## Revisions que el paquet conserva

- Partició de495 buits inicials:72 inputs qualificats en conjunt,121 SL
  excloses de SIF i302 casos materials en revisió (285 R i17 A). El productor
  global original conserva la seva partició64/310/121; els vuit casos R són
  un suplement explícit. No alterar aquell report retrospectivament.
- Les121 SL de2015 es conserven només a GESTIO. Les dues decisions d'emissor
  C42 estan registrades; les sis vinculacions desconegudes continuen
  ajornades, sense convertir-les en factures manuals ni crear pagaments.
- Els registres històrics divergents existents no s'actualitzen per fer-los
  coincidir. Es preserven els dossiers amb les dues versions.
- [Pont documental històric UC011](../05-bases-de-dades/MIGRACIO-CONTRACTE-PONT-DOCUMENTAL-HISTORIC-UC011-2026-11-04.md):
 65 grups i79 registres de context contrastats. PACK i canvis de curs poden
 conservar grup/IDPAG entre anys d'edició; no confondre any fiscal amb aquest
 àmbit. Context documental no és una línia fiscal ni un dret individual.
- El sistema original continua actiu. El tall necessita exports coherents i
  comparació completa per clau/contingut; no basar una actualització només
  en MAX(ID), dates d'export o el flag GENERADA.

## Límit del lliurament

El [postflight fresc C43](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation43-fresh-postflight-verification.json)
s'ha executat completament sobre quatre exports de laboratori. Retorna
`POSTFLIGHT_PREPARED_REVIEW_REQUIRED` i exit2, amb90/58 pins estables.
Aquest és un report vàlid de revisió; no és un PASS global de les dades.

| Recompte mesurat | Resultat |
| --- | --- |
| Files copiables origen/destí/coincidents | 497.727 /497.727 /497.727 |
| Absents/divergents dins de la còpia | 0 /0 |
| Factures administratives origen/destí | 64.472 /64.472 |
| Factures coincidents/divergents/absents | 64.441 /31 /0 |
| Dins les31 divergències preservades | 17 àlies d'arxiu explicats i14 diferències sense resoldre; cap factura històrica sobreescrita |
| Parelles documentals WEB/SIF existents coincidents | 63.977 |
| Parelles noves SIF absents a WEB | 72; fase històrica UC011 pendent |
| Referències SIF explícites a inscripcions/orfes | 13.267 /0 |
| Permisos coneguts exportats | 54 usuari-rol +596 apartat +87 funcionalitat |
| Esquemes lògics de prova | 291 taules,1.914.968 files,226 FK/0 orfes,245 CHECK,26 triggers |

El catàleg té302 destins planificats: els onze opcionals —deu INTRA/UC130 i
un staging GESTIO/UC011— no es van incloure en l'assaig obligatori. Aquest
nombre de taules no és el recompte de302 factures materials en revisió.

El comparador estricte SIF comprova78 taules i630.566 files d'origen sense
absents o divergents dins d'aquell àmbit. Registra326 altes d'auditoria
esperades —163 a cadascuna de dues taules—. Manté sense comparar118.484
files de `commercial_operation_party` perquè la migració canònica UC087
amplia `NIF_CIF` de20 a30; també exigeix acceptació separada de dos estats
UC010. El report conserva REVIEW i totals globals desconeguts. La
[preservació nativa independent](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation43-canonical-historical-native-verification.json)
acredita les169 taules originals de l'assaig C43; no s'alteren els flags
del comparador offline per presentar-lo com a complet.

La revisió global RBAC conserva `summary=null` i `missing_rows=null` davant
dels rols absents; no són zero permisos pendents. Les referències acadèmiques
i temporals detectades ja són als originals, amb els mateixos recomptes:
entre elles1.822 candidats d'edició CURS no trobats,4 ambigüitats i una
referència de titulat recent. Són diagnòstics lògics, separats de les FK
declarades; no inventar cursos, identitats o vincles per fer-los desaparèixer.

La preparació versionada i els assaigs de laboratori es documenten amb
rebuts independents. El postflight, la resolució material de revisions,
el pont històric UC011, la comprovació dels comptes del hosting i el tall
definitiu són estats separats. No qualificar el conjunt com a dades ja
migrades, pont WEB complet o DEV operatiu mentre aquests punts siguin oberts.
