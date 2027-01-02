<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/Slider.php';
require_once dirname(__DIR__) . '/app/Slideshow.php';
putenv('SIF_ENV=production');
function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function fakeSlide($image, $title = null): Slider {
    $s = (new ReflectionClass(Slider::class))->newInstanceWithoutConstructor();
    foreach (['img' => $image, 'titol' => $title] as $property => $value) {
        (new ReflectionProperty(Slider::class, $property))->setValue($s, $value);
    }
    return $s;
}
$image = new class {
    function obtenirLink() { return '/img/slide.jpg'; }
    function obtenirAlt() { return 'Bàner'; }
};
$withoutTitle = fakeSlide($image);
$withTitle = fakeSlide($image, new class {
    function obtenirText() { return 'Campanya'; }
});
$html = $withoutTitle->obtenirSlider(0);
check(str_contains($html, "carousel-item item-0  active"), 'image-only first active');
check(!str_contains($html, "class='titol font-weight-bold'"), 'missing title is optional');
check(str_contains($html, "srcset='https://www.prisma.cat/img/slide-1200.webp'"), 'valid desktop source');
check(str_contains($withTitle->obtenirSlider(1), "<p class='titol font-weight-bold'>Campanya</p>"), 'valid title markup');
$show = (new ReflectionClass(Slideshow::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(Slideshow::class, 'llista'))->setValue($show, [fakeSlide(null), $withoutTitle, $withTitle]);
(new ReflectionProperty(Slideshow::class, 'nElements'))->setValue($show, 3);
$html = $show->mostrarSlideShow();
check(substr_count($html, "data-slide-to=") === 2, 'indicators for rendered slides');
check(str_contains($html, "class='ml-1 mr-1 active'"), 'valid active indicator');
check(!str_contains($html, 'item-2'), 'visible indexes contiguous');
echo "WEB slideshow title and broken image regression PASS\n";
