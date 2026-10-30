# UC-011 · Dossier 43 — composició C26 i frontera de runtime del reconstructor

**Data:** 30/10/2026. **Font del desenvolupament:** #870 owner funcional; #1410 estructura i C26; #1432 integració. **Estat: DRAFT / NO-GO fiscal i operatiu.**

## Integració de branques real

La candidata **#1432** incorpora ja les continuacions C24, C25 i C26 de #1410. S'ha creat un commit Git de **dos pares** [`4344aa4ddc9cb465a436e6159c4afd1c881d2de1`](https://github.com/orgmeriemprismacat-del/verifactu/commit/4344aa4ddc9cb465a436e6159c4afd1c881d2de1) sobre la branca `integration/uc011-strict-preflight-1410-20261030`, que ha quedat basada en el HEAD C26 `b97fea8cb561e1a74b7428770bc5e2fd6435fb1e`. Comparació C26→#1432: **zero commits de retard** i **només set fitxers del preflight/recuperació, tests i documentació**. GitHub la declara `mergeable=true`; resta **DRAFT i no fusionada a main**.

El preflight propietari #870 (blob `0940dd948a39f06f407c55c75b836b517ffca40a`) i el compost #1432 (blob `d8bbd6a582d354f4a93e0d39b7b5d4fed5adcd9d`) conserven **els 15 SELECTs de bloqueig i el mètode de readiness byte-idèntics**. El helper `MigrationReadOnlyPdo` és el canònic de C26 (blob `d9b20a665972abf0f0ba0b160d9c262ec3226887`); la migració de claims continua byte-idèntica al SQL de #1410 (blob `60f5281411f27442afe8833560b9d01886fac6db`). **7/7 comprovacions estàtiques de fonts PASS**.

## Handoff del motor econòmic: vuit fitxers no han estat promocionats

El contracte `UC011-HISTORY-EXPORTS-V1` inclòs a C26 té **nou pins owner** que continuen coincidint **9/9** amb la branca #870. **Només el fitxer comú `sif/src/autoload.php` és present a #1432 amb el mateix SHA; els altres vuit encara no s'han traspassat a la candidata**:

- Runner `sif/scripts/rebuild-uc011-student-economic-history.php`.
- Serveis `HistoricalStudentEconomicReconstructor`, `HistoricalStudentHistorySourcePreflight` i `HistoricalStudentPrivateBatchPairPublisher`.
- Dos diagnòstics SELECT de GESTIO/SIF.
- Decisió `EXEC-UC011-HISTORIC-ECONOMIC-2026-10-29-01.md` i dossier `06-reconstruccio-historic-economic-alumne-2026-10-29.md`.

Aquesta separació és coherent amb l'abast restringit de #1432 (**integrar preflight**, no tot el writer ni la vista econòmica), però **no es pot desplegar l'experiència UC-011 completa amb #1432 sola**. La promoció serà **selectiva** i posterior a la verificació de dependències, versions, proves i propietat de #870. No copiar tota #870 o el runtime de `original/` en bloc.

C26 prepara els **cinc CSV existents** de la història econòmica i el manifest en una sola preparació unificada, amb data i identitats conservades. El resultat de C25/C26 és `PREPARED_OWNER_SOURCE_INPUTS_DATA_REVIEW_REQUIRED`, no una aprovació material. Les 81 files d'identitat no qualificada del lector propietari i els sis casos de DNI documentats continuen en revisió; els imports, factures i moviments no s'infereixen.

## Proves executades i exactitud del seu abast

En aquesta passada s'han reexecutat **16/16 proves PHP 8.4.24** de la classe real del repositori de claims amb PDO simulat, **15/15 Python SQLite** d'UUID i literals fiscals i **5/5 Python SQLite** de rectificatives amb originals múltiples. `php -l` del repositori de claims passa. L'script PHP i totes les fonts Python són els blobs Git versionats; es conserven SHA-256 dels logs.

