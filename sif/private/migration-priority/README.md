# Prioritat A: famílies operatives WEB i SIF PROD

DEC-MIG-OPERATIONAL-PRIORITY-2027-01-01-01. **NO GO; només lectura.**
El seguiment es fa al mateix panell migració i a la cua única; els set plans
documentals i la reconstrucció general són l'itinerari B. No els reiniciem.
No s'executen SQL d'escriptura, DDL, workers de pagament, banc, emissió,
custòdia, flags ni reconstrucció. Cap canvi a local.php ni als manifests.

## Desplegament FTP (només quan no hi ha cap run actiu o incert)
Copiar `sif/private/migration-priority/{cron.php,priority.php}` a
`htdocs/private/migration-priority/`. Copiar la plantilla com
`priority.local.php` 0600; no tocar cap configuració anterior.
Calen els propietaris de cobertura i lector PACK existents a main:
`migration-coverage/{audit-support.php,coverage.php}`,
`pack-final-normalization/{reader.php,plan.php}`,
`checkout-release/inc/PackEnrollmentMoneyAllocator.php`, els lectors
`migration/lots/` i mapa existent. Conservar les versions compatibles.
Actualitzar `migration-master/{tasks.php,workflow.php,catalog.php,panel.php}`.
No substituir public/migracio.php: si encara no hi ha el panell mestre
instal·lat cal seguir-ne el procediment inicial amb el controlador aturat.

En PAY PROD, configuració exacta (nou run només si no existeix):
```php
<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    'environment'=>'production',
    'run'=>'priority-prod-20270101-01',
    'budget_seconds'=>8,
    'max_steps'=>8,
    'ca'=>[],
];
```
Si el lector fiscal existent usa una CA privada, reutilitzar els mateixos
valors de CA, no afegir secrets o desactivar TLS.
Des del panell: tasca `priority-check`, run `priority-prod-20270101-01`,
confirmació `PREPARAR priority-check priority-prod-20270101-01`.
Únic cron: `htdocs/private/migration-master/cron.php` (PHP CLI habitual).
No afegir un cron independent. El worker és només lectura amb pins reals,
tres connexions noves, transaccions READ ONLY, rellotge UTC explícit.
La cua ha d'estar buida/a disposició; no interrompre escriptura pendent.

## Abast i interpretació
- Clau completa IDPAG de GESTIO i WEB amb estats actius 0/1, desconeguts,
  imports desconeguts o divergents (inclòs C/X amb deute); D queda exclòs
  com a font econòmica, però es conserva en el contrast de membres.
  També inclou tots els IDPAG SIF d'intents no PROCESSED i moviments no
  CONFIRMED, fins i tot caducats/cancel·lats: no es pressuposa tancament bancari.
- Cens per clau ascendent amb membres complets (màxim 200); comparació
  de files segons mapa original, sense interpretar canvis posteriors com
  a motiu per tornar a importar. WEB-only pot ser una alta nova legítima.
- Contrast de tota factura_relacionada, claims originals, pending issue,
  ponts i vincles, cobraments, assignacions, fons observables per IDPAG;
  cap recompte acredita una liquidació. Els pendents sense IDPAG queden
  comptats separadament. PACK usa el lector i tarifes originals existents;
  cap proposta comercial no es considera aplicable.
- Les famílies amb dades incompletes o compartides es retenen íntegres.
  Els originals documentals que requereixen revisió s'identifiquen per ID
  privat: només després de contrastar els manifests existents es decideix
  el pla que els cobreix; no modificar els plans segellats.
- Cada tick té pressupost entre famílies, més l'obertura i observació
  d'estructura i les consultes d'una família. MySQL manté els timeouts del
  lector original. No és una instantània única entre servidors/ticks;
  als canvis concurrents els cal un nou run de contrast. No dona GO,
  ni declara complet l'arxiu, ni verifica per si sol tota la cadena fiscal,
  hash de claims WEB, repartiment de fons, fluxos de devolució pendents,
  titularitat nativa, catàleg, seqüències o acceptació funcional de checkout.
  Operacions obertes no identificables per IDPAG requereixen el propietari
  natiu. No promou cap família a apta per operar automàticament.

Informes: `private/migration-priority-data/<run>/report.json` resum del
panell; `families/<IDPAG>.json` només privat (0600), amb claus tècniques,
IDs d'originals i codis. No compartir aquestes pàgines en públic. Si
IN_PROGRESS, el cron reprèn el cursor; si FINISHED, no repetir el run.
Per a canvis de pins/codi/config, cal un run nou. El resum no és un permís;
els plans documentals i escriptors econòmics conserven les seves portes.


## Recuperació de PDO_1146 (01/01/2027) — taula opcional no desplegada

El run `priority-prod-20270101-01` ha retornat ERROR/PDO_1146 abans de la primera família (zero escriptures; no_key GESTIO 8, WEB 8). El cens real anterior de PROD observa `historical_pending_issue` absent, amb 63.277 claims originals coincidents i 1.397 originals sense claim/evidència de pendent observable. En l'etapa A aquesta taula és opcional: no forçar DDL, no requerir els plans B. Es reutilitza el contrast de cobertura existent. Amb metadata absent/incompatible, no s'executa el SELECT opcional; els originals sense claim queden com a `NO_FISCAL_CLAIM_PENDING_UNOBSERVABLE` i revisió documental, `pending_originals=null` en la família, no zero. El resum inclou `pending_issue_observation` (OBSERVABLE, NOT_PRESENT, STRUCTURE_REVIEW; UNKNOWN si no s'ha pogut observar). Un resultat no observable manté assessment REVIEW_REQUIRED si el cens finalitza. Els claims exactes es contrasten normalment; una incidència SQL amb taula observada no se silencia i el report ERROR ara exposa `diagnostic_stage` fix, sense SQL, valors, DSN ni excepcions brutes. El monitor manté NO_GO i apply_authorized=false.

FTP de la correcció: aturar el cron mestre i qualsevol propietari; comprovar que la cua està PAUSED/REVIEW, no RUNNING/UNCERTAIN/QUEUED. Copiar únicament `migration-priority/{priority.php,cron.php}` des de `sif/private/`. El fingerprint canvia: preservar el directori `priority-prod-20270101-01`, sense tocar checkpoint ni report. En el `priority.local.php` existent (0600) canviar només run a `priority-prod-20270101-02` si és lliure; conservar entorn, CA i pressupostos. Encarregar al mateix panell `PREPARAR priority-check priority-prod-20270101-02`; activar únicament cron mestre quan QUEUED. No repetir cap pla ni tornar a obrir l'anterior; és un nou **cens de lectura**, no una migració. Un intent amb fingerprint antic falla sense reescriure l'informe anterior. Si es torna a veure ERROR, pausar i llegir `code` i `diagnostic_stage` del nou report. Validació física pendent.
