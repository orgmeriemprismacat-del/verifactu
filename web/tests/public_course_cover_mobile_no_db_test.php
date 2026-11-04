<?php
declare(strict_types=1);

/**
 * Regression for PrisMa course detail: video-first mobile header with poster.
 * No database or YouTube requests. Run from repository root:
 *   php web/tests/public_course_cover_mobile_no_db_test.php
 */
require_once __DIR__ . '/../app/Info.php';
require_once __DIR__ . '/../app/Video.php';
require_once __DIR__ . '/../app/Text.php';
putenv('SIF_ENV=development');

function mustHave(bool $ok, string $case): void
{
    if (!$ok) throw new RuntimeException('FAIL: ' . $case);
}

final class LocalImageFixture
{
    private string $url;
    public function __construct(string $url) { $this->url = $url; }
    public function obtenirLink(): string { return $this->url; }
    public function obtenirVersio(): string { return '2026-11-03'; }
    public function obtenirAlt(): string { return 'Caràtula "del" <vídeo>'; }
}

function videoFixture($poster): Video
{
    $video = (new ReflectionClass(Video::class))->newInstanceWithoutConstructor();
    $id = new ReflectionProperty(Video::class, 'codi');
    $id->setAccessible(true);
    $id->setValue($video, new Text('aBcD0123_-4'));
    $cover = new ReflectionProperty(Video::class, 'caratula');
    $cover->setAccessible(true);
    $cover->setValue($video, $poster);
    return $video;
}

final class InfoVideoFixture extends Info
{
    public function __construct(string $device, $video, $courseImage)
    {
        $this->dispositiu = $device;
        $this->video = $video;
        $this->img_large = $courseImage;
        $this->sincron = 0;
    }
    public function cursEsMixt() { return false; }
    protected function __etiquetaNomesEstiu() { return ''; }
}

$coverFile = __DIR__ . '/../public/img/covers/diversitat-linguistica-aula-adquisicio-catala-castella.jpg';
mustHave(is_file($coverFile), 'the local course cover asset is present in checkout');
$cover = new LocalImageFixture('/img/covers/diversitat-linguistica-aula-adquisicio-catala-castella.jpg');

$withPoster = videoFixture(new LocalImageFixture('https://www.prisma.cat/img/covers/diversitat-linguistica-aula-adquisicio-catala-castella.jpg'));
$mobile = (new InfoVideoFixture('mobil', $withPoster, $cover))->mostrarImgLargeInfo();
mustHave(str_contains($mobile, "id='video-presentacio'"), 'mobile opens with presentation player');
mustHave(str_contains($mobile, 'video-portada-mobil'), 'mobile video poster ratio class');
mustHave(str_contains($mobile, 'https://web-dev.prisma.cat/img/covers/diversitat-linguistica-aula-adquisicio-catala-castella.jpg?ver=2026-11-03'), 'video image uses the current WEB host');
mustHave(!str_contains($mobile, 'https://www.prisma.cat/img/'), 'no fixed production cover');
mustHave(str_contains($mobile, 'alt=\'Caràtula &quot;del&quot; &lt;vídeo&gt;\''), 'poster alt is HTML-escaped');
mustHave(str_contains($mobile, 'youtube-btn'), 'accessible play button shown on poster');
mustHave(str_contains($mobile, "data-prisma-lazy-video='1'"), 'mobile player is deferred');
mustHave(str_contains($mobile, "data-youtube-id='aBcD0123_-4'"), 'validated video ID is available for the click');
mustHave(!str_contains($mobile, '<iframe'), 'no iframe is emitted before Play');
mustHave(!str_contains($mobile, 'youtube-nocookie.com'), 'no external player resource before Play');
mustHave(!str_contains($mobile, "id='img_llarga'"), 'do not swap video for course banner');

$withoutPoster = videoFixture(new LocalImageFixture('/img/covers/prisma-video-poster-does-not-exist.jpg'));
$fallback = (new InfoVideoFixture('mobil', $withoutPoster, $cover))->mostrarImgLargeInfo();
mustHave(str_contains($fallback, 'https://web-dev.prisma.cat/img/covers/diversitat-linguistica-aula-adquisicio-catala-castella.jpg'), 'missing video poster falls back to course cover');
$noLocalPoster = videoFixture(null)->mostrarVideoInfo(null, true, true);
mustHave(str_contains($noLocalPoster, 'prisma-video-poster-fallback'), 'missing local cover uses a local-only poster');
mustHave(!str_contains($noLocalPoster, 'i.ytimg.com'), 'lazy fallback does not request YouTube thumbnail');
mustHave(!str_contains($noLocalPoster, '<iframe'), 'lazy fallback does not request a YouTube player');

$legacyVideo = $withPoster->mostrarVideoInfo();
mustHave(str_contains($legacyVideo, '<iframe'), 'PACK/legacy presentation players retain their original eager embed');
mustHave(!str_contains($legacyVideo, 'data-prisma-lazy-video'), 'legacy consumers are not silently opted into lazy loading');

$noVideo = (new InfoVideoFixture('mobil', null, $cover))->mostrarImgLargeInfo();
mustHave(str_contains($noVideo, "id='img_llarga'"), 'mobile with no video opens with image');
mustHave(!str_contains($noVideo, 'video-portada-mobil'), 'no video player without course video');

$desktop = (new InfoVideoFixture('ordinador', $withPoster, $cover))->mostrarImgLargeInfo();
mustHave(str_contains($desktop, "id='img_llarga'"), 'desktop banner remains as before');
mustHave(!str_contains($desktop, 'video-portada-mobil'), 'no mobile player on desktop header');

$infoSource = (string) file_get_contents(__DIR__ . '/../app/Info.php');
mustHave(str_contains($infoSource, 'mostrarVideoInfo($this->img_large, true, true)'), 'mobile video-first branch uses deferred loading');
mustHave(substr_count($infoSource, 'mostrarVideoInfo(null, false, true)') === 2, 'desktop course tabs defer YouTube too');
mustHave(!str_contains($infoSource, '$contingutMov .= $video->mostrarVideo();'), 'no mobile duplicate inside Descripció');
mustHave(str_contains($infoSource, 'if ($video != null && !$this->__isMobile())'), 'mobile does not render a second hidden player');

$page = (string) file_get_contents(__DIR__ . '/../public/pagina_curs.php');
$css = (string) file_get_contents(__DIR__ . '/../public/css1619773569/info.min.css');
mustHave(str_contains($page, '/info.min.css?ver=8.7'), 'course page busts old stylesheet cache');
mustHave(str_contains($page, '/mostrarCurs.min.js?ver=9.1'), 'legacy handler cache invalidation');
mustHave(str_contains($page, '/prisma-course-lazy-video.js?ver=1'), 'deferred click script included');
mustHave(str_contains($css, '#prisma-curs .info-titol h1'), 'smaller scoped mobile title');
mustHave(str_contains($css, '#prisma-curs .info-titol .curs-linia'), 'smaller mobile course type');
mustHave(str_contains($css, '#contingut_curs{padding-bottom:'), 'fixed footer has safe scroll clearance');
mustHave(str_contains($css, '.video-responsive.video-portada-mobil'), 'mobile poster 16:9 style exists');

echo "WEB mobile course hero: poster, deferred iframe, typography and legacy compatibility OK\n";
