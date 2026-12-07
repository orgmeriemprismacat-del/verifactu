# UC-077 · Correcció del workflow GitHub Actions

La consulta completa d'execucions del commit `92074793d30244ef65a7360d52aa2a7c89b0c941` mostra el run UC077 `40305602797`, amb nom de fitxer `.github/workflows/uc077-queue-offline.yml`, event push i zero jobs. Aquest run no apareixia al connector de llistat que filtra per pull_request. El gate UC009 separat `40305609146` té un job amb steps=[] i runner_id=0; són dos resultats diferents i no se n'unifica la causa.

`actionlint 1.7.7` reprodueix l'error del workflow UC077 original: a la línia 86, el context `runner` no està permès a `jobs.mysql.env`. Es mou únicament `SIF_TEST_WORK_ROOT: '${{ runner.temp }}'` a l'env del pas que executa `run-uc077-mysql.php`, on aquest context sí que existeix. Es manté el directori temporal aïllat; no s'utilitza una ruta del repositori ni es relaxen les guardes destructives de la suite.

Validació: actionlint abans FAIL amb l'error indicat; després exit 0. Opcions `-shellcheck= -pyflakes=`: sintaxi, esquema i expressions GitHub comprovats; anàlisi shell/Python externa no executada. Gate candidat 25/25 local després del canvi. Cap canvi al runtime fiscal, SQL, política o artefacte de desplegament. Les 104 proves MySQL de l'evidència final continuen referides al mateix runtime, sense declarar una nova execució MySQL per una correcció YAML.

Aquesta és una correcció d'implementació dins el contracte tècnic proposat DEC-UC077-WORKER-2026-10-26-01; no introdueix cap decisió fiscal, activació, merge o desplegament. La ratificació pendent i l'ajornament d'entorn indicat per la responsable es mantenen. La validació estàtica local no acredita execució de CI remota; consultar el nou run i els seus jobs després de publicar.
