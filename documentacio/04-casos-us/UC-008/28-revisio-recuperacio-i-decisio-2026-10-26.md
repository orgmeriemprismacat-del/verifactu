# UC-008 · Límit de recuperació confirmat amb MySQL i proposta concreta

Continuació del 26/10/2026, després de la prova HTTP local de #1336.
#1336 continua OPEN/DRAFT a `94a2ac17ab1e1c4eea7a21cefcdf62e2a54436f8`;
#1176 continua OPEN/DRAFT a `b800b8a87c509746fe318acf0a0afb2cfc44588c`.

## Resultat nou, sense introduir el prototip al runtime

S'ha executat el `IncidentOperationRecovery` exacte de #1176 (blob
`fdf6d52fd28617f0f111f24333b599469b7fa634`) contra el journal real creat pel
nucli actual de #1336. PHP 8.4, MySQL 8.4.13, `sif_test_uc008_recovery`,
dades sintètiques: **7 PASS / 0 FAIL**.

- Identitat exacta (actor/clau/acció/correlació) identifica una acció registrada.
- Un altre actor no la confirma; un lector sense rol gestor rep 403.
- Journal absent retorna REVIEW_REQUIRED i retry_authorized=false.
- Un candidat de col·lació equivalent amb bytes diferents no és un rebut vàlid.
- No es retornen claus/hashes i les lectures no afegeixen accions al journal.

També s'ha verificat explícitament el límit: afegir un digest declarat d'un
payload diferent a aquesta petició no canvia RECORDED, perquè el contracte
actual del lector no rep ni verifica el contingut. **No és un defecte nou ni
una prova d'explotació**: és un rebut d'identitat. El mode durable de #1176
ja manté REVIEW_REQUIRED per a reserves actives i no s'ha activat. Aquest
rebut sol no pot desbloquejar una ordre preparada de contingut no acreditat.

## Reproducció

Runner versionat `sif/tests/run-uc008-recovery-identity-mysql.php`, CLI explícit,
restringit a BD `sif_test_uc008_recovery*` i font prototip amb hash Git comprovat:

```sh
php sif/tests/run-uc008-recovery-identity-mysql.php /ruta/IncidentOperationRecovery.php
```

La font es pot extreure del commit #1176 indicat; no és una dependència operativa
oculta del SIF ni es carrega a producció. El runner usa TestDatabase i lock de
suite; no hi ha taula de preparació, flags o DDL del ledger. La BD sintètica
es retira en acabar; només es conserven evidències agregades.

## Punt que necessita decisió expressa

La font de #1176 exigeix «PENDENT DE DECISIÓ. NO APROVADA. NO ACTIVAR».
S'ha preparat una proposta concreta per decidir com continuar:
[DEC-UC008-RECOVERY-BINDING-2026-10-26](../../../00-control/01-governanca/DEC-UC008-RECOVERY-BINDING-PROPOSADA-2026-10-26.md).

Recomana conservar només identitat/digest al servidor, acreditar contingut i
journal dins la mateixa transacció i mantenir revisió obligatòria quan no hi ha
prova, sense reintents automàtics. Inclou OPEN, compatibilitat legacy, cancel·lació
acotada de preparacions mai reclamades i proves de caigudes/concurrència.
Aprovar-la serviria per desenvolupar/provar localment, sense activar ni desplegar.

No s'ha deduït cap aprovació de «continua». El binding/transacció conjunta,
retenció productiva i activació no estan resolts per les proves d'identitat.
CI i hosting continuen com als dossiers 26/27; no hi ha merge o desplegament.
