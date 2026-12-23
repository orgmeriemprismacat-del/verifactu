<?php
declare(strict_types=1);
// DEV operator only. No HTTP, no mutations, no personal data in output.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require_once dirname(__DIR__).'/app/IntranetConsultaInformacioEdit.php';
if ($argc!==2||!preg_match('/^[a-f0-9]{32}$/D',$argv[1])) {
    fwrite(STDERR,"Ús: php intranet/bin/consulta-informacio-audit-review.php REQUEST_KEY\n");exit(2);
}
try {
    echo json_encode(IntranetConsultaInformacioEdit::review($argv[1]),JSON_THROW_ON_ERROR).PHP_EOL;
} catch(Throwable $e) {
    fwrite(STDERR,"Auditoria no disponible o no autenticada. No s’ha modificat cap registre.\n");exit(1);
}
