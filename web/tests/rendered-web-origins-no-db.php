<?php
declare(strict_types=1);
/** Render actual first-party links with synthetic values; no DB or transports. */
require_once dirname(__DIR__) . '/app/PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
foreach (['BescanviaRegal.php','Tastet.php','PagamentRegal.php','checkout-support/PayPackEditionSummary.php'] as $file) {
    require_once PrismaWebLayout::path($file);
}
$web = dirname(__DIR__);
$previousEnvironment = getenv('SIF_ENV');
$results = [];
$check = static function (string $name, bool $pass) use (&$results): void {
    $results[$name] = $pass;
};
final class RenderedWebValue
{
    public function __construct(private string $value) {}
    public function obtenirText(): string { return $this->value; }
    public function obtenirTextHTML(): string { return $this->value; }
    public function obtenirNumero(): string { return $this->value; }
}
$object = static function (string $class, array $properties): object {
    $reflection = new ReflectionClass($class);
    $value = $reflection->newInstanceWithoutConstructor();
    foreach ($properties as $property => $data) $reflection->getProperty($property)->setValue($value, $data);
    return $value;
};
// Evaluate only the three literal body/signature expressions, never the SMTP
// constructor. Allowed expressions contain strings, concatenation and the one
// pure origin resolver; no variables, I/O, constructor or transport can run.
$signature = static function (string $source, string $variable): string {
    $tokens = token_get_all($source, TOKEN_PARSE);
    for ($i = 0; $i < count($tokens); ++$i) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_VARIABLE || $tokens[$i][1] !== '$' . $variable) continue;
        $j = $i + 1;
        while (is_array($tokens[$j] ?? null) && $tokens[$j][0] === T_WHITESPACE) ++$j;
        if (($tokens[$j] ?? null) !== '=') continue;
        $expression = '';
        for (++$j; isset($tokens[$j]) && $tokens[$j] !== ';'; ++$j) {
            $token = $tokens[$j];
            if (is_array($token)) {
                if (!in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_STRING, T_DOUBLE_COLON, T_WHITESPACE], true)
                    || ($token[0] === T_STRING && !in_array($token[1], ['PrismaPayUrls','webBase'], true))) {
                    throw new RuntimeException('Unsafe mail signature expression');
                }
                $expression .= $token[1];
            } else {
                if (!in_array($token, ['.', '(', ')'], true)) throw new RuntimeException('Unsafe mail signature operator');
                $expression .= $token;
            }
        }
        return eval('return ' . $expression . ';');
    }
    throw new RuntimeException('Mail signature not found');
};
try {
    foreach (['development' => ['web-dev.prisma.cat','pay-dev.prisma.cat'],
        'preproduction' => ['web-pre.prisma.cat','pay-pre.prisma.cat'],
        'production' => ['www.prisma.cat','pay.prisma.cat']] as $environment => [$host,$payHost]) {
        putenv('SIF_ENV=' . $environment);
        $origin = 'https://' . $host;
        $gift = (new BescanviaRegal('ordinador'))->mostrarPaginaBescanviaRegal();
        $check($environment . '-real-gift-navigation', str_contains($gift, $origin . '/regal')
            && str_contains($gift, $origin . '/img/portades/bescanvia-curs.jpg'));
        $tastet = $object('Tastet', ['titol' => new RenderedWebValue('Tastet sintètic'), 'cursOrig' => null]);
        $tastetHtml = (new ReflectionMethod('Tastet','__mostrarSeccio1'))->invoke($tastet);
        $check($environment . '-real-tastet-navigation', str_contains($tastetHtml, $origin . '/tastets'));
        $summary = new PayPackEditionSummary('Curs sintètic','/cursos/prova',30,'2026-10-05','2026-10-27');
        $check($environment . '-real-pack-summary-link', str_contains($summary->mostrarEdicioPagamentPack(), $origin . '/cursos/prova'));
        $payment = $object('PagamentRegal', ['import'=>new RenderedWebValue('90.00'),
            'codiCurs'=>new RenderedWebValue('CURS'), 'codiRegal'=>new RenderedWebValue('REGAL'),
            'titol'=>new RenderedWebValue('Títol sintètic'), 'email'=>new RenderedWebValue('qa@example.test')]);
        $form = (new ReflectionMethod('PagamentRegal','__mostrarPagamentTargeta'))->invoke($payment,1);
        $check($environment . '-gift-post-targets-own-pay', str_contains($form, "action='https://" . $payHost . "/regal/efectuarPagament/' method='post'"));
        foreach (['codiCurs','codiRegal','titol','email'] as $field) {
            $check($environment . '-gift-field-' . $field, str_contains($form, "name='" . $field . "'"));
        }
        $error = (static function () use ($web): string {
            include $web . '/app/templates/vistes/paginaPagamentError.php';
            return $missatge;
        })();
        $check($environment . '-real-error-template-image', str_contains($error, $origin . '/img/error-pagament.png'));
        foreach (['MailSMTP','MailSMTPComvive','MailSMTPFile'] as $mailClass) {
            $source = file_get_contents($web . '/app/' . $mailClass . '.php');
            $body = $signature($source,'depart') . $signature($source,'xarxes') . $signature($source,'priv');
            $check($environment . '-' . $mailClass . '-actual-signature-expression', str_contains($body, $origin . '/img/social/firma/instagram.png')
                && str_contains($body, $origin . '/avis-legal') && str_contains($body, "href='" . $origin . "'"));
            $check($environment . '-' . $mailClass . '-external-identities-preserved', str_contains($body,'https://www.instagram.com/prisma.educacio/')
                && str_contains($body,'atencio.usuari@prisma.cat'));
            if ($environment !== 'production') $check($environment . '-' . $mailClass . '-no-production-html-links', !str_contains($body, 'https://www.prisma.cat'));
        }
    }
    $home = file_get_contents($web . '/public/css1619773569/home.min.css');
    $check('home-background-same-origin', str_contains($home, 'url(/img/slider/comptador-usuaris-home.jpg)')
        && !str_contains($home, 'https://www.prisma.cat'));
} finally {
    putenv($previousEnvironment === false ? 'SIF_ENV' : 'SIF_ENV=' . $previousEnvironment);
}
$failed = array_keys(array_filter($results, static fn (bool $passed): bool => !$passed));
echo json_encode(['scope'=>'ACTUAL_RENDERED_WEB_ORIGINS_SYNTHETIC_VALUES_NO_DB_OR_MAIL',
    'php'=>PHP_VERSION,'passed'=>count($results)-count($failed),'total'=>count($results),
    'failed'=>$failed,'realDatabaseOrSmtpOrRedsysCalled'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($failed === [] ? 0 : 1);
