# Conciliació finita de la migració d'identitat UC-011

**ID:** DEC-MIGRACIO-UC011-IDENTITAT-RECONCILIACIO-FINITA-2026-11-07-01  
**Data:** 07/11/2026. **Decisió: PROPOSADA, PENDENT D'APROVACIÓ.**  
**Lliurament:** candidat implementat i provat amb dobles PHP; sense aplicació MySQL, integració o desplegament. Front propietari: PR #1605.

## Encàrrec i decisió encara necessària

Meriem demana «pero el front d'estructura ha acabat no? revisa» i després
«continua doncs». La continuació autoritza preparar una solució concreta al
bloqueig. **No s'atribueix a aquestes frases una aprovació expressa d'alterar
l'ordre estricte de registre acordat anteriorment.** Aquesta excepció és la
proposta tècnica derivada de l'anàlisi; no està aprovada ni s'ha aplicat.

La regla vigent d'EXEC-MIGRACIO-FACTURES-309-BLOQUEIG-LEDGER-2026-11-07-14
exigeix respectar els predecessors. El protocol DEC-GOV-2026-10-11-01 impedeix
substituir una regla aprovada sense una nova decisió. Per això es prepara
el candidat complet i es demana només aquesta decisió abans d'aplicar-lo.

## Evidència i causa precisa

- Rebut estructural 07/11 10:15:01 UTC: 61 CHECK exactes, zero pendents en
  aquell catàleg; canonical_migrations_complete=false. No certifica149.
- Rebut d'identitats 10:31:02 UTC: 63.977 correspondències carregades,
  COMMIT confirmat, guard físic i funcional passat, cap entrada de ledger.
- Rebut de factures 10:54:05 UTC: PARTIAL_TABLE_WITHOUT_LEDGER, zero grups
  bloquejants, zero factures importades. El servei UC011 exigeix APPLIED.
- La migració d'identitat és el pas8 del prefix; el pas2
  `2026_10_04_000001_harden_uc010_version_governance.sql` inclou triggers.
  Els 61 CHECK no substitueixen aquest contracte ni les altres migracions.

Una inserció aïllada al ledger faria fallar el control
STRUCTURE_PREFIX_LEDGER_IS_NOT_CONTIGUOUS_SELECTED_PREFIX. El segon control
de successió d'Uc010GovernancePrefixRecoveryGuard també s'ha de conservar.
Per això **no s'ha lliurat un INSERT manual ni s'ha desactivat la readiness
de l'importador**. La via antiga immutable continua exigint l'ordre antic.

L'SQL original d'identitat crea només historical_invoice_legacy_coverage i
projecta fact_rels/factura. Els set predecessors pendents anteriors pertanyen
a USOC, governança UC010, intents AEAT i reclamacions; no creen els camps
que aquesta projecció llegeix. Aquesta independència de dades no és, per si
sola, autorització per canviar l'ordre: justifica la proposta limitada.

## Proposta exacta, sense declarar completa la resta

1. El mateix MigrationRunner revalida, dins del lock d'esquema i una transacció
   SERIALIZABLE, el servidor DEV, la sessió estricta, els149 SQL immutables,
   el ledger físic i les59 entrades originals amb tots els seus valors.
2. Bloqueja les identitats origen, les línies, la filiació de rectificatives,
   els claims i el ledger. Orígens i claims han de coincidir en recompte i
   digest amb el perfil finit revisat de63.977. No reomple ni corregeix files.
3. Reutilitza sense canvis HistoricalInvoiceIdentityMigrationRecoveryGuard:
   taula, columnes, motor, índexs, FK, dos CHECK, visibilitat de triggers,
   correspondències literals i preflight complet. Exigeix assertAfter i DO0.
4. Només amb aprovació externa vinculada al perfil, el runner pot registrar
   **una** migració original amb el seu SHA immutable. Les59 entrades prèvies
   es preserven, inclòs APPLIED_AT. Postflight i COMMIT obligatoris.
5. El resultat seria60/149 registrades i89 pendents, no149 completades.
   No executa DDL, triggers, seeds, factures, cobraments, saldos, numeració,
   cadena, holds o comunicacions. La consulta per defecte fa ROLLBACK sense DML.
6. La represa reconeix exclusivament aquesta identitat completa avançada:
   la torna a validar físicament i funcionalment abans d'excloure-la només
   de la vista de posició del prefix. No la treu dels informes ni del ledger.
   Qualsevol altre salt, SHA divergent o predecessor absent continua bloquejant.
   Quan els passos1–7 s'han registrat, es recupera la posició ordinària8.

L'admissió extraordinària de represa està limitada al mateix sif_dev i
servidor identificat. Les transicions de governança DEV continuen exigint
la seva autoritat pròpia; no s'amplia l'autorització de triggers. La regla
ordinària dels laboratoris no incorpora aquesta excepció.

## Coordinació i ordre d'aplicació si s'aprova

