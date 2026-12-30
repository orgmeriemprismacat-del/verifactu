# UC071 · V9.32: qualificació compatible del diari d'avisos (30/12/2026)

**Abast:** AL-010/AL-011, només Canvi de curs. Meriem demana solucionar el bloqueig persistent de «Confirma el canvi» després d'actualitzar DEV. Base conciliada `2939230491476b8d3b9c5eca0ed00e85d07ef627`; canvi de pàgina limitat a la versió de UC071, conservant els canvis FAC-044 de #2948. [Evidència real V9.31](2026-12-30-uc071-dev-v930-diagnosi-v931.md): identificada referència pública 9.31, previsualització impagat 72→72 correcta i confirmació encara desactivada amb NOTICE_JOURNAL genèric, sense errno. No s'ha obtingut la causa física exacta; no atribuir-la a un permís, taula, OPcache o dialecte concret sense evidència.

## Correcció funcional al candidat

- Les dues sentències natives INTRA INSERT i CAS UPDATE es continuen qualificant amb EXPLAIN i arguments vinculats al compte INTRA existent. Si **només** el protocol preparat no admet la sintaxi (1064/1235/1295) o retorna pla buit després d'execució correcta, es qualifica el mateix EXPLAIN per protocol de text amb literals constants '0' als marcadors immutables del catàleg. No hi ha dades d'usuari, cap DML de prova, cap bypass de denegació 1142, taula absent, deadlock o error desconegut. Doble pla buit també bloqueja. En el flux PDO WEB/SIF es manté el comportament anterior i les 13 sentències WEB són exactament les mateixes.
- El resguard INTRA es qualifica sempre amb el SELECT FOR UPDATE exacte sobre UUID sentinella en transacció curta i rollback obligatori, en lloc de confiar exclusivament en el pla d'EXPLAIN. Error de lectura, transacció prèvia, inici o rollback fallit impedeix avançar. Només aquesta lectura; cap INSERT/UPDATE ni commit de prova. No es modifica el tancament WEB/INTRA ni el transport de correu.
- El preflight WEB/INTRA també classifica errors no tipificats de metadades i preserva l'excepció original davant error de tancament WEB. La marca de revisió PHP de l'owner i el scope coincideix amb el comandament; un desplegament parcial queda explícitament identificat, no confós amb un permís. La vista només interpreta el contracte del servidor, no concedeix autorització. No es retira la guarda de font WEB activa; si existeix cal copiar/reconciliar/arxivar amb el procediment acordat.
- Els comptes són els existents `INTRA_LEGACY_WEB_DB_*` i `SIF_LEGACY_INTRANET_DB_*`; no nous secrets ni comptes, ni grants creuats. Es conserva [DEC-INTRA-UC071-NOTICE-OWNER](../../../00-control/01-governanca/DEC-INTRA-UC071-NOTICE-OWNER-2026-12-30-01.md), la mateixa propietat física, idempotència, autoria, evidència i barreres. Cap activació de flags ni migració, cap canvi d'imports, pagaments, correus, CSS o shell. Manifest SIF UC071 de 18 fitxers actualitzat exclusivament al hash del scope compartit: branca WEB/SIF existent inalterada.

## Proves / límit

PASS local: `node --check` del controlador, `course-change-reuse-web-scope.cjs` (15 DML exactes, 13 WEB + 2 INTRA, proteccions, rollback i contracte de versió), `course-change-v9-read-review.cjs` (V9 i diagnòstics del PHP mixt), `course-change-v9-partition.cjs`, `course-change-notice-release-no-db.cjs`. Regressió PHP sense BD ampliada: compatibilitat de protocol, denegació i errors desconeguts sense alternativa, pla buit, SQL literal exacte, transacció prèvia/inici/rollback fallit, rollback en error de lectura. PHP CLI no disponible en l'entorn de treball: no executada. DEV V9.32, PHP/MySQL real, SMTP i execució final NV. No s'han enviat correus ni fet efectes acadèmics/fiscals.

## Qualificació a DEV

Actualitzar els cinc fitxers de runtime afectats a INTRANET DEV (Command, NoticeOwner, WebScope, pàgina i JS) conjuntament amb el main, no només el webroot públic. El manifest és per al paquet privat de PAY de UC071; en regenerar el paquet es conserva la resta de fitxers. Repetir CEMI→MED fins a previsualització; si es mostra un codi físic, contrastar compte/taula real segons la referència, no crear comptes ni eliminar proteccions. Si és font activa WEB, executar només procediment manual autoritzat de còpia i arxiu. Si persistent, cal accés de manteniment al hosting/phpMyAdmin o log privat per poder reparar la causa real sense una nova suposició.

**NO GO per donar UC071 completat fins al resultat real del preflight i del circuit complet.**

## Revalidació real DEV posterior a la fusió

- Entorn INTRANET DEV autenticada; actiu públic `alumnes-canvi-curs.js?ver=9.32-uc071` i diagnòstics tipats del backend coincidents amb la V9.32 integrada per #2949. No s'infereix desplegament complet de totes les dependències de PAY/SIF.
- CEMI gener 2027: origen ja tancat a WEB per baixa, sense expedient de devolució obert; vista permet comparar tarifes però impedeix crear canvi/traspassar. No s'ha forçat una matrícula de baixa.
- MICRO→MED de febrer 2027: selector any/mes/curs dinàmic, Primer canvi, 56→72 €, WEB 10 € pagats, 46 € pendents a origen, 10 € de traspàs **previst**, 62 € pendents destí. «Continuar per previsualitzar» i revisió de dades, facturació, Moodle/PAY, tutoria i correus observades; manca contrast SIF i accessos Moodle. La revisió no ha desat res.
- Resultat de preflight de la revisió: `UC071 · NOTICE_WEB_SOURCE` (font activa homònima encara present a WEB DEV), `UC071 · NOTICE_2 · 1146` (EXPLAIN de l'UPDATE INTRA: taula no resolta a la connexió efectiva; la causa física exacta — host, nom o existència — requereix metadades). «Confirma el canvi · Pendent de validació» **desactivat**. No s'atribueix a credencials absents, despeses de gestió, CSS o error de desplegament del JS. No s'ha clicat confirmació, executat cap SQL de manteniment ni fet efectes acadèmics, econòmics o de correu.

### Següent pas de manteniment DEV (no executat)

Comprovar des del panell de BD amb compte de manteniment existent i els dos esquemes al mateix servidor físic:

```sql
SELECT TABLE_SCHEMA, TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA IN ('web_dev','intra_dev')
  AND TABLE_NAME IN ('intra_course_change_notice_2007',
                     'archive_20261228_intra_course_change_notice_2007');
```

Seguir només el procediment UC071 del [DDL INTRA](../../../intranet/database/migrations/2026_12_28_course_change_notice_intra_dev.sql) i [còpia manual](../../../intranet/database/maintenance/2026_12_28_course_change_notice_copy_dev.sql), amb backup, escriptors/workers aturats, concordança de l'host, esquema i contingut exactes, zero diferències, arxiu de la font WEB sense DROP. No executar el bloc de condicions, altres UC, grants generals o flags. Si hi ha conflicte, aturar i reconciliar; no regenerar o perdre resguards antics. Necessari accés de manteniment autoritzat o execució supervisada de la responsable; la pujada de fitxers no aplica DDL. Repetir preflight després del tall i validar execució autoritzada de totes les fronteres. NO GO terminal fins a prova positiva; PRE/PROD NV.
