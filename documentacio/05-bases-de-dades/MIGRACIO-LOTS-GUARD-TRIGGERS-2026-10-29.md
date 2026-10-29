# Còpia no fiscal: visibilitat de triggers i bloqueig de metadades

Decisió vigent:
[EXEC-MIGRACIO-GUARDS-EFECTES-LATERALS-2026-10-29-14](../../00-control/01-governanca/EXEC-MIGRACIO-GUARDS-EFECTES-LATERALS-2026-10-29-14.md).
Implementat dins el mateix
[`nonfiscal_batch_runner.py`](../../scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py).
No afegeix cap executor, migració SQL, ledger, allowlist o regla fiscal.

## Problema i eina reutilitzada

El runner ja rebutjava triggers visibles a les tres taules administratives
GESTIO, però no a tots els altres destins copiables WEB/INTRA/GESTIO. El
readback exacte de la fila importada no detecta una escriptura lateral d'un
trigger en una altra taula. Si aquesta altra taula és MyISAM, el ROLLBACK
del lot no desfà aquell efecte.

També cal acreditar visibilitat: una consulta buida a
`information_schema.TRIGGERS` amb permisos insuficients no prova absència.
El nou helper de cursor estén aquell control existent a totes les taules
legacy copiables i aplica el mateix contracte conservador de grants directes
que el servei canònic
[`DirectTriggerMetadataVisibility`](../../sif/src/Database/DirectTriggerMetadataVisibility.php).
Adapta les consultes a la connexió Python existent; no copia ni invoca el
servei PHP.

## Condicions i ordre del lot

Sota el mateix lock de migració, en `dry-run`, `apply`, `verify` i represa:

1. Iniciar una transacció explícita i obrir la taula amb
   `SELECT <PK aprovada> FROM <taula> LIMIT 0`. No retorna dades. El bloqueig
   de metadades es manté fins al COMMIT/ROLLBACK.
2. Comprovar motor InnoDB, columnes i PK sota aquell bloqueig. Així un ALTER
   concurrent tampoc pot substituir el motor entre el control i l'INSERT.
3. Consultar `CURRENT_USER`, BD seleccionada i `@@partial_revokes`. Exigir
   metadades conegudes i un grant TRIGGER directe exacte de taula/esquema,
   o global només amb `partial_revokes=0`. Si hi ha un grant exacte de taula
   o esquema, aquest pot acreditar la visibilitat amb `partial_revokes=1`.
4. Rebutjar qualsevol trigger visible de la taula, també si és només
   d'UPDATE/DELETE: no hi ha cap trigger legacy autoritzat per a aquesta
   còpia. Es conserva l'error específic de les tres taules administratives.
5. Executar les comprovacions de conflictes i el bucle de files ja existents.
   La mateixa PK divergent continua bloquejant el lot.
6. Tornar a consultar la identitat, grants i triggers abans de finalitzar.
   Qualsevol deriva bloqueja el COMMIT i provoca ROLLBACK. El bloqueig de
   metadades impedeix instal·lar un trigger concurrent mentre el lot és actiu.

No s'expandeixen patrons de grants d'esquema: s'exigeix coincidència exacta
amb el nom seleccionat. Tampoc es consideren prova els rols, els grants
de taula amb nom/cas diferent o metadades amb forma desconeguda. No es fa
GRANT/REVOKE, ni es desactiva, elimina o altera cap trigger. Un compte que
no permet acreditar visibilitat queda en revisió; no es concedeixen
privilegis automàticament per continuar.

La prova interna vincula la identitat i els grants abans/després. Ni aquests
valors ni el seu fingerprint s'afegeixen al journal o al resultat públic.
El journal privat només incorpora la versió del guard, visibilitat acreditada
i recompte de triggers zero. El manifest i els payloads de lots no canvien.
`prepare` continua offline i no certifica les condicions futures del servidor.

## Proves executades

[`test_nonfiscal_trigger_guard.py`](../../scripts/migration/4bd-2026-10-29/test_nonfiscal_trigger_guard.py):
**16 casos correctes, zero omissions**, dels quals14 són sintètics i2 són
MySQL reals. Registre local privat `continuation14-trigger-native-r1.log`,
durada1,654 segons. No inclou dades de dumps personals.

- Grants de taula/esquema/globals, `partial_revokes`, identitats o files de
  permisos desconegudes, catàleg desconegut i triggers de qualsevol event.
- Bloqueig abans de l'INSERT en els tres modes; ordre MDL → controls físics;
  represa d'un lot anteriorment COMMITTED; deriva de grants que deixa
  l'INSERT pendent i provoca ROLLBACK abans del COMMIT. Manifest preservat i
  cap compte/grant/fingerprint al journal.
- MySQL local en dos esquemes nous `migration_lab_*`, container sense xarxa:
  un trigger real que escriuria una sentinella MyISAM és rebutjat; tant la
  taula destí com la sentinella es mantenen a zero files.
- Dues connexions MySQL: la lectura `LIMIT 0` manté el bloqueig de metadades;
  un `CREATE TRIGGER` concurrent acaba amb1205 i `lock_wait_timeout=1`, amb
  espera observada inferior a2 segons. Després del COMMIT el mateix DDL
  funciona, la sentinella continua buida i el guard rebutja el nou trigger.
  Taules i triggers locals es conserven; no s'ha fet DROP/TRUNCATE o GRANT.

Regressions sintètiques executades:19 casos del runner anterior i11 de
composició de conflictes correctes. Els3 casos MySQL d'aquesta segona suite
no s'han executat en aquella passada focal; el seu estat no s'infereix del
resultat sintètic. Les quatre fonts Python modificades compilen.

## Límits

Aquests casos acrediten el guard i el bloqueig local, no l'estat del hosting.
No qualifiquen totes les expressions/defaults/functions, la política global
de privilegis o altres escriptors. La quiescència i la conciliació completa
continuen sent passos separats. La instal·lació d'un trigger després del
COMMIT torna a requerir revisió al lot següent.

L'assaig natiu usa el compte root local existent i els seus grants directes.
Grants restringits de taula/esquema i alternatives de `partial_revokes` s'han
exercit amb dobles de cursor; no s'han creat comptes o executat GRANT/REVOKE.
El bloqueig de metadades provat en Python no acredita concurrència DDL al SIF.

No s'ha executat SQL a les quatre BD DEV o producció, ni s'han generat
documents fiscals, cobraments o esdeveniments nous. No hi ha activació,
desplegament, merge o GO global de migració.
