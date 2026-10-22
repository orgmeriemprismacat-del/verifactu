> **SUPERADA PER [implementació per items del 16/10/2026](02-implementacio-items-2026-10-16.md)** quant a desenvolupament per item. Es preserven el tall històric i l'ampliació de cobertura concurrent `f9e673df`; cap estat acredita integració o entorn.

# UC-053 — Auditoria, recorregut i diagnòstic SIF–llegat (15/10/2026)

**Estat:** PARCIAL / NO-GO. Baseline main: 6f72def5b5b638e0582733a174190da7717bd9c6.
**Abast executat en aquest lot:** inspecció d'identitat INSCRIPCIO↔fact_rels↔factura amb snapshots JSON sintètics i sense tocar bases de dades. NO implementa la resolució ni la conciliació general.

## Fonts i regla

- AGENTS.md blob c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3; registre-decisions.md blob 088fe59cccbf3d1bdc1db92927956c9ff2f41dad; protocol DEC-GOV-2026-10-11-01.
- Històric preservat: documentacio-pendent-validacio/06-fitxes-funcionals/uc-053.md (blob cb9a9e0e078b39bcf8885e382b63b6684553dae0), documentacio-pendent-validacio/07-uml-integrat/uc-053-detectar-resoldre-divergencies.md (blob 33fe9aa621754ad4da352b3766e7fa323eb9bd78). Fitxes encara esborrany/disseny, no promocionades literalment.
- SIF font de veritat fiscal i de cobraments confirmats; el llegat conserva informació acadèmica. No reescriure factures emeses ni generar CHARGE, refund o altes per una divergència. El cas UC-047 projecta resum; UC-053 investiga divergències; UC-082 gestiona runs/lots.
- Cap decisió nova aprovada sobre reparació automàtica. El diagnòstic proposat no executa cap resolució ni declara conciliació fiscal.

## Recorregut real contrastat a main

1. Els canals WEB/INTRANET i Redsys acaben generant enllaços i moviments al SIF; l'autoritat de factura/pagament és a factura, fact_rels, payment_transaction i payment_allocation.
2. sif/src/Service/LegacySyncService.php (blob 3e01a8825cdf8a112e970a2f8e08b65e86dfcd07) i sif/src/Repository/LegacySyncRepository.php (050ebcdca74bce47325087e8c79c947176bea3ed) projecten resum/cobraments a inscripcions i regal. GROUP/PACK tenen validacions econòmiques pròpies; no es poden generalitzar a qualsevol inscripció.
3. La projecció de resum evita repetir marcador si OBSERVACIONS ja conté UUID; això és protecció parcial, NO evidència que els estats coincideixen. FACTURA_RELACIONADA = COALESCE(FACTURA_RELACIONADA, ?) preserva un valor antic potencialment contradictori sense classificar-lo; falta comparació autoritativa i comprovació de row matching per aquest recorregut.
4. POST /api/payments/reconcile.php i TpvReconciliationService + TpvReconciliationRepository existeixen a main i persisteixen reconciliation_run/item per TPV_FILE / REDSYS; NO són un motor general de divergències WEB–SIF. Endpoint HMAC, permís reconcile_roles, transacció, validació i idempotència per clau/hash; resulta MATCHED/PENDING/CONFLICT/MISSING_SOURCE; no crea cobraments.
5. Les migracions de setembre defineixen reconciliation_run/item i #532 en preserva el contracte; CREATE IF NOT EXISTS d'octubre no substitueix les columnes preexistents. Un procés UC-053 que persistís nous items requeriria decisions, adaptació compatible i proves MySQL.
6. No s'ha trobat a sif/src/ un SifLegacyReconciliationService general amb comparator, resolutor, persistència i tancament per relectura; tampoc una pantalla UC-053 final demostrada a intranet/. No es dedueix que la resta de components de reconciliació siguin absents.

## Frontera de la nova eina diagnòstica

- sif/src/Service/LegacyDivergenceSnapshotInspector.php: compara únicament UUID_FACTURA de factures, relacions SIF tipus INSCRIPCIO i identificadors d'inscripció legacy proveïts externament. Rebutja duplicats d'objecte i identitats mal formades; informa de relació repetida exacta, origen no present i multiplicitat que requereix història.
- sif/scripts/diagnose-uc053-offline.php: CLI via stdin. No accedeix a BD, no fa xarxa, no activa cap flag i no desa registres. Sortida JSON: diagnostic_only=true, uc053_complete=false, resolution_status=NOT_VERIFIED. Exit 3 és diagnòstic NO-GO, 2 entrada invàlida. Ni exit 3 ni un item REFERENCE_PRESENT_NOT_FINANCIALLY_VERIFIED equivalen a resolució.
- Contracte JSON: objecte amb scope_complete booleà explícit; sif_invoices[] amb uuid_factura; sif_relations[] amb uuid_factura, source_type, source_id i relation_type opcional; legacy_inscriptions[] amb id. Si scope_complete=false, absències produeixen SCOPE_INCOMPLETE, mai una absència concloent.
- No s'exposen PAN, noms, correus, dades personals o secrets. L'exportador extern és responsable del tall temporal i del caràcter realment complet de cada font; aquesta eina NO ho verifica. No utilitzar dades reals sense autorització i canal privat.
- La manca de relació no significa factura absent; diversos participants GRUP o diverses factures rectificatives poden ser legítims. Cap comparació d'imports, A_PAGAR, DATA PAG, estat AEAT, anotacions OBSERVACIONS ni saldo per inscripció està acreditada aquí.

