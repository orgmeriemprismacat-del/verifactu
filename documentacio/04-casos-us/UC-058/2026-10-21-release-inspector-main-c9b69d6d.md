# UC-058 · Inspector privat PAY: manifest additiu resolt a la candidata

**Tall:** 21/10/2026. Base `main@c9b69d6da6f746131402725da030fc81cc83a681`. Propietari funcional: [PR #1020](https://github.com/orgmeriemprismacat-del/verifactu/pull/1020). Branca de conciliació: `reconcile/uc058-inspector-mainc9b69-20261021`. Cap merge, FTP, DDL, flag o desplegament.

## Incompliment de release resolt en codi de branca

L'inspector `NotificationOutboxStatusInspector` i la CLI `inspect-notification-outbox.php` de #1020 estaven implementats, però no declarats al manifest `sif/config/pay-domain-deployment.json` del PAY. El manifest canònic de main (blob `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`) conté **964 rutes SIF úniques, 0/2 rutes de l'inspector**.

Aquesta candidata parteix literalment del manifest vigent, conserva totes 964 entrades **en el mateix ordre** i totes les propietats de configuració, i incorpora només:
- `scripts/inspect-notification-outbox.php`
- `src/Service/NotificationOutboxStatusInspector.php`

**Resultat a la candidata:** 966 rutes SIF, 966 úniques, 2/2 rutes de l'inspector exactament una vegada cadascuna. `public/` es manté inalterat: el CLI s'executa des de `scripts/` privat i el servei sota `src/`, fora del DocumentRoot. No s'ha creat cap fitxer executable competidor i no s'ha tocat `original/` o `codi-drive/`.

El manifest està compartit amb altres PR obertes: #976, #1099 i #1115. S'han contrastat els manifests d'aquests tres fronts, i cap no contenia les dues rutes de l'inspector. Per tant, l'addició de #1020 és **nova, no duplicada**. Cal encara una reconciliació additiva final amb les modificacions concurrents del front que integri el manifest a `main`, perquè una PR sobre main nou pot avançar després d'aquest tall.

## Seguretat i semantics del lector

- Dos `SELECT` parametritzats sobre `notification_outbox` i els últims cinc `notification_delivery_attempt`; no `UPDATE`, `claim`, SMTP ni reenqueue.
- UUID CLI únic, sense via HTTP ni dades personals o secret d'enviament al JSON. Estat `SENT` significa **acceptació del canal**, no recepció del destinatari; `SENDING` continua ambigu, sense reintent automàtic.
- `consistent_snapshot=false`: consulta observacional no atòmica amb els escriptors concurrents. Els codis d'error es redueixen a tokens admissibles, no es mostren detalls del proveïdor.

## Evidència i passos pendents

**PASS estructural (JS/V8 sobre els blobs exactes de GitHub):** 17 comprovacions del contingut del manifest, unicitat, paritat completa de les 964 rutes anteriors, només 2 addicions, propietats JSON intactes, accés CLI privat i lectura PDO sense escriptures. **Aquesta no és una prova nativa del builder, PHP ni Node.**

**NO EXECUTAT per ajornament:** `node sif/tests/run-uc058-inspector-release-manifest-no-db.cjs`, `php -l`, `php sif/tests/run-uc058-status-inspector-pure.php`, builder PAY estricte, layout/permís del servidor, MySQL, concurrència i E2E. A main el gate continua 0/2 fins a una integració autoritzada.

**Issue #1165:** el bloqueig de codi de manifest es resol **en la PR #1020**, però l'issue no acredita release real fins a integrar i verificar el paquet en un checkout i hosting autoritzats. Evitar tancar-lo com si s'hagués fet FTP o smoke test.

**Estat:** inspector i packaging de codi completats dins de #1020. **OPEN/DRAFT / NO-GO d'entorn i merge.**
