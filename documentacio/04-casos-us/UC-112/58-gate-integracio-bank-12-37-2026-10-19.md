# UC-112/58 · Porta offline conjunta 12/37 i custòdia bancària · 19/10/2026

**Candidata** [#1181](https://github.com/orgmeriemprismacat-del/verifactu/pull/1181), base `main@2e896a69ed75921cf65d157b1264f8590341eec5`. Extensió selectiva de la suite de #1096 per incloure el guard CURS/USOC implementat al front propietari #1098. Cap canvi addicional en serveis productius en aquest lot.

## Abast del runner

El runner original `run-uc112-selective-offline.php@38c2399c9fb758d59a922b998ca16ff307a5a94e` exigia 8 subprocessos CURS / 34 multicanal. La candidata canvia els inventaris declarats i les autoproves de cardinalitat:

- `--course-only`: **12 subprocessos** = 8 lint (els dos serveis CURS congelats, els dos serveis Redsys i quatre runners, incloent el nou) + 4 runners de proves (3 de #1096 + 1 bancari CURS/USOC).
- Sense opció: **37 subprocessos** = 15 lint + 16 tests + 6 combinacions multi-TZ GRUP/PACK, inclòs el nou runner bancari.
- `--self-test-status`: conserva l'avaluació triestat dels fills i la distinció `0 PASS / 1 FAIL funcional / 2 NO EXECUTAT`, actualitzant les quantitats esperades del gate. Una redefinició accidental d'abast retorna 2 abans de començar. Un error de PDO/fiscalitat no es transforma en PASS.
- Nou `run-uc112-specialized-bank-reuse-no-db.php`: test amb PDO sintètic de CURS i USOC_ALUMNE, les cinc fonts, errors SQL, lectura bloquejada i diferències d'UUID/IDPAG/snapshot, més proves estàtiques de cablejat dels dos retorns.

Els inspectors de fonts originals preserven les seves regles; l'etiqueta obsoleta «34 processos» s'ha ajustat sense relaxar cap predicat.

## Evidència / límits

**PASS de consistència estàtica de la composició:** inventaris 12/37 calculats sobre el codi del runner proposat, dues crides del guard confirmades, equivalència amb main dels serveis Redsys excepte els deltes auditat. Les comprovacions V8 anteriors sobre el SHA previ varen donar 11/11, 52/52, 6/6; no s'atribueixen al runner novament modificat sense repetir-les.

**NO EXECUTAT:** `php -l` dels dos PHP Redsys complets i del nou runner, `--self-test-status` de la composició, els 12/37 subprocessos en checkout físic, MySQL8 amb callback concorrents, Redsys signat, conciliació CHARGE/factura, AEAT/PDF/SMTP, paquet PAY físic i DEV/PRE. Un script detectat estàticament no és un test funcional PASS.

**Estat:** implementació candidata en PR draft. Només després de les regressions i integració expressament autoritzada es pot qualificar el codi com IMPLEMENTAT a main; posteriorment, verificació d'entorn. DEC-UC112-RENEWAL continua exigint verificació bancària final abans de nova ordre; UC-115 PAUSADA. No es fan merges, migracions, flags, DDL ni desplegament.
