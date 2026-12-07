# UC-031 — Troballes, proves i dependències

**FOTOGRAFIA HISTÒRICA de main ebc252d5. SUPERADA PARCIALMENT PER la [implementació completa posterior](04-desenvolupament-complet-2026-10-28.md) a la mateixa PR #1392**, pel que fa a F-01/F-02/F-03/O-01, modes, certificat i recuperació. El text, el diagrama i les proves inicials es conserven per traçabilitat; no són el contracte actual de la candidata. [Evidència final separada](../../05-proves-i-evidencies/UC-031/2026-10-28-implementacio/README.md).

Revisió nova sobre main ebc252d5fbe687741405b14262c1feddb821b272. Els resultats següents s'han obtingut executant codi d'aquest tall amb dades sintètiques. No reutilitzen els PASS històrics de #1332/#1344 com si fossin execucions noves.

Seguiment publicat i acotat d'aquestes troballes: [#1389](https://github.com/orgmeriemprismacat-del/verifactu/issues/1389), vinculat als fronts propietaris i als seguiments fiscals/d'entorn existents.

## F-01 — Rebuig terminal incompatible amb la font de subsanació

**FAIL reproduït, pendent de codi compartit.** FiscalQueueRepository::complete() i ::reconcileReview() desen REJECTED com a DEAD_LETTER. FiscalSubsanationFrozenInvoiceSource::resolve(), línies 16–20 del tall, exigeix SENT i almenys un intent per a tots els terminals, també REJECTED.

El diagnòstic usa una factura, ALTA immutable i snapshot vàlids. Amb REJECTED/SENT/1, preview → aprovació → execució funciona i conserva la factura. Canviant només el terminal de cua a DEAD_LETTER, preview produeix el conflicte de domini 409 «Subsanation requires a reconciled prior AEAT delivery state». Queda un registre i zero aprovacions. La fixture representa l'estat que persisteix el repositori; no simula una resposta AEAT real ni executa el worker de xarxa.

Paths: sif/src/Service/FiscalSubsanationFrozenInvoiceSource.php; sif/src/Service/FiscalSubsanationWorkflow.php; sif/src/Repository/FiscalQueueRepository.php. La pantalla comuna també consumeix aquesta font des de FiscalCorrectionCaseSource.

Propietat: #1316, amb composició ja integrada per #1332; terminal/reconciliació UC-077 integrats per #1340. No es publica una versió alternativa d'aquests serveis. Cal reconciliar el terminal conegut, la seva evidència i la font autoritzada; una alerta o una revisió manual lliure no acrediten acceptació ni permeten reemetre.

## F-02 — Continuació de la correcció darrere una capçalera bloquejada

**Dependència de codi/política demostrada.** FiscalQueueRepository::claimNext() selecciona la primera fila STATUS diferent de SENT; DEAD_LETTER no és elegible. SerialWorker aplica la mateixa frontera serial. Afegir una subsanació correcta darrere la capçalera rebutjada no resol el problema: la crida real a claimNext() retorna null i la correcció continua PENDING.

El control de seguretat dona PASS; el recorregut de recuperació continua incomplet. Això descarta una correcció limitada a eliminar el filtre de F-01. Les rutes existents reconcile/reconcile_evidence parteixen de REVIEW i tornen a DEAD_LETTER si el resultat és REJECTED. No s'ha localitzat una transició operativa integrada que resolgui aquesta composició sense saltar l'ordre. La decisió UC-077 també separa la reconciliació del registre de l'alliberament d'un HOLD global.

Paths: sif/src/Repository/FiscalQueueRepository.php; sif/src/Aeat/SerialWorker.php; sif/src/Service/AeatReviewReconciliationService.php; sif/src/Service/AeatEvidenceReconciliationService.php; sif/public/api/aeat/operations.php. Dependència UC-031/076 → UC-054/077; #922/#924 conserven fronts oberts de transport/operació selectivament integrats. Preservar aquests controls mentre es resol el contracte comú.

## F-03 — Marques de l'alta inicial rebutjada

**FAIL de contrast de protocol; PENDENT VALIDACIÓ FISCAL i reconciliació del codi/política.** El test executa FiscalRecordTransitionValidator i RecordFactory directament, sense dependre de la fixture SQL. Per a ALTA/REJECTED, el mode RECHAZO_PREVIO és admès i genera Subsanacion=S, RechazoPrevio=S. El mode que genera X, SIN_REGISTRO_PREVIO, queda rebutjat perquè s'exigeix PENDING/PENDING/0.

