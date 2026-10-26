# UC-077 · Procedència candidata i validació d'entorn ajornada

## Confirmació de la responsable

26/10/2026, resposta expressa: «de moment no tens cap entorn per utilitzar. quan tingui tot el proces de compra implementat, penjare el codi i despres et donare acces a l'entorn».

La validació DEV/PRE queda ajornada fins a la implementació del procés de compra, la pujada del codi per la responsable i la provisió posterior d'accés. No és una incidència de credencials ni una petició d'accés pendent de resposta. Continuar en local. Aquesta confirmació no ratifica opcions fiscals/tècniques ni autoritza merge, activació o desplegament.

## Revisió tècnica de procedència

El manifest UC009 històric es conserva byte per byte. La nova capa `2026-10-26-candidate-provenance.json` vincula el seu SHA-256, els 190 hashes originals, el blob de main cf062bc de cada fitxer i el blob candidat, amb acció i motiu. Preserva l'origen EXACT_SOURCE/ADAPTED de les importacions històriques; no presenta un fitxer adaptat ara com una còpia exacta d'aquell origen.

Es verifiquen també les 1.889 fonts diferents de totes les llistes SIF/WEB, amb hashes i igualtat del conjunt complet. El recompte crític és 864 fonts PHP/SQL. Es rebutgen fonts absents, afegides/retirades del manifest, modificades, paths insegurs o simbòlics, alteracions de l'origen històric, manca de justificació i estats d'aprovació inventats. El JSON és una candidata de revisió, no una signatura ni aprovació externa.

21 entrades històriques difereixen: dues ja són integrades a main (FiscalLifecycleCoverageTest i recovery-clock); la resta són adaptacions UC077 documentades a la capa. Les addicions d'auditoria d'aquesta continuació queden incloses amb motiu específic. La política del worker, les guardes UC009/054/008, les migracions i el contracte fiscal no canvien en aquest lot.

## Ordres i resultats

- `php sif/scripts/run-uc009-offline.php --uc077-candidate`: 25/25 PASS local, comprovacions de procedència, guardes, controls OFF i panell preparat.
- `php sif/tests/run-uc077-provenance-no-db.php`: 16/16 PASS, filesystem sintètic aïllat amb mutacions negatives.
- `php sif/tests/run-uc009-offline-gate-selftest.php`: 8/8 PASS; inclou propagació explícita de l'opció i absència d'aquesta al mode històric.
- Sense opció, l'auditor continua comprovant la instantània històrica, que no correspon a aquesta candidata. No s'ha eliminat aquesta evidència.

El workflow UC009 consolidat selecciona explícitament la capa candidata; UC077 executa també els tests de l'auditor. Tot és read-only respecte del runtime fiscal. Les 104 proves MySQL locals del lot anterior continuen essent evidència d'aquell mateix runtime; no es declaren repetides en aquesta continuació, que només canvia eines d'auditoria, workflows i documentació.

## CI i estat de lliurament

El commit anterior `0a0961648c7575db1df0362ed0fc9fc4a8c41525` té execucions GitHub fallides. Dues mostres inspeccionades (runs 40302576551 i 40302576563) tenen steps=[], runner_id=0 i durada aproximada de quatre segons. No hi ha evidència de proves executades en aquests jobs, i no s'atribueix una causa no demostrada. No s'han reintentat massivament ni alterat proteccions.

Revisió de procedència tècnica local completada per a la candidata; ratificació de DEC-UC077-WORKER-2026-10-26-01 pendent. PR #1340 continua draft. Sense CI satisfactòria acreditada, sense validació d'entorn i sense desplegament.
