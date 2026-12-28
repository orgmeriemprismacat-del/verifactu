# FAC-044 — Demostració 29/12/2026: desplegament i acceptació real DEV

Perímetre [DEC-FAC044-ESSENTIAL-DEMO-2026-12-29](../../00-control/01-governanca/DEC-FAC044-ESSENTIAL-DEMO-2026-12-29.md).
Aquesta és una llista de desplegament incremental sobre el main de 28/12,
no un assentament ni una aprovació. No activa cap flag, publica cap evidència
inventada ni registra imports. No utilitzar pagaments ficticis, «Passar
pagaments», scripts d'INSERT de casos, o restaurar el circuit llegat.

## 1. Pujar fitxers del main fusionat

FTP privat, mantenint la mateixa estructura en cada instal·lació; DocumentRoot
PAY /public. Si el paquet anterior no és complet, desplegar el manifest complet
`sif/config/pay-domain-deployment.json`, no només aquests deltes. No sobrescriure
secrets, fitxers privats, cues, proves originals ni dades de configuració locals.

**PAY DEV (arrel del repositori sif/ → htdocs/):**

- `src/Service/PendingRefundIntakePreparation.php`
- `scripts/process-fac044-course-owners.php`
- `scripts/publish-fac044-intake.php`
- Verificar del desplegament anterior `src/Service/Fac044CronStatus.php`,
  `scripts/cron/devolucions-preparar-titularitat.php`,
  `scripts/cron/devolucions-acreditar-titularitat.php`,
  `scripts/cron/devolucions-publicar-peticions.php` i totes les dependències
  del manifest.
- El manifest incorpora quatre fitxers runtime ja existents, omesos a la base
  revisada: `src/Service/ManualComplexMigratedAllocationCorrection.php`,
  `src/Service/ManualExternalTpvCrossFamilyReceipt.php`,
  `src/Service/ManualExternalTpvWorkspace.php`,
  `src/Service/ManualMigratedAllocationCorrection.php`. Incloure'ls al paquet
  si mancaven. No es modifica el seu codi.

