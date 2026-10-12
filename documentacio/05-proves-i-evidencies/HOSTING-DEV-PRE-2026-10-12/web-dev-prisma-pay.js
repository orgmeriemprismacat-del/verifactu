// PrisMa project helper, introduced for the WEB/PAY domain split (not a library).
// url() targets payment; webUrl() targets public content/assets of the same environment.
(function (root) {
    'use strict';
    var hosts = {
        'www.prisma.cat': 'pay.prisma.cat',
        'prisma.cat': 'pay.prisma.cat',
        'pay.prisma.cat': 'pay.prisma.cat',
        'web-dev.prisma.cat': 'pay-dev.prisma.cat',
        'pay-dev.prisma.cat': 'pay-dev.prisma.cat',
        'web-pre.prisma.cat': 'pay-pre.prisma.cat',
        'pay-pre.prisma.cat': 'pay-pre.prisma.cat',
        'pay-test.prisma.cat': 'pay-test.prisma.cat'
    };
    var webHosts = {
        'www.prisma.cat': 'www.prisma.cat',
        'prisma.cat': 'www.prisma.cat',
        'pay.prisma.cat': 'www.prisma.cat',
        'web-dev.prisma.cat': 'web-dev.prisma.cat',
        'pay-dev.prisma.cat': 'web-dev.prisma.cat',
        'web-pre.prisma.cat': 'web-pre.prisma.cat',
        'pay-pre.prisma.cat': 'web-pre.prisma.cat'
    };
    function urlFor(mapping, path, error) {
        var host = mapping[root.location.hostname];
        if (!host) throw new Error(error);
        if (typeof path !== 'string' || path[0] !== '/' || path.slice(0, 2) === '//'
            || /[\x00-\x20\\]/.test(path)) {
            throw new Error('INVALID_PAY_URL_PATH');
        }
        return 'https://' + host + path;
    }
    root.PrismaPay = Object.freeze({
        url: function (path) {
            return urlFor(hosts, path, 'PAY_URL_HOST_NOT_CONFIGURED');
        },
        webUrl: function (path) {
            return urlFor(webHosts, path, 'WEB_URL_HOST_NOT_CONFIGURED');
        }
    });
}(window));
