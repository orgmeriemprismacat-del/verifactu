<?php
require_once __DIR__ . '/../app/PrismaFormFields.php';
function check($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
}
$html = PrismaFormFields::control('desti', 'Per a qui', 'text', true, 'desti_erroni', ['value' => "<script>'&", 'autofocus' => true], true);
foreach (["for='desti'", "id='desti'", "name='desti'", "required aria-required='true'", "aria-describedby='desti_erroni'", '&lt;script&gt;', '&#039;', '&amp;'] as $part) {
    check(str_contains($html, $part), 'missing '.$part);
}
check(!str_contains($html, '<script>'), 'unsafe value');
$html = PrismaFormFields::control('dedicatoria', 'Dedicatòria', 'textarea', false, 'text_dedicatoria_ma', ['value' => '</textarea><script>'], true);
check(!str_contains($html, ' required'), 'optional field required');
check(!str_contains($html, '<script>'), 'textarea breakout');
check(str_contains($html, '&lt;/textarea&gt;'), 'textarea escape');
check(!str_contains($html, "type='textarea'"), 'invalid textarea type');
foreach ([50, 150] as $limit) {
    $html = PrismaFormFields::control('cp', 'Codi postal', 'text', true, 'cp_erroni', ['maxlength' => $limit, 'autocomplete' => 'off']);
    check(str_contains($html, "maxlength='".$limit."'"), 'postal limit');
    check(str_contains($html, "autocomplete='off'"), 'postal autocomplete policy');
}
$options = "<li id='perfil-altres'><a href='#'>Altres</a></li>";
$legacy = PrismaFormFields::selector('perfil', 'Estic treballant a', $options, '', 'perfil_erroni', true);
check(str_contains($legacy, ">Estic treballant a</span>"), 'legacy prompt must not acquire an asterisk');
check(str_contains($legacy, $options), 'legacy option IDs must remain unchanged');
check(str_contains($legacy, "id='perfil_erroni'"), 'legacy error target');
$course = PrismaFormFields::selector('perfil', 'Estic treballant a', $options, 'listPerfil', 'perfil_erroni');
check(str_contains($course, "<span class='req ml-1'>*</span>"), 'CURS required indicator');
check(str_contains($course, "id='listPerfil'"), 'CURS list ID');
echo "Shared field and selector renderer contract PASS\n";
