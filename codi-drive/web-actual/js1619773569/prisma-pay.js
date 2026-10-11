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
    root.PrismaPay = Object.freeze({
        url: function (path) {
            var host = hosts[root.location.hostname];
            if (!host) throw new Error('PAY_URL_HOST_NOT_CONFIGURED');
            if (typeof path !== 'string' || path[0] !== '/' || path.slice(0, 2) === '//'
                || /[\x00-\x20\\]/.test(path)) {
                throw new Error('INVALID_PAY_URL_PATH');
            }
            return 'https://' + host + path;
        }
    });
}(window));
