<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');
 require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
?>
<!DOCTYPE html>
<html lang="ca" prefix="og: http:/ogp.me/ns# fb: http:/ogp.me/ns/fb# video: http:/ogp.me/ns/video#">
<head>
<script src="/js1619773569/pay-browser-privacy.js?ver=1"></script>
<script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
<script src="/js1619773569/prisma-pay.js?ver=2"></script>
<script src="/js1619773569/fresh-paid-access-code.js?ver=20270102-otp-mask"></script>


   <meta charset="utf-8">
   <meta http-equiv="X-UA-Compatible" content="IE=edge">
   <meta name="viewport" content="width=device-width, initial-scale=1">
   <title>Confirmació del regal · PrisMa</title>
   <meta name="robots" content="noindex,nofollow,noarchive">
   <meta name="referrer" content="no-referrer">
   <style>.url-no-mostrar{display:none}</style>
<style>
          .prisma-route-fallback-head{min-height:76px;padding:16px max(16px,calc((100% - 1140px)/2));display:flex;align-items:center;justify-content:space-between;gap:20px;background:#496baa;color:#fff}
          .prisma-route-fallback-head a{color:#fff;font-weight:700;text-decoration:none}
          .prisma-route-fallback-head img{display:block;width:139px;max-width:100%;height:auto}
          .prisma-route-fallback-head span{font-size:.95rem;font-weight:600;text-align:right}
          .prisma-route-fallback-foot{padding:23px 15px;text-align:center;background:#f7f8fa;color:#505c6c;font-size:.89rem}
          .prisma-route-fallback-foot a{color:#496baa;text-decoration:underline}
          @media(max-width:575px){.prisma-route-fallback-head{padding:16px;gap:12px}.prisma-route-fallback-head span{font-size:.8rem}}
        </style>
   <style>
   .prisma-gift-confirmation .prisma-confirmation-payment-summary .prisma-installment-figures{grid-template-columns:minmax(0,1fr)}
   .prisma-gift-confirmation .prisma-confirmation-payment-summary .prisma-installment-figures>div{padding:5px 8px}
   .prisma-gift-confirmation .prisma-gift-payment-state{text-align:center;margin:10px 0 0;color:#45546b}
   .prisma-gift-confirmation .form-dades{max-width:720px;margin:0 auto}
   </style>
   <link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=5.0' />
   <script src="/js1619773569/jquery-3.5.1.min.js"></script>

</head>
<body class="index">
   <header><div class="prisma-route-fallback-head">
          <a href="<?= htmlspecialchars(PrismaPayUrls::webBase(), ENT_QUOTES, 'UTF-8') ?>/" aria-label="PrisMa, anar al web"><img src="<?= htmlspecialchars(PrismaPayUrls::webBase(), ENT_QUOTES, 'UTF-8') ?>/img/logo-prisma-light.png" alt="PrisMa"></a>
          <span>Confirmació del regal</span>
        </div></header>

   <div id="contingut" class="prisma-container container separacio-peu prisma-gift-confirmation" role="main" aria-live="polite">Carregant la confirmació del regal…</div>
   <footer class="prisma-footer"><div class="prisma-route-fallback-foot">PrisMa · <a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/avis-legal'), ENT_QUOTES, 'UTF-8') ?>">Avís legal</a> · <a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/politica-privacitat'), ENT_QUOTES, 'UTF-8') ?>">Privacitat</a> · <a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/contacte'), ENT_QUOTES, 'UTF-8') ?>">Contacte</a></div></footer>
   <script async>
      var headerCSS = "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header.min.css?ver=5.2' />";
      if(/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
         headerCSS += "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_mbl.min.css?ver=5.0' />";
      }
      else {
         headerCSS += "<link rel='stylesheet' media='screen and (min-width: 769px)' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_wind.min.css?ver=5.0' />";
         headerCSS += "<link rel='stylesheet' media='screen and (max-width: 768px)' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_mbl.min.css?ver=5.0' />";
      }
      var footerCSS = "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/footer.min.css?ver=6.2-uc014-svg' />";
      $('head').append(headerCSS);
      $('head').append(footerCSS);
   </script>
   <link rel='stylesheet' href="<?= PrismaPayUrls::webBase() ?>/css1619773569/confirmacioRegal.min.css?ver=5.0" />
   <link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/confirmacioInscripcio.min.css?ver=5.1-uc014-form-svg-20261110-uc1764-otp-503-ui-20261114-confirm-amount-20261117" />
   <script async src="/js1619773569/mostrarConfirmacioRegal.min.js?ver=pay-privacy-1-web-flow-20261030-uc017-ui-20261127"></script>
   <script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/obrirTancar.min.js?ver=5.0"></script>
   <script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/lazysizes.min.js?ver=5.0"></script>
   <script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>
</body>
</html>
