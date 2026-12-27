<section id="final-claims" class="final-workspace" data-editable="<?= $editable?'1':'0' ?>" data-csrf="<?= $escape($token) ?>">
    <div class="final-panel">
        <form id="filters" class="final-filters" aria-label="Filtres de reclamació final">
            <div class="final-search"><label for="final-search">Cerca alumne, curs o inscripció</label><input id="final-search" name="search" class="form-control" maxlength="120" type="search" placeholder="Nom, cognoms, curs o inscripció"></div>
            <div><label for="final-scope">Àmbit</label><select id="final-scope" name="scope" class="form-select"><option value="candidate">Candidats actius</option><option value="historical">Històric WEB de baixa/deutor</option></select></div>
            <div><label for="final-type">Tipus</label><select id="final-type" name="type" class="form-select"><option value="">Tots</option><option value="I">Individual</option><option value="G">Grup</option><option value="E">Entitat</option><option value="P">Pack</option><option value="R">Regal</option></select></div>
            <div><label for="final-sort">Ordena per</label><select id="final-sort" name="sort" class="form-select"><option value="codi">Curs</option><option value="nom">Nom</option><option value="cog">Cognoms</option><option value="pendent">Pendent</option></select></div>
            <div><label for="final-direction">Ordre</label><select id="final-direction" name="direction" class="form-select"><option value="asc">Ascendent</option><option value="desc">Descendent</option></select></div>
            <button class="final-primary" type="submit">Cerca</button>
        </form>
        <div class="final-toolbar">
            <?php if ($editable): ?>
            <div class="final-selection">
                <button id="final-select-page" type="button" class="final-secondary" disabled>Selecciona la pàgina</button>
                <button id="final-clear-selection" type="button" class="final-secondary" disabled>Desmarca totes</button>
                <span id="selected" role="status">0 seleccionades</span>
            </div>
            <?php else: ?><span>Només consulta</span><?php endif; ?>
            <?php if ($canReconcile): ?><a href="/facturacio/morosos/">Control de morosos i conciliació de cobraments existents</a><?php endif; ?>
        </div>
        <p id="notice" role="status" aria-live="polite"></p>
        <div class="final-table-wrap" tabindex="0" role="region" aria-label="Llistat de reclamacions finals">
            <table class="final-table"><thead><tr>
                <?php if ($editable): ?><th scope="col">Revisar</th><?php endif; ?>
                <th scope="col">Tipus</th><th scope="col">Any</th><th scope="col">Mes</th><th scope="col">Curs</th><th scope="col">Nom</th><th scope="col">Cognoms</th><th scope="col" class="final-amount">A pagar</th><th scope="col" class="final-amount">Pagat</th><th scope="col" class="final-amount final-pending">Pendent WEB</th><th scope="col">Estat i resultat acadèmic</th><th scope="col">Reclamat</th><th scope="col">Data reclamació</th><th scope="col">Observacions pagament</th>
            </tr></thead><tbody id="rows"></tbody></table>
        </div>
        <div class="final-pager">
            <span id="page-status" role="status"></span>
            <div>
                <button id="previous" type="button" class="final-secondary" disabled>Anterior</button>
                <button id="next" type="button" class="final-secondary" disabled>Següent</button>
            </div>
        </div>
        <?php if ($editable): ?>
        <div class="final-actionbar">
            <button id="review" type="button" class="final-primary" disabled>Revisar seleccionades amb SIF</button>
            <span>Verifica el pendent i el resultat acadèmic abans de tramitar.</span>
        </div>
        <?php endif; ?>
    </div>
    <section id="final-responsible-panel" aria-label="Informació del responsable" aria-live="polite" hidden></section>
    <?php if ($editable): ?>
    <div class="final-panel final-actionbar final-batch" id="final-batch-panel" hidden>
        <button id="final-process-batch" type="button" class="final-primary" disabled>Tramitar accions preparades seleccionades</button>
        <span id="final-batch-status" role="status"></span>
        <?php if (FinalDebtClaimEndpoint::qaEnabled()): ?><span>El lliurament a QA requereix confirmació explícita. No s’envien correus a destinataris reals.</span><?php endif; ?>
    </div>
    <?php endif; ?>
    <section aria-label="Conciliació" id="reviews"></section>
</section>
