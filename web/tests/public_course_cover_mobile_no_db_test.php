<?php
declare(strict_types=1);

// Regression: a video may not replace the course cover on mobile.
// Run: php web/tests/public_course_cover_mobile_no_db_test.php
// No MySQL, browser, FTP or YouTube connection required.
require_once __DIR__ . '/../app/Info.php';

putenv('SIF_ENV=development');

function requireCover(bool $ok, string $case): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $case);
    }
}

final class CourseCoverFixture extends Info
{
    public function __construct(string $device, bool $withVideo, bool $withCover = true)
    {
        $this->dispositiu = $device;
        $this->sincron = 0;
        $this->img_large = $withCover ? new class {
            public function obtenirLink(): string
            {
                return '/img/covers/diversitat-linguistica-aula-adquisicio-catala-castella.jpg';
            }
            public function obtenirVersio(): string
            {
                return '2026-11-02';
            }
            public function obtenirAlt(): string
            {
                return 'Portada <de> "curs"';
            }
        } : null;
        $this->video = $withVideo ? new class {
            public function mostrarVideo(): string
            {
                return 'VIDEO_FALLBACK';
            }
        } : null;
    }

    public function cursEsMixt()
    {
        return false;
    }

    protected function __etiquetaNomesEstiu()
    {
        return '';
    }
}

$mobileWithVideo = (new CourseCoverFixture('mobil', true))->mostrarImgLargeInfo();
requireCover(str_contains($mobileWithVideo, "id='img_llarga'"), 'mobile cover wrapper');
requireCover(str_contains($mobileWithVideo, '<img '), 'mobile cover image is rendered even with video');
requireCover(str_contains($mobileWithVideo, 'https://web-dev.prisma.cat/img/covers/diversitat-linguistica-aula-adquisicio-catala-castella.jpg?ver=2026-11-02'), 'real cover URL with cache version');
requireCover(str_contains($mobileWithVideo, 'alt=\'Portada &lt;de&gt; &quot;curs&quot;\''), 'cover alt escaped');
requireCover(!str_contains($mobileWithVideo, 'VIDEO_FALLBACK'), 'video does not replace mobile cover');
requireCover(!str_contains($mobileWithVideo, '-400.'), 'missing resized variants are not requested');

$mobileWithoutVideo = (new CourseCoverFixture('mobil', false))->mostrarImgLargeInfo();
requireCover(str_contains($mobileWithoutVideo, '<img '), 'mobile cover without video');
$desktopWithVideo = (new CourseCoverFixture('ordinador', true))->mostrarImgLargeInfo();
requireCover(str_contains($desktopWithVideo, '<img '), 'desktop cover retained');
requireCover(!str_contains($desktopWithVideo, 'VIDEO_FALLBACK'), 'desktop cover not replaced');

$videoOnly = (new CourseCoverFixture('mobil', true, false))->mostrarImgLargeInfo();
requireCover($videoOnly === 'VIDEO_FALLBACK', 'video-only legacy mobile fallback');

$source = (string) file_get_contents(__DIR__ . '/../app/Info.php');
requireCover(str_contains($source, '$contingutMov .= $video->mostrarVideo();'),
    'mobile presentation video remains in description');
requireCover(str_contains($source, "elseif ($this->img_large !== null)"),
    'avoid duplicate presentation video when banner fallback is active');

echo "WEB mobile course cover and description video: OK\n";
