-- PRISMA | NOMÉS LECTURA / INTRANET DEV / 2026-11-05
-- Preflight obligatori abans de normalitzar usuaris.IMG_PERFIL.
-- No modifica res, ni consulta PASSWORD/ROLS.
-- Els noms no reconeguts continuen sense modificar fins a revisió.
USE `intra_dev`;

SELECT
    u.ID,
    u.USUARI,
    u.IMG_PERFIL,
    CASE WHEN (
      REGEXP_LIKE(TRIM(u.IMG_PERFIL), '^[A-Za-z0-9_-]+[.](jpg|png)$', 'c')
      OR REGEXP_LIKE(TRIM(u.IMG_PERFIL),
          '^((https://campus[.]prisma[.]cat/intranet|https://intranet(-dev)?[.]prisma[.]cat)?/)?(intranet/)?img/perfils/[A-Za-z0-9_-]+[.](jpg|png)$', 'c')
    )
    AND BINARY SUBSTRING_INDEX(TRIM(u.IMG_PERFIL), '/', -1) IN (
      '40342476.jpg',
      '40360802.jpg',
      '40526355.jpg',
      '41532648.jpg',
      '41534353.jpg',
      '41603025.jpg',
      '41743111.jpg',
      '45171998.jpg',
      '77922662.jpg',
      'admin.jpg',
      'albus-dumbledore.jpg',
      'coord_pablo.jpg',
      'meriem-rol-altres.jpg',
      'secre_cristina.jpg',
      'testing.jpg',
      '40526355.png',
      '41532648.png',
      '41534353.png'
    )
       THEN CASE BINARY SUBSTRING_INDEX(TRIM(u.IMG_PERFIL), '/', -1)
        WHEN '40526355.jpg' THEN '40526355.png'
        WHEN '41532648.jpg' THEN '41532648.png'
        WHEN '41534353.jpg' THEN '41534353.png'
        ELSE SUBSTRING_INDEX(TRIM(u.IMG_PERFIL), '/', -1)
      END
       ELSE NULL
    END AS NOM_CANONIC_CANDIDAT,
    CASE WHEN (
      REGEXP_LIKE(TRIM(u.IMG_PERFIL), '^[A-Za-z0-9_-]+[.](jpg|png)$', 'c')
      OR REGEXP_LIKE(TRIM(u.IMG_PERFIL),
          '^((https://campus[.]prisma[.]cat/intranet|https://intranet(-dev)?[.]prisma[.]cat)?/)?(intranet/)?img/perfils/[A-Za-z0-9_-]+[.](jpg|png)$', 'c')
    )
    AND BINARY SUBSTRING_INDEX(TRIM(u.IMG_PERFIL), '/', -1) IN (
      '40342476.jpg',
      '40360802.jpg',
      '40526355.jpg',
      '41532648.jpg',
      '41534353.jpg',
      '41603025.jpg',
      '41743111.jpg',
      '45171998.jpg',
      '77922662.jpg',
      'admin.jpg',
      'albus-dumbledore.jpg',
      'coord_pablo.jpg',
      'meriem-rol-altres.jpg',
      'secre_cristina.jpg',
      'testing.jpg',
      '40526355.png',
      '41532648.png',
      '41534353.png'
    )
       THEN 'AUTORITZAT'
       ELSE 'REVISAR_MANUALMENT'
    END AS ESTAT
FROM `intra_dev`.`usuaris` AS u
WHERE u.IMG_PERFIL IS NOT NULL AND TRIM(u.IMG_PERFIL) <> ''
ORDER BY (ESTAT = 'REVISAR_MANUALMENT') DESC, u.ID;

-- Confirmar també que la imatge existeix físicament a:
-- intranet/private/media/assets/img/profiles/<NOM_CANONIC_CANDIDAT>
-- El preflight SQL no pot verificar la presència ni el MIME dels fitxers.
