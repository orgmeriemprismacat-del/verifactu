# UC-011 — Publicació atòmica sense sobreescriptura de lots privats (29/10/2026)

**Propietari:** PR #870, branca \`fix/uc011-audit-payload-boundaries-20261014\`. **Integració estructural:** PR #1410, que no es modifica. Tall: \`main@bb95be488c51ab96be01252af434f083fad696b6\`; \`#870@480e4b14072e534d8b2ef7c9b7fb3421477865fa\`.

## Defecte reproduït

El procés \`rebuild-uc011-student-economic-history.php\` escrivia cada JSONL i manifest en un fitxer temporal, comprovava \`file_exists($path)\` i després feia \`rename($tmp, $path)\`. En Linux, \`rename\` pot **substituir un fitxer existent**. Dues execucions concurrents poden superar la comprovació abans de la publicació i una sobreescriure un lot que l'altra ja havia publicat. Això viola la custòdia immutable del read-model i pot barrejar continguts de snapshots diferents. S'ha reproduït la semàntica de sobreescriptura del \`rename\` amb fitxers sintètics locals.

## Implementació

- Nova classe reutilitzable i restringida \`sif/src/Service/HistoricalStudentPrivateAtomicPublisher.php\`: escriu el contingut íntegre en un fitxer temporal privat \`0600\`, fa \`fflush\` i \`fsync\` si existeix, tanca el fitxer i publica amb \`link($tmp, $target)\`.
- La creació del hard link és exclusiva per nom de destí: si un altre worker l'ha creat, \`link()\` falla sense substituir-ne el contingut. \`IMMUTABLE_BATCH_CONFLICT\` és el resultat en cas de destí ocupat; altres errors de publicació fallen tancat.
- Neteja dels temporals tant si hi ha èxit com error. \`link\` del temporal al destí implica el mateix sistema de fitxers perquè tots dos noms són al mateix directori. No hi ha fallback a \`rename\` si el volum no suporta hard links.
- El CLI UC-011 continua fent el preflight de rutes privades del dossier 21. El mètode privat antic \`atomicPrivate\` s'ha substituït per la crida a l'única classe propietària, sense introduir cap nova via d'importació.
- En cas d'error en el manifest després d'haver creat el JSONL, el comportament actual de neteja del JSONL del mateix intent es conserva. En cas de competició entre intents idèntics, un pot trobar el parell incomplet i exigir un reintent; no es confon un conflicte amb un èxit.

## Evidència reproduïble

Runner nou \`sif/tests/run-uc011-private-atomic-publisher-no-db.php\` amb **8 casos**: creació \`0600\`, hash i bytes intactes, rebuig de destí ocupat, rebuig de symlink, fitxer buit immutable, fitxer >2 MiB, destí directori, pare absent, i vuit processos competint per un únic destí amb continguts diferents (1 èxit i 7 conflictes). Aquests escenaris són vuit controls independents; algunes comprovacions s'agrupen en un control.

**Execució real local, PHP CLI 8.4.24:** runner 8/8 PASS × 5 execucions completes = **40 PASS / 0 FAIL**; \`php -l\` de classe i runner PASS. L'arbre local ha utilitzat \`sif/src/autoload.php\` amb el SHA del repositori. Els blobs de classe i runner publicats coincideixen exactament amb \`git hash-object\` dels fitxers executats: \`e54f0f20f60943f54a7be8461fae0f904aefffa3\` i \`76f00149815015acd2d3dce0798acd41c277870e\`.

[Evidència JSON sense secrets ni dades personals](../../05-proves-i-evidencies/UC-011/2026-10-29-private-atomic-publisher-40-php-checks.json).

**Límit:** la prova cobreix el component exacte i la concurrència real en fitxers temporals locals, però encara no executa el **CLI complet** amb les seves 16 regressions ni MySQL8/exports reals. No s'han executat DDL, backfill, migracions fiscals, CHARGE, AEAT, FTP ni desplegament.

**NO-GO:** #870 segueix DRAFT; #1410 conserva les decisions de l'esquema i el ledger. Cal E2E i conciliació material individual (R, orígens, pagaments i documents) abans de donar la UC per completada.
