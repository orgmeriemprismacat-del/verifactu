<?php

// Bloc compartit visualment entre els correus WEB i SIF; no modifica la URL real.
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

if (!empty($giftByArrangement)) {
    // REGAL uses the same visual block, but its bank transfer writer is
    // not yet enabled. No copied course concept, IBAN or gift credential.
    if (isset($giftCardAvailable) && $giftCardAvailable === false) {
        $missatge = preg_replace(
            "~<p style='margin:0 0 16px;font-size:14px;line-height:1.6'>.*?</p>\\s*<a href='\\[URL_PAGAMENT\\]'[^>]*>Pagar amb targeta</a>\\s*<!-- PAYMENT_URL_TEXT_FALLBACK -->\\s*<p[^>]*>.*?</p>~s",
            "<p style='margin:0;font-size:14px;line-height:1.6'>Posa’t en contacte amb nosaltres perquè puguem revisar l’estat del pagament abans que ho tornis a intentar.</p>",
            $missatge, 1
        );
        if (!is_string($missatge) || str_contains($missatge, '[URL_PAGAMENT]')) {
            throw new RuntimeException('Unavailable gift card action was not removed');
        }
    }
    $missatge .= "\n" . <<<'HTML'
  <tr>
    <td align='center' style='padding:22px;border-top:1px solid #e0e6ec;text-align:center'>
      <p style='margin:0 0 10px;font-size:16px;font-weight:bold;color:#24394b'>Opció 2. Transferència o ingrés bancari</p>
      <p style='margin:0;font-size:14px;line-height:1.6'>Si no has pogut fer el pagament amb targeta, posa’t en contacte amb nosaltres per fer-lo per transferència bancària.</p>
    </td>
  </tr>
HTML;
} elseif (!empty($cardOnly)) {
    $missatge = str_replace('Opció 1. Pagament amb targeta', 'Pagament amb targeta', $missatge);
} else {
    $missatge .= "\n" . <<<'HTML'
  <tr>
    <td align='center' style='padding:22px;border-top:1px solid #e0e6ec;text-align:center'>
      <p style='margin:0 0 10px;font-size:16px;font-weight:bold;color:#24394b'>Opció 2. Transferència o ingrés bancari</p>
      <p style='margin:0 0 16px;font-size:14px;line-height:1.6'>Indica clarament el concepte <strong>«[CODI]+ el número del teu NIF/NIE/Passaport»</strong> i fes el pagament en qualsevol dels comptes següents:</p>
      <table role='presentation' cellpadding='0' cellspacing='0' border='0' width='100%' style='background:#eff6fb;border-radius:6px'>
        <tr><td align='center' style='padding:14px 16px;border-bottom:1px solid #d0e4ef;line-height:1.6;text-align:center'>
          <strong>CaixaBank (La Caixa)</strong><br>
          <strong>ES30 2100 4279 21 2200080678</strong><br>
          Beneficiari: ASSOC. PEL DESENVOLUPAMENT INFANTIL FAMILIAR PRISMA
        </td></tr>
        <tr><td align='center' style='padding:14px 16px;line-height:1.6;text-align:center'>
          <strong>BBVA</strong><br>
          <strong>ES04 0182 5117 00 0201534816</strong><br>
          Beneficiari: ASSOCIACIO PER AL DESENVOLOPAMENT INFANTIL I FAMILIAR PRISMA
        </td></tr>
      </table>
      <p style='margin:14px 0 0;font-size:12px;line-height:1.6;color:#667585'>Si el teu banc mostra un avís perquè el nom del beneficiari no coincideix exactament, pot ser degut a abreviacions, majúscules, accents o al nom registrat internament per l'entitat bancària. <strong>Abans de confirmar l'operació, revisa que l'IBAN sigui un dels indicats anteriorment.</strong></p>
    </td>
  </tr>
HTML;
}
$missatge .= "\n" . <<<'HTML'
</table>
<p style='line-height:1.6'>Un cop hagis realitzat el pagament, conserva el justificant bancari fins que rebis un correu electrònic que confirmi que hem rebut correctament el pagament.</p>
HTML;
