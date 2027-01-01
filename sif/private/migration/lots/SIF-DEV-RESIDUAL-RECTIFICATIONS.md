# Sisè pla · 10 rectificatives residuals

[Decisió de Meriem](../../../../00-control/01-governanca/DEC-MIG-SIF-RECTIFICATIVES-RESIDUALS-2026-12-31-01.md).
L'informe del quart lector (31/12/2026) conté 10 `REMAINDER_RECTIFICATION_PARENT_NOT_IN_PRIOR_PLAN`, i 10 ponts `SUPPLEMENT_SOURCE_DRIFT_OR_MISSING_INVOICE`. El sisè lector recupera exclusivament aquests 10 IDs originals de les pàgines segellades del quart; només pot incloure el pont del mateix ID si era un dels ponts bloquejats. No torna a censar SIF complet. No es pressuposa que les 10 siguin correctes.

Es verifica la cadena de cinc manifests i els seus índexs de claus/empremtes, la no-superposició, les connexions DEV i GESTIO en transacció READ ONLY, la cobertura històrica única i la mateixa llista de factures originals. Un original també pot haver estat seleccionat directament des de GESTIO al primer pla: s'acredita per entrada real del manifest coordinat, empremta exacta del seu índex i binding amb el primer compilador. No és prova de commit PROD. No es crea una factura original absent de tots cinc plans ni es canvia la relació original. Si falta o difereix, queda en revisió amb l'ID i motiu privats a la pàgina corresponent. No es generen PDFs, pagaments, registres AEAT ni s'executen lots.

## FTP PAY DEV

Després del cinquè **lector** FINISHED, copiar el nou PHP, amb prefix GitHub `sif/` substituït per `htdocs/`:
- `private/migration/lots/sif-dev-residual-rectifications-cron.php`.

El cinquè compilador/coordinador poden continuar amb els PHP existents. No substituir els PHP comuns fins que hagin acabat. No eliminar ni editar manifests, estats o fitxers dels plans anteriors.

A `htdocs/private/migration/lots/analysis.local.php` afegir dins l'array privat:
```php
'sif_residual_rectifications_run' => 'sif-registres-20261231-01-rectificatives-v1',
```
Conservar els cinc noms de run (`sif_relations_source_run`, `sif_relations_run`, `sif_remainder_run`, `sif_structured_run`, `sif_historical_links_run`), la configuració, snapshot i baseline del primer pla. Executar directament, per cron CLI privat sense arguments, `htdocs/private/migration/lots/sif-dev-residual-rectifications-cron.php` fins `FINISHED`; després aturar aquest cron. Informe privat: `htdocs/private/migration-data/sif-dev-residual-rectifications/report.json`. Ha de mostrar 10/10 targets, `selected_kind.INVOICE` i `BRIDGE`, i els possibles motius de revisió. No copiar pàgines amb dades personals al xat; només informe agregat. Si no hi ha candidats, no compilar. Si queden pendents, revisar abans de donar el sisè pla per complet.

## Compilació i coordinació (només després que el cinquè acabi)

Actualitzar els dos PHP comuns a PAY DEV:
- `private/migration/lots/sif-dev-transfer-compile.php`
- `private/migration/lots/document-coordinate-cron.php`

Conservar les quatre empremtes de coordinació anteriors. Afegir:
```php
'document_coordination_historical_baseline' => '<SHA del camp plan del status.json del cinquè coordinador>',
```
Canviar `sif_transfer_run` a `sif-registres-20261231-01-rectificatives-v1`. No usar l'empremta del lector en lloc de la del pla coordinat. Executar el compilador fins FINISHED, aturar-lo, després el coordinador fins FINISHED, aturar-lo. Si el cinquè lector FINISHED té zero candidats, no el compilar ni fabricar un pla: ometre document_coordination_historical_baseline (no posar el SHA del lector en aquest camp). El coordinador acredita el manifest segellat del cinquè, la cadena anterior, el report i tots els fitxers/index de pàgina sense seleccions; si hi ha qualsevol candidat o discrepància, bloqueja. Quan el cinquè té candidats, sí que exigeix el SHA del seu pla coordinat. El sisè pla registra supplement_historical_empty_manifest només en el cas buit i manté el conjunt disjunt dels quatre plans coordinats. Resultats:
- `private/migration-data/sif-dev-transfer/sif-registres-20261231-01-rectificatives-v1/compile-status.json`.
- `private/migration-data/document-coordination/supplements/sif-registres-20261231-01-rectificatives-v1/status.json`.
- `private/migration-data/document-coordination/supplements/sif-registres-20261231-01-rectificatives-v1/ftp-files.json`.

## PROD

No copiar crons lectors de DEV; el motor INITIAL_DOCUMENTS i les dependències del cinquè pla ja desplegades no es modifiquen per aquesta intervenció. Després de la conciliació dels cinc plans anteriors, copiar només els fitxers privats assenyalats al nou ftp-files.json des de DEV. Mantindre el snapshot acreditat, executar un run diferent amb els manifests en ordre, preflight, autorització temporal pròpia i conciliació. Cap flag ni autorització es concedeix en aquesta PR. NO GO fins controls de producció.

