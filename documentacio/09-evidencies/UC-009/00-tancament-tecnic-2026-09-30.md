# UC-009 · Tancament tècnic i evidència

**Data:** 2026-09-30  
**Cas:** UC-009 · Remetre registre fiscal a AEAT  
**Estat de codi/documentació del tall 30/09–04/10:** TANCAT TÈCNICAMENT  
**Estat actual 08/10:** REOBERT PER CANVIS RUNTIME TEST/PROD · PR #213 EN CURS  
**Estat operatiu d'entorn:** PENDENT DE PREPRODUCCIÓ/AEAT

## 1. Merge i versió

- PR #23 fusionada a `main`.
- Merge commit: `4b7ffc16bf95b957457b74cb9a0b70069fc400d8`.
- Traçabilitat UC-009 actualitzada a `main`.
- Registre mestre actualitzat amb estat de tancament tècnic.

## 2. Lliurables existents

- Fitxa funcional: `documentacio/06-fitxes-funcionals/uc-009.md`.
- UML integrat: `documentacio/07-uml-integrat/uc-009-remetre-registre-aeat.md`.
- Activitats ACTUAL/FINAL: `documentacio/07-uml-integrat/uc-009-activitats-actual-final.md`.
- Desplegament/panell: `documentacio/05-governanca-operacio/uc-009-panell-registres-aeat-desplegament.md`.
- Panell intranet: `codi-drive/intranet-actual/sif-registres-aeat.php`.
- API interna: `sif/public/api/aeat/operations.php`.
- Reconciliació REVIEW: `sif/src/Service/AeatReviewReconciliationService.php`.
- Persistència d'intents: `sif/src/Repository/AeatSubmissionAttemptRepository.php`.
- Fencing de cua: `fiscal_queue.CLAIM_TOKEN`.

## 3. Evidència automàtica històrica del tall 2026-09-30

Resultat CI verificat abans del merge:
- `SIF PHP MySQL tests`: PASS.
- `SIF checks`: PASS.
- `Intranet AO batch checks`: PASS.
- `UC-111 integration verification`: PASS.
- Suite SIF: **558 passed / 0 failed**.
- PHP lint: PASS.
- JavaScript syntax: PASS.

## 4. Invariants verificats

- payload fiscal immutable abans de SOAP;
- fencing de claim amb token;
- stale worker no pot tancar/fallar claim nou;
- intent AEAT persistit abans de xarxa;
- `SENT` separat d'`ACCEPTED/ACCEPTED_WITH_ERRORS/REJECTED`;
- resultat remot incert → `REVIEW`;
- **[HISTÒRIC 30/09]** `UNCERTAIN` no es reconciliava; des del PR #133 existeix `reconcile_evidence` amb verificació estricta i sense reenviament;
- reconciliació només amb l'últim intent del mateix job;
- `REQUEST_HASH` ha de coincidir amb l'XML del snapshot immutable;
- reconciliació no fa segon SOAP;
- permisos de lectura i reconciliació separats;
- reconciliació d'intranet protegida amb sessió + HMAC + CSRF.

## 5. No acreditat encara

Aquest document **no** afirma:
- migracions aplicades a la BD real de preproducció;
- variables/secrets configurats al servidor;
- alta real del panell a la taula `apartats`;
- prova amb usuaris reals;
- prova contra AEAT preproducció;
- certificat/configuració AEAT validats en entorn real;
- habilitació de producció.

## 6. Criteri

A partir d'aquest punt, qualsevol feina de codi del UC-009 només s'ha de reobrir si:
1. falla una prova reproduïble;
2. una prova de preproducció mostra discrepància;
3. AEAT retorna un cas no cobert;
4. apareix un requisit funcional nou.

La resta de passos són de desplegament, configuració i evidència d'entorn.


## 7. Revalidació posterior — 2026-10-03

Aquesta secció **no altera** l'evidència històrica anterior; documenta que el repositori ha evolucionat.

Tall revalidat: `main@b0e8ff7150c5a8b415cc109d298d82f0db1f68df`.

