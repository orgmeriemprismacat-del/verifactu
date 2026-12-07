<?php
declare(strict_types=1);

// Verifica l'ordenació real de LlistatCursos sense MySQL ni cookies.
// Les dues classes són dobles de prova: el constructor real no s'executa aquí.
final class HomeCatalogTestText {
    public function __construct(private string $text) {}
    public function obtenirText(): string { return $this->text; }
}
class Curs {
    public function __construct(private string $code) {}
    public function obtenirCodi(): HomeCatalogTestText { return new HomeCatalogTestText($this->code); }
}
class Pack {
    public function __construct(private string $id) {}
    public function obtenirIdPack(): HomeCatalogTestText { return new HomeCatalogTestText($this->id); }
}
require_once __DIR__ . '/../app/LlistatCursos.php';

function ensure(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function ids(array $items): array {
    return array_map(static function (object $item): string {
        return $item instanceof Curs
            ? 'C' . $item->obtenirCodi()->obtenirText()
            : 'P' . $item->obtenirIdPack()->obtenirText();
    }, $items);
}
function ordered(array $items, string $seed): array {
    $list = new LlistatCursos($items);
    $list->ordenaAleatoriamentEstable($seed);
    return ids($list->getList());
}

$courses = [];
foreach (range(1, 25) as $n) $courses[] = new Curs(sprintf('%03d', $n));
$packs = [];
foreach (range(1, 8) as $n) $packs[] = new Pack((string) $n);

$seed = 'fix112026sessionless';
$first = array_merge(ordered($courses, $seed), ordered($packs, $seed));
$second = array_merge(ordered(array_reverse($courses), $seed), ordered(array_reverse($packs), $seed));
ensure(count($first) === 33 && $first === $second,
    'Mateixa llavor ha de donar les mateixes posicions fins i tot amb SQL en ordre diferent');
ensure(count(array_unique($first)) === 33, 'No hi ha duplicats al catàleg original');

// Tres pagines de 9 elements i una quarta de 6, amb cap element perdut.
$pages = array_chunk($first, 9);
ensure(array_map('count', $pages) === [9, 9, 9, 6],
    'El nombre d'elements de cada pagina ha de ser 9/9/9/6');
ensure(array_merge(...$pages) === $first, 'Les pagines consecutives cobreixen tot el catàleg');
ensure(count(array_intersect($pages[0], $pages[1])) === 0,
    'Pàgina 1 i 2 no han de repetir cursos');
ensure(count(array_intersect($pages[1], $pages[2])) === 0,
    'Pàgina 2 i 3 no han de repetir cursos');

ensure(ordered([], $seed) === [], 'Catàleg buit sense TypeError');
ensure(ordered($courses, 'otherfixedseed') !== ordered($courses, $seed),
    'Una visita nova pot tenir un ordre aleatori diferent');

$endpoint = file_get_contents(__DIR__ . '/../public/ajax/mostrar_bloc_cursos.php');
$js = file_get_contents(__DIR__ . '/../public/js1619773569/mostrarHome.min.js');
$index = file_get_contents(__DIR__ . '/../public/index.php');
ensure(is_string($endpoint) && is_string($js) && is_string($index),
    'Els fitxers de la portada han de ser llegibles');
ensure(!str_contains($endpoint, 'session_start(')
    && !str_contains($endpoint, '$_SESSION')
    && !str_contains($endpoint, 'unserialize('),
    'No s'han de recuperar objectes del catàleg de PHPSESSID');
ensure(str_contains($endpoint, "preg_match('/^[a-z0-9]{8,40}$/D', " . '$ordreSeed)'),
    'Validació de llavor de visualització');
ensure(str_contains($endpoint, '$pagina = min($pagina, max(1, $numPagines))'),
    'Les pàgines fora de rang es limiten al rang real');
ensure(str_contains($js, 'ordreSeed: homeCatalogSeed')
    && str_contains($index, 'mostrarHome.min.js?ver=20.7'),
    'El navegador envia la mateixa llavor i actualitza el bundle');

echo "WEB home catalog stateless pagination: 1/2/3/4, empty, stable seed PASS\n";
