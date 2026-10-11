# UC-063 — Reús d'intenció Redsys només amb DS_ORDER exacte

Data: 11/10/2026 · Port **parcial** de PR #293 cap a `main`.

## Correcció

`RedsysPaymentIntentService::sameIntent()` exigeix igualtat estricta entre el `DS_ORDER` recuperat de MySQL i el candidat. Si la col·lació `utf8mb4_unicode_ci` iguala dues cadenes que canvien només de majúscules, l'índex pot trobar una fila, però **no** es pot reusar la mateixa intenció de cobrament: el servei retorna conflicte 409.

El contracte dels altres camps i snapshots es conserva. No s'ha afegit cap normalització destructiva del `DS_ORDER`, ni cap actualització de BD.

## Proves incorporades

`RedsysPaymentIntentTest::testCaseInsensitiveDsOrderIndexMustNotReuseDifferentCase()` crea una intenció, intenta reusar la variant en caixa diferent sota l'esquema MySQL `utf8mb4_unicode_ci`, exigeix 409 i verifica que no s'ha creat una segona fila. El test comprova explícitament col·lació i motor InnoDB, i està **escrit però no executat** sobre el HEAD integrat.

## No resolt de PR #293

Encara **NO** s'ha incorporat la recuperació d'una cursa de dos `INSERT` que passen alhora per `findByDsOrder` i xoquen amb clau UNIQUE. El port d'aquesta part necessita execució amb dues connexions MySQL i revisió de les claus reals: s'ha de capturar només `23000/1062`, relectura bloquejant `FOR UPDATE` i comparar el payload complet de la intenció; un error per una altra UNIQUE o una FK ha de propagar-se.

**No desplegar ni activar nous canals de pagament** només perquè aquest guard sigui a `main`. Cal MySQL `sif_test`, doble connexió, casos CURS/PACK/GRUP, col·lació real i proves E2E.
