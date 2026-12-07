-- PRISMA | EXECUCIÓ MANUAL / NOMÉS `intra_dev` / 2026-11-05
-- NO s'executa automàticament amb el deploy ni al CI.
-- PREREQUISITS:
-- (1) Fer i verificar una còpia de seguretat de `intra_dev.usuaris`.
-- (2) Executar el preflight read-only de diagnostics i revisar excepcions.
-- (3) Desplegar primer el nou IntranetProfileImages.php que accepta noms simples.
-- (4) Verificar els fitxers reals a private/media/assets/img/profiles/.
-- No tocar PASSWORD, ROLS, ID ni claus foranes. No fer DROP, DELETE ni REPLACE.
-- Compatibilitat: URL antiga o nom simple autoritzat; els 3 .jpg legacy
-- resolen a un fitxer .png real; la migració els normalitza al .png.
USE `intra_dev`;

START TRANSACTION;

UPDATE `intra_dev`.`usuaris` AS u
SET u.IMG_PERFIL = CASE BINARY SUBSTRING_INDEX(TRIM(u.IMG_PERFIL), '/', -1)
        WHEN '40526355.jpg' THEN '40526355.png'
        WHEN '41532648.jpg' THEN '41532648.png'
        WHEN '41534353.jpg' THEN '41534353.png'
        ELSE SUBSTRING_INDEX(TRIM(u.IMG_PERFIL), '/', -1)
      END
WHERE (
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
    );

SELECT ROW_COUNT() AS files_IMG_PERFIL_actualitzades;
COMMIT;

-- Postflight: detectar valors que continuen requerint revisió manual.
-- Aquests NO s'han reescrit.
SELECT u.ID, u.USUARI, u.IMG_PERFIL
FROM `intra_dev`.`usuaris` AS u
WHERE u.IMG_PERFIL IS NOT NULL
  AND TRIM(u.IMG_PERFIL) <> ''
  AND NOT ((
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
    ))
ORDER BY u.ID;

-- Assignació VOLUNTÀRIA, NO executada per la migració:
-- UPDATE `intra_dev`.`usuaris`
-- SET IMG_PERFIL = 'meriem-rol-altres.jpg'
-- WHERE ID = 17 AND USUARI = 'meriem_developer';
