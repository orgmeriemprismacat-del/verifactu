# UC-047 — Preflight del writer WEB abans de projectar imports (18/10/2026)

**Estat:** codi i contracte executat a la PR propietària [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946), **NO integrat a `main`, NO executat amb MySQL real, NO desplegat**. Sense merge, DDL, flags, cron, FTP ni pagaments reals.

## Baselines i decisió aplicable

- Tall de `main` consultat: `72f26c10384dd79ba25aebb4b1a819aaa8b26ae0`. La PR #946 és DRAFT i #976 continua propietària del manifest i del bootstrap del callback.
- Llegits `AGENTS.md`, protocol/registre de decisions, DEC-UC047-STATE-2026-10-16-01 (ACORDADA només a la branca #946), dossiers UC-047/03–08, #946, #976 i #1142.
- L'objectiu funcional segueix sent la projecció eventual SIF→WEB de l'últim estat confirmat, amb revisions i història operativa; la projecció no emet ni cobra i no converteix `FACT_REL` o `OBSERVACIONS` en autoritat fiscal. La proposta anterior UC047-STATE-01 continua **SUPERADA PER** DEC-UC047-STATE-2026-10-16-01. Aquesta correcció no introdueix cap política fiscal nova.
- Fonts exactes del processador: **abans** `sif/src/Service/RedsysLegacySyncingProcessor.php@452bf781f8d5f78bc12e5ce79315daf9f17c3928`; **després** `@e1cbe3e72bb9c0af828e7010aa0cb59e496ea9f7`, commit [d88f7994](https://github.com/orgmeriemprismacat-del/verifactu/commit/d88f799443f85ac092dbd776229b4b25dfd5c87e).
- Excepció real `sif/src/Exception/SifException.php@666b776e462322f5112b52908a178e9a026cc979`, sense canvis; prova nova `sif/tests/Contract/uc047-worker-writer-preflight-no-db.php@263dff4fc94a734cc3669a2cfc99dfd6423dccb3`, commit [8252cbb7](https://github.com/orgmeriemprismacat-del/verifactu/commit/8252cbb712912940a90cec3f96f6e3bfaf1394df).

## Defecte UC047-WORKER-WRITER-ORDER-01

Després d'un cobrament fiscal **ja confirmat**, `RedsysLegacySyncingProcessor::process()` validava `ok/UUID_FACTURA/UUID_PAYMENT`, després entrava en projectors monetaris WEB `WITHDRAWN_COURSE_DEBT`, `SHARED_RECEIPT`, `CURS`, `PACK_FULL_PAYMENT` o `GROUP_PAYMENT`, i **només després** comprovava si hi havia `summaryWriterDb` independent amb `summaryWriter()`. Si mancava, el processador podia haver modificat imports comercials al WEB però acabar amb error de resum 503. Una connexió aliased o transaccional també podia fallar massa tard.

Això no implica per si mateix un segon cobrament SIF, però crea una finestra de persistència comercial parcial amb reintents complexos. La situació prèvia s'ha **reproduït amb serveis/PDO simulats**, no afirmem haver-la observat al hosting.

## Correcció publicada exclusivament a #946

1. Després del guard de resultat fiscal compromès i abans de qualsevol branca comercial, **quan el job requereix projecció** es fa `summaryWriter()` com a preflight fail-closed.
2. Es requereix que el writer existeixi (503), no sigui el **mateix objecte PDO** que el lector WEB (409) i no estigui ja dins una transacció (409).
3. Només després continuen els serveis comercials originals i l'ordre **monetari → resum → notificació**. No es canvia cap càlcul de fons, ni s'afegeix un writer econòmic nou, ni s'aplica un grant, ni s'activa cap flag.
4. Els jobs que **no** necessiten UC047 no requereixen el writer: es preserva el seu resultat.
5. Si l'operació fiscal és invàlida, la validació fiscal continua sent anterior al preflight del writer; no es perd el fail-closed del SIF.

El preflight no converteix l'operació SIF i WEB en una transacció distribuïda, no desfà cobraments fiscals confirmats i no substitueix la verificació real dels projectors monetaris.

## Prova PHP executada sobre els fitxers EXACTES

`PHP 8.4.24`, `git hash-object` local concordant amb els blobs GitHub **del processador, de SifException i del test**. Sense MySQL ni connexions reals. Les dependències econòmiques i el PDO són dobles; el **codi del processador** és literalment el codi canònic.

| Prova real executada | Abans | Després |
| --- | --- | --- |
| Writer absent en SHARED_RECEIPT sense entrar en projector monetari | FAIL | PASS |
| Writer absent en WITHDRAWN_COURSE_DEBT sense entrar en projector monetari | FAIL | PASS |
| Writer aliased amb el lector: cap projecció econòmica | FAIL | PASS |
| Writer amb transacció activa: cap projecció econòmica | FAIL | PASS |
| Resultat fiscal no compromès preval sobre preflight | PASS | PASS |
| Job no relacionat passa sense writer | PASS | PASS |
| Writer vàlid: ordre monetari→resum shared | PASS | PASS |
| Writer vàlid: ordre monetari→resum withdrawn | PASS | PASS |
| Writer vàlid: ordre monetari→resum GRUP | PASS | PASS |

**Codi anterior: 5 PASS / 4 FAIL, exit 1.** **Codi corregit: 9 PASS / 0 FAIL, exit 0.** `php -l` del test i del processador antic/nou: PASS. S'ha comprovat així la sensibilitat de la regressió i la correcció sense inventar resultats de PHP per altres executables.

Prova autònoma afegida a `sif/tests/run-uc047-offline.php@297ea8bceace1b87d31cac7511d152e60c896c54` (procés separat, sense col·lisió de dobles) i al lint de `.github/workflows/uc047-offline.yml@735df7880428d88e94bb033755edb438ce32072d`. Les noves comprovacions del runner `sif/tests/run-uc047-postcommit-no-db.php@d37de64c3fff459bbf4f17ea53d50b646f012422` són **publicades, però el runner agregat complet no s'ha executat** en aquesta iteració.

**Evidència estructurada:** [2026-10-18-worker-writer-preflight-no-db.json](../../05-proves-i-evidencies/UC-047/2026-10-18-worker-writer-preflight-no-db.json).

## Dependències propietàries i NO-GO

- `sif/config/pay-domain-deployment.json`: el manifest de main@72f26c continua mancant **8 paths SIF + web/inc/SifLegacySummaryReader.php**. Aquest fitxer és de [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976); no s'ha editat aquí.
- `sif/scripts/process-redsys-callback-queue.php`: #976 ha d'injectar el **sisè argument PDO de resum** preparat a #946, d'un compte de mínims permisos separat de `SIF_LEGACY_DB_*`; sense aquesta composició el worker UC047 continua fail-closed.
- Els **writers monetaris comercials** CURS/PACK/GRUP són fronteres separades de mínims permisos; el writer de resum no té autoritat per modificar PAGAMENT, DATA PAG ni fons. Cal proves conjuntes abans del GO, sense implementació competidora.
- **NO EXECUTAT / ajornat:** suite UC047 completa/CI al nou HEAD, builder PAY real, MySQL8 i dues sessions/GET_LOCK, migracions, proves de permisos SQL, HTTP WEB amb mysqli natiu, Redsys banc, SMTP, AEAT, DEV/PRE/PROD i desplegament. El resultat d'una prova aïllada no certifica la release.

**Classificació:** processador i dos runners **ADAPTATS A #946**, test/dossier/evidència **NOUS EN BRANCA**, manifest/worker #976 **PENDENTS DE COORDINACIÓ**, `original/` i `codi-drive/` **INTACTES**. UC-047 **NO ACABADA / NO-GO**.
