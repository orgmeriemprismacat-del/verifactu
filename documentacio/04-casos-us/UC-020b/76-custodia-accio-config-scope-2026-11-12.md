# UC020b / UC116 · La configuració sobreescrivia l’acció de pujada

**Data:** 12/11/2026. **Base revisada:** `main@7f04499ca111e4c7aa64cf507727a54f02a599f6`.
**Abast:** correcció tècnica del contracte existent de pujada documental.
No introdueix una política nova ni amplia l’autorització del canal WEB.

## Incidència i causa

Meriem aporta una prova de matrícula amb descompte documental, POST WEB
`/ajax/uc020b-submeter-justificant.php`, HTTP 503. Els dos registres privats
del 12/11 a les 11:52:05 (Europe/Madrid), sense IP ni dades personals, són:

```text
WEB: UC020B_EVIDENCE_FAILURE ref=6bdfe4a56acafb6c phase=UC116_CUSTODY reason=UC116_INTERNAL_REQUEST_REJECTED http=503
PAY: UC116_CUSTODY_FAILURE ref=6350268a8ca466e1 phase=EVIDENCE_PREVIEW reason=AUTHORIZATION_REJECTED http=403
```

WEB envia `action=submit`, però PAY executa `preview`. La causa es reprodueix
amb els bytes del codi de main: `manage.php` assigna `$action` de la petició
i després inclou `config/discount-evidence.php` amb `require`. El fitxer inclòs
executa `foreach ($roles as $action => $list)` en el mateix àmbit del consumidor.
El valor `submit` queda substituït per l’última clau de permisos, per exemple
`SUBMIT_EVIDENCE`. Cap branca `submit`, `download` o `resolve` coincideix i
l’endpoint entra al `else` de previsualització.

El canal WEB de pujada no té `READ_EVIDENCE`. La previsualització retorna 403;
`Uc116SifDocumentClient` converteix la resposta rebutjada en el 503 observat a WEB.
La prova reprodueix aquesta cadena sense canviar permisos. En aquest camí
erroni no s’arriba al servei de pujada; l’estat de qualsevol intent anterior
continua requerint conciliació, perquè no s’han inspeccionat dades del hosting.

## Procedència

