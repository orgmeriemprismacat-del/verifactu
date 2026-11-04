# Consolidació de branques i tancament tècnic dels pendents

[Decisió C38](../../00-control/01-governanca/EXEC-MIGRACIO-CONSOLIDACIO-BRANQUES-I-TANCAMENT-TECNIC-2026-11-04-38.md)
i [guia única d'aplicació posterior](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).
L'encàrrec del 04/11 és consolidar #1410/#1441 i tancar els pendents que
tenen solució tècnica acreditada. La consolidació no aplica dades a DEV,
no aprova decisions materials i no fusiona main.

## Branques i resolucions

La consolidació controlada conserva els dos historials: #1441
`dfb205301e3ae7757a9118df32f1f4d57ca6e123` i #1410
`2dfad43bb0aed18dea643da2b8c656bae53c914a`. La publicació ha de verificar
els dos pares i que la principal sigui ancestre del nou cap de continuació.
No rebase ni force-push. El text antic «sense merge» queda superat només
per aquest merge de branques de treball autoritzat; main continua separat.

Els cinc conflictes corresponen a la guia, README de migracions, dossier
del verificador complet de lots i els seus dos fitxers Python. Les versions
C37 ja preserven els quinze commits/set paths de la principal: dos blocs
documentals byte a byte, workflow, validador i els onze tests originals amb
AST idèntic. La compatibilitat amb els dos journals afegeix tres regressions;
no és un segon migrador. Les resolucions conserven aquest contingut i les
instruccions posteriors, sense recuperar una versió antiga que perdi C37.

## Polítiques existents reflectides al catàleg

S'han corregit **14 mancances de classificació tècnica**, amb cita literal
del SQL canònic o decisió corresponent. Les polítiques passen de 32 a 46;
els destins amb disposició explícita, de 132 a 146; les revisions, de 169 a 155.
Les 95 fonts, 903 camps, 301 destins i quatre SQL de recompte es conserven.

| Destins | Política ja acreditada i responsabilitat |
| --- | --- |
| `sif_schema_migration`, `sif_seed_migration` | Ledgers dels executors corresponents; preservació i cap edició manual. El pas d'estructura no executa seeds. |
| `web_dev.idpag_sequence` | Prerequisit buit quan falta i reconciliació monòtona posterior pel finalitzador existent; cap ID reservat o assignador activat. |
| `course_change_event_legacy_20260915` | Preservar l'arxiu legacy segons el canvi canònic existent; no inferir esdeveniments del model actual. |
| `web_invoice_relation_outbox`, `web_invoice_relation_projection_event` a SIF | Sense backfill històric, sota els executors/operacions canònics. |
| `sif_legacy_summary_projection`, `_event`, `_item` i `sif_legacy_summary_revision` | Preservació dels existents i projecció propietària; sense síntesi fiscal, pagaments o història a partir dels imports legacy. |
| `web_dev.fact_relation_maintenance_event` | Sense backfill ni alteració dels mappings existents. |
| `web_dev.sif_legacy_summary_history`, `web_dev.sif_legacy_summary_state` | Sense backfill ni mutació fiscal; no inventar un pont amb FK entre servidors. |
| `web_dev.web_sif_integration_outbox` | Sense reconstrucció de lliuraments històrics. |

Les cites i els noms exactes són als components
[economic](../../scripts/migration/4bd-2026-10-29/audit_components/economic.json)
i [web_content](../../scripts/migration/4bd-2026-10-29/audit_components/web_content.json).
Cada entrada manté la revisió material i els flags de dades/estat buit sense
aprovar. `coverage_known` significa que existeix una disposició documentada,
no que les files estiguin conciliades. No s'aplica la prohibició del model
pare de quotes a `usoc_enrollment_quote_revocation`: aquesta taula continua
en revisió perquè falta autoritat exacta de la seva població històrica.

El [registre de tancament de les 169 revisions inicials](diagnostics/migracio_comptes_destins_2026_10_31/target_population_closure_c38.json)
conserva una fila per cas, evidència i acció. Dels 155 restants:

- **79** requereixen verificar la preservació/conciliació de dades existents.
- **75** requereixen l'autoritat de dades o d'operació del propietari.
- **Un** és l'ús de la còpia antiga `web_dev.estat`: es preserva sense crear
  un segon mestre; `estat` administratiu continua a GESTIO.

Aquests 155 casos no són 155 migradors absents. Tampoc s'han declarat buits
o acceptables per defecte. Les 170 anotacions històriques s'han conservat;
el recompte inicial 169 ja incorporava l'exclusió de `gestio.intranet`.

## INTRA i configuració: preparació completa, significat pendent

S'han rellegit els originals amb el parser existent: 403 camps ACL i 13 rols
de catàleg; nou anomalies en set recursos. Quatre camps referencien rols
absents del catàleg i cinc contenen tokens buits entre rols coneguts.
Quatre d'aquests cinc camps també contenen el rol vàlid 0: un filtre per
valor vertader eliminaria permisos vàlids. El parser actual conserva el
valor original i bloqueja una derivació no acreditada; no s'ha identificat
un error tècnic que requereixi un migrador nou.

Ni les decisions UC074, el codi consultat de main ni la branca propietària
defineixen un mapatge autoritzat dels rols absents. S'han preparat fora de
Git els nou casos i una fitxa de decisió, amb camps buits d'aprovació i
evidència. El tractament dels tokens buits s'ha de decidir explícitament,
preservant 0 i el text legacy. No concedir, eliminar o inventar rols per
aconseguir un recompte zero d'anomalies.

La comparació de 190 paràmetres a cada snapshot confirma tres diferències,
totes a VALOR. La revisió dels consumidors identifica la família
d'autenticació SMTP. Les 190 files DEV ja existeixen: **les tres disposicions
de migració queden tancades com PRESERVE_EXISTING_DEV_AUTH_CONFIGURATION**,
segons C37 i la prohibició existent de copiar secrets/configuració de producció.
No cal demanar o copiar valors nous per preparar aquesta migració.

El formulari anterior que proposava aportar valors es conserva com a
antecedent; el rebut actual acredita la preservació, sense valors ni hashes
de valors. Les tres files continuen excloses del pas UPDATE i de la prova
d'autoritat de les18 taules. La revisió global del manifest no es reescriu
per posar-la a zero. No s'ha certificat que les credencials siguin vàlides,
que els tres àlies siguin actius o que SMTP/hosting funcionin. La configuració
inert INTRA és un àmbit separat de posada en servei, sense secrets importats.

## Pendents materials i d'aplicació que es conserven

| Àmbit | Preparació tècnica acreditada | Què falta i qui ho resol |
| --- | --- | --- |
| Còpies no fiscals | 3.075 candidats INSERT i 976 UPDATE, amb abans/després i prevalença dels originals | Aplicació posterior autoritzada, verify complet i postflight amb exports nous. Un tercer estat viu continua en revisió. |
| Factures administratives | Comparador, dossier i handoff existents | 65 absències/31 divergències requereixen disposició del propietari. EXEC13 no autoritza writer administratiu o factura nova per compensar-les. |
| UC011 i identitats | Productors i contractes propietaris, inclosos els casos individualitzats | Revisions materials del propietari #870; 81 identitats no equivalen a 81 migradors absents ni impedeixen preservar el DNI original per PK. |
| Permisos INTRA | Parser, exportador i builder únics; nou casos privats preparats | Significat dels rols/tokens. Cap concessió implícita; la configuració inert INTRA es valida en la posada en servei. |
| Tres diferències de configuració WEB | Preservació DEV ja aprovada i disposicions tancades | Cap valor nou necessari per migrar. Validació SMTP/hosting posterior, sense enviar correus ni copiar secrets. |
| Estructura SIF | 148 SQL, MigrationRunner i guards existents; proves estructurals prèvies acreditades | SIF>14 continua LAB-ONLY per decisió d'entorn/transicions; no retirar el guard per presentar-lo com un pendent tancat. |
| FK, servidor, frescor i hosting | Col·lectors/diagnòstics existents | Recollida autoritzada posterior, visibilitat DBA i comprovació d'orfes/pares externs. UNKNOWN no és zero. |
| UC090 i altres operacions runtime | Fronteres i contractes existents | Validació dels propietaris; no reconstruir consentiments, operacions, pagaments o registre fiscal per omplir taules. |

No s'ha modificat ni reemès cap factura, creat cobrament, registre/hash
fiscal o AEAT, executat grants/seeds o activat circuits. La preparació
actual no és certificació de totes les dades migrades o del hosting.

## Ordre per continuar

1. Revisar el cap consolidat, les dues ascendències i les proves pertinents.
2. Verificar el paquet privat regenerat amb el seu SHA extern i pins actuals.
   Els paquets anteriors es conserven; no editar-ne els reports per adoptar-los.
3. Resoldre les decisions de dades/ACL/configuració i les revisions dels
   propietaris a les fitxes existents; conservar cada exclusió acreditada.
4. Quan s'autoritzi l'aplicació, seguir la guia única: preflight físic,
   estructura qualificada, UPDATE abans/després, proves separades WEB+GESTIO
   i només WEB, INSERT, verify, highwater, RBAC i postflights nous.
5. Validar hosting/cutover en l'àmbit corresponent. Cap merge de main,
   migració real o activació queda autoritzat per aquesta preparació.