La [descripció oficial dels serveis web AEAT, v1.0.3 de 28/07/2025](https://sede.agenciatributaria.gob.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Veri-Factu_Descripcion_SWeb.pdf), §9.1.3, pàgina 60/101, indica S/X per a una alta inicial rebutjada que encara no existeix a AEAT. Les [FAQ de desenvolupadors, v1.3 de 04/12/2025](https://sede.agenciatributaria.gob.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/FAQs-Desarrolladores.pdf), pàgina 37/52, corroboren aquest supòsit. Fonts consultades el 28/10/2026. Es tracta d'un contrast del cas explícit d'alta inicial, no d'una regla genèrica per a tots els rebutjos.

L'XML S/S passa l'XSD local: valida la forma, no la selecció semàntica de l'operació. El control separat de SUBSANACION_RECHAZADA manté S/S segons el contracte intern, etiquetat com a control intern i no com a verificació fiscal externa.

Paths: sif/src/Aeat/RecordFactory.php (correct); sif/src/Service/FiscalRecordTransitionValidator.php; sif/src/Service/FiscalCorrectionCaseSource.php; intranet/uc076-registre-subsanacio.php; política documentacio/06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md. La política i els serveis UC-074/076 estan coberts per #1316. No s'ha fet un canvi aïllat del mapper ni s'ha restaurat la regla antiga del 23/09. Cal revisar conjuntament classificació, evidència de l'existència remota, modalitats, UI, control de registre, proves i recuperació.

## O-01 — Mode X abans de cap intent

**OBSERVACIÓ executada, pendent d'encaix funcional/fiscal.** Amb PENDING/PENDING/0, la implementació crea el corrector amb X, però conserva l'ALTA original PENDING. La primera reclamació de cua selecciona l'original (ID 1), mentre el corrector queda pendent (ID 2). No s'ha executat l'enviament ni s'ha inferit si AEAT l'acceptaria. Aquesta observació s'ha d'incloure en la reconciliació de F-02/F-03, sense eliminar originals ni saltar FIFO.

## Per què no hi ha un pegat de runtime competidor

La instrucció del lot exigeix documentar defecte, fitxer, prova i dependència quan el fitxer el porta una altra PR. #1316 manté el writer/font/consumidor; #1333 la pantalla comuna; #922/#924 el transport/operació. Main conté la composició posterior d'aquestes fonts. Importar-les de nou en bloc faria perdre adaptacions ja integrades.

Aquest lot afegeix codi executable de diagnòstic i evidencia les correccions que han de fer els propietaris. La política10/10, README UC-076 i índex global no es modifiquen. Es rectifica la lectura actual dels històrics UC-031 i del tancament UC-076/12 amb notes SUPERADA PARCIALMENT PER, conservant les fotografies originals.

## Proves disponibles executades

| Bateria | PASS | FAIL | Abast |
|---|---:|---:|---|
| Workflow SIF UC-076 | 22 | 0 | SQL SQLite en memòria, font immutable, aprovació, idempotència, atomicitat i ACK perdut |
| Offline UC-076 | 36 | 0 | 34 runtime sense BD, XML/XSD/hash/transaccions; 2 controls estàtics de scripts |
| Consumidor PHP UC-076 | 97 | 0 | Workflow 38, accés 19, selecció 26, sessió 7, gates 7 |
| JavaScript UC-076 | 24 | 0 | Dobles DOM/fetch: subsanació 13, selecció 11 |
| HTTP local d'entrada comuna | 20 | 0 | PHP loopback real, sessions/CSRF; autenticació i SIF sintètics |
| Nou diagnòstic de composició UC-031 | 3 | 2 | Controls de referència/hold/variant interna, F-01 i F-03; 1 observació addicional |

Ordre explícita nova des de l'arrel del repositori:

```bash
php sif/tests/run-uc031-composition-diagnostic.php
```

Requereix PHP 8.1 o superior i les extensions PDO SQLite, DOM/XML i mbstring. No carrega la configuració d'un entorn ni accepta DSN/credencials. Les taules són exclusivament fixtures temporals en memòria; no executa el runner de migracions. Exit 1 és el resultat actual dels dos FAIL, no una avaria del runner ni una autorització per relaxar el contracte. Exit 2 indica prerequisits absents. Les ordres de les bateries existents i logs són a l'[evidència](../../05-proves-i-evidencies/UC-031/2026-10-28/README.md).

## Criteris de resolució per als fronts propietaris

- El resultat terminal actual d'un rebuig conegut arriba a una proposta autoritzada, mentre REVIEW/UNCERTAIN i estats incoherents continuen bloquejats; no s'escriu una correcció sense font/evidència.
- La correcció confirmada pot continuar pel contracte de cua aprovat, amb intents, incidència i traça preservats. No cal marcar falsament acceptat/enviat el registre anterior, reescriure'l o saltar altres elements.
- Les marques del primer rebuig concorden amb la font oficial revisada i amb l'evidència de registre remot; les variants de subsanació ja registrada es diferencien explícitament.
- El cas PENDING/0 té una seqüència d'enviament coherent i provada; no s'infereix la inexistència remota d'un timeout ni d'una falta de resposta.
- Repetició, clau amb contingut diferent, permisos revocats, canvi de font/política, commit sense ACK i recuperació no dupliquen registre/cua/auditoria.

## Configuració i proves posteriors

NO EXECUTAT: concurrència/locks i durabilitat MySQL; navegador Chromium real (executable absent); HMAC/TLS entre servidors, login/RBAC del hosting, certificats i AEAT TEST; PDF/QR/SMTP real, dades operatives, migracions, activació i desplegament. L'HTTP provat és loopback amb dobles i no valida l'entorn.

La validació d'entorn continua expressament ajornada a #1309/#712 fins a la pujada de codi i l'accés posterior autoritzats. La manca d'aquesta validació és separada dels defectes de codi aquí reproduïts: els FAIL locals existeixen abans del desplegament. Causes/rols efectius i qualificació fiscal es mantenen pendents. No s'ha modificat cap flag ni credencial.