**INTRANET DEV (intranet/ → arrel htdocs/ d'INTRA):**

- `app/PendingRefundAutomaticIntake.php`
- `scripts/sync-pending-refund-intake.php`
- `scripts/cron/devolucions-incorporar-peticions.php`
- `public/js/gestio-devolucions.js`
- `public/css/gestio-devolucions.css`
- Comprovar que també està desplegat `app/pages/gestio-devolucions.php`
  del mateix main i dependències de la ruta, Uc007InvoiceEntryPageTag,
  cliente SIF i autenticació. Buidar només la memòria cau del navegador.

**REQUEST i OWNERSHIP (dues instal·lacions/identitats independents, NO PAY):**

- `scripts/authority/Fac044AuthorityBatch.php`
- `src/Service/PendingRefundIntakePreparation.php` (mateixa versió exacta a
  totes dues autoritats i PAY; no es modifiquen les signatures existents).
- Verificar `scripts/authority/Fac044CourseOwnerSourceIssuer.php`,
  `src/Service/Fac044CronStatus.php`, `src/Service/PendingRefundIntakeSourceIssuer.php`,
  els tres wrappers `scripts/cron/devolucions-emetre-acreditacions.php`,
  `scripts/cron/devolucions-preparar-peticions.php`,
  `scripts/cron/devolucions-emetre-peticions.php` i dependències PHP
  de SIF de la mateixa versió. Només s'instal·len fora de public.
- No emplaçar cap clau privada a PAY, ni posar les dues claus a la mateixa
  custòdia. Les configuracions i permisos originals no es canvien.
  Requisits originals: `FAC044_SOURCE_ISSUER_DEV`, `FAC044_SOURCE_ISSUER_PURPOSE`
  (REQUEST o OWNERSHIP), `FAC044_SOURCE_ISSUER_PRIVATE_DIR`, claus públiques
  `SIF_FAC044_DIRECT_REQUEST_PUBLIC_KEY_B64` i
  `SIF_FAC044_DIRECT_OWNERSHIP_PUBLIC_KEY_B64` diferents i RSA >= 2048,
  clau privada corresponent a cada font, sessions DEV autoritzades, FLOW.

## 2. Schema DEV (phpMyAdmin, només consulta)

No hi ha SQL nou en aquest lliurament. Abans d'aplicar migracions anteriors
comprovar els esquemes reals, constraints, índexs i historial de release.
El SELECT no depèn de DATABASE() ni de variables de sessió:

```sql
SELECT required.name,
       IF(t.TABLE_NAME IS NULL,'MISSING','PRESENT') AS status,
       t.ENGINE
FROM (
  SELECT 'pending_refund_case' name UNION ALL
  SELECT 'pending_refund_lot' UNION ALL
  SELECT 'pending_refund_access' UNION ALL
  SELECT 'pending_refund_event' UNION ALL
  SELECT 'pending_refund_settlement' UNION ALL
  SELECT 'shared_receipt_verified_owner' UNION ALL
  SELECT 'enrollment_payment_flow_lock' UNION ALL
  SELECT 'enrollment_fund_movement' UNION ALL
  SELECT 'enrollment_fund_movement_provenance' UNION ALL
  SELECT 'payment_transaction' UNION ALL
  SELECT 'payment_allocation' UNION ALL
  SELECT 'payment_external_receipt_claim' UNION ALL
  SELECT 'redsys_payment_intent' UNION ALL
  SELECT 'commercial_operation' UNION ALL
  SELECT 'factura' UNION ALL
  SELECT 'factura_linia' UNION ALL
  SELECT 'fact_rels' UNION ALL
  SELECT 'factura_rectificacio' UNION ALL
  SELECT 'factura_documents' UNION ALL
  SELECT 'sif_audit_event' UNION ALL
  SELECT 'enrollment_cancellation_case' UNION ALL
  SELECT 'enrollment_cancellation_case_revision' UNION ALL
  SELECT 'enrollment_cancellation_event' UNION ALL
  SELECT 'edition_lifecycle_event' UNION ALL
  SELECT 'course_change_event' UNION ALL
  SELECT 'course_change_enrollment_lock' UNION ALL
  SELECT 'course_change_economic_movement' UNION ALL
  SELECT 'course_change_fiscal_effect' UNION ALL
  SELECT 'course_change_phase_event'
) required
LEFT JOIN information_schema.TABLES t
  ON t.TABLE_SCHEMA='sif_dev' AND t.TABLE_NAME=required.name
ORDER BY required.name;
```

Si són presents, no repetir DDL. Les bases existents de FAC-044 són
`sif/database/migrations/2026_12_12_pending_refund_2178.sql`,
`2026_10_12_000006_create_enrollment_payment_flow_lock.sql`,
`2026_10_12_000007_shared_verified_receipt_owner.sql`,
`2026_09_30_000030_add_enrollment_fund_movement.sql`,
`2026_10_08_000002_add_enrollment_fund_provenance.sql`,
`2026_10_04_000035_add_enrollment_cancellation_case.sql`,
`2026_10_04_000037_add_cancellation_decision_revision.sql`,
`2026_10_04_000035_add_course_change_orchestration.sql`, i les seves
dependències del manifest oficial. Si surt MISSING o esquema incompatible,
aturar, contrastar l'historial i aplicar només la migració versionada que falti
amb còpia de seguretat i autorització de desplegament DEV. No aplicar el
CREATE de FAC-044 sobre un esquema parcial existent. La migració
`2026_12_28_999010_pending_refund_joint_settlement.sql` tracta claus
conjuntes: no és requisit afegit d'aquesta demostració individual, no
repetir-la ni revertir-la si ja està aplicada. No s'ha verificat físicament
aquest inventari complet al hosting.

## 3. Els 15 cobraments preparats

El fitxer privat real `draft-result(3).json` lliurat a la conversa conté
15 UNSIGNED_SCOPE, 0 REVIEW, 12 matrícules i 903 EUR de CHARGE. Això
no és un certificat de titularitat ni un import retornable. No recrear
les 24 matrícules de QA. No tornar a generar el roster si la font ja
té el resultat vigent; la relectura sota FLOW comprova qualsevol canvi.

El contracte complet, camps exactes dels originals, custòdies i permisos,
és a [FAC044-DEV-TITULARITAT-OPERATIVA-2026-12-28.md](FAC044-DEV-TITULARITAT-OPERATIVA-2026-12-28.md),
apartats A/B. Resum d'execució real en l'ordre següent:

| Hosting | Fitxer cron sota htdocs/scripts/cron/ | Entrada / sortida |
|---|---|---|
| PAY | devolucions-preparar-titularitat.php (només si cal relectura del roster) | private/fac044-course-owner/draft-roster.json → draft-result.json i fac044-course-owner-draft-status.json |
| REQUEST | devolucions-emetre-acreditacions.php | course-owner-grants/<hex>.json + prova original autoritzada a evidence/<digest>.source → run-ID/<hex>.json signat REQUEST |
| OWNERSHIP | devolucions-emetre-acreditacions.php | course-owner-requests/<hex>.json + course-owner-proofs/<hex>.json + document original proveïdor/Comptabilitat → parell signat |
| PAY | devolucions-acreditar-titularitat.php | private/fac044-course-owner/incoming/<hex>.json → fac044-course-owner-accredit-status.json |
| REQUEST | devolucions-preparar-peticions.php | intake-decisions/<uuid>.json (fet comercial real i grants) → parell sense signar |
| REQUEST | devolucions-emetre-peticions.php | intake-pairs/<uuid>.json + intake-approvals/<uuid>.json + original → parell signat REQUEST |
| OWNERSHIP | devolucions-emetre-peticions.php | anterior + aprovació i original propis → envelope signat complet |
| PAY | devolucions-publicar-peticions.php | private/fac044-intake/incoming/<uuid>.json → fac044-intake-publish-status.json |
| INTRA | devolucions-incorporar-peticions.php | cua SIF revalidada i ACL → private/fac044-intake-incorporation-status.json |

Els resultats d'autoritat són a la seva `FAC044_SOURCE_ISSUER_PRIVATE_DIR`.
El títol del cron a Comvive ha de referir-se al fitxer PHP del hosting correcte;
si demana comanda usar el binari PHP CLI real del proveïdor i la ruta absoluta
del fitxer, no una URL. No es coneix la ruta absoluta de les dues autoritats.
Els status bootstrap són `private/fac044-authority-course-owner-bootstrap-status.json`,
`private/fac044-authority-intake-prepare-bootstrap-status.json`,
`private/fac044-authority-intake-sign-bootstrap-status.json`; dins custòdia
`fac044-course-owner-status.json`, `fac044-intake-prepare-status.json`,
`fac044-intake-sign-status.json`. Comparar run_id i hores actualitzades.
Si no apareix status, revisar abans el CLI, autoload i permís de private.
`authority_key_custody`, `authority_private_key_read`,
`authority_pinned_key_match` separen problemes de custòdia, clau i pin.
No compartir fitxers secrets ni claus per diagnosticar.

El grant de titularitat i les peticions directes tenen caducitat màxima
de 900 segons; preparar aprovacions i custòdia abans, executar/transmetre
les signatures sense demora. No ampliar TTL ni renovar digests per omplir
la cua. Si canvia la presentació canònica, tornar a preparar i revisar el
document sense signar; un parell ja publicat no es modifica i la renovació
CAS segueix exigint aprovació idèntica. Si hi ha conflicte amb una publicació
vella, revisar l'origen i el cas existent, no crear un duplicat.

La baixa real i l'anul·lació real de curs neixen als propietaris UC006/CUR010,
no a la cua directa d'excés/duplicat/reducció. Acreditar el rebut només
desbloqueja la comprovació de procedència. No convertir 15 cobraments en
15 baixes ni 15 retorns sense decisió comercial real.

## 4. Interpretar fitxers d'estat

- PAY: candidates, issued/published, reused, review, prior_claims,
  unrecognized_json. EMPTY només significa cua incoming buida.
  `published_queue_readiness` mostra intake_gate_enabled, recent_publications,
  signed_for_consumer i publication_review. És un recompte de fitxers
  recents i signatures + grant del consumidor, no prova d'ACL real ni saldo;
  els fitxers caducats pel filtre de mtime no hi compten i les revocacions,
  conflictes de lectura o grants absents no es mostren com elegibles.
- INTRA: `dedicated_actor`/ `route_acl` indiquen validació real del compte
  `svc-fac044-intake` i Apartats i rols, no crear/autoassignar el compte;
  ha de tenir READ/WRITE segons ACL real i manage=true/decide=false en
  cada concessió signada, amb decisor real separat.
  `sif_list_direct_requests`, `sif_preview_direct_request`,
  `sif_create_direct_request` indiquen punt exacte de fallada.
  `eligible/incorporated/existing/review`: review compta previews 409
  després de la llista; una llista pot ser buida per caducitat,
  manca d'ACL o revalidació. Comparar amb la custòdia PAY.
  ERROR en create o ACK incert: comprovar cas original, reserva i historial
  abans de repetir; no esborrar `.processing` ni tornar a registrar retorn.
- DISABLED: gate existent no habilitat. No canviar-lo en aquest lliurament.
  Els controls visibles depenen dels gates ja provisionats, la ruta, CSRF,
  manage/decide i acreditació real. Si no estan habilitats, és un bloqueig
  de configuració/autorització, no un permís que es pugui saltar.

## 5. Acceptació amb expedients reals (cap operació bancària de prova)

| Recorregut | Main revisat | Evidència real necessària |
|---|---|---|
| Cerca, llista, alumne/curs/edició/cobrament, documents | Present; correcció de presentació dels nous directes, comptador, focus i lectura | Cas real amb ACL; consultar matrícula, rebut i factura pel visor UC007 autoritzat |
| Baixa pagada | UC006 + FAC044 | Baixa autoritzada real, lot acreditat, protecció fiscal i ACK acadèmic |
| Anul·lació curs | CUR010 + FAC044 | Edició real autoritzada; fill per matrícula, traça i ACK |
| Rectificativa | Propietari fiscal SIF, no modal bancari | Cas que fiscalment correspongui; número, origen, import, evitar duplicació |
| Retorn total/parcial per TPV o transferència | Modal i UC028: vincular o registrar retorn ja efectuat | Justificant original i prova independent signada, imports i referència; comprovació del saldo i ACK; cap ordre al banc |
| Pendent de decidir, conservar, traspàs simple | DECISION_REQUIRED i retenció protegida; traspàs via Consulta Alumne | Decisió autoritzada, mateixa titularitat i disponibilitat, destinació real, ACK |
| Canvi de curs amb diferència | UC071 propietari de canvi; des d'anul·lació marca canvi pendent | Edició destinació real, diferencial i reserva validats; completar des de Consulta Alumne |
| Cancel·lar retorn, indicar problema, reprendre | Transicions cancel_return/incident/resolve, no anul·la rectificativa anterior | Permisos i estat apropiats; preservar trams confirmats i imports reservats, historial |
| Evitar dobles devolucions/rectificatives | Locks, versions, idempotència, font i ACK | Contrastar journal, UUID original i liquidacions abans/després d'acció legítima |

No s'emeten factures ni es registren devolucions perquè la pantalla tingui
dades per mostrar. Si demà no hi ha una decisió real o justificant real per
un recorregut, mostrar-ne la consulta i marcar la prova operativa pendent,
no executar-la amb dades inventades.

## 6. Validació i ajornaments

PHP 8.4 lint, JS syntax, inventari runtime, matriu estàtica i contractes
purs de projecció (45 assertacions) i transicions superats localment.
No s'ha executat MySQL8 real DEV, cap autoritat real, cap cron Comvive,
cap navegació amb sessió de Gestió/Secretaria ni verificació de PDF.
No s'ha alterat cap flag, dada DEV, prova, matrícula ni cobrament.
Ajornats els grafs històrics complexos, compensacions indirectes amb
múltiples expedients, devolucions conjuntes diferents propietaris,
regularització de diners consumits. No eliminar els circuits existents.

## 6. Delta de paritat V5.3 (28/12)

Vegeu [DEC-INTRA-FAC044-PARITAT-V53-2026-12-28](../../00-control/01-governanca/DEC-INTRA-FAC044-PARITAT-V53-2026-12-28.md). Si la release anterior ja és al servidor, només cal FTP dels dos fitxers `public/js/gestio-devolucions.js` i `public/css/gestio-devolucions.css` sota INTRA DEV. No hi ha migracions ni crons nous en aquest delta. Verificar cerca, títol, accions al peu, camps/justificant i factura amb un expedient autoritzat; quan falti la prova real, mantenir el bloqueig. L’accés a Gestió de diners obre Consulta alumne; traspàs, disponibilitat i destí es validen allà. Reprendre els crons de les seccions anteriors per incorporar els 15 cobraments únicament a partir de les fonts reals.
