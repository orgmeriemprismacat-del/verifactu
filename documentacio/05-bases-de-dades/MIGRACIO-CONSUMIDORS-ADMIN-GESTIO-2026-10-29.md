# Consumidors administratius d'Intranet després de separar WEB i GESTIO

Implementació acotada de #1410 segons
[EXEC-MIGRACIO-RECUPERACIO-CANONICA-ACOTADA-2026-10-29-15](../../00-control/01-governanca/EXEC-MIGRACIO-RECUPERACIO-CANONICA-ACOTADA-2026-10-29-15.md).
Reutilitza la propietat ja aprovada al
[contracte de separació, apartats1/2](PROPOSTA-SEPARACIO-WEB-GESTIO-SIF-2026-10-11.md):
`aobservacions` i `mailing_trobades` són administració GESTIO. Els estats i
recomptes d'aquell contracte són històrics; no certifiquen una migració feta.

## Buit corregit

Els mètodes d'`Intranet.php` encara executaven aquests dos models amb
`LegacyConnexioWeb`. Després de copiar les taules a GESTIO, això podia cercar o
escriure al domini equivocat. La correcció anterior del guard UC001/007 només
tractava factures/matrícules i no resolia aquests consumidors administratius.

| Mètode existent | Operació GESTIO | Lectura WEB conservada |
| --- | --- | --- |
| `mostrarObservacionsGenerals_resultatCerca` | Observacions visibles per DNI | Cap |
| `afegirObservacioGeneral_resultatCerca` | Alta d'una observació | Cap |
| `amagarObservacioGeneral_resultatCerca` | `VISIBLE=0` per ID | Cap |
| `__mostrarPage_WEB_Trobades_TaulaAvis` | Recompte de destinataris pendents, cohort actual i anterior | Catàleg/dates/títols de trobades |
| `avisInscritsTrobada` | Lectura de destinataris i actualització d'ENVIAT en connexions independents | Detall/títol/URL de la trobada |

Les cinc instruccions s'han traslladat del mapa WEB a un únic catàleg de
[`AdministrativeGestioConnection`](../../intranet/AdministrativeGestioConnection.php).
La classe només exposa `prepareOperation` amb els cinc noms originals, sense
entrada SQL arbitrària. Conserva columnes, paràmetres, filtres, agrupació i
dates de les instruccions existents. `CURRENT_DATE` i `CURRENT_TIME` no s'han
reescrit: la prova MySQL8.0.40 acredita que `CURRENT_TIME` genera un DATETIME
actual vàlid amb el mode estricte de la connexió assajada.

Els mètodes mantenen l'API pública i el comportament de les files. Ara tanquen
les connexions amb `try/finally`, inclosa una fallada després d'obrir WEB però
abans de preparar GESTIO. Els destinataris i l'estat d'enviament usen dues
connexions administratives, conservant l'aïllament entre el resultat llegit i
l'UPDATE de la mateixa iteració.

`ConnexioGestio` i `InvoiceReadDatabaseConnection` continuen sent els lectors
històrics SELECT-only; no s'han convertit en writers. `LegacyConnexioWeb`,
les consultes fiscals i el codi de `original/`/`codi-drive/` no es modifiquen.
La classe alternativa `IntranetProva` tampoc s'ha promocionat o reescrit en
aquest lot; el contracte assajat són els cinc mètodes de la classe `Intranet`.

## Configuració separada, sense fallback

Plantilla sense secrets:
[`gestio-administrative.env.example`](../../intranet/config/gestio-administrative.env.example).

- DEV exigeix `SIF_ENV=development`, `GESTIO_ADMIN_DB_NAME=gestio_dev` i
  host/usuari/contrasenya explícits del prefix `GESTIO_ADMIN_DB_*`.
- El compte administratiu ha de ser diferent dels comptes WEB, SIF i històric
  configurats. La configuració no es recupera dels fitxers legacy WEB.
- TEST només admet noms `migration_lab_*` i host local. El socket absolut
  opcional és exclusiu d'aquest entorn; no està admès a DEV.
- PRE/PROD i una configuració absent o divergent es rebutgen amb503 abans
  d'executar cap instrucció administrativa. No s'ha preparat un canal productiu.

Les credencials i permisos efectius es preparen fora de Git. Els privilegis
necessaris estan limitats als camps de les cinc instruccions:
SELECT/INSERT i UPDATE(VISIBLE) d'`aobservacions`, i SELECT/UPDATE(ENVIAT)
de `mailing_trobades`. No es crea cap compte ni s'executa GRANT/REVOKE.
La classe verifica també el nom real de la BD després de connectar.
La comparació de comptes només cobreix els usuaris exposats per les variables
de configuració: no inspecciona les credencials del fitxer privat legacy WEB.
La separació efectiva del compte i els seus grants continua sent una comprovació
de provisionament, no un resultat acreditat per aquesta configuració.

No s'ha afegit una autorització d'actor, destinatari, enviament o consentiment.
Aquestes regles continuen a les entrades del canal que criden els mètodes.
No s'activa SMTP, no s'afegeix una cua i no es reprodueix cap enviament històric
durant la migració. El mètode d'avís conserva el seu ús de Mail; les proves el
substitueixen explícitament per un doble en memòria, sense implementació de xarxa.

## Proves executades i abast

- [Configuració i catàleg sense BD](../../intranet/tests/test-gestio-admin-configuration-no-db.php):
  65 comprovacions correctes de DEV/TEST, noms/destins prohibits, compte separat,
  absència de fallback, catàleg de cinc operacions i neteja sense connexió.
- [Mètodes reals amb dobles](../../intranet/tests/test-gestio-admin-routing-no-db.php):
  110 comprovacions correctes de routing WEB/GESTIO, paràmetres conservats,
  dos cohorts de trobades, neteja després d'errors i cap Mail davant una
  configuració administrativa absent. Cap BD o SMTP.
- [Assaig MySQL natiu](../../intranet/tests/test-gestio-admin-routing-mysql.php):
  15 comprovacions correctes amb PHP8.4/MySQL8.0.40, container sense xarxa i
  dos esquemes nous `migration_lab_*`. Executa les cinc operacions, inclosos
  els tres mètodes d'observacions reals d'Intranet. La mateixa identitat amb
  contingut diferent a l'esquema WEB sentinella es conserva intacta.
  La fila administrativa preexistent i la data històrica d'enviament es
  conserven; l'alta/ocultació i el nou estat d'enviament sintètics són correctes.

El rebut natiu r2 fixa els SHA del connector, `Intranet.php` i el test abans i
després. Registra el mode real, inclosos `STRICT_TRANS_TABLES`,
`NO_ZERO_IN_DATE`, `NO_ZERO_DATE` i `ONLY_FULL_GROUP_BY`. La passada r1 de11
comprovacions era correcta però no registrava aquest mode; es conserva separada,
sense atribuir-li la verificació addicional de r2.

Logs i rebut agregat privats: `continuation15-admin-routing-pure-r2.log` i
`continuation15-admin-routing-native-r2.{log,json}`. Les proves només usen
valors sintètics; no han carregat dumps personals o cridat serveis SIF.
Es conserven els esquemes locals, sense DROP/TRUNCATE, grants o ledger manual.

Això acredita els consumidors acotats i les seves consultes. No acredita
credencials, permisos, autoritzacions, validesa de destinataris o enviaments al
hosting, ni completa la recuperació SIF o la conciliació global de les dades.
Cap SQL a les quatre BD DEV o producció, activació, desplegament o merge.
