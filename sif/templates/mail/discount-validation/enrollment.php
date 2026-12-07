<?php
/**
 * Promoted selectively from original/intranet/Intranet.php:
 * sendMsgValidatCurosDescomptes / sendMsgValidatCurosProfessorNovell.
 * Data are escaped by $e; only code-owned template fragments are HTML.
 * Subjects stay in the composer, like the original controller.
 */
$approved = $event['decision'] === 'APPROVED';
$name = trim($data['student_name'] . ' ' . $data['student_surname']);
$description = match ($originalType) {
    4 => 'la teva afiliació a la USOC',
    5 => 'un carnet de discapacitat > 33%',
    6 => 'un carnet de família nombrosa',
    7 => 'un carnet de família monoparental',
    8 => 'una acreditació de la situació de víctima de violència de gènere',
    default => '',
};
$discountText = match ($data['discount_type']) {
    1 => ' (per ser alumne/a de PrisMa)',
    2 => ' (per ser titular del Carnet Jove)',
    3 => ' (pel descompte de Jornada)',
    4 => $data['discount_status'] === 1 ? ' (per ser afiliat a la USOC)' : '',
    5 => $data['discount_status'] === 1 ? " (per ser titular d'un carnet de discapacitat > 33%)" : '',
    6 => $data['discount_status'] === 1 ? " (per ser titular d'un carnet de família nombrosa)" : '',
    7 => $data['discount_status'] === 1 ? " (per ser titular d'un carnet de família monoparental)" : '',
    8 => $data['discount_status'] === 1 ? ' (per la situació de víctima de violència de gènere)' : '',
    default => '',
};
$funded = ($event['payment_model'] ?? $data['usoc_payment_model'] ?? '') === 'ENTITY_FINANCING'
    && $data['discount_type'] === 4 && $data['discount_status'] === 1;
$started = $data['course_start'] <= $today;
$ordinary = $data['base_amount_cents'] !== null && $data['amount_cents'] === $data['base_amount_cents'];
?>
<div style="font:14px/1.6 Arial,Helvetica,sans-serif;color:#333">
<p>Benvolgut/da <?= $e($data['student_name']) ?>,</p>
<?php if ($channel === 'USOC' && $approved): ?>
<p>Des de la USOC ens han confirmat la teva afiliació i ens plau comunicar-te que ja t'hem inscrit en el curs en línia
<strong style="color:#496baa"><?= $e($data['course_title']) ?></strong> que es realitza <strong><?= $e($dates) ?></strong>
amb les dades personals següents:</p>
<?php elseif ($channel === 'USOC'): ?>
<p>Des de la USOC ens comuniquen que no els consta la teva afiliació al sindicat, i per aquesta raó no hem aplicat el descompte.
La teva inscripció es manté en el curs en línia <strong style="color:#496baa"><?= $e($data['course_title']) ?></strong>
que es realitza <strong><?= $e($dates) ?></strong>, amb les dades personals següents:</p>
<?php elseif ($channel === 'DOCUMENTARY' && !$approved): ?>
<p>Hem rebut la teva sol·licitud i, en no poder justificar que disposes de <?= $e($description) ?>, no hem pogut aplicar-te el descompte corresponent.
Tot i així, t'hem inscrit amb les dades personals següents en el curs en línia
<strong style="color:#496baa"><?= $e($data['course_title']) ?></strong> que es realitza <strong><?= $e($dates) ?></strong>:</p>
<?php elseif ($channel === 'NOVICE' && $approved): ?>
<p>Hem rebut la teva sol·licitud i ens plau comunicar-te que ja hem validat el títol que ens vas enviar i t'hem inscrit en el curs en línia
<strong style="color:#496baa"><?= $e($data['course_title']) ?></strong> que es realitza <strong><?= $e($dates) ?></strong>
amb les dades personals següents:</p>
<?php else: ?>
<p>Hem rebut la teva sol·licitud i ens plau comunicar-te que ja t'hem inscrit en el curs en línia
<strong style="color:#496baa"><?= $e($data['course_title']) ?></strong> que es realitza <strong><?= $e($dates) ?></strong>
amb les dades personals següents:</p>
<?php endif ?>

<div style="background-color:#e8ecf5;border:1px solid #d7deee;border-radius:2px;padding:5px 25px;margin-bottom:20px">
<p><strong>Nom:</strong> <?= $e($name) ?></p>
<p><strong>NIF/NIE/passaport:</strong> <?= $e($data['student_document'] ?? '') ?></p>
<p><strong>Correu electrònic:</strong> <?= $e($data['student_email']) ?></p>
<p><strong>Telèfon de contacte:</strong> <?= $e($data['student_phone'] ?? '') ?></p>
<p><strong>Adreça:</strong> <?= $e($data['student_address'] ?? '') ?> — <?= $e($data['student_postcode'] ?? '') ?> <?= $e($data['student_town'] ?? '') ?></p>
</div>

