<?php
declare(strict_types=1);
// Native PHP smoke test, no configuration, database, session or external calls.
require_once dirname(__DIR__) . '/app/Uc004InvoiceBeforePaymentPageView.php';
$html = Uc004InvoiceBeforePaymentPageView::render();
foreach (['content-page','genera-factura-pas-1','genera-factura-pas-2','genera-factura-pas-3',
          'dni','cercar-alumne','entitat-dispo','modalLoading','modalErrors','modalSuccess'] as $id) {
    if (substr_count($html, "id='" . $id . "'") !== 1) {
        throw new RuntimeException('Unexpected DOM hook ' . $id);
    }
}
foreach (['Intranet','LegacyConnexioWeb','ConnexioWeb','ConnexioIntranet'] as $klass) {
    if (class_exists($klass, false)) throw new RuntimeException('Unexpected dependency ' . $klass);
}
echo "UC004 initial view PHP smoke PASS\n";