Validació local PHP 8.3 WASM: quatre PHP amb parse correcte; 23 comprovacions de contracte pur (sense BD). MySQL i hosting no executats.

## Diagnòstic si el cinquè cron no crea cap informe

El llançador del sisè lector, abans de carregar les dependències, publica `htdocs/private/migration-data/sif-dev-residual-rectifications/fifth-reader-preflight.json`. Observa els fitxers desplegats (presència, bytes, sintaxi i coincidència amb les empremtes Git al moment de la correcció), directoris privats, permisos, locks, reports i manifest. No llegeix la configuració, reports ni dades personals; no entra a BD i no altera l'execució del cinquè pla. Les empremtes són exclusivament diagnòstiques: una discrepància també pot indicar una versió més recent o conversió FTP. Si el probe es crea però no hi ha boot.lock, boot-report, report o checkpoint del cinquè, verificar l'ordre i ruta del cron al hosting. PHP 8.3 WASM: parse i 10 comprovacions de metadata en un directori aïllat, sense connexió BD.

## Cas real del cinquè lector buit · 31/12/2026

El report aportat per Meriem mostra FINISHED, 99/99 pàgines, 724 TRANSFER_LINK_EXTRA, cap CANDIDATE_REVIEW ni PENDING_ISSUE, manifest `d5a02029ce7940c79703d91d41eaf3939732473e31f8a56bc98ea0e5993e0a74`. No són 724 registres transferibles: queden en revisió. No compilar aquest cinquè run buit; executar el sisè lector existent. Quan tingui candidats, desplegar a DEV el compilador actual i el coordinador corregit, conservar els quatre SHA coordinats previs i ometre el baseline del cinquè. El manifest buit continua vinculat per la seva empremta; si canvia o apareixen candidats, la prova no passa. No canvien plans anteriors ni el motor PROD. Prova local: parse PHP 8.3 WASM, 10 contractes del manifest buit PASS. Hosting i casos reals pendents.

## Recuperació focalitzada d'originals (01/01/2027)

**Instruccions de configuració v3/v4 obsoletes:** utilitzeu exclusivament la configuració aïllada v5 descrita al final d'aquest document.

Les deu pàgines segellades del v2 i les consultes GESTIO/SIF DEV aportades acrediten que les deu originals són F1 HISTORICAL/NO_VERIFACTU/MIGRACIO, amb número i import coincidents. Parelles (rectificativa/original): 51664/51408, 52829/52669, 53145/52983, 53146/52993, 53239/52670, 55479/55099, 60999/59783, 62230/62067, 62632/62455, 64397/63610. 62067 té generada NULL; només registre històric, no emissió ni PDF.

Nou run independent `sif-registres-20261231-01-rectificatives-originals-v3`. El cron nou revalida el manifest i pàgines/índexs v2 buits, els cinc manifests previs, el graf original actual, l'original F1 i el digest exacte que hi referencia la rectificativa. Només s'afegeix una parella quan tots dos documents són candidats canònics, excloent originals/ponts ja seleccionats. La F1 queda en fase 0, la rectificativa en fase 1 i els ponts en fase 2 del compilador/coordinador actual; la comprovació de l'original en PROD i la conciliació es mantenen. No s'inventen dades ni s'emet factura. Si algun original o rectificativa és incompatible, el report i les pàgines privades conserven el motiu; no es liberalitzen les comprovacions.

FTP PAY-DEV: els tres PHP canònics han d'estar al dia (`lots/sif-dev-transfer.php`, `lots/document-plan.php`, `produccio/jobs.php`), comprovació de capacitat abans de llegir BD. Pujar `lots/sif-dev-residual-rectifications-cron.php` i el nou `lots/sif-dev-residual-originals-transfer-cron.php`. Aturar els dos lectors anteriors. Conservar `sif_historical_links_run = sif-registres-20261231-01-vincles-v2`; posar `sif_residual_rectifications_run = sif-registres-20261231-01-rectificatives-originals-v3`. Executar només el nou cron, sense arguments, fins FINISHED. Informe: `/private/migration-data/sif-dev-residual-originals-transfer/report.json`. Si hi ha candidats, després canviar `sif_transfer_run` al nou run i compilar/coordinador actual amb baseline cinquè buit quan correspongui. No modificar cap manifest v1/v2 ni desplegar aquests lectors a PROD. Parse PHP 8.3 WASM, 11 contractes (inclosa verificació dels deu page JSON aportats i empremtes) PASS; hosting/MySQL pendents. NO GO.

### Col·lisió del nom v3 · 01/01/2027 (històric, no executar)