## Procedència i dependències / files

| Fitxer/àmbit | Estat |
| --- | --- |
| sif/src/Service/LegacySyncService.php i Repository/LegacySyncRepository.php | Ja consolidats parcialment al main; no tocar writers compartits sense prova transaccional; defecte de COALESCE documentat |
| sif/src/Service/TpvReconciliationService.php i Repository/TpvReconciliationRepository.php; API reconcile.php | Ja consolidats al main per UC-025, no són UC-053 global |
| sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql | Ja consolidada a main; cap migració nova en aquest lot |
| sif/src/Service/LegacyDivergenceSnapshotInspector.php; script CLI; runner | Adaptació nova diagnòstica sense consumidor HTTP/DB |
| codi-drive/intranet-actual/facturacio-comprovar-idpags.php i original/intranet/facturacio-comprovar-idpags.php | Mateix blob 9a0a9f18b64cb6b74755f69ece102f19aa5a06a9; històric UC-025a, no promocionar a UC-053, usa URLs fixes de producció |
| Fitxa UC-053 i UML històric | Documents pendents de revalidació, conservats; aquest dossier només actualitza el tall verificat |
| API, UI, outbox, workflow de reparació UC-053, repositori de resolució, relectura de dues fonts | No acreditats; disseny/decisió pendent, NO-GO |

## Altres fronts i no-duplicació

- #916 (UC-025/a) només documentació de diagnòstic TPV; no modificar el servei TPV aquí.
- #838 writer durable WEB↔SIF fact_rels encara en PR oberta; NO donar-lo per integrat ni implementar un segon writer.
- #883 revisió de migració històrica poblada del 13/10 i sincronització futura separada; no classificar dumps històrics com a buits basant-se en 11/10.
- #911 i #903 afecten respectivament rebuts externs UC-024 i workspace UC-002; no trepitjar els seus fitxers ni atribuir al diagnòstic un cobrament nou.
- #532 fusionada és font del contracte SQL setembre; l'alternativa CREATE IF NOT EXISTS octubre no s'ha de promoure com a esquema canònic substitut.

## Proves / gates

- PHP 8.4.24 local, 15 assertions del runner sif/tests/run-uc053-snapshot-no-db.php: PASS; php -l dels tres PHP: PASS.
- CLI amb snapshot sintètic coherent: resposta només diagnòstica i exit 3 (esperat); JSON invàlid: exit 2 (esperat).
- NO EXECUTAT: suite general, CI del head, MySQL 8, conciliació entre servidors, prova HTTP, rols reals, Redsys, SMTP, dades reals, entorns DEV/TEST/PRE/PROD, notificacions i recuperació d'una fallada a mig workflow.

## Per tancar UC-053 (no resolt per aquest lot)

Definir abast i identitats entre WEB/SIF/INTRA, política de discrepàncies econòmiques i de receptor, inventari de fonts i versions amb snapshots fiables, persistència/reintents en reconciliation_run/item sense competir amb UC-025, autorització per actor/rol, decisió supervisada amb request/correlation IDs, eventual outbox quan correspongui, reparació idempotent per domini, verificació després de reparar, gestió de fallada parcial entre BDs i proves E2E. La correcció d'un desacord de cobrament no es pot implementar com una segona transacció inventada. Cap merge/desplegament/migració/flag queda autoritzat.


## Continuació de dependència UC-082 — cobertura d'inventari, 16/10/2026

Contribució a aquesta mateixa PR #918, no un segon inspector. La prova d'acceptació publicada a #997 demostrava tres buits: inventaris sense cap pont, una factura SIF addicional no enllaçada i una inscripció WEB addicional no enllaçada. Ara el mode FULL els fa visibles amb items NOT_VERIFIED que requereixen revisar abast/historial. No significa que falti emetre una factura, que hi hagi deute, o que una relació sigui incorrecta. En abast incomplet es retorna SCOPE_INCOMPLETE.

L'inspector retorna inspector_version=UC053-IDENTITY-V2 i inventory_mode. FULL és el mode de l'inspector/CLI independent; RELATIONS_ONLY conserva expressament el comportament anterior per als lots UC-082 V1 ja congelats. Mode desconegut es rebutja. El consumidor #992 usa UC082-IDENTITY-V2 per a captures noves, exigeix el nou inspector i conserva la política V1 dels reintents antics. No s'han mutat ni recalculat lots persistits.

SUPERADA PER aquesta ampliació la fotografia que ometia del tot els registres no enllaçats, només quant a cobertura d'inventari. El contracte continua sense comparació econòmica, reparacions, SQL, notificacions ni GO fiscal.

Proves PHP 8.3.6 locals: 19/19 comprovacions del runner (15 originals preservades), prova d'acceptació exacta #997 11 PASS / 0 FAIL, abans 8 PASS / 3 FAIL. El test d'acceptació es consumeix des de #997, sense copiar-lo a aquesta PR. Syntax dels dos PHP modificats PASS. No MySQL, concurrència, HTTP, banc, AEAT, hosting, migracions ni flags.
