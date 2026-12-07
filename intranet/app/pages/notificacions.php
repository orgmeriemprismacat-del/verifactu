<?php
declare(strict_types=1);

/**
 * Render-only fragment for the authenticated IntranetDevHome dispatcher.
 *
 * The normal /notificacions/ route, session and current apartats role checks
 * live in IntranetDevAccess and IntranetDevHome. No standalone page or
 * alternate login/role system is created here.
 */
final class IntranetNotificationsView
{
    public static function render(): string
    {
        return <<<'HTML'
<section class="card card-blau intra-notifications-card" data-intra-notificacions aria-label="Safata de notificacions">
  <div class="card-header"><h2 class="h5 mb-0">Notificacions</h2></div>
  <div class="card-body">
    <div class="intra-notifications-toolbar">
      <p>Notificacions no llegides: <strong data-notificacions-count>—</strong></p>
      <button type="button" data-notificacions-refresh>Actualitzar</button>
    </div>
    <p data-notificacions-message role="status" aria-live="polite"></p>
    <section data-notificacions-list aria-label="Avisos assignats al teu usuari"></section>
    <button type="button" data-notificacions-more hidden>Mostrar més</button>
  </div>
</section>
HTML;
    }
}