| Font | Ordre de càrrega i efecte |
| --- | --- |
| [#1656, cap `846a2cb6338bfe08d7ae16023791d26521a989fc`](https://github.com/orgmeriemprismacat-del/verifactu/blob/846a2cb6338bfe08d7ae16023791d26521a989fc/sif/public/api/discount-evidence/manage.php) | La política es carregava abans d’assignar l’acció de la petició; l’assignació posterior corregia incidentalment la col·lisió. |
| [#1673, cap `817e2a2fd7e1147a9405e8800198931ff8d1611b`](https://github.com/orgmeriemprismacat-del/verifactu/blob/817e2a2fd7e1147a9405e8800198931ff8d1611b/sif/public/api/discount-evidence/manage.php) | La comprovació independent d’Intranet necessita l’acció abans de carregar la política. Aquest ordre fa efectiva la col·lisió latent. |
| Main revisat | `manage.php` blob `f87d0ac949a4a397d10efbaf8a06a6867b6dcfdc`; configuració anterior blob `77dc1d9d53d826139739fabedd2afef1bfbf9b73`. |

## Correcció

`sif/config/discount-evidence.php` construeix i retorna la política dins d’una
funció anònima estàtica. L’única entrada del consumidor és l’objecte opcional
`$intranetDiscountAuthorization`, ja verificat independentment. Les variables
locals `$roles`, `$action`, `$list` i `$role` no poden alterar l’àmbit de l’endpoint,
tampoc quan la validació de configuració llança una excepció.

Es conserven exactament el contingut de la política, la validació JSON, el mapa
de rols, l’autorització per expedient, la custòdia, MIME/mida, retenció i purga.
La correcció també preserva l’encaminament de `download` i `resolve`.
S’ha descartat afegir `READ_EVIDENCE` a WEB: no repararia l’ordre de pujada
i contradiria la separació aprovada entre aportar i consultar justificants.

**Contracte vigent:** [DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01](../../../00-control/01-governanca/DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01.md),
especialment el grant temporal exclusiu `SUBMIT_EVIDENCE`. L’ACL d’Intranet
introduïda a #1673 es manté. Aquesta correcció no requereix una nova decisió
funcional ni fiscal; és continuació tècnica del comportament ja acordat.

## Proves executades

Runtime local: PHP 8.4.27 natiu. Fonts reals, dades sintètiques, sense dades
personals ni credencials del hosting.

| Prova | Configuració anterior | Configuració corregida |
| --- | --- | --- |
| `php sif/tests/uc116-config-scope-test.php` | FAIL: `request action submit became SUBMIT_EVIDENCE` | 63 comprovacions PASS |
| `php sif/tests/uc116-manage-action-dispatch-test.php [configuracio-anterior.php]` | 4 PASS / 8 FAIL; WEB `submit` executa `preview` i retorna 403 | 12 PASS / 0 FAIL sense argument de baseline |
| `php sif/tests/discount-section-intranet-acl-test.php` | 47 PASS / 0 FAIL | 47 PASS / 0 FAIL |

La prova HTTP executa el `manage.php` real i la configuració real en un servidor
PHP temporal exclusivament a loopback. Autenticació, BD i serveis de custòdia són
fronteres sintètiques: acredita l’encaminament, no HMAC/MySQL/custòdia real.
Comprova dos ordres de política; pujada autoritzada; pujada denegada al control
`SUBMIT_EVIDENCE`; previsualització WEB encara denegada; i les tres accions del
personal amb els seus permisos. També comprova bytes/permisos del temporal i
la seva neteja. El test pur cobreix configuració invàlida i preservació de
variables; el test ACL existent acredita el pas de l’objecte verificat d’Intranet.

Els quatre PHP nous/modificats de runtime i proves passen `php -l`.
El workflow `.github/workflows/uc116-config-dispatch.yml` registra les tres
regressions. La seva execució a GitHub Actions no es declara acreditada pels
resultats locals.

## Aplicació a PAY-DEV i acceptació pendent

L’únic fitxer de runtime modificat és:

| Origen Git | Destí PAY-DEV |
| --- | --- |
| `sif/config/discount-evidence.php` | `htdocs/config/discount-evidence.php` |

El fitxer manté els valors privats a l’entorn: no conté ni substitueix secrets.
El desplegament és separat, amb contrast i còpia del fitxer actual abans de
promocionar el revisat. Tests, fixtures, documentació i workflow no es pugen
al DocumentRoot. El manifest PAY ja inclou aquest camí; no s’alteren empremtes
d’evidències històriques ni es requereix DDL o canvi de permisos.

Després de la promoció autoritzada: conciliar l’estat de la matrícula existent
i reprendre amb la mateixa capacitat original mentre continuï vigent. No crear
una matrícula nova per esquivar l’incident. Si el token/rebut o el grant ja ha
caducat o ha estat revocat, cal el flux autoritzat de recuperació existent.
Confirmar `STORAGE_STATUS=READY` i hash coincident abans de donar el justificant
per rebut; la confirmació/correu posterior i la revisió de Secretaria es
verifiquen separadament. Un altre error requerirà el nou registre privat real.

## Autorització de fusió

Meriem indica expressament «integra-ho amb el main» el 12/11/2026 després de
la presentació de la correcció i les proves. La decisió
`DEC-UC116-INTEGRACIO-MAIN-2026-11-12-01`, al registre canònic, autoritza integrar
la [PR #1718](https://github.com/orgmeriemprismacat-del/verifactu/pull/1718).
L’execució i el SHA efectius de fusió es consignen a aquesta PR. Aquesta
autorització no amplia l’abast a FTP, DDL, flags, permisos o desplegament.

**Estat a l’autorització de fusió:** DOCUMENTAT, IMPLEMENTAT i PROVAT localment
en l’abast anterior; NO DESPLEGAT ni verificat al hosting. La validació real
continua pendent. Cap canvi a dades, permisos, flags, correus o pagaments
de l’entorn.