**No executar aquest candidat abans de l'aprovació i la coordinació.**
No s'ha generat cap permís APPROVED per a l'operador. El candidat comprova
decision_id, status, hash del perfil, abast i coordinació amb estructura
abans d'admetre la ruta d'escriptura. Un marcador PENDING no és aplicable.

La correcció de compatibilitat ha de formar part de la continuació estructural
que s'utilitzi després del registre. El runtime C51 immutable es conserva;
no se substitueixen silenciosament els seus hashes ni els plans antics.
S'ha de revisar un nou binding amb el runner/guard candidats abans de reprendre
l'estructura. La PR #1606 no s'ha modificat ni es pressuposa que l'altre xat
hagi rebut o integrat aquest canvi. No executar dos fronts alhora.

Després d'un rebut de conciliació real, es reutilitzaria el paquet309 existent:
el seu importador canònic no canvia. Les65 factures de coexistència mantenen
els seus requisits i no queden autoritzades per aquesta decisió.
Una repetició immediata de la conciliació reconeix el registre exacte i no
insereix una segona fila. Després d'importar factures, el perfil de63.977 ja
no descriu el conjunt actual: no repetir-lo ni relaxar-ne el digest.

## Alternatives revisades

- Repetir els61 CHECK o la càrrega63977: no resol el registre i repeteix feina.
- Inserir manualment una fila de ledger: rebutjat, no valida el contracte i
  trenca la represa antiga.
- Retirar l'exigència APPLIED d'UC011: rebutjat; l'importador es conserva.
- Marcar tots149 com aplicats perquè existeixen les taules: rebutjat.
- Executar el prefix antic amb triggers: incompatible amb la restricció
  del hosting establerta per la responsable; no s'ha intentat.

## Implementació i proves

- MigrationRunner::reconcileCompletedHistoricalIdentity: planificació per
  defecte, aprovació explícita per escriure, transacció i registre propietari.
- HistoricalInvoiceIdentityReconciliationGuard: perfil, preservació literal
  del ledger, tots els grups de preflight i posició de represa qualificada.
- Uc010GovernancePrefixRecoveryGuard: reconeixement de la mateixa excepció
  exclusivament dins de l'autoritat DEV existent.
- Adaptador privat PHP CLI sense arguments i builder preparats. Dues entrades
  explícites REVIEW/APPLY,350 fitxers pinats i rebut persistent abans del runner.
  El builder només crea approval.json=PENDING i coordinació=false: no genera
  aprovacions. Proves de paquet:autoprova sense PDO, aprovació pendent,
  configuració absent, argument inesperat i fitxer alterat;5 PASS.
- run-uc011-identity-reconciliation-no-db.php:30 proves PASS amb PDO i guards
  físics/visibilitat simulats; política nova i preflight canònic reals. Inclou
  les15 categories de preflight amb absència, valor no zero i zero textual,
  abans/després, replay, fallades, rollback i COMMIT incert.
- Suite de governança:209 PASS /0 FAIL. Suite readiness UC011:32 PASS /0 FAIL.
- Regressió de la càrrega d'identitats existent:12 PASS, sense canvis al seu
  comportament de dades ni capacitat d'escriure al ledger.
- Suite prefix:295 PASS i20 fallades de subprocés CLI amb PHP WASM. S'ha
  executat també la font original immutable i presenta exactament les mateixes
  20 fallades («Expected2, got0»); **aquestes20 proves no estan validades**.
- Cinc fitxers PHP amb lint correcte i builder Python compilat. Cap test MySQL natiu executat per a
  aquest candidat; cap prova concurrent real ni validació de l'escriptura
  de ledger al hosting. No s'equiparen els dobles PHP a aquestes garanties.

Fonts revisades: main0d6b597f9439d5208ab953c72044a12e8237f634;
#1410d2fef0a4e0bfbeb048fa9a27a614a69e28a478a4;
#1605 abans del candidat738d58290bae53baa4362d41e4b3d59465e7b9e2;
#1606a280e4e1d804b7d489f6ba4028015b90dd5797ff.
Els149 SQL originals, HistoricalInvoiceIdentityMigrationRecoveryGuard i
HistoricalInvoiceLegacyCoveragePreflight es conserven byte a byte.

**PENDENT:** aprovació de l'excepció, coordinació de represa estructural,
validació nativa i aplicació al destí. Les309 factures encara no estan migrades.
La proposta no està SUPERADA ni ACORDADA; la regla anterior continua vigent.

## Aprovació de Meriem — 07/11/2026

**ACORDADA per a sif_dev.** Meriem respon «FES» després de l'explicació
explícita que es registraria el pas 8 abans dels passos 2–7, amb revalidació
prèvia de les 63.977 identitats. Aquesta aprovació substitueix les mencions
anteriors de decisió pendent. El perfil es vincula al permís lliurat.

El permís acredita que el paquet inclou la compatibilitat de represa
(`prefix_compatibility_included`). L'execució s'ha de fer amb el front
estructural aturat. Per reprendre l'estructura després del registre,
cal incorporar el canvi de compatibilitat de la PR #1605 i generar un nou pla.

L'aprovació i el lliurament són independents de l'aplicació a MySQL.
