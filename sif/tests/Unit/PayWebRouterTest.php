<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Http\PayWebRouter;
use Prisma\Sif\Tests\Support\Assert;

final class PayWebRouterTest
{
    private function router(): PayWebRouter
    {
        return new PayWebRouter(require dirname(__DIR__, 2) . '/config/pay-web-routes.php');
    }

    public function testEveryTransactionalPagePreservesOpaqueKeysAndQueries(): void
    {
        $routes = require dirname(__DIR__, 2) . '/config/pay-web-routes.php';
        foreach ($routes['pages'] as $path => $file) {
            foreach (['GET', 'HEAD'] as $method) {
                $result = $this->router()->resolve('/' . $path . '/curs/a%2Bb%2Fc%3D?key=evil&x=1&x=2', $method);
                Assert::same(200, $result['status']);
                Assert::same($file, $result['file']);
                Assert::same('curs/a+b/c=', $result['key']);
            }
        }
    }

    public function testOriginalPackAndPaymentHashPathsAreRoutedWithoutChangingToken(): void
    {
        $cases = [
            ['/packs/confirmacio/v2.Example-_123', 'pagina_confirmacio_grup_automatic.php', 'v2.Example-_123'],
            ['/pagaments/synthetic+Base64/withSlash==', 'pagina_pagament_grup_automatic.php', 'synthetic+Base64/withSlash=='],
        ];
        foreach ($cases as [$path, $file, $token]) {
            $result = $this->router()->resolve($path, 'GET');
            Assert::same(200, $result['status']);
            Assert::same($file, $result['file']);
            Assert::same($token, $result['key']);
        }
    }

    public function testPostBodyIsNotMappedIntoQueryStringOrRedirected(): void
    {
        $routes = require dirname(__DIR__, 2) . '/config/pay-web-routes.php';
        foreach ($routes['post'] as $path => $file) {
            foreach (['', '/'] as $suffix) {
                Assert::same($file, $this->router()->resolve('/' . $path . $suffix . '?x=1', 'POST')['file']);
                Assert::same(405, $this->router()->resolve('/' . $path . $suffix, 'GET')['status']);
                Assert::same(405, $this->router()->resolve('/' . $path . $suffix, 'PUT')['status']);
            }
        }
        Assert::same(200, $this->router()->resolve('/packs/confirmacio/', 'POST')['status']);
        Assert::same('', $this->router()->resolve('/packs/confirmacio', 'GET')['key']);
    }

    public function testOnlyPostReachesLegacyCallbackAndBothBrowserReturnsWork(): void
    {
        $routes = require dirname(__DIR__, 2) . '/config/pay-web-routes.php';
        foreach ($routes['callbacks'] as $file) {
            Assert::same($file, $this->router()->resolve('/' . $file . '?idPag=123', 'POST')['file']);
            Assert::same(405, $this->router()->resolve('/' . $file, 'GET')['status']);
        }
        foreach ($routes['returns'] as $file) {
            foreach (['GET', 'POST'] as $method) {
                Assert::same($file, $this->router()->resolve('/' . $file, $method)['file']);
            }
        }
    }

    public function testPublicContentProbesBackupsAndArbitraryPhpStayUnreachable(): void
    {
        foreach ([
            '/', '/cursos/foo', '/inscripcions/foo', '/packs/foo', '/tallers/foo',
            '/confirmacioProva/key', '/pagamentProva/key', '/efectPagAutoProva/',
            '/pagamentsProva/key', '/efectPagGrupsAutoProva/', '/regal/pagamentProva/key',
            '/regal/efectuarPagamentProva/', '/bescanvia/confirmacioProva/key',
            '/.env', '/.git/config', '/private/config/runtime-secrets.ini',
            '/dump.sql', '/foo.log', '/backup.zip', '/inc/apiRedsys.php',
            '/ajax/enviarInscripcio.php', '/ajax/efectuarPagamentRegalAutomatic.php',
            '/pagina_efectuar_pagament_automatic.php', '/js1619773569/../Mail.php',
            '/pay-web.php', '/api/redsys/callback.php',
        ] as $path) {
            Assert::same(404, $this->router()->resolve($path, 'GET')['status']);
        }
        // "Prova" can occur inside an opaque token; it is not a test route.
        Assert::same(200, $this->router()->resolve('/confirmacio/AbProvaCd', 'GET')['status']);
    }

    public function testMappedRuntimeFilesExist(): void
    {
        $routes = require dirname(__DIR__, 2) . '/config/pay-web-routes.php';
        $root = dirname(__DIR__, 3) . '/web/';
        require_once dirname(__DIR__, 2) . '/src/Service/PayCheckoutIncludeAudit.php';
        foreach (['pages', 'post', 'callbacks', 'returns', 'ajax', 'scripts'] as $group) {
            foreach ($routes[$group] as $file) {
                $prefix = ['ajax' => 'ajax/', 'scripts' => 'js1619773569/'][$group] ?? '';
                if (!is_file(\Prisma\Sif\Service\PayCheckoutIncludeAudit::sourcePath(rtrim($root, '/'), $prefix . $file))) Assert::fail('Missing PAY runtime file: ' . $prefix . $file);
            }
        }
    }
}
