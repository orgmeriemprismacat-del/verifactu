<?php
require_once __DIR__ . '/PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/SifLegacySummaryReader.php');
/**
* @class InscripcioCurs
* @brief Conté tota la informació relacionada amb una InscripcioCurs.
*/
class PagamentRegal {
   private $idRegal;
   private $codiCurs; /** Text Curs del regal. ex. ACRE */
   private $codiRegal; /** Text Codi regal. ex. */
   private $import; /** Numero El valor que té pagar. ex. 90  */
   private $factrel; /** Numero El valor de la factura relacionada. ex. 90  */
   private $sifSummary = null;
   private $titol; /** Numero El titol del curs de la Inscripcio ex: Coaching per a Docents */
   private $email; /** Text El email de la Inscripcio ex: suport@prisma.cat */

   /*********************************** FUNCIONS CONSTRUCTORS ***********************************/

   public function __construct($idRegal) {
      $this->idRegal = (int) $idRegal;
      if ($this->idRegal <= 0) {
         throw new RuntimeException('INVALID_GIFT_ID', 422);
      }

      $connexio = new ConnexioBBDDSTMT('READ_ONLY');
   	$connexio->connectarBD();

      $cnsInsc = "SELECT IMPORT, NOM_CURS, MAILC, CODI, CCURS, FACT_REL FROM regal WHERE ID=?";
		$stmt=$connexio->prepare($cnsInsc);
		$stmt->bind_param("i", $this->idRegal);
		$stmt->execute();
		$stmt->store_result();
		if ( $stmt->num_rows == 1 ) {
         $stmt->bind_result($import, $nomCurs, $correuCurs, $codiRegal, $codiCurs, $factrel);
			$stmt->fetch();
         require_once PrismaWebLayout::path('Text.php');
         require_once PrismaWebLayout::path('Numero.php');
         if ($import!=null and $import!='')
            $this->import = new Numero($import);
         else
            $this->import;
         $this->factrel = $factrel;
         if ($codiCurs!=null and $codiCurs!='')
            $this->codiCurs = new Text($codiCurs);
         else
            $this->codiCurs = null;
         if ($correuCurs!=null and $correuCurs!='')
            $this->email = new Text($correuCurs);
         else
            $this->email = null;
         if ($nomCurs!=null and $nomCurs!='')
            $this->titol = new Text($nomCurs);
         else
            $this->titol = null;
         if ($codiRegal!=null and $codiRegal!='')
            $this->codiRegal = new Text($codiRegal);
         else
            $this->codiRegal = null;
		}
      else if ( $stmt->num_rows > 1 ) {
         throw new Exception('',1712);
		}
      else {
         throw new Exception('',1702);
		}
      $connexio->closeStmt();
      if (filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
         try {
            $this->sifSummary = SifLegacySummaryReader::read($connexio, 'REGAL', $this->idRegal);
         } finally {
            // prepare() may return false (e.g. projection table not installed).
            // Do not mask the reader's 503 with closeStmt() on a false value.
            try {
               if (is_object($connexio->sentencia)) {
                  $connexio->closeStmt();
               }
            } finally {
               $connexio->desconectarBD();
            }
         }
         return;
      }
      $connexio->desconectarBD();
   }

   /*********************************** FUNCIONS CONSULTAR ATRIBUTS ***********************************/

   /*
   * @brief Obtens el titol del curs
   * @return Si el curs té un titol, retorna el nom del curs. Altrament, null.
   * @throws Si el curs no té un titol, envia l'excepció 1503
   */
   private function obtenirTitol() {
      if ($this->titol==null)
         throw new Exception('',1703);
      return $this->titol;
   }

   /*
   * @brief Obtens el preu del curs que s'ha de pagar
   * @return Obtens el preu del curs que s'ha de pagar
   * @throws Si el curs no té un preu, envia l'excepció 1505
   */
   private function obtenirPreuAPagar() {
      if ($this->import==null)
         throw new Exception('',1705);
      return $this->import;
   }

   /**
   * @brief Obtens el codi del curs
   * @return El codi del curs.
   * @throws Si el curs no té un codi, envia l'excepció 1506
   */
   public function obtenirCodiCurs() {
      if ($this->codiCurs==null)
         throw new Exception('',1706);
      return $this->codiCurs;
   }

   /**
   * @brief Obtens el codi regal
   * @return El codi del regal.
   * @throws Si el curs no té un regal, envia l'excepció 1506
   */
   public function obtenirCodiRegal() {
      if ($this->codiRegal==null)
         throw new Exception('',1707);
      return $this->codiRegal;
   }

