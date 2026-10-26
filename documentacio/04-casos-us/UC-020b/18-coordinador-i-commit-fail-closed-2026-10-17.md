# UC-020b · Coordinació del pipeline i control de BEGIN/COMMIT

**Data:** 17/10/2026. **Estat:** candidat executable a la PR #973, no fusionat ni activat.
**Main reconsultat:** `04f2d65dadc08b91f0449bb32157fe5e251b5dd2`. **Branca propietària:** `audit/uc020b-sensitive-invoice-projection-20261016`.

## Què s'ha implementat

1. `SensitiveDiscountWebProjectionWriter`: exigeix retorn **true** dels `beginTransaction()` SIF/WEB i dels dos `commit()`. Si un commit WEB falla o retorna false, marca el resultat ambigu i obliga a rellegir el rebut durable en lloc de comunicar èxit. Si falla el commit SIF després del WEB, no desfà fictíciament el rebut WEB ni comunica un cas tancat.
2. `SensitiveDiscountProjectionFinalizer`: exigeix el resultat explícit dels `beginTransaction()` i `commit()` SIF, tant en primera finalització com en replay `DONE`. Si no es confirma la transacció, torna conflicte amb recuperació, no un DONE fals.
3. `SensitiveDiscountProjectionCoordinator` **nou, intern**: compon els serveis existents a través de `fromServices()`, amb prepare → acknowledge → complete (CAS WEB i finalització SIF). Valida la seqüència d'estats, el `requestId`, consentiment mínim i que totes les respostes mantinguin `payment_enabled=false`. El resultat final no conté dades sensibles. El mètode `reconcile()` executa exclusivament la finalització SIF contra un rebut durable i **mai no repeteix** el writer WEB després d'un possible commit parcial.

## Recorrre­gut i efectes

- PREPARE crea el treball SIF d'oferta a reconfirmar. No crea cap pagament, correu o factura.
- ACKNOWLEDGE consumeix confirmació autoritzada i passa a READY_FOR_WEB sense tocar WEB.
- COMPLETE invoca el writer WEB existent, rebutja resultats no confirmats o sense `receipt.committed=true`, i després invoca el finalitzador SIF. No anuncia DONE fins que tots dos contractes responguin estrictament. Errors es propaguen; no es declara `payment_enabled=true`.
- RECONCILE és la via sense segon CAS per caiguda després de WEB commit. Requereix el mateix requestId, actor fiable, abonaments bloquejats i les comprovacions de rebut real del finalitzador. Un error s'ha de deixar en revisió, no forçar un altre cobrament.

**Limitacions deliberades:** el coordinador no defineix permisos, regla econòmica, cotització, política fiscal, root documental, HMAC, session/CSRF o el fence persistent de tots els pagaments. Aquests són els controls de les classes injectades i dels fronts propietaris #958/#972/#996. No es connecta a un endpoint HTTP ni es creen rols, permisos per defecte, migracions ni flags. Un callback maliciós no és un substitut d'una font autoritativa.

## Proves

- `sif/tests/run-uc020b-projection-coordinator-pure.php`: **37/37 PASS**, PHP 8.4.24. Comprova ordre, fases, respostes malformades, false payment, payload mínim, prova curta, rol/ID malformat, transacció externa, pèrdua de commit WEB, fallada de finalització i recuperació SIF sense segon CAS. Factory `fromServices` verificada contra adaptadors de prova que tenen les mateixes signatures dels serveis reals.
- `php -l` dels dos fitxers nous: **2/2 PASS**. Git blob local del servei `bb8b2217d223daeb29a5e92d42bde6dd8b6f5c37`; test `fed232cb6d741cb9221fc7adc56ef215340cd1a8`. L'intèrpret ha executat el servei nou real, però els altres quatre serveis del pipeline estan substituïts per dobles amb contractes de mètode equivalents: **no és E2E**.
- Els dos runners fakePDO existents de WEB writer i finalitzador SIF reben nous casos de BEGIN/COMMIT false. **Encara NO s'han pogut executar en el checkout complet** en aquesta passada; queden versionats per a la suite de la PR. S'han comprovat estàticament els guards al HEAD, no s'afirma cap PASS d'aquests casos nous.

## Pendents per a GO

El front #996 encara ha d'oferir un `payment fence` permanent i compartit entre WEB/SIF/Redsys que sobrevisqui a l'interval WEB-commit → SIF-commit, incloent denegacions que canvien TIPUS_DESC a 0/1. Falta l'entrada autoritzada WEB/INTRANET que crea operació i expedient, connecta UC116, aplicació de grants/sessió, proveïdors de cotització/AP, notificacions postcommit i proves realistes de concurrència/rollbacks. Decisions de catàleg, percentatges/compatibilitat, retenció i fiscalitat continuen pendents.

**NO-GO de UC-020b complet:** a més dels scripts offline, cal MySQL amb dos processos, HMAC/CSRF i rols, SMTP mock, Redsys sandbox, factura/PDF i E2E a DEV/PRE quan la propietària ho autoritzi. Aquest canvi no executa DDL, desplegament, merge ni canvis d'entorn.
 
**Regressions addicionals:** `prepare()`/`acknowledge()` fan projecció amb llista de camps admesos i descarten explícitament camps privats desconeguts; `prepare` exigeix `requires_reconfirmation=true`, i `DONE` necessita un `uuid_validation` vàlid. Cinc asserts nous: **37/37 PASS**, 2 lints PHP PASS amb blobs exactes del HEAD actual.
