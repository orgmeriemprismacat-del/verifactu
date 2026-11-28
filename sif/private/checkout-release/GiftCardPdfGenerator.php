<?php
require_once __DIR__ . '/PrismaWebLayout.php';

/**
 * Commercial gift-card renderer; not a fiscal PDF or proof of payment.
 * The caller owns authorization, delivery timing and storage.
 */
final class GiftCardPdfGenerator
{
   public static function renderHtml(
      string $codiCurs,
      string $nomCursBD,
      string $estilRegal,
      string $destiBD,
      string $dedicatoriaBD,
      string $origenBD,
      string $codiRegalBD,
      string $webBase
   ): string {
      if (preg_match('/^estil-[1-9][0-9]?$/D', $estilRegal) !== 1) {
         throw new InvalidArgumentException('INVALID_GIFT_STYLE');
      }
      $htmlDestiBD = htmlspecialchars($destiBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $htmlDedicatoriaBD = nl2br(htmlspecialchars($dedicatoriaBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
      $htmlOrigenBD = htmlspecialchars($origenBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $htmlCodiRegalBD = htmlspecialchars($codiRegalBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      // webBase must come from the trusted environment configuration, never POST.
      $webBase = rtrim($webBase, '/');
      $html = "<html><head>
         <style>
            html {
               margin: 0;
            }
            body {
               margin: 20mm 8mm 2mm 8mm;
            }

            /* ESTIL 1. TARGETA FÃSICA */
            .estil-1 .cnt-nom.fisic {
               color: #5A669F;
            }
            .estil-1 .cnt-dedicatoria.fisic {
               color: #5A669F;
            }
            .estil-1 .cnt-origen.fisic {
               color: #5A669F;
            }
            .estil-1 .cnt-codi-regal.fisic {
               color: #923A5B;
            }
            .estil-1 .cnt-curs.fisic {
               color: #FFFFFF;
            }

            /* ESTIL 1. TARGETA digital */
            .estil-1 .cnt-nom.digital {
               color: #5A669F;
            }
            .estil-1 .cnt-dedicatoria.digital {
               color: #5A669F;
            }
            .estil-1 .cnt-origen.digital {
               color: #5A669F;
            }
            .estil-1 .cnt-codi-regal.digital {
               color: #FFFFFF;
            }
            .estil-1 .cnt-curs.digital {
               color: #C3355D;
            }

            /* ESTIL 2. TARGETA FÃSICA */
            .estil-2 .cnt-nom.fisic {
               color: #5A669F;
            }
            .estil-2 .cnt-dedicatoria.fisic {
               color: #5A669F;
            }
            .estil-2 .cnt-origen.fisic {
               color: #5A669F;
            }
            .estil-2 .cnt-codi-regal.fisic {
               color: #923A5B;
            }
            .estil-2 .cnt-curs.fisic {
               color: #FFFFFF;
            }

            /* ESTIL 2. TARGETA digital */
            .estil-2 .cnt-nom.digital {
               color: #5A669F;
            }
            .estil-2 .cnt-dedicatoria.digital {
               color: #5A669F;
            }
            .estil-2 .cnt-origen.digital {
               color: #5A669F;
            }
            .estil-2 .cnt-codi-regal.digital {
               color: #FFFFFF;
            }
            .estil-2 .cnt-curs.digital {
               color: #C3355D;
            }

            /* ESTIL 3. TARGETA FÃSICA */
            .estil-3 .cnt-nom.fisic {
               color: #5A669F;
            }
            .estil-3 .cnt-dedicatoria.fisic {
               color: #5A669F;
            }
            .estil-3 .cnt-origen.fisic {
               color: #5A669F;
            }
            .estil-3 .cnt-codi-regal.fisic {
               color: #6C9359;
            }
            .estil-3 .cnt-curs.fisic {
               color: #FFFFFF;
            }

            /* ESTIL 3. TARGETA digital */
            .estil-3 .cnt-nom.digital {
               color: #5A669F;
            }
            .estil-3 .cnt-dedicatoria.digital {
               color: #5A669F;
            }
            .estil-3 .cnt-origen.digital {
               color: #5A669F;
            }
            .estil-3 .cnt-codi-regal.digital {
               color: #FFFFFF;
            }
            .estil-3 .cnt-curs.digital {
               color: #16954E;
            }

            /* ESTIL 4. TARGETA FÃSICA */
            .estil-4 .cnt-nom.fisic {
               color: #AC323A;
            }
            .estil-4 .cnt-dedicatoria.fisic {
               color: #5A669F;
            }
            .estil-4 .cnt-origen.fisic {
               color: #5A669F;
            }
            .estil-4 .cnt-codi-regal.fisic {
               color: #5B8D96;
            }
            .estil-4 .cnt-curs.fisic {
               color: #FFFFFF;
            }

            /* ESTIL 4. TARGETA digital */
            /* .estil-4 .cnt-nom.digital {
               color: #AC323A;
            }
            .estil-4 .cnt-dedicatoria.digital {
               color: #5A669F;
            }
            .estil-4 .cnt-origen.digital {
               color: #5A669F;
            }
            .estil-4 .cnt-codi-regal.digital {
               color: #FFFFFF;
            }
            .estil-4 .cnt-curs.digital {
               color: #5B8D96;
            } */
            .estil-4 .cnt-nom.digital,
            .estil-5 .cnt-nom.digital,
            .estil-6 .cnt-nom.digital {
               color: #282828;
            }
            .estil-4 .cnt-dedicatoria.digital,
            .estil-5 .cnt-dedicatoria.digital,
            .estil-6 .cnt-dedicatoria.digital {
               color: #282828;
            }
            .estil-4 .cnt-origen.digital,
            .estil-5 .cnt-origen.digital,
            .estil-6 .cnt-origen.digital {
               color: #282828;
            }
            .estil-4 .cnt-codi-regal.digital,
            .estil-5 .cnt-codi-regal.digital,
            .estil-6 .cnt-codi-regal.digital {
               color: #FFFFFF;
            }
            .estil-4 .cnt-curs.digital,
            .estil-5 .cnt-curs.digital,
            .estil-6 .cnt-curs.digital {
               color: #282828;
            }
            .cnt-nom {
               font-family: Gobold CUTS, Myriad Pro, Arial, Verdana;
               text-align: center;
            }
            .cnt-dedicatoria {
               font-family:  Myriad Pro, Arial, Verdana;
               text-align: center;
            }
            .cnt-nom.digital {
               font-size: 30px;
               padding-top: 19px;
               padding-left: 10px;
               padding-right: 10px;
               height: 60px;
            }
            .cnt-dedicatoria.digital {
               font-size: 22px;
               padding: 20px;
               margin-left: 40px;
               margin-top: 22px;
               width: 370px;
               height: 190px;
               position: absolute;
            }
            .cnt-codi-regal {
               font-family: Gobold Bold, Myriad Pro, Arial, Verdana;
               text-align: center;
            }
            .cnt-codi-regal.digital {
               font-size: 18px;
               margin-top: 24px;
               margin-left: 502px;
               padding-top: 93px;
               width: 130px;
               color: white;
            }
            .cnt-curs {
               font-family: Gobold CUTS, Myriad Pro, Arial, Verdana;
               text-align: center;
            }
            .cnt-curs.digital {
               font-size: 19px;
               margin-left: 406px;
               width: 340px;
               height: 73px;
               margin-top: 27px;
            }
            /* Original digital card title sizes; retain this renderer's geometry. */
            .cnt-curs.digital.tamany-1 {
               font-size: 33px;
               line-height: 34px;
            }
            .cnt-curs.digital.tamany-2 {
               font-size: 27px;
               line-height: 28px;
            }
            .cnt-curs.digital.tamany-3 {
               font-size: 20px;
               line-height: 20px;
            }
            .cnt-curs.digital.tamany-4 {
               font-size: 16px;
               line-height: 18px;
            }
         </style>
      </head><body>";
      $html_digital = $html;
      if (intval($codiCurs)!=0)
         $varNomCurs = "Curs de ".$codiCurs." hores";
      else
         $varNomCurs = $nomCursBD;
      $classNomCurs = self::courseTitleSizeClass($varNomCurs);

      $html_digital .= "<div class='regalar-curs ".$estilRegal.(" d-flex
         flex-column align-items-center justify-content-center position-relative' style=\"
          width: 780px;
          height: 695px;
          margin: 0 auto;
          background: url('" . $webBase . "/img/regal/val-regal-").$estilRegal.".jpg');
          background-size: contain;
          background-repeat: no-repeat;\">

         <p class='cnt-nom digital position-absolute' sytle='font-size: 30px;
          padding-top: 19px;
          padding-left: 10px;
          padding-right: 10px;
          height: 60px;'>".$htmlDestiBD."</p>
         <p class='cnt-dedicatoria digital position-absolute'>".$htmlDedicatoriaBD."<br>
         <span class='cnt-origen digital'>".$htmlOrigenBD."</span></p>
         <p class='cnt-codi-regal digital position-absolute'>".$htmlCodiRegalBD."</p>
         <p class='cnt-curs digital position-absolute ".$classNomCurs."'>".htmlspecialchars((string) $varNomCurs, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."</p>
      </div>";

      return $html_digital . "</body></html>";
   }

   public static function renderPdf(
      string $codiCurs,
      string $nomCursBD,
      string $estilRegal,
      string $destiBD,
      string $dedicatoriaBD,
      string $origenBD,
      string $codiRegalBD,
      string $webBase
   ): string {
      $html = self::renderHtml(
         $codiCurs, $nomCursBD, $estilRegal, $destiBD,
         $dedicatoriaBD, $origenBD, $codiRegalBD, $webBase
      );
      require_once PrismaWebLayout::path('regal/dompdf/autoload.inc.php');
      $options = new \Dompdf\Options();
      $options->set('isRemoteEnabled', true);
      $dompdf = new \Dompdf\Dompdf($options);
      $dompdf->set_paper("A4", "landscape");
      $dompdf->load_html($html);
      $dompdf->render();
      return $dompdf->output();
   }

   public static function courseTitleSizeClass(string $title): string {
      $length = strlen($title);
      if ($length === 0) return '';
      if ($length <= 22) return 'tamany-1';
      if ($length <= 50) return 'tamany-2';
      if ($length <= 65) return 'tamany-3';
      return 'tamany-4';
   }
}
