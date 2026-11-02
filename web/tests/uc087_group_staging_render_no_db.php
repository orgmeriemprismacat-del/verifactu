<?php
declare(strict_types=1);
// PREPARED ONLY: native PHP execution remains expressly deferred.
// Direct render methods/Reflection only; no DB, HTTP, SMTP or payment effects.
require_once dirname(__DIR__) . '/app/Text.php';
require_once dirname(__DIR__) . '/app/DescompteGrup.php';
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
};
$group = new DescompteGrup('desktop');
$raw = '<img src=x onerror="PRIVATE_SCRIPT"> & O\'Neil "quoted"';
$group->afegirDadesAlumne($raw, $raw, ' ab.cd/12-34 ', $raw,
    $raw, $raw, $raw, $raw, 'Profile', 'Degree', 'Original comment', 'PASSAPORT', 'FR');
$before = serialize($group);
$rows = (new ReflectionProperty(DescompteGrup::class, 'dadesGrup'))->getValue($group);
$render = new ReflectionMethod(DescompteGrup::class, 'renderGroupParticipants');
$html = $render->invoke($group);
$check(!str_contains($html, '<img') && !str_contains($html, 'onerror="PRIVATE_SCRIPT"'), 'raw participant data cannot create HTML elements');
$check(str_contains($html, '&lt;img') && str_contains($html, '&quot;') && str_contains($html, '&#039;') && str_contains($html, '&amp;'), 'participant text and both quote styles escaped');
$check(str_contains($html, '<th scope=\'col\'>Document</th>') && str_contains($html, 'AB.CD/12-34'), 'template and canonical document remain readable');
$contact = $group->mostraFormulariDadesContacte('SYNTHETIC', 'centre-escolar', $raw, $raw, $raw, $raw, $raw, $raw, $raw, $raw, $raw);
$check(!str_contains($contact, '<img') && str_contains($contact, '&quot;') && str_contains($contact, '&#039;'), 'contact input attributes escape untrusted quotes/tags');
$check(serialize($group) === $before && $rows[0][0] === $raw && $rows[0][10] === 'Original comment', 'rendering never rewrites raw session data or replay fingerprint');
$marker = new ReflectionMethod(DescompteGrup::class, 'groupParticipantCountMarker');
$check($marker->invoke($group, 'staged') === "<input type='hidden' id='grup-participant-count' data-state='staged' value='1'>", 'count comes from actual staged participants');
$escape = new ReflectionMethod(DescompteGrup::class, 'groupHtml');
$check($escape->invoke(null, "\xC3(") === "\u{FFFD}(", 'malformed UTF8 substitutes instead of removing the safe view');
$check(html_entity_decode($escape->invoke(null, $raw), ENT_QUOTES | ENT_HTML5, 'UTF-8') === $raw, 'decoded visible field retains original punctuation');
echo json_encode(['checks' => $checks, 'passed' => true, 'execution' => 'unconnected prepared PHP rendering fixture']) . "\n";