<?php if ($data['course_recognized'] ?? false): ?>
<p>Aquest curs està reconegut pel Departament d'Educació de la Generalitat de Catalunya i té una durada lectiva de
<strong><?= $e($data['course_hours'] ?? '') ?> hores</strong>.</p>
<?php else: ?>
<p>Aquest curs té una durada lectiva de <strong><?= $e($data['course_hours'] ?? '') ?> hores</strong>.</p>
<p>El reconeixement d'aquesta edició pel Departament d'Educació està pendent de confirmació.
Tan bon punt consti la resolució t'avisarem a través del correu electrònic.</p>
<?php endif ?>
<?php if (str_contains($data['qualification'] ?? '', 'sóc estudiant de')): ?>
<p>En el teu cas, atès que encara no disposes d'aquesta titulació finalitzada, rebràs un certificat de PrisMa que podràs fer constar
com a currículum personal però que no et donarà punts en convocatòries oficials del Departament d'Educació.
En el cas que tinguis uns estudis universitaris finalitzats, si us plau, contacta amb nosaltres perquè rectifiquem la sol·licitud.</p>
<?php endif ?>
<?php if (str_contains($data['profile'] ?? '', 'Consulta privada') || str_contains($data['profile'] ?? '', 'No estic treballant') || str_contains($data['profile'] ?? '', 'Altres')): ?>
<p>Els nostres cursos compten com a Formació Permanent del Professorat sempre que es realitzin posteriorment a la data d’expedició
del títol d’accés a la docència (Magisteri o CAP / Màster en Educació Secundària).</p>
<?php endif ?>

<?php if ($pendingDiscount && $data['discount_type'] === 4): ?>
<p>Quan des de la USOC ens confirmin la teva afiliació, t’enviarem les dades perquè puguis fer el pagament amb el descompte.</p>
<?php elseif ($pendingDiscount): ?>
<p>La documentació del descompte encara està pendent de revisió. Quan n'haguem confirmat el resultat, t'enviarem l'import i les dades per fer el pagament.</p>
<?php endif ?>
<?php if ($pendingNovice): ?>
<p>La teva titulació de docent novell encara està pendent de revisió. Quan n'haguem confirmat el resultat, t'enviarem les dades per continuar la matrícula.</p>
<?php endif ?>
<?php if ($pendingDiscount || $pendingNovice): ?>
<p>De moment no has de fer cap pagament.</p>
<?php elseif ($amount <= $data['paid_cents']): ?>
<p>No tens cap import pendent de pagar d'aquesta matrícula.</p>
<?php elseif ($paymentInstructions !== ''): ?>
<?php if (($data['installments'] ?? false) && !$funded): ?>
<p>Perquè puguem fraccionar el pagament, t'agrairíem que ens comuniquis, contestant aquest mateix correu, com vols pagar els
<strong><?= $e($amountText) ?> euros</strong><?= $e($discountText) ?> (quantitats i terminis), escollint una de les opcions següents:</p>
<?php else: ?>
<p>Per tal de pagar els <strong><?= $e($amountText) ?> euros</strong> de la matrícula<?= $e($discountText) ?>,
pots escollir una de les opcions següents:</p>
<?php endif ?>
<?= $paymentInstructions ?>
<?php if ($data['paid_cents'] > 0): ?>
<p>D'aquest import ja consten abonats <?= $e(number_format($data['paid_cents'] / 100, 2, ',', '.')) ?> euros.
A l'enllaç trobaràs l'import pendent actualitzat.</p>
<?php endif ?>
<?php if ($ordinary): ?>
<p style="text-decoration:underline">Nota: si estàs inscrit en un altre curs <em>on-line</em> de PrisMa però et falta efectuar el pagament
o bé t'has trobat amb alguna incidència en l'import, contacta amb nosaltres per recalcular el preu.</p>
<?php endif ?>
<?php if (($data['installments'] ?? false) && !$funded): ?>
<p>T'informem que cal efectuar un primer pagament abans de l'inici del curs i que després de la finalització d'aquest
encara disposaràs d'uns dies per acabar de pagar els <?= $e($amountText) ?> euros.</p>
<?php endif ?>
<?php if ($funded): ?>
<p>Les places són limitades. La plaça queda confirmada en el moment que es paga la matrícula.</p>
<?php endif ?>
<?php else: ?>
<p>L'import de la matrícula és de <strong><?= $e($amountText) ?> euros</strong><?= $e($discountText) ?>.
Respon aquest correu i Secretaria et facilitarà les dades per continuar amb el pagament.</p>
<?php endif ?>

