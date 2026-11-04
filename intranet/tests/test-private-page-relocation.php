<?php
declare(strict_types=1);
/** Reversible page source/path audit, no request/session/DB side effects. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$blobs = ['alumnes-usoc-financament.php' => '5ffe077e6cd3b2a136fe396c27436ff2ca1c2a8f', 'validar-descomptes-sensibles.php' => '488e4981d8a76e182c59bcb8f546bb5c55f57a2d', 'administrar-descomptes-sensibles.php' => '11a638de72d9e46fd50446db9d3993428b4b171f', 'uc090-repartiment-pagadors.php' => '380cc6891d54ce5b06e07c26e4caa49631722af6', 'uc090-rectificatives-familia.php' => '9e61d8210265eabca9aa6bca84e2fda451f4e542', 'uc090-liquidacio-saldo-familia.php' => '92583dca8677ada6c7035ec5b1a3742ea53f170e', 'uc090-repartiment-fiscal.php' => 'ee04fd7d2fc88a7e4a7bb91a22a4adf7d4e341e0', 'uc090-mandat-pagador-familia.php' => '4492536067db2a7d63f0bb5df3e3f63fb697428d', 'uc090-liquidacio-devolucio-familia.php' => 'cb461d4ea13701e1a9390740788ea8bcf24f37ad', 'alumnes-factura.php' => 'a50039169448553325c18afea0ec7200aa9f04e3', 'sif-registre-fiscal.php' => '87a4c4d55f262ed04a41067c977f9eee381e6e3f', 'uc090-recuperar-notificacio-familia.php' => '76e5e88d9ab54acae4266c1725097af391bfe2b0', 'alumnes-mostrar-alumne.php' => 'efdb2faee3320e1a2a6e9214848f634128e77e59', 'uc090-recuperar-notificacio.php' => 'bc954068ee548bc7b77c65411c528b5943727cc9', 'sif-registres-aeat.php' => '8addbb49eeef78315dc2e26791b199e9957f19cc', 'uc090-familia-factures.php' => 'cd95f81ada3d4a3f02f99d6681cc81743ea2bf29', 'uc090-revisio-pagadors-familia.php' => 'f5d71cc70a6eee22e54641af266c796ffad54398', 'facturacio-sif-bloquejar-enllac.php' => '86eeb7170af17173413e34340e3384b74f19356d', 'uc076-registre-subsanacio.php' => 'e38c04c5a483fbbd1ae7f298e2eec21c06789c18', 'uc090-contacte-notificacio-familia.php' => 'dd84c5b91b3fe3783cdb2c1b5bd8ce8920e7f86c', 'alumnes-validar-descomptes.php' => 'd570527a9bfc03f04f652a4e09aeeb55e74dd920', 'sif-acces-auditor.php' => '0f451c64192fac463ec6e6c71fc3b6c4016d1200', 'uc090-pla-liquidacio-familia.php' => 'e1d2c4f13bd6d441085b4eb7885a1dc0a8b1cc57', 'uc075-registre-anullacio.php' => '2b85e2abdec22fb89fed576107bea9f82758719d', 'alumnes-devolucio-sif.php' => '21866584b2103239235fadd91586811f66ec1d11', 'uc090-correccio-fiscal.php' => 'f033da06771d1315c840828f5e8c3c701c0d434c', 'confirmacio-matricula.php' => '231708a809f6edf1db90e4b3f2af74ac778421d4', 'alumnes-pagaments-compartits.php' => '2971170ae15bbf3404a8e02c04c443ba7a4bfa3d', 'factura-tractament.php' => '0f1bdd70917a66525c93b51e0c57c64c88bfd70f', 'uc030-revisio-capcal.php' => '8701501ade536abd7b038bf37fd86bc08422d222', 'sif-verifactu.php' => 'ddc08ed064a3b9edb261494647bf5035d88a7840', 'saldos-crear.php' => '73ecaca34a001ae683d8e7ea282f1b779fdfd619', 'facturacio-relacions.php' => '3f588ee69bc5e1e3d471f6eb6a801f904d18a339', 'enllac-pagament-curs.php' => 'fc61c0e8789156b9cb7235eae79611f5a1030b6c', 'uc090-justificant.php' => 'f419ddc4563eb1ce64a6f77ef017541b97b1758a', 'uc090-aprovar-descompte.php' => 'dd39922d282734b41f4bff5a31f7d6b1b0039d66', 'uc130-groups.php' => '1fcbc9f5d226a89197b713b3adc779f6b8cdb6d7', 'alumnes-baixa-sif.php' => 'e1fb11451bc2ca7e80ece7cefbed23c55ce9a94d', 'alumnes-compensacio-saldo.php' => '2d0bd9e5b6bef2adf02ba41f58aa47d3492be238', 'uc090-autoritzar-pagador.php' => 'c6ad766a158b7a3a97e0d1245d7eb676b539256d', 'uc090-liquidacio-devolucio.php' => '9b53bbb4c96336ab6cd81fdc89123f0d69ac7656', 'uc090-autoritzar-preu.php' => 'c644b90e4ff08c04cf41c11896f90a0056add7cf', 'alumnes-recuperacio-pagaments-v1.php' => '3eba4d408ee65fc179cd831140b0ffe6c93d6e80', 'uc090-sollicitud-descompte.php' => '8f82847411ef54a6d561e3772bad4582b42b776b', 'alumnes-pagaments.php' => '5cab3ddbbc212f5787933335ddcd4eb8abdfc355', 'facturacio-sif-pagador-escola.php' => '1966ca8b55fde492758ee1895d86b7dfd37c9c39', 'uc090-liquidacio-saldo.php' => '5ecdf4201802b9735e66d46f71d084d3d7442909', 'uc116-justificants.php' => '4d181a3b126dbe32dc79504ea4e64fc0b11901cc', 'factures-historiques.php' => '014323ddca7614a5baaeec1aa442ccd485de22da', 'alumnes-genera-factura-abans-pagar.php' => '749ddb2aa85b99fdfdf97a51fdde6834f8798723', 'alumnes-descomptes-historics.php' => '11379610f781b224bce90a5b722dc600da377c53', 'uc130-enrollment.php' => '4624630afdc098c10617a7109fff5f94f81f2449', 'notificacions.php' => '40869cd91c16edb984503674666b3aa4ee41e24b'];

// Frozen PHP sources at the start of the DEV URL-only relocation (PR #1554).
// This is *not* a substitute for an audit against the live server.
$preUrlBaseline = [
    'administrar-descomptes-sensibles.php' => 'c854546de45275ed43503152d0b75a25ac2ded19',
    'alumnes-baixa-sif.php' => '6f3aa01b30b02cbbce712cf1a3732e6f96d6fe3a',
    'alumnes-compensacio-saldo.php' => '97940f0eaa0df724d612076dd1243ec29f9ccac7',
    'alumnes-descomptes-historics.php' => '05731b0f6e244c99493925a83ecc63bc18b09f41',
    'alumnes-devolucio-sif.php' => 'dbf0125e8a5e9adacb3dc794997fc79d27673057',
    'alumnes-factura.php' => 'cdb1b19dc8aecebff5d9533cfb81b0ce3c9b5b63',
    'alumnes-genera-factura-abans-pagar.php' => 'cca3817b588743509408c2191948e9f2ee5c3426',
    'alumnes-mostrar-alumne.php' => '30f61b58a9c7fd9aa761d67eabf26e9cda815ba8',
    'alumnes-pagaments-compartits.php' => '69d6d97fe7c87e1e34dbef7b66c7d88d56a20439',
    'alumnes-pagaments.php' => 'f9d4869eb4327a7c981ee15d2b741f2bde5969aa',
    'alumnes-recuperacio-pagaments-v1.php' => '1c5c6d8349d850593c43481465c914daaffb8316',
    'alumnes-usoc-financament.php' => '542696a31aec7f343bb38ddbf8f52643c8f03662',
    'alumnes-validar-descomptes.php' => '2c36c1f739ed3c74f52e14903526218d9725eaec',
    'confirmacio-matricula.php' => '9a635302c94027e7c1eb6c072016a8386a402df2',
    'enllac-pagament-curs.php' => 'b0637f672a8b533d8538a262e107b21931481df3',
    'factura-tractament.php' => '184522a219b7766d729f9c07aaa73db1ba2b9ee6',
    'facturacio-relacions.php' => 'cdc8c81971ad6e0b33fe353483c906600d79234f',
    'facturacio-sif-bloquejar-enllac.php' => '423d81b61bc0ad8485048d6be6e8c7b59494e9ac',
    'facturacio-sif-pagador-escola.php' => '1fe87297d4ecaf74617e472bf7fcd9098feaf61c',
    'factures-historiques.php' => '58b7c849e79edaf587388707683f1dc1aa3e2d33',
    'notificacions.php' => 'ba6644526b5c96eacc469429e590eb39ba7f4cfb',
    'saldos-crear.php' => 'a90d6e17666d60dc3ab1b7a1f1eb4972212a4fa9',
    'sif-acces-auditor.php' => 'a3512fb0939cc5f610ad5ced81178f8c6ad5945a',
    'sif-registre-fiscal.php' => '06fb99f6367b7b693dcfab4181dd692b4ba26d97',
    'sif-registres-aeat.php' => 'd8d53e6013ae42f0f2939d17e702540b947a1072',
    'sif-verifactu.php' => '0b188a0f8aaf59c407983ed5ba8a276cbf6d529a',
    'uc030-revisio-capcal.php' => '23df801f172eb9d95b076b9ead14a1e3d1437081',
    'uc075-registre-anullacio.php' => '08deeeef74c3e5624048d7b1d303cbcadc8f85ff',
    'uc076-registre-subsanacio.php' => '42db56fbfc26c7a60480d6facfa28f805b23abb1',
    'uc090-aprovar-descompte.php' => 'f2312bf30dbaadcdf274d5d9fc81d239fdb9ae8e',
    'uc090-autoritzar-pagador.php' => '59043c7b1cf9045b687e3380f388beb248346465',
    'uc090-autoritzar-preu.php' => '83552b18536909898f985547dc3489c192363d14',
    'uc090-contacte-notificacio-familia.php' => '0f444de0476482ecc003587a81e6f062c15138be',
    'uc090-correccio-fiscal.php' => '5f5d68898b72a56cf6a1f1a3187ec0eb752c3c4b',
    'uc090-familia-factures.php' => '824a9827c46a9c7bd26a863dbacdd434af2dbc54',
    'uc090-justificant.php' => 'ce718cf6b4d23c7b25f036875508b7c21dcb3afb',
    'uc090-liquidacio-devolucio-familia.php' => 'de57706ba789a9672f11d6a15f89d1cb02f1b8de',
    'uc090-liquidacio-devolucio.php' => 'db3a5cb936137e85abab8a0c80ecc9802e591457',
    'uc090-liquidacio-saldo-familia.php' => '34f4123dff53faaa52a186f6abfc6680f6ef0d68',
    'uc090-liquidacio-saldo.php' => 'ddab326bdb57937a90196a1c8763cd306e412dba',
    'uc090-mandat-pagador-familia.php' => '0c487b9125562db0e1af77a179822456481e24c7',
    'uc090-pla-liquidacio-familia.php' => '60fa750e17dfda65c653fcf5ef8f1e8e0ab3cfc4',
    'uc090-rectificatives-familia.php' => '9bed30e5911b4003bb9db2e96fd8a71bc514b125',
    'uc090-recuperar-notificacio-familia.php' => '08827df300ae50b15d9308322f4fa6d80bbb3c4f',
    'uc090-recuperar-notificacio.php' => '807dc90c8479b511eb7d7007282304e27223f23d',
    'uc090-repartiment-fiscal.php' => 'd79d7411b7fbeaa2666690d071e5e4d6698966a3',
    'uc090-repartiment-pagadors.php' => '6eb57ca7cd9f5b07715762d515b129941cb55890',
    'uc090-revisio-pagadors-familia.php' => 'aeabb2029b3dc10cb6828b39942a4fb80bc40d8f',
    'uc090-sollicitud-descompte.php' => '54db86b498b6475155a3311390200feb3c886cd0',
    'uc116-justificants.php' => 'd26efc3325d98b851ff914accfad098178f5100a',
    'uc130-enrollment.php' => '8f7e53e2027629c9387698455d084b5ea47099e4',
    'uc130-groups.php' => 'c26d648d7792d13e9bb315b9c2b6489f34614124',
    'validar-descomptes-sensibles.php' => '6fc1665c25eb7e4437c4451155e4c4d9a07b7200',
];
$historicalDrift = [];
foreach ($blobs as $name => $sha) {
    $canonical = $root . '/app/pages/' . $name;
    $bridge = $root . '/' . $name;
    $gateway = $root . '/public/' . $name;
    if (!is_file($canonical) || !is_file($bridge) || !is_file($gateway) ||
        is_link($canonical) || is_link($bridge) || is_link($gateway)) {
        fwrite(STDERR, "INTRANET_PAGE_RELOCATION_MISSING:" . $name . "\n"); exit(2);
    }
    $body = file_get_contents($canonical);
    if (!is_string($body) || str_contains($body, '__FILE__')) {
        fwrite(STDERR, "INTRANET_PAGE_SOURCE_INVALID:" . $name . "\n"); exit(2);
    }
    // First undo ONLY the reviewed DEV URL prefixing.
    $preUrl = preg_replace('~\\b(src|href)=(["\\\'])/intranet-dev/(css|js|assets)/~', '$1=$2/$3/', $body);
    $preUrl = preg_replace('~\\b(href|src|action)=(["\\\'])/intranet-dev/(?!(?:css|js|assets)/)~', '$1=$2/', $preUrl);
    $baselineBlob = sha1('blob ' . strlen($preUrl) . "\0" . $preUrl);
    if (!hash_equals($preUrlBaseline[$name] ?? '', $baselineBlob)) {
        fwrite(STDERR, "INTRANET_PAGE_POST_BASELINE_CHANGED:" . $name . "\n"); exit(2);
    }
    // Preserve the historical comparison independently: some structural
    // corrections already existed in #1554 before this URL-only migration.
    $original = str_replace('dirname(__DIR__, 2)', '__DIR__', $preUrl);
    $gitBlob = sha1('blob ' . strlen($original) . "\0" . $original);
    if (!hash_equals($sha, $gitBlob)) $historicalDrift[] = $name;
    $expected = "<?php\n// Private compatibility bridge. The public gateway continues to enforce the legacy route.\nreturn require __DIR__ . '/app/pages/" . $name . "';\n";
    if (file_get_contents($bridge) !== $expected) {
        fwrite(STDERR, "INTRANET_PAGE_BRIDGE_INVALID:" . $name . "\n"); exit(2);
    }
}
echo json_encode(['test' => 'INTRANET_PRIVATE_PAGE_RELOCATION_V2',
    'status' => 'PASS_BASELINE', 'checked' => count($blobs),
    'historical_original_drift_before_url_cutover' => $historicalDrift,
    'safe_to_deploy' => false],
    JSON_THROW_ON_ERROR) . "\n";
