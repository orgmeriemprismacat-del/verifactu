<?php
declare(strict_types=1);
/** Reversible legacy AJAX relocation audit. No HTTP requests, sessions or DB. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$blobs = [
    'alumnes/anularFactura_Factures.php' => ['sha' => '291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/buscarInfomacioPagament.php' => ['sha' => '593274547b5f52ad4a5f2d73170c7727842b2dc3', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/compensarSaldo.php' => ['sha' => '9566d5b4b533ac3c51c1689e35fb9fe92ba8cfe2', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/confirmacioBaixaSif_DonarBaixa.php' => ['sha' => '2140eba1363013a7bdafaa92511dc83a8cb61425', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/consultaUsuarisFacturaRelacionada.php' => ['sha' => 'e2ac8d65e0468ea3b0d2c6510a744e0ffa25b5ce', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/descarregaFactura.php' => ['sha' => 'a5c495f433b250f890861d8ebc919e6dff6da100', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/efectuarPagament.php' => ['sha' => '53f33abbaad228a314784f9623ef79434beee384', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/generaFacturaElectronica_Factures.php' => ['sha' => '1c8f0754fd43758623cba1c7c53ff522844f22b7', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/guardarDadesFactura_Factures.php' => ['sha' => '20548601e3e226e056567daea0d6f6125ac2d7e2', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/guardarDadesPagament_ConsultaInformacio.php' => ['sha' => '2baa1dd17eef3a195bd03bd4cc4998771526647d', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php' => ['sha' => '2baa1dd17eef3a195bd03bd4cc4998771526647d', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/manageSensitiveDiscountEvidence.php' => ['sha' => 'd7d4004f52fd562311571b6bccbf8211f8b8921d', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/manageSensitiveDiscountGrants.php' => ['sha' => '4732ae5f1ac5289541fb3e1ad0f464e4e6cefe0d', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/mostraModalConsultaInformacio_Factures.php' => ['sha' => '1bdc0c66f3f6bdb874a35879311fe929285a157a', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/mostraModalPrevFactura_Factures.php' => ['sha' => 'b78d75f6b28a14a960c741db5f52db6785b8a262', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/mostrarInformacioInscripcio_generaFactura.php' => ['sha' => 'eeafb7ab3908d43524b74a450d2100766b109de0', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/mostrarModalInfoPag.php' => ['sha' => '316632fc55c05ac82bb048852020965520786405', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/mostrarTaulaUsuaris2.php' => ['sha' => 'eea97a0357afa213d7572b1748a8e6acc6c01a2e', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/mostrarTotesFacturesUsuari_Factures.php' => ['sha' => '109246887646d3d99ec81b9d60fa09417f5d86dc', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/projectSensitiveDiscountPrice.php' => ['sha' => '0a748a0efc9b06d58d851e4bd46d92c65c521d35', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/requestSensitiveDiscountCase.php' => ['sha' => 'e7385921d301b84d937f33e792149d35e17468f7', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sendMsgValidatCurosDescomptes.php' => ['sha' => 'dc336e976dd7391b85f88baaf2eb6c17d139d064', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sendMsgValidatProfessorNovell.php' => ['sha' => '716d159467a6bcab75ddc4aae908fd91c20e0465', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifBaixa.php' => ['sha' => 'b69cf6171878c735e940e84d07b7ee5f841f7482', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifCasFiscal.php' => ['sha' => 'c3fb3fe4269d2175430fb407e09ce9676e1f388c', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifCobramentCompartit.php' => ['sha' => '5e966b3dd56d90946d2e0cd1ff52ab478e8953c1', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifCobramentCompartitContext.php' => ['sha' => 'd447803eb7197d26a4a8171d31d8cfe1d217192e', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifCrearSaldo.php' => ['sha' => '76a05699ce021fdba1f0b2824a8fcac0d2c8810a', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifDocument.php' => ['sha' => '5c6a5ff8f1ee5eefc331b4eda4451f2d965ee5f8', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifDocumentsHistorics.php' => ['sha' => '8162834d2279fbdde01e5a7b742ed7022196c18d', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifFacturaAbansPagar.php' => ['sha' => '0c19aa85f45e75fedefb43d2b72549364ea0f049', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifFacturaAbansPagarDocument.php' => ['sha' => 'c927719addad8bb15b0086dd5bbe236c00059813', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifFacturaAbansPagarEntitats.php' => ['sha' => '1d84ea01d017b5a8e6dad45bf8e2bb67b3349f56', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifFacturaAbansPagarToken.php' => ['sha' => '0d19c2d6bef9a42c34ffac65868b279225404701', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifFactures.php' => ['sha' => '86dadb110e299b81d4159a293e6238c17d1b9824', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifRectificarFactura.php' => ['sha' => '57aa8b2a38938f0920d91536792174d1a2b8fe02', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifRecuperacioPagamentV1.php' => ['sha' => '6c2b904fb69c0b9176f4fc896ab5286c594e8473', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifRefundRegistration.php' => ['sha' => '2925e7244db22779db85b297e460f600f257a8f6', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifTractamentFactura.php' => ['sha' => 'fbff3e8fab33593fedade4b00875153d64609b29', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifTractamentFacturaAccio.php' => ['sha' => '45698b9a3bedb0f13892d7cd767914ff6b57d95d', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifUc049InvoiceCancel.php' => ['sha' => 'f4f26326d45cf4a7338df797d3fdc910cb463fbb', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifUc049InvoicePreview.php' => ['sha' => '1ee0aead431415c94d88e5ae78fb788a459ea71b', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifUc049InvoiceSend.php' => ['sha' => '6d267150e49c153188206509213fdfcea56837d8', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifUc049InvoiceStatus.php' => ['sha' => '9bd0d25d34915d54b95828f1962de4e2bb69b1a7', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifUc049QaCancel.php' => ['sha' => '3c637ff9acd84af5595ce89bc65456ba3588d288', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifUc049QaPreview.php' => ['sha' => '74261aae725a4ed09eb0070d881f32697c57ed42', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifUc049QaSend.php' => ['sha' => '8b5f7647a4e230142d0eb67b411bc7a56e50da57', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifUc049QaStatus.php' => ['sha' => 'ffd3e96c9aa68ed47ce68655960fec1f5113c922', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/sifUsoc.php' => ['sha' => '9730a92ee3810deeeab76974e5a90b287b639426', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/uc002ModalConsulta.php' => ['sha' => '91be85be7ee1ac302655f0e897635bf3dbbfc96f', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/uc002ObservacionsPagament.php' => ['sha' => 'd8ac6c1bddcd793188deb3faaa28c813c05f5308', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/uc023BillingEntityPreview.php' => ['sha' => '7b0456d39ae5149e4f5669cb793cc42ca223d226', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/uc023FirstManualSettlement.php' => ['sha' => 'c398b90f551dee86e5c6f8322793290615518678', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/uc023FiscalApproval.php' => ['sha' => 'c2ad251166961eaf6fb9be5cbced35be239a0480', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/uc023HumanBankReview.php' => ['sha' => '52210f77631faa599a3519f3461b28714aad67e3', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/uc023ScopePreview.php' => ['sha' => 'b9bf7c311932f121536354023ae7fcb24efc3718', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/uc030-revisio-capcal.php' => ['sha' => 'd4f87f1fb72198691981e239c3fad21bb82e433c', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/uc075-registre-anullacio.php' => ['sha' => '9dcf243e68a9f5110d7aed81f0bbe7dfb97394f2', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/uc076-invoice-selection.php' => ['sha' => '8931b018f921b331554beaa663585d95030691bd', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/uc076-registre-subsanacio.php' => ['sha' => '8da367efaf2a65e70644fb8e11311c1d865d9fad', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/uc116ResumDescompte.php' => ['sha' => 'd6311dbb678a125526929d77c7f5d28e3ca053f2', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'alumnes/usocFinancament.php' => ['sha' => 'd4f4786d3e56bb51556b02ec53a355f1e1f4cac6', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/alumnes\')'],
    'facturacio/sifBloquejarEnllacPagament.php' => ['sha' => 'a7e6518330c22f087e683f5e99d325cbd62a8f44', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/facturacio\')'],
    'facturacio/sifPagadorEscola.php' => ['sha' => '41cfa5cfdf8e0f3d44f34a515d4617905a7f189d', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/facturacio\')'],
    'mostrarMain.php' => ['sha' => 'ab3dd6a9315474a7f4d6cbe88b013f68c7d7272a', 'expr' => '(dirname(__DIR__, 2) . \'/ajax\')'],
    'notificacions.php' => ['sha' => 'a1df0d24dd169816db346bbcd97ce22853308528', 'expr' => '(dirname(__DIR__, 2) . \'/ajax\')'],
    'sif/sifAeat.php' => ['sha' => '96d9c021fe117d8013e16e52d09b4955a64579d9', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/sif\')'],
    'sif/sifFactRelations.php' => ['sha' => '3272cb028e10220209a251c4a30a4271cb12f4ea', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/sif\')'],
    'sif/sifFiscalAudit.php' => ['sha' => '2429eda094df5e951b811f1334efdc2910e6b73e', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/sif\')'],
    'sif/sifFiscalAuditGrant.php' => ['sha' => 'ad82d47d0494a7a689de6817e334e002986f8e09', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/sif\')'],
    'sif/sifIncidents.php' => ['sha' => 'f9d09ae67f3551374b9cebe0dc442b7c7d04b56a', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/sif\')'],
    'sif/sifPanelLaunch.php' => ['sha' => 'cb0408b3bfdc539adaa8c8582eecd283e6ce84c4', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/sif\')'],
    'syncSifNotificacions.php' => ['sha' => '0b6a050136d563a883488176a66de95eb4141ad9', 'expr' => '(dirname(__DIR__, 2) . \'/ajax\')'],
    'uc090-aprovar-descompte.php' => ['sha' => 'e5137200b518155a662987b7e11beb5b2c586c91', 'expr' => '(dirname(__DIR__, 2) . \'/ajax\')'],
    'uc090-autoritzar-pagador.php' => ['sha' => 'd5a782365a6202e51d8a216c4718b2bcbf5398c8', 'expr' => '(dirname(__DIR__, 2) . \'/ajax\')'],
    'uc090-autoritzar-preu.php' => ['sha' => 'fa5ecc0bfa71f55e05fa461b8477a991baf01e6e', 'expr' => '(dirname(__DIR__, 2) . \'/ajax\')'],
    'uc090-correccio-fiscal.php' => ['sha' => '46fb1818ba17c142cb91f2a30c9e07f1cd3cb0ed', 'expr' => '(dirname(__DIR__, 2) . \'/ajax\')'],
    'uc090-descompte-tarda.php' => ['sha' => '3f243be77d3884a4cb9d319579cae6d883071d95', 'expr' => '(dirname(__DIR__, 2) . \'/ajax\')'],
    'uc090-justificant.php' => ['sha' => 'c809532aa3ba14ea34efe848e9b1970e9848542f', 'expr' => '(dirname(__DIR__, 2) . \'/ajax\')'],
    'uc090-liquidacio-devolucio.php' => ['sha' => 'a39f6fcdeb4f60f453659ba40f0769db285aaa06', 'expr' => '(dirname(__DIR__, 2) . \'/ajax\')'],
    'uc090-liquidacio-saldo.php' => ['sha' => 'b4e13ff8adec94d1ef9f55484d9e562d2e9881e5', 'expr' => '(dirname(__DIR__, 2) . \'/ajax\')'],
    'uc116-justificants.php' => ['sha' => '633a31f4866e6cac65a9de73a60f3156ae26f628', 'expr' => '(dirname(__DIR__, 2) . \'/ajax\')'],
    'uc130/groups.php' => ['sha' => '61b1d67fd9a57286cd81fb2ada2b47434c8b15b1', 'expr' => '(dirname(__DIR__, 3) . \'/ajax/uc130\')'],
];
foreach ($blobs as $relative => $info) {
    $source = $root . '/app/ajax/' . $relative;
    $privateBridge = $root . '/ajax/' . $relative;
    $gateway = $root . '/public/ajax/' . $relative;
    if (!is_file($source) || !is_file($privateBridge) || !is_file($gateway)
        || is_link($source) || is_link($privateBridge) || is_link($gateway)) {
        fwrite(STDERR, "INTRANET_AJAX_RELOCATION_MISSING:" . $relative . "\n");
        exit(2);
    }
    $body = file_get_contents($source);
    if (!is_string($body) || str_contains($body, '__FILE__')) {
        fwrite(STDERR, "INTRANET_AJAX_SOURCE_INVALID:" . $relative . "\n");
        exit(2);
    }
    $original = str_replace($info['expr'], '__DIR__', $body);
    $sha = sha1('blob ' . strlen($original) . "\0" . $original);
    if (!hash_equals($info['sha'], $sha)) {
        fwrite(STDERR, "INTRANET_AJAX_SOURCE_CHANGED:" . $relative . "\n");
        exit(2);
    }
    $segments = explode('/', $relative);
    array_pop($segments);
    $depth = count($segments) + 1;
    $expected = "<?php\n// Private compatibility bridge. HTTP URL remains at public/ajax/" . $relative . ".\n"
        . "return require dirname(__DIR__, " . $depth . ") . '/app/ajax/" . $relative . "';\n";
    if (file_get_contents($privateBridge) !== $expected) {
        fwrite(STDERR, "INTRANET_AJAX_BRIDGE_INVALID:" . $relative . "\n");
        exit(2);
    }
}
echo json_encode(['test' => 'INTRANET_PRIVATE_AJAX_RELOCATION_V1', 'status' => 'PASS',
    'checked' => count($blobs), 'safe_to_deploy' => false], JSON_THROW_ON_ERROR) . "\n";
