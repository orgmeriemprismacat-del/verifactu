<?php

$missatge = <<<'HTML'
<table role='presentation' cellpadding='0' cellspacing='0' border='0' width='100%' style='width:100%;max-width:640px;border:1px solid #e0e6ec;border-radius:10px;background:#ffffff;font-family:Arial,Helvetica,sans-serif;color:#293747'>
  <tr>
    <td align='center' style='padding:22px 22px 18px;text-align:center'>
      <p style='margin:0 0 10px;font-size:16px;font-weight:bold;color:#24394b'>Opció 1. Pagament amb targeta</p>
      <p style='margin:0 0 16px;font-size:14px;line-height:1.6'>Pots pagar de manera còmoda i segura a través de la pàgina de pagaments de PrisMa.</p>
      <a [URL_ATTR] title='Pagament del curs [DESTI]' style='display:inline-block;background-color:#285691;color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold;padding:13px 50px;border-radius:6px;text-align:center'>Pagar amb targeta</a>
      <!-- PAYMENT_URL_TEXT_FALLBACK -->
      <p style='margin:12px 0 0;font-size:12px;line-height:1.5;color:#667585'>Per autoritzar el pagament, és possible que el teu banc et demani una verificació addicional.</p>
    </td>
  </tr>
  <tr>
    <td align='center' style='padding:22px;border-top:1px solid #e0e6ec;text-align:center'>
      <p style='margin:0 0 10px;font-size:16px;font-weight:bold;color:#24394b'>Opció 2. Transferència o ingrés bancari</p>
      <div class=bank7>
        <div>Concepte de la transferència<strong>[CODI]-[MES] + [DOCUMENT]</strong><small>Codi del curs i mes de destí + NIF, NIE o passaport de l’alumne/a</small></div>
        <div>CaixaBank (La Caixa)<strong>IBAN · ES30 2100 4279 21 2200080678</strong><small>Beneficiari · ASSOC. PEL DESENVOLUPAMENT INFANTIL FAMILIAR PRISMA</small></div>
        <div>BBVA<strong>IBAN · ES04 0182 5117 00 0201534816</strong><small>Beneficiari · ASSOCIACIO PER AL DESENVOLOPAMENT INFANTIL I FAMILIAR PRISMA</small></div>
      </div>
      <p style='margin:14px 0 0;font-size:12px;line-height:1.6;color:#667585'>Si el teu banc mostra un avís perquè el nom del beneficiari no coincideix exactament, pot ser degut a abreviacions, majúscules, accents o al nom registrat internament per l'entitat bancària. <strong>Abans de confirmar l'operació, revisa que l'IBAN sigui un dels indicats anteriorment.</strong></p>
    </td>
  </tr>
</table>
<p style='line-height:1.6'>Un cop hagis realitzat el pagament, conserva el justificant bancari fins que rebis un correu electrònic que confirmi que hem rebut correctament el pagament.</p>
HTML;