   /*
   * @brief Obtens el correu del regal
   * @return Obtens el correu del regal
   * @throws Si la encriptacio no té un correu, envia l'excepció 1514
   */
   private function obtenirCorreu() {
      if ($this->email==null)
         throw new Exception('',1514);
      return $this->email;
   }

   /*
   * @brief Obtens la factura del regal
   * @return Obtens la factura del regal
   */
   private function obtenirFactura() {
      return $this->factrel;
   }

   private function estaPagat() {
      return $this->sifSummary !== null
         ? SifLegacySummaryReader::paid($this->sifSummary)
         : (is_numeric($this->factrel) && (int) $this->factrel > 0);
   }

   private function avisEstatSif() {
      $state = $this->sifSummary['estat_cobrament'] ?? null;
      if ($state === 'PARTIAL') return "<p>Aquest regal té un pagament parcial.</p>";
      if ($state === 'REFUNDED') return "<p>L'import d'aquest regal s'ha retornat.</p>";
      if ($state === 'PARTIALLY_REFUNDED') return "<p>Aquest regal té una devolució parcial.</p>";
      return null;
   }

   /*********************************** FUNCIONS MODIFICAR ATRIBUTS ***********************************/

   /*
   * @brief Mostra la pàgina de pagament d'un curs
   * @return Mostra la pàgina de pagament d'un curs
   */
   public function mostrar() {
      $titol = $this->obtenirTitol()->obtenirText();
      $preuAPagar = floatval($this->obtenirPreuAPagar()->obtenirNumero());
      $factura = $this->obtenirFactura();

      require_once PrismaWebLayout::path('Template.php');
      $templates = new Template();

      if ($this->sifSummary !== null || $factura != -1) {
         if ($this->avisEstatSif() !== null) {
            $vistaPag = $this->avisEstatSif();
         }
         elseif (!$this->estaPagat()) {
            $vistaPag = $this->__mostrarPagamentTargeta(1);
            $vistaPag .= $this->__mostrarPagamentTransferencia(1);
            $vistaPag .= $this->__modalError();
            $vistaPag .= $this->__modalSuccess();
            $vistaPag .= "</div>";
            $vistaPag .= $this->__modalLoading();
         }
         else {
            $vistaPag = "<p>L'import del regal està pagat.</p>";
         }

         $titolPage = "Pagament d'un regal";
         $msg = $templates->getTemplate_Pagament_VistaRegal();
      	$names_template = array("[TITOL_PAGE]", "[TITOL]", "[PAY]", "[VISTA_PAY]");
      	$names_function   = array($titolPage, $titol, $preuAPagar, $vistaPag);
      	$mostrar = str_replace($names_template, $names_function, $msg);
      }
      else {
         $mostrar = $templates->getTemplate_Pagament_VistaError();
      }
      return $mostrar;
   }