<?php if ($data['novice_status'] === 1 && $data['course_code'] === 'JASOM'): ?>
<p>Hem validat la teva titulació de docent novell. El saldo promocional per a un proper curs estarà disponible quan
el curs JASOM estigui íntegrament pagat i el pagament consti confirmat, d'acord amb les condicions de la promoció.</p>
<?php elseif ($data['novice_status'] === 2 && $channel === 'NOVICE'): ?>
<p>T’informem, però, que no hem pogut validar la teva titulació. Aquesta revisió no concedeix el descompte promocional
per a docents novells per a un proper curs.</p>
<?php endif ?>

<?php if (!$pendingDiscount && !$pendingNovice): ?>
<?php if ($started && $ordinary): ?>
<p>En un període de 24 hores laborals rebràs un correu electrònic amb les teves dades d'accés al Campus Virtual de PrisMa.</p>
<?php elseif ($started): ?>
<p>En un període de 24 hores laborals podràs accedir al curs amb les teves claus.</p>
<?php elseif ($ordinary): ?>
<p>Dos dies laborables abans de l'inici del curs rebràs un correu electrònic amb les teves dades d'accés al Campus Virtual de PrisMa.</p>
<?php else: ?>
<p>Dos dies laborables abans de l'inici del curs podràs accedir a l'apartat general de l'aula amb les teves claus.</p>
<?php endif ?>
<?php endif ?>
<?php if ($courseAlert !== ''): ?>
<div style="background-color:#e8ecf5;border:1px solid #d7deee;border-radius:2px;padding:5px 25px;margin-bottom:20px"><?= $courseAlert ?></div>
<?php endif ?>
<?php if ($data['mailing_consent'] ?? false): ?>
<p>Et recordem que has marcat la casella per rebre correus electrònics informatius dels nostres cursos i serveis.
Tot i això, podràs donar-te de baixa de la nostra llista de correus en qualsevol moment.</p>
<?php endif ?>
<?php if (!$approved && $channel !== 'NOVICE'): ?>
<p>Si no vols continuar el curs, respon aquest correu i Secretaria tramitarà la baixa.</p>
<?php endif ?>
<p>Per a qualsevol consulta, no dubtis a posar-te en contacte amb nosaltres.</p>
<div style="font:13px/1.5 Arial,Helvetica,sans-serif">
<?= $e($event['actor_name'] ?? 'Secretaria PrisMa') ?><br>
<?= $e($event['actor_department'] ?? 'Secretaria') ?><br>
Associació per al Desenvolupament Infantil i Familiar PrisMa<br>
972 21 75 65 - 678 12 36 87<br>
<a style="text-decoration:none;font-size:16px;color:#496baa" href="<?= $e($webOrigin) ?>">www.prisma.cat</a><br>
<div style="padding:6px 0;border-bottom:1px solid #7a7a7b;max-width:352px">
<?php foreach ([
    ['Instagram','instagram','https://www.instagram.com/prisma.educacio/'],
    ['YouTube','youtube','https://www.youtube.com/channel/UCy5M8DYXgHm5IjI4MIUCXqg'],
    ['Facebook','facebook','https://www.facebook.com/PrisMaFormacio'],
    ['X','x','https://x.com/PrisMaFormacio'],
    ['Tiktok','tiktok','https://www.tiktok.com/@prisma.educacio'],
] as [$label,$icon,$href]): ?>
<a title="<?= $e($label) ?>" href="<?= $e($href) ?>"><img alt="<?= $e($label) ?>" style="height:30px;border:0" src="<?= $e($webOrigin . '/img/social/firma/' . $icon . '.png') ?>"></a>
<?php endforeach ?>
</div>
<p style="font-size:10px;text-align:justify">Aquest missatge es dirigeix exclusivament al seu destinatari; si no és així, et preguem que ens ho comuniquis i l’esborris.
La informació tractada pot ser confidencial i no està permesa la seva comunicació, reproducció o distribució.
De conformitat amb la normativa vigent en protecció de dades, les teves dades personals es tracten per dur a terme les gestions acadèmiques i administratives
i mantenir el contacte amb tu per correu electrònic. Pots exercir els teus drets escrivint a atencio.usuari@formacio.prisma.cat.
Consulta l’<a href="<?= $e($webOrigin . '/avis-legal') ?>">Avís legal</a> per a més informació.</p>
</div>
</div>
