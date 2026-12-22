<section id="final-claims" class="card card-blau mt-4 w-100" data-editable="<?= $editable?'1':'0' ?>" data-csrf="<?= $escape($token) ?>">
    <header class="card-header text-center"><h2 class="title py-3 mb-0">Reclamació final de pagament</h2></header>
    <div class="card-body">
        <p>Mode transitori: cal verificar el pendent WEB al SIF abans de preparar una baixa UC006 o confirmar el pas a deutor. No s’envia cap correu a destinataris reals.<?php if ($editable && FinalDebtClaimEndpoint::qaEnabled()): ?> El lliurament a la bústia de proves QA requereix confirmació explícita.<?php endif; ?></p>
        <?php if ($canReconcile): ?><p><a href="/facturacio/morosos/">Control de morosos i conciliació de cobraments existents</a></p><?php endif; ?>
        <form id="filters" class="row g-2 align-items-end">
            <div class="col-md-4"><label for="final-search">Cerca alumne, curs o inscripció</label><input id="final-search" name="search" class="form-control" maxlength="120" type="search"></div>
            <div class="col-md-3"><label for="final-scope">Àmbit</label><select id="final-scope" name="scope" class="form-select"><option value="candidate">Candidats actius</option><option value="historical">Històric WEB de baixa/deutor</option></select></div>
            <div class="col-md-2"><label for="final-type">Tipus</label><select id="final-type" name="type" class="form-select"><option value="">Tots</option><option value="I">Individual</option><option value="G">Grup</option><option value="E">Entitat</option><option value="P">Pack</option><option value="R">Regal</option></select></div>
            <div class="col-md-2"><label for="final-sort">Ordena per</label><select id="final-sort" name="sort" class="form-select"><option value="codi">Curs</option><option value="nom">Nom</option><option value="cog">Cognoms</option><option value="pendent">Pendent</option></select></div>
            <div class="col-md-2"><label for="final-direction">Ordre</label><select id="final-direction" name="direction" class="form-select"><option value="asc">Ascendent</option><option value="desc">Descendent</option></select></div>
            <div class="col-md-2"><button class="boto-blau px-4 py-2" type="submit">Cerca</button></div>
        </form>
        <div class="d-flex flex-wrap gap-2 align-items-center mt-3">
            <button id="previous" type="button" class="btn btn-outline-secondary" disabled>Anterior</button>
            <button id="next" type="button" class="btn btn-outline-secondary" disabled>Següent</button>
            <span id="page-status" role="status"></span>
        </div>
        <p id="notice" role="status" aria-live="polite"></p>
        <div class="table-responsive"><table class="table table-striped table-hover"><thead><tr>
            <?php if ($editable): ?><th scope="col">Revisar</th><?php endif; ?>
            <th scope="col">Tipus</th><th scope="col">Edició</th><th scope="col">Alumne/a</th><th scope="col">A pagar</th><th scope="col">Pagat</th><th scope="col">Pendent WEB</th><th scope="col">Estat i resultat acadèmic</th><th scope="col">Reclamat</th><th scope="col">Data reclamació</th><th scope="col">Observacions pagament</th>
        </tr></thead><tbody id="rows"></tbody></table></div>
        <section id="final-responsible-panel" aria-label="Informació del responsable" aria-live="polite" hidden></section>
        <?php if ($editable): ?>
        <div class="d-flex flex-wrap gap-2 align-items-center mt-3">
            <button id="final-select-page" type="button" class="btn btn-outline-secondary" disabled>Selecciona la pàgina</button>
            <button id="final-clear-selection" type="button" class="btn btn-outline-secondary" disabled>Desmarca totes</button>
            <button id="review" type="button" class="boto-blau px-3 py-2" disabled>Revisar seleccionades amb SIF</button>
            <span id="selected" role="status">0 seleccionades</span>
        </div>
        <?php else: ?><p>Només consulta: no disposes del permís d’edició d’aquest apartat.</p><?php endif; ?>
        <?php if ($editable): ?>
        <div class="d-flex flex-wrap gap-2 align-items-center mt-3">
            <button id="final-process-batch" type="button" class="boto-blau px-3 py-2" disabled>Tramitar accions preparades seleccionades</button>
            <span id="final-batch-status" role="status"></span>
        </div>
        <?php endif; ?>
        <section aria-label="Conciliació" id="reviews"></section>
    </div>
</section>