Workflow `SIF PHP MySQL tests`, run `37061206441` del 2026-10-02:

- resultat global: **917 passed / 6 failed**;
- els tests UC-009/AEAT visibles al log passen;
- les 6 fallades són de PACK/Redsys, no del worker/panell/reconciliació AEAT.

Per tant:

1. el **558/0** d'aquest document continua sent evidència correcta del tall 30/09;
2. no s'ha d'utilitzar per afirmar que la suite global del `main` actual és verda;
3. el UC-009 continua tenint evidència automàtica específica favorable dins el run actual;
4. la branca `audit/uc-009-revalidacio-2026-10-03` amplia cobertura amb contracte del panell, lint/path de CI, preflight de menú i validació UUID estricta;
5. la cobertura incorporada després d'aquell tall s'ha de valorar amb el workflow dedicat del head vigent de la branca/PR.

No hi ha encara evidència versionada d'un enviament real al servei AEAT de preproducció.


## 8. Evidència automàtica posterior — UC-009 dedicat

El workflow dedicat `UC-009 AEAT audit` sobre el head `fd2db79ac6a13df8f3f0524317aa1bcf3af028b2` va finalitzar amb:

- **57 proves passades / 0 fallades**;
- lint PHP/JS UC-009: PASS;
- stale worker `PROCESSING → REVIEW`: PASS;
- flow wait invàlid preservant resultat terminal: PASS;
- contracte panell/CSRF/HMAC: PASS;
- reconciliació de resultat terminal guardat: PASS.

La suite global del mateix tall va quedar en **922 passades / 6 fallades**, totes alienes al UC-009 (PACK/Redsys).

### Nova extensió d'evidència 2026-10-04

Després d'aquest PASS es va incorporar la conciliació d'intents `UNCERTAIN` des d'evidència privada estructurada. El HEAD final del PR #133 (`991accd...`) va acabar posteriorment amb `UC-009 AEAT audit`, `SIF PHP MySQL tests` i `SIF checks` en **SUCCESS**, de manera que aquesta extensió queda verificada per aquell tall.


### Autorització i ownership d'evidència

Després del tall 57/57 s'han incorporat també:
- preassignació de `EVIDENCE_ID` abans de xarxa i ús obligatori del mateix ID per `SoapTransport`;
- stale `STARTED → UNCERTAIN` conservant l'evidència;
- verificació de metadata `submission_attempt_uuid + UUID_FACTURA + FISCAL_ORDER`;
- rebuig de bundle amb HTTP diferent de 200;
- gate local de lectura al PHP intranet;
- mutacions AEAT autoritzades només amb `read && reconcile`;
- `capabilities.reconcile` per no mostrar mutacions a rols només-lectura.

Aquestes extensions **no substitueixen** l'evidència de preproducció real. Per al tall del PR #133 consten verificades pel workflow del HEAD final; qualsevol canvi posterior requereix una nova execució sobre el seu propi HEAD.

## 9. Reobertura tècnica — 2026-10-08

Aquest document continua sent evidència històrica del tall 30/09–04/10. El UC-009 s'ha reobert tècnicament perquè els PR posteriors han afegit runtime AEAT TEST/PROD i release gate.

### Canvis del PR #213

- ledger d'intents: TEST=`preproduction`, PROD=`production`;
- `AeatReleaseGateTest` incorporat al runner UC-009;
- plantilles runtime TEST/PROD completades;
- `SIF_AEAT_MODE` documentada com a variable canònica;
- classes, seqüències, activitats i traçabilitat actualitzades.

### Estat CI del nou tall

Els workflows del PR #213 es creen però finalitzen en `failure` en pocs segons sense passos/logs disponibles. Per tant, el nou tall queda **IMPLEMENTAT / CI HEAD NO ACREDITAT** i no substitueix l'evidència verda dels commits històrics.

### Estat operatiu

Preproducció real continua pendent. Producció és **NO-GO**, encara que el transport PROD existeixi sota `AeatReleaseGate`.

Referència consolidada: `documentacio/07-uml-integrat/uc-009-revalidacio-2026-10-08.md`.