**No s'han executat** els 49 casos fake-PDO complets de #870 ni els 50 de #1432 amb checkout complet, la recuperació integrada sense DB, MySQL 8.0.40 descartable, replay/rollback, el preflight del destí ni el reconstructor econòmic. El runtime local té PHP 8.4.24 però no `pdo_mysql` ni servidor MySQL 8. Aquests PASS **no són** l'evidència de la migració fiscal real. [Rebut JSON amb empremtes exactes](../../05-proves-i-evidencies/UC-011/2026-10-30-c26-composition-readonly.json).

## Bloquejos i ordre final

1. Executar suites 49/50, readiness i recuperació amb el checkout Git integrat C26; registrar PASS/FAIL i corregir errors sense atribuir PASS abans de provar-lo.
2. Restaurar snapshots coherents a un MySQL 8.0.40 **aïllat** i executar preflight, CREATE/backfill, interrupció, replay, hash de ledger i postflight. No provar automàticament cap DDL sobre DEV o PROD.
3. Auditar i promocionar selectivament els fitxers propietaris de la reconstrucció econòmica, després de qualificar el codi complet, no només els nou pins de font.
4. Tancar la revisió individual i documentació original de les **293 R, 81 A no-SL, 49 pagaments atribuïts a factura però no a un alumne acreditat, cinc dates** i 17 àlies. Les **121 A-SL** continuen excloses.
5. Validar el destí, permisos i funcionalitat real del hosting abans d'autoritzar una aplicació; mantenir el ledger fiscal, numeració i historials originals inalterats fins a GO explícit.

**No s'ha fet** cap DDL/DML a bases reals, cap factura ni CHARGE nou, cap remissió AEAT, desplegament, FTP ni merge a main. El treball és de codi/validació, no d'aplicació fiscal.

## Auditoria independent de les 81 identitats — GESTIO original 28/10

S'ha tornat a llegir **en mode només lectura** el dump original `gestio (2).sql` amb SHA-256 `291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f`. El parser SQL literal independent ha qualificat 1.182 INSERT, les 118.703 files i IDs únics de `gestio.inscripcions`. Ha reproduït **42.099 tokens/grups de subjecte** segons el format del lector propietari i les **81 identitats no qualificades** que C25 havia identificat, sense invocar l'aplicació ni cap BD.

**Desglossament exacte, categories disjuntes:** 54 DNI literalment buits; 17 identificadors de quatre caràcters; un d'un sol caràcter; quatre amb un espai ASCII intern `U+0020`; i cinc amb un espai Unicode inseparable final `U+00A0`. No hi ha SQL NULL entre els 54 buits. **Les cinc U+00A0 coincideixen amb cinc dels sis casos del dossier anterior.** El sisè, amb un tabulador que el `trim` de PHP retira, no forma part dels 81 formats invàlids, però segueix requerint comprovació individual perquè una coincidència de DNI candidat no acredita una mateixa persona.

S'ha creat una **llista privada de 81 IDs tècnics d'inscripció** i un codi de motiu per fila, totes amb estat `REVIEW_REQUIRED_NO_UPDATE`, fora del repositori, sense DNI, noms ni correus. SHA-256 del paquet privat: `259a688ac33a7d5a664534590808ea26a8bde03dfed8da85976b9c26592cca36`. **Cap ID de la llista no s'ha publicat a GitHub**. [Evidència agregada sanititzada](../../05-proves-i-evidencies/UC-011/2026-10-30-identity-81-source-audit.json).

Aquesta verificació independent constata la població i els codis de format, **no** una execució del `SourcePreflight` PHP exactament pinat ni la titularitat, condició d'alumne, pagador o validesa fiscal. C26 pot preparar els cinc CSV i el manifest mantenint tots els valors originals; **no es pot normalitzar, fusionar, completar un DNI o assignar cobraments automàticament** per superar la revisió. Secretaria/gestió ha d'acreditar cada identitat que requereixi correspondència individual abans d'una decisió material.

La còpia temporal del dump de GESTIO usada per a l'auditoria s'ha eliminat; la font original de la Biblioteca no s'ha alterat. Es conserva només la llista privada, els logs i l'evidència agregada.
