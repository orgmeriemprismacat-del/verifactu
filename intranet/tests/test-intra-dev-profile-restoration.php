<?php
declare(strict_types=1);

/** Offline static checks: original profile route, markup and private photo scope. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
require_once $root . '/app/IntranetProfileImages.php';
require_once $root . '/app/IntranetDevHome.php';
$errors = [];
$check = static function (bool $ok, string $why) use (&$errors): void { if (!$ok) $errors[] = $why; };
$check(IntranetProfileImages::approvedFilename('https://intranet.prisma.cat/img/perfils/77922662.jpg') === '77922662.jpg', 'normal photo');
$check(IntranetProfileImages::approvedFilename('https://campus.prisma.cat/intranet/img/perfils/40526355.jpg') === '40526355.jpg', 'legacy reference awaiting normalization');
$check(IntranetProfileImages::approvedFilename('/img/perfils/meriem-rol-altres.jpg') === 'meriem-rol-altres.jpg', 'relative photo');
$check(IntranetProfileImages::approvedFilename('77922662.jpg') === '77922662.jpg', 'bare local JPG filename');
$check(IntranetProfileImages::approvedFilename('admin.jpg') === 'admin.jpg', 'bare role JPG filename');
$check(IntranetProfileImages::approvedFilename('meriem-rol-altres.jpg') === 'meriem-rol-altres.jpg', 'bare custom role filename');
$check(IntranetProfileImages::approvedFilename('40526355.jpg') === '40526355.jpg', 'no hardcoded filename aliases');
$check(IntranetProfileImages::approvedFilename('40526355.png') === '40526355.png', 'canonical PNG basename');
$check(IntranetProfileImages::approvedFilename('/img/perfils/41532648.png') === '41532648.png', 'canonical PNG URL');
$check(IntranetProfileImages::privatePath('40526355.png') !== null, 'canonical PNG remains private');

foreach (['https://example.org/img/perfils/77922662.jpg', 'javascript:alert(1)', '/img/perfils/../secret.jpg',
    'https://intranet.prisma.cat.evil.test/img/perfils/77922662.jpg', 'admin.jpg?raw=1', '../admin.jpg', 'some/subdir/admin.jpg',
    '/private/media/assets/img/profiles/admin.jpg', 'https://example.com/img/perfils/admin.jpg', 'Admin.JPG'] as $invalid) {
    $check(IntranetProfileImages::approvedFilename($invalid) === null, 'unsafe photo reference: ' . $invalid);
}
$check(IntranetProfileImages::approvedFilename('new-employee_2026.png') === 'new-employee_2026.png',
    'dynamic file names allowed without code changes');
$check(IntranetProfileImages::approvedFilename('/img/perfils/not-reviewed.jpg') === 'not-reviewed.jpg',
    'legacy in-scope path without filename allowlist');
$check(IntranetProfileImages::approvedFilename('/private/assets/img/profiles/new-employee_2026.png') === 'new-employee_2026.png',
    'canonical private storage path accepted as database reference');
$check(str_ends_with(IntranetProfileImages::privatePath('new-employee_2026.png') ?? '',
    '/private/assets/img/profiles/new-employee_2026.png'), 'new directory outside public/');
$check(IntranetProfileImages::privatePath('../admin.jpg') === null, 'no arbitrary filesystem paths');
$check(!str_contains(file_get_contents($root . '/app/IntranetProfileImages.php'), 'LEGACY_TO_LOCAL'),
    'no fixed photo-name map');
$home = file_get_contents($root . '/app/IntranetDevHome.php');
$access = file_get_contents($root . '/app/IntranetDevAccess.php');
$rules = file_get_contents($root . '/public/.htaccess');
$css = file_get_contents($root . '/public/css/perfil-info.css');
$check(str_contains($home, 'href="/perfil/mostra-perfil/"'), 'original anchors');
$check(!str_contains($home, 'href="/?vista=perfil"'), 'deprecated query anchor not emitted');
$check(str_contains($rules, 'RewriteRule ^perfil/mostra-perfil/?$ index.php?vista=perfil [END,QSA]'), 'same authenticated front controller');
$check(str_contains($access, 'IntranetProfileImages::approvedFilename($imageReference)'), 'avatar bound to DB value');
$check(str_contains($access, 'hash_equals($expectedAvatar, $filename)'), 'avatar self only');
$check(str_contains($access, '/css/perfil-info.css?v='), 'profile CSS loaded with cache-busting');
$check(str_contains($css, '#content-page .prisma-profile-roles .rol-1'), 'original role palette');
$check(str_contains($css, '#content-page .prisma-profile-roles .rol-78'), 'superadmin role color');
// Profile remains a personal shortcut (photo/name), not a duplicate sidebar
// entry even after SUPERADMIN ID 78 became visible to all apartats.
$isSidebarSection = new ReflectionMethod(IntranetDevHome::class, 'isSidebarSection');
$check(!$isSidebarSection->invoke(null, ['URL'=>'/perfil/mostra-perfil/']),
    'profile not a sidebar section');
$check(!$isSidebarSection->invoke(null, ['URL'=>'/perfil/mostra-perfil']),
    'profile path without slash not a sidebar section');
$check($isSidebarSection->invoke(null, ['URL'=>'/developer/gestionar-accessos/']),
    'new access manager is a sidebar section');
$tree = new ReflectionMethod(IntranetDevHome::class, 'tree');
$menu = $tree->invoke(null, [
    ['ID'=>21, 'ID_NIVELL_PARE'=>0, 'URL'=>'/perfil/mostra-perfil/',
      'ICONA'=>'<i class="material-icons">person</i>', 'NOM'=>'Perfil'],
    ['ID'=>50, 'ID_NIVELL_PARE'=>0, 'URL'=>'/devolper/',
      'ICONA'=>'<i class="material-icons">code</i>', 'NOM'=>'Developer'],
    ['ID'=>125, 'ID_NIVELL_PARE'=>50, 'URL'=>'/developer/gestionar-accessos/',
      'ICONA'=>'<i class="material-icons">settings</i>', 'NOM'=>'Gestionar accessos']
]);
$check(!str_contains($menu, '>Perfil</span>'), 'sidebar does not list Perfil');
$check(!str_contains($menu, 'href="/perfil/mostra-perfil/"'), 'sidebar has no duplicate profile link');
$check(str_contains($menu, 'href="/developer/gestionar-accessos/"'),
    'manager remains in Developer submenu');
$check(str_contains($menu, '>Developer</span>') && str_contains($menu, '>Gestionar accessos</span>')
    && str_contains($menu, '<details class="nav-group">'),
    'Developer group and Gestionar accessos child rendered');
$check(!str_contains($menu, '>Superadministració</span>'),
    'no duplicate top-level Superadministració');

// When the existing Developer section itself points to the calendar,
// nesting the access manager must NOT destroy its old calendar link.
$developerCalendarMenu = $tree->invoke(null, [
    ['ID'=>50, 'ID_NIVELL_PARE'=>0, 'URL'=>'/devolper/calendar/',
      'ICONA'=>'<i class="material-icons">event</i>', 'NOM'=>'Developer'],
    ['ID'=>125, 'ID_NIVELL_PARE'=>50, 'URL'=>'/developer/gestionar-accessos/',
      'ICONA'=>'<i class="material-icons">settings</i>', 'NOM'=>'Gestionar accessos']
]);
$check(str_contains($developerCalendarMenu, 'href="/?apartat=50"'),
    'Developer old calendar action preserved in submenu');
$check(str_contains($developerCalendarMenu,
    'href="/developer/gestionar-accessos/"'), 'Developer access manager remains nested');


$method = new ReflectionMethod(IntranetDevHome::class, 'profile');
$html = $method->invoke(null, ['NOM'=>'<script>x</script>', 'COGNOMS'=>'Prova',
    'DEPARTAMENT'=>'Informàtic', 'IMG_PERFIL'=>'javascript:alert(1)'],
    '<span class="rols rol-1">Administrador</span>');
$check(str_contains($html, 'DADES DEL PERFIL'), 'original title');
$check(str_contains($html, 'DADES DE L&#039;USUARI'), 'original details');
$check(str_contains($html, 'CANVI DE CONTRASENYA') && str_contains($html, ' disabled '), 'legacy password button disabled');
$check(str_contains($html, '&lt;script&gt;x&lt;/script&gt;'), 'user HTML escapes');
$check(!str_contains($html, '<ul>'), 'no broken bullet roles');
$check(str_contains($html, 'prisma-profile-roles'), 'role badges');
echo json_encode(['test'=>'INTRA_DEV_PROFILE_RESTORATION',
    'status'=>$errors===[]?'PASS_STATIC_HTTP_PENDING':'FAIL',
    'errors'=>$errors,'http_verified'=>false], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
exit($errors === [] ? 0 : 2);