El report aportat del lector recovery es va aturar amb SUPPLEMENT_RESUME perquè v3 ja contenia un estat segellat de 10 revisions prior-only (manifest fd62b9a15f8413e28b77e2902b233115ace91cdeb6479ac438c9a2a6945c8b56). No esborrem ni modifiquem v3. Aturar **els dos** crons residuals abans de desplegar l'actualitzat `sif-dev-residual-rectifications-cron.php`. Configurar `sif_residual_rectifications_run = sif-registres-20261231-01-rectificatives-originals-v4`, mantenir vincles-v2, i executar només `sif-dev-residual-originals-transfer-cron.php`. Els noms rectificatives-originals-v3...v99 queden reservats a l'entrada recovery; el lector antic falla abans d'obrir el run. Un binding ja existent diferent retorna RECOVERY_RUN_ALREADY_BOUND sense tocar res. PHP WASM parse i 18 contractes locals PASS. Cap canvi de plans o motor PROD ni flags.


### Configuració aïllada v5 · 01/01/2027 (instruccions vigents)

El report de les 05:47 UTC del v4 és `SIF_DEV_RESIDUAL_RECTIFICATIONS_V1`, amb 10 PARENT_NOT_IN_FIVE_PLANS i zero escriptures. El lector ordinari va ocupar v4; conservar v3/v4 segellats. Els fitxers desplegats poden diferir d'empremta per CRLF; comparar contingut i capacitats, no només mida.

Aturar ambdós crons residuals, sobreescriure a PAY-DEV `lots/sif-dev-residual-rectifications-cron.php` i comprovar que contingui `sif_residual_originals_run`; mantenir el wrapper `lots/sif-dev-residual-originals-transfer-cron.php` actual. Al fitxer privat `lots/analysis.local.php`:

```php
'sif_historical_links_run' => 'sif-registres-20261231-01-vincles-v2',
'sif_residual_rectifications_run' => 'sif-registres-20261231-01-rectificatives-v2',
'sif_residual_originals_run' => 'sif-registres-20261231-01-rectificatives-originals-v5',
```

No canviar `sif_transfer_run` encara. Executar exclusivament `sif-dev-residual-originals-transfer-cron.php` sense arguments fins FINISHED. L'informe correcte és `/private/migration-data/sif-dev-residual-originals-transfer/report.json`, format `SIF_DEV_RESIDUAL_ORIGINAL_RECOVERY_V1`. No és el report de `sif-dev-residual-rectifications` ni el seu fifth-reader-preflight. El recuperador exigeix la seva pròpia clau; mai no hereta l'ordinària. Un lector ordinari anterior no pot obtenir el v5 de la configuració anterior.

Abans de coordinar, actualitzar també `lots/document-coordinate-cron.php`, que reconeix les dues claus. Només seleccionar v5 a `sif_transfer_run` després de validar els candidats. PHP 8.3 WASM: parse dels dos lectors i coordinador; 24 comprovacions de contracte (incloses les pàgines segellades i l'aïllament de configuració) PASS. Sense MySQL ni hosting. Cap escriptura de BD, modificació de plans previs, canvi al motor PROD o flag. NO GO fins validar la sortida real.


### Cinquè pla definitiu no buit · font del sisè lector (01/01/2027)

[DEC-MIG-SIF-RECTIFICATIVES-SOURCE-2027-01-01-01](../../../../00-control/01-governanca/registre-decisions.md). Quan el cinquè lector incorpora PENDING_ISSUE, el seu nou manifest no és compatible amb la prova prior-only segellada v2. Conservar v2/v3/v4 i tots els plans previs. Amb el cinquè run definitiu (p. ex. `sif-registres-20261231-01-vincles-v3`) FINISHED, executar un **nou** prior-only: `sif_residual_rectifications_run = sif-registres-20261231-01-rectificatives-prior-v3`, cron `sif-dev-residual-rectifications-cron.php`; aturar-lo en FINISHED. Només si acredita les deu revisions PARENT_NOT_IN_FIVE_PLANS i zero candidats, configurar:

```php
'sif_residual_rectifications_run' => 'sif-registres-20261231-01-rectificatives-prior-v3',
'sif_residual_originals_run' => 'sif-registres-20261231-01-rectificatives-originals-v6',
'sif_residual_recovery_source_run' => 'sif-registres-20261231-01-rectificatives-prior-v3',
```

Executar només `sif-dev-residual-originals-transfer-cron.php`. Amb #3134 la clau del recovery és independent: no posar mai el run originals a `sif_residual_rectifications_run`. El valor opcional és un run prior-only de la mateixa família; per defecte es conserva -rectificatives-v2. No es permet ruta, el run actual, un recovery o un dels cinc runs previs. Es mantenen exactes el manifest, els cinc SHA/noms, el baseline, els deu parells, pàgines, índexs buits i el nou binding. Si hi ha candidats al prior-only o altres motius, aturar i revisar; no forçar recovery. Compilar/coordinador només amb el cinquè SHA coordinat no buit. No recompilar ni alterar els plans anteriors. No s'autoritza cap execució PROD.
