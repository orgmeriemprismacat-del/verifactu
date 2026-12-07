-- INTRANET-DEV. Manual: executar nomes despres de copiar els PNG reals al nou
-- directori intranet/private/assets/img/profiles/ al servidor, fora del public/.
-- Revisar el SELECT inicial, fer copia de seguretat dels valors i comprovar la BD.
-- No executar a PRE/PROD.

SELECT ID, USUARI, IMG_PERFIL
FROM intra_dev.usuaris
WHERE IMG_PERFIL LIKE '%40526355.jpg'
   OR IMG_PERFIL LIKE '%41532648.jpg'
   OR IMG_PERFIL LIKE '%41534353.jpg';

START TRANSACTION;

UPDATE intra_dev.usuaris SET IMG_PERFIL = '40526355.png'
WHERE IMG_PERFIL IN (
    '40526355.jpg', 'img/perfils/40526355.jpg', '/img/perfils/40526355.jpg',
    'intranet/img/perfils/40526355.jpg', '/intranet/img/perfils/40526355.jpg',
    'https://intranet.prisma.cat/img/perfils/40526355.jpg',
    'https://intranet-dev.prisma.cat/img/perfils/40526355.jpg',
    'https://campus.prisma.cat/intranet/img/perfils/40526355.jpg',
    '/private/assets/img/profiles/40526355.jpg'
);

UPDATE intra_dev.usuaris SET IMG_PERFIL = '41532648.png'
WHERE IMG_PERFIL IN (
    '41532648.jpg', 'img/perfils/41532648.jpg', '/img/perfils/41532648.jpg',
    'intranet/img/perfils/41532648.jpg', '/intranet/img/perfils/41532648.jpg',
    'https://intranet.prisma.cat/img/perfils/41532648.jpg',
    'https://intranet-dev.prisma.cat/img/perfils/41532648.jpg',
    'https://campus.prisma.cat/intranet/img/perfils/41532648.jpg',
    '/private/assets/img/profiles/41532648.jpg'
);

UPDATE intra_dev.usuaris SET IMG_PERFIL = '41534353.png'
WHERE IMG_PERFIL IN (
    '41534353.jpg', 'img/perfils/41534353.jpg', '/img/perfils/41534353.jpg',
    'intranet/img/perfils/41534353.jpg', '/intranet/img/perfils/41534353.jpg',
    'https://intranet.prisma.cat/img/perfils/41534353.jpg',
    'https://intranet-dev.prisma.cat/img/perfils/41534353.jpg',
    'https://campus.prisma.cat/intranet/img/perfils/41534353.jpg',
    '/private/assets/img/profiles/41534353.jpg'
);

COMMIT;

SELECT ID, USUARI, IMG_PERFIL
FROM intra_dev.usuaris
WHERE IMG_PERFIL IN ('40526355.png', '41532648.png', '41534353.png');