   /*
   * @brief Mostra la pàgina de confirmació d'una inscripció
   * @return Mostra la pàgina de confirmació d'una inscripció
   */
   public function mostrarPaginaConfirmacio() {
      $preuAPagar = number_format((float) $this->obtenirPreuAPagar()->obtenirNumero(), 2, ',', '.');
      $freshProof = $GLOBALS['prisma_fresh_confirmation_proof'] ?? null;
      $maskEmail = getenv('SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED') === '1'
          && (!is_string($freshProof) || preg_match('/^[a-f0-9]{64}$/D', $freshProof) !== 1);
      $correu = $maskEmail ? 'l’adreça autoritzada' : $this->obtenirCorreu()->obtenirText();
      $correu = htmlspecialchars((string) $correu, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $titol = htmlspecialchars((string) $this->obtenirTitol()->obtenirText(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

      require_once PrismaWebLayout::path('Template.php');
      $templates = new Template();
      $avis = $this->avisEstatSif();
      $pagat = $avis === null && $this->estaPagat();

      $mostrar = "<div class='d-flex flex-column'><div class='container'><h1 class='mb-4'>Confirmació del regal</h1>"
         . "<p>La teva sol·licitud de compra ha estat enviada. Consulta la safata d'entrada o el correu brossa (<em>spam</em>) de l'adreça <span class='font-weight-bold email'>"
         . $correu . "</span> per comprovar que has rebut el missatge de confirmació del regal.</p></div></div>";
      $mostrar .= "<section class='prisma-confirmation-payment-summary' aria-label='Estat del pagament del regal'>"
         . "<h2>Resum del regal</h2><p>" . $titol . "</p><div class='prisma-installment-figures'>"
         . "<div><span>Import total del regal</span><strong>" . $preuAPagar . " €</strong></div></div>";
      if ($avis !== null) {
         $mostrar .= "<div class='prisma-gift-payment-state' role='status'>" . $avis . "</div>";
      } elseif ($pagat) {
         $mostrar .= "<p class='prisma-gift-payment-state' role='status'>L'import del regal està pagat.</p>";
      } else {
         $mostrar .= "<p class='prisma-gift-payment-state'>Pendent de pagament</p>";
      }
      $mostrar .= "</section>";

      if ($avis === null && !$pagat) {
         $mostrar .= $this->__mostrarPagamentTargeta(2);
         $mostrar .= $this->__modalError();
         $mostrar .= $this->__mostrarPagamentTransferencia(2);
      }
      $mostrar .= "<div class='mb-5'>" . str_replace(
         "Si la inscripció no s'ha realitzat correctament",
         "Si tens alguna incidència amb la compra del regal",
         $templates->getTemplate_Pagament_VistaPagFooter()
      ) . "</div>";
      $mostrar .= $this->__modalLoading();
      return $mostrar;
   }

   /*
   * @brief Mostra l'apartat del pagament amb targeta
   * @return Mostra l'apartat del pagament amb targeta. Si $tipus es 1, llavors mostra
            l'apartat segons la pagina de pagament. Si $tipus és 2, llavors mostra
            l'apartat segons la pagina de la confirmació de pagament
   */
   private function __mostrarPagamentTargeta($tipus) {
      $aPagar = $this->obtenirPreuAPagar()->obtenirNumero();
      $codiCurs = $this->obtenirCodiCurs()->obtenirText();
      $codiRegal = $this->obtenirCodiRegal()->obtenirText();
      $titol = $this->obtenirTitol()->obtenirText();
      $correu = $this->obtenirCorreu()->obtenirText();
      $accessCode = getenv('SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED') === '1';
      $accessEnvironmentAllowed = in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
          || (getenv('SIF_ENV') === 'production'
              && getenv('SIF_PAYMENT_GIFT_ACCESS_PROD_ENABLED') === '1'
              && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') === '1'
              && getenv('SIF_NOTIFICATION_SMTP_ENABLED') === '1');
      if ($accessCode && (!$accessEnvironmentAllowed
          || (getenv('SIF_ENV') !== 'production' && getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') !== '1'))) {
         throw new RuntimeException('GIFT_ACCESS_CODE_NOT_AVAILABLE', 503);
      }
      $freshProof = $tipus === 2 ? ($GLOBALS['prisma_fresh_confirmation_proof'] ?? null) : null;
      $freshAccess = $accessCode && is_string($freshProof)
          && preg_match('/^[a-f0-9]{64}$/D', $freshProof) === 1;

      require_once PrismaWebLayout::path('Template.php');
      $templates = new Template();

      $giftCutoverEnabled = filter_var(
         getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0',
         FILTER_VALIDATE_BOOLEAN
      );
      require_once PrismaWebLayout::path('inc/TransitionalCourseLegacyGuard.php');
      $legacyDrain = filter_var(getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN);
      if (!TransitionalCourseLegacyGuard::permitsCheckout($giftCutoverEnabled, $legacyDrain)) {
         throw new RuntimeException('SIF_GIFT_LEGACY_DRAIN_INCOMPLETE', 503);
      }
      // A protected REGAL checkout cannot fall back to the legacy charge:
      // otherwise the verified signed gift token would lose its scope.
      if ($accessCode && !$giftCutoverEnabled) {
         throw new RuntimeException('GIFT_ACCESS_CODE_REQUIRES_SIF_CUTOVER', 503);
      }
      if ($giftCutoverEnabled) {
         if (!filter_var(getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException('SIF_GIFT_LEGACY_DRAIN_INCOMPLETE', 503);
         }
         // The old /regal/efectuarPagament/ endpoint is a legacy charge.
         // SIF gift purchases must first confirm the fiscal recipient.
         $urlEfectPagament = PrismaPayUrls::url('/confirmarFacturacioRegal/');
         $configuredGiftUrl = trim((string) getenv('SIF_GIFT_CHECKOUT_URL'));
         if ($configuredGiftUrl !== $urlEfectPagament) {
            throw new RuntimeException('SIF_GIFT_BILLING_CONFIRMATION_URL_NOT_CONFIGURED', 500);
         }
         if ($freshAccess) $urlEfectPagament = PrismaPayUrls::url('/regal/efectuarPagamentSif/');
      }
      else {
         $urlEfectPagament = PrismaPayUrls::url('/regal/efectuarPagament/');
      }

      $inputNom = $templates->getTemplate_Web_Formulari_Nom();
      $names_template = array("[NOM_LABEL]", "[ID_INPUT]", "[ID_SPAN_ERRONI]");
      $names_function   = array("Nom i cognoms del titular de la targeta", 'nom-titular');
      $formNom = str_replace($names_template, $names_function, $inputNom);

      $inputDni = $templates->getTemplate_Web_Formulari_Dni();
      $names_template = array("[NOM_LABEL]", "[ID_INPUT]", "[ID_SPAN_ERRONI]");
      $names_function   = array("DNI amb lletra", 'nif', 'dni_erroni');
      $formDni = str_replace($names_template, $names_function, $inputDni);

      if ($giftCutoverEnabled || $accessCode) {
         require_once PrismaWebLayout::path('GiftCheckoutToken.php');
         $giftCheckoutToken = GiftCheckoutToken::issue($this->idRegal);
         $textInputs = "<input type='hidden' id='giftToken' name='giftToken' value='".
            htmlspecialchars($giftCheckoutToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."'>";
      }
      else {
         $textInputs = "
            <input type='hidden' id='codiCurs' name='codiCurs' value='".
               htmlspecialchars((string) $codiCurs, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."'>
            <input type='hidden' id='codiRegal' name='codiRegal' value='".
               htmlspecialchars((string) $codiRegal, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."'>
            <input type='hidden' id='titol' name='titol' value=\"".
               htmlspecialchars((string) $titol, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."\">
            <input type='hidden' id='email' name='email' value='".
               htmlspecialchars((string) $correu, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."'>";
      }

      if ($accessCode) {
          $formNom = '';
          $formDni = '';
          // Keep the gift's redemption code and buyer email out of ordinary
          // browser payment links until the email code is verified.
          $codiRegal = $freshAccess ? $codiRegal : '';
          $correu = $freshAccess ? $correu : 'l’adreça autoritzada';
          if ($freshAccess) {
              $textInputs .= "<input type='hidden' name='fresh_authorization' id='prisma-fresh-confirmation-authorization' value='"
                  . htmlspecialchars($freshProof, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'>";
          } else {
              $textInputs .= "<section class='prisma-pay-otp' aria-labelledby='prisma-pay-access-heading'>"
                  . "<h3 id='prisma-pay-access-heading'>Verificació de l'accés</h3>"
                  . "<p class='prisma-pay-otp-description'>Per continuar amb el pagament, sol·licita un codi temporal al correu autoritzat de la persona que compra el regal. No cal indicar el nom ni el NIF.</p>"
                  . "<div class='prisma-pay-otp-actions'><button type='button' id='prisma-pay-request-code' class='prisma-pay-otp-request'>Sol·licita codi d'accés</button></div>"
                  . "<div id='prisma-pay-code-step' class='prisma-pay-otp-code-step' hidden>"
                  . "<label for='prisma-pay-code'>Introdueix el codi temporal de 6 xifres</label>"
                  . "<div class='prisma-pay-otp-code-fields'><input type='text' class='form-control' id='prisma-pay-code' maxlength='6' inputmode='numeric' autocomplete='one-time-code' pattern='[0-9]{6}'>"
                  . "<button type='button' id='prisma-pay-verify-code' class='prisma-pay-otp-confirm'>Verifica el codi</button></div></div>"
                  . "<p id='prisma-pay-code-status' class='prisma-pay-otp-status' role='status' aria-live='polite'></p>"
                  . "<input type='hidden' id='prisma-pay-otp-verified' value='0'></section>";
          }
      }
      $msg = $templates->getTemplate_Web_Pagaments_PagamentAmbTargeta( $tipus, "R", 0, 0);
   	$names_template = array("[CODI_CURS]", "[CODI_REGAL]", "[TITOL]", "[CORREU]",
         "[PAY_ORIG]", "[PAY_FALTA]", "[URL_PAY]", "[FORM_NOM]", "[FORM_DNI]", "[INPUTS_HIDDEN]");
   	$names_function   = array($codiCurs, $codiRegal, $titol, $correu,
         $aPagar, $aPagar, $urlEfectPagament, $formNom, $formDni, $textInputs);
   	$mostrar = str_replace($names_template, $names_function, $msg);
      if ($accessCode && !$freshAccess) {
          $mostrar = str_replace("id='form_enviar_dades' role='button'",
              "id='form_enviar_dades' role='button' aria-disabled='true' tabindex='-1' data-otp-locked='1'",
              $mostrar);
      }

   	return $mostrar;
   }

   /*
   * @brief Mostra l'apartat del pagament amb targeta
   * @return Mostra l'apartat del pagament amb targeta.
            Si $vista es 1, llavors mostra
            l'apartat segons la pagina de pagament. Si $vista és 2, llavors mostra
            l'apartat segons la pagina de la confirmació de pagament
   */
   private function __mostrarPagamentTransferencia( $vista ) {
      // Commercial instructions only; never confirm a bank movement here.
      // Keep legacy unchanged and withhold instructions for projected invoices
      // or any non-zero/ambiguous legacy marker. Absence of projection is not
      // proof that a bank movement has been reconciled.
      if (!filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
          || $this->estaPagat() || $this->avisEstatSif() !== null
          || $this->sifSummary !== null
          || !in_array($this->factrel, [0, '0', null], true)) {
         return '';
      }
      require_once PrismaWebLayout::path('Template.php');
      $templates = new Template();
      $msg = $templates->getTemplate_Web_Pagaments_PagamentAmbTransferencies($vista, 'R');
      $reference = 'REGAL-' . $this->idRegal;
      return '<p>Si ja has fet un pagament o tens una operació pendent de confirmar, no en facis un altre; contacta amb PrisMa per revisar-ne l’estat.</p>'
         . str_replace('[CODI]', $reference, $msg);
   }

   /*
   * @brief Retorna un modal d'error
   * @return Retorna un modal d'error
   */
   private function __modalError() {
      $mostrar = "<div class='modal fade in' id='modalErrors' tabindex='-1' role='dialog' aria-labelledby='modalErrorsTitle' aria-hidden='true'>
   		<div class='modal-dialog modal-dialog-centered modal-notify modal-danger' role='document'>
   			<div class='modal-content w-100'>
   				<div class='modal-header border-0 bg-danger text-white'>
   					<p class='modal-title modal-title-danger text-white float-left' id='modalErrorsTitle'>Errors</p>

   					<button role='button' class='close' data-dismiss='modal' aria-label='Close'><span aria-hidden='true' class='text-white'>×</span></button>
   				</div>
   				<div class='modal-body' id='modalErrorsBody'></div>
   				<div class='modal-footer justify-content-center text-center'>
   					<a role='button' class='btn btn-danger waves-effect waves-light' aria-label='Close' data-dismiss='modal'>Tanca</a>
   				</div>
   			</div>
   		</div>
   	</div>";

   	return $mostrar;
   }

   /*
   * @brief Retorna un modal de success
   * @return Retorna un modal de success
   */
   private function __modalSuccess() {
      $mostrar = "<div class='modal fade in' id='modalSuccess' tabindex='-1' role='dialog' aria-labelledby='modalSuccessTitle' aria-hidden='true'>
   		<div class='modal-dialog modal-dialog-centered modal-notify modal-success' role='document'>
   			<div class='modal-content'>
   				<div class='modal-header border-0 text-white'>
   					<p class='modal-title modal-title-success text-white float-left' id='modalSuccessTitle'>Inscripció realitzada</p>

   					<button role='button' class='close' data-dismiss='modal' aria-label='Close'><span aria-hidden='true' class='text-white'>×</span></button>
   				</div>
   				<div class='modal-body' id='modalSuccessBody'></div>
   				<div class='modal-footer justify-content-center text-center'>
   					<a role='button' class='btn btn-success waves-effect waves-light' id='close-sucess'>Close</a>
   				</div>
   			</div>
   		</div>
   	</div>";

   	return $mostrar;
   }

   /*
   * @brief Retorna un modal de Loading
   * @return Retorna un modal de Loading
   */
   private function __modalLoading() {
      $mostrar = "<div class='modal carrega' id='modalLoading' tabindex='-1' role='dialog'
      aria-labelledby='modalLoading' style='display: none' aria-modal='true'>
         <div class='modal-dialog modal-dialog-centered' role='document'>
            <div class='modal-content w-100 border-0'>
               <div class='modal-body'>
                  <div class='loading-wrapper'>
                     <div class='loading-text'>Enviant...</div>
                     <div class='loading-content'></div>
                  </div>
               </div>
            </div>
         </div>
    	</div>";

   	return $mostrar;
   }

}
?>
