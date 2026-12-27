<?php
if (!empty($cardOnly)) {
$missatge = <<<'HTML'
<table role='presentation' cellpadding='0' cellspacing='0' border='0' width='100%' style='width:100%;max-width:640px;border:1px solid #e0e6ec;border-radius:10px;background:#ffffff;font-family:Arial,Helvetica,sans-serif;color:#293747'>
  <tr>
    <td align='center' style='padding:22px 22px 18px;text-align:center'>
      <p style='margin:0 0 10px;font-size:16px;font-weight:bold;color:#24394b'>Opció 1. Pagament amb targeta</p>
      <p style='margin:0 0 16px;font-size:14px;line-height:1.6'>Pots pagar de manera còmoda i segura a través de la pàgina de pagaments de PrisMa.</p>
      <a href='[URL_PAGAMENT]' title='Pagament del [TYPE] [TITOL]' style='display:inline-block;background-color:#285691;color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold;padding:13px 50px;border-radius:6px;text-align:center'>Pagar amb targeta</a>
      <!-- PAYMENT_URL_TEXT_FALLBACK -->
      <p style='margin:12px 0 0;font-size:12px;line-height:1.5;color:#667585'>Per autoritzar el pagament, és possible que el teu banc et demani una verificació addicional.</p>
    </td>
  </tr>
HTML;

    $missatge = str_replace(['Opció 1. Pagament amb targeta', '[TYPE]'], ['Pagament amb targeta', 'curs'], $missatge);
    $missatge .= "</table>";
    return;
}


$missatge ="
<ul style='list-style: square; margin-bottom: 20px; margin-left: 30px; padding: 0;'>
   <li style='margin-top: 8px; line-height: 24px;'>
      TARGETA: clica a l'enllaç següent (cal que tinguis activat el codi
      de compra segura facilitat per la teva entitat bancària):
      <a href='[URL_PAGAMENT]' title='Pagament del curs [TITOL]' target='_blank'>[URL_PAGAMENT]</a>.
   </li>
   <li style='margin-top: 8px; line-height: 24px;'>
      TRANSFERÈNCIA o INGRÉS BANCARI: indica clarament el concepte
      <strong>«[CODI_CURS]-[MES]+ el número
      del teu NIF/NIE/Passaport»</strong>, en qualsevol dels comptes següents:
      <ul style='list-style: circle; margin-left: 30px; padding: 0;'>
         <li style='margin-top: 8px; line-height: 24px;'>La Caixa: ES30 2100 4279 21 2200080678<br />
         Beneficiari: <strong>ASSOC. PEL DESENVOLUPAMENT INFANTIL FAMILIAR PRISMA</strong></li>
         <li style='margin-top: 8px; line-height: 24px;'>BBVA: ES04 0182 5117 00 0201534816<br />
         Beneficiari: <strong>ASSOCIACIO PER AL DESENVOLOPAMENT INFANTIL I FAMILIAR PRISMA</strong>
         </li>
      </ul>
   </li>
   <p>
   Si en fer la transferència el teu banc mostra un avís
   indicant que el nom del beneficiari no coincideix exactament, pot ser degut a abreviacions,
   majúscules, accents o al nom registrat internament per l'entitat bancària.
   Abans de confirmar l'operació, revisa que l'IBAN sigui un dels indicats anteriorment.
   </p>
</ul>
<p>Un cop hagis realitzat el pagament és important que conservis el
justificant bancari fins que t'arribi un correu electrònic que confirmi
que hem rebut correctament el teu pagament.</p>";

?>
