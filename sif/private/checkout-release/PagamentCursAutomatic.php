<?php
require_once __DIR__ . '/PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
/**
* @class InscripcioCurs
* @brief Conté tota la informació relacionada amb una InscripcioCurs.
*/
class PagamentCursAutomatic {
   private $idInsc; /** ID de la inscripció */
   private $anyInsc; /** Numero: Any de la inscripció */
   private $mesInsc; /** Text Mes en digits de la inscripció. ex. 03 */
   private $cursInsc; /** Text Curs de la inscripcio. ex. ACRE */
   private $aPagarInsc; /** Numero El valor que té pagar. ex. 90  */
   private $pagInsc; /** Numero El valor que ha pagat. ex. 90 */
   private $fraccInsc; /** Boolean Si la persona vol pagar fraccionat. ex. 0 o 1 */
   private $hores; /** Numero Les hores del curs de la Inscripcio ex: 40 */
   private $titol; /** Numero El titol del curs de la Inscripcio ex: Coaching per a Docents */
   private $datai; /** Text La data d'inici de l'edició del curs de la Inscripcio ex: 2020-10-01 */
   private $dataf; /** Text La data fi de l'edició del curs de la Inscripcio ex: 2020-10-01 */
   private $email; /** Text El email de la Inscripcio ex: suport@prisma.cat */
   private $dni; /** Text El dni de la Inscripcio ex: 77922662L */
   private $tipusDesc; /** Text El dni de la Inscripcio ex: 77922662L */
   private $validDesc; /** Text El dni de la Inscripcio ex: 77922662L */
   private bool $documentaryDenied = false;
   private $idpag; /** Text El dni de la Inscripcio ex: 77922662L */

   /*********************************** FUNCIONS CONSTRUCTORS ***********************************/

   public function __construct($idPag, ?int $expectedEnrollmentId = null) {
      if ($expectedEnrollmentId !== null && $expectedEnrollmentId < 1) {
         throw new RuntimeException('UC107_COURSE_CONFIRMATION_ENROLLMENT_INVALID', 409);
      }
      $connexio = new ConnexioBBDDSTMT('READ_ONLY');
      $stmt = null;
      try {
   	$connexio->connectarBD();

      $cnsInsc = "SELECT ID, ANY, MES, CURS, A_PAGAR, PAGAMENT, FRACCIONAT, CORREU, DNI, IDPAG, TIPUS_DESC, VALID_DESC FROM inscripcions WHERE IDPAG=? AND (`INSC CURS`='0' OR `INSC CURS`='1' OR `INSC CURS`='M')
         AND (TIPUS_INSC IS NULL OR TIPUS_INSC <> 'T')
         AND NOT EXISTS (SELECT 1 FROM inscripcions AS other
                         WHERE other.IDPAG = inscripcions.IDPAG
                           AND other.ID <> inscripcions.ID
                            AND other.`INSC CURS` IN ('0', '1', 'M'))";
      // Keep a V2 confirmation bound to the authenticated enrollment across
      // the reader's lookup and this separate database connection.
      if ($expectedEnrollmentId !== null) $cnsInsc .= " AND ID=?";
		$stmt=$connexio->prepare($cnsInsc);
      $lookupIdpag = (string) $idPag;
      if ($stmt === false
          || !($expectedEnrollmentId === null
               ? $stmt->bind_param('s', $lookupIdpag)
               : $stmt->bind_param('si', $lookupIdpag, $expectedEnrollmentId))
          || !$stmt->execute() || !$stmt->store_result()) {
         throw new RuntimeException('UC107_COURSE_CONFIRMATION_UNAVAILABLE', 503);
      }
      if ($expectedEnrollmentId !== null && $stmt->num_rows !== 1) {
         throw new RuntimeException('UC107_COURSE_CONFIRMATION_UNAVAILABLE', 503);
      }
		if ( $stmt->num_rows == 1 ) {
         if (!$stmt->bind_result($idInsc, $anyInsc, $mesInsc, $cursInsc, $aPagarInsc, $pagInsc, $fraccInsc, $correu, $dni, $idpag, $tipusDesc, $validDesc)
             || $stmt->fetch() !== true || $stmt->errno !== 0
             || $stmt->fetch() !== null || $stmt->errno !== 0) {
            throw new RuntimeException('UC107_COURSE_CONFIRMATION_UNAVAILABLE', 503);
         }
         require_once PrismaWebLayout::path('Text.php');
         require_once PrismaWebLayout::path('Numero.php');
         if ($idInsc!=null and $idInsc!='')
            $this->idInsc = $idInsc;
         if ($anyInsc!=null and $anyInsc!='')
            $this->anyInsc = new Numero($anyInsc);
         else
            $this->anyInsc = null;
         if ($mesInsc!=null and $mesInsc!='')
            $this->mesInsc = new Text($mesInsc);
         else
            $this->mesInsc = null;
         if ($cursInsc!=null and $cursInsc!='')
            $this->cursInsc = new Text($cursInsc);
         else
            $this->cursInsc = null;
         if ($aPagarInsc!=null and $aPagarInsc!='')
            $this->aPagarInsc = new Numero($aPagarInsc);
         else
            $this->aPagarInsc = null;
         if ($pagInsc!=null and $pagInsc!='')
            $this->pagInsc = new Numero($pagInsc);
         else
            $this->pagInsc = null;
         if ($fraccInsc == 0) $this->fraccInsc = false;
         else $this->fraccInsc = true;
         if ($correu!=null and $correu!='')
            $this->email = new Text($correu);
         else
            $this->email = null;
         if ($dni!=null and $dni!='')
            $this->dni = new Text($dni);
         else
            $this->dni = null;
         $this->idpag = $idpag;
         $this->tipusDesc = $tipusDesc;
         $this->validDesc = $validDesc;
         if ($idpag==0)
            throw new Exception('',1516);

         try { $stmt->close(); }
         catch (Throwable $closeFailure) { error_log('UC107_COURSE_CONFIRMATION_STATEMENT_CLOSE_FAILED'); }
         $stmt = null;
         if(in_array((int)$tipusDesc,[0,1],true)&&(int)$validDesc===2){
            require_once PrismaWebLayout::path('inc/Uc020bDeniedWebOfferGuard.php');
            $this->documentaryDenied=Uc020bDeniedWebOfferGuard::find($connexio->connexio,(int)$idInsc,(int)$idpag,(int)$tipusDesc,$aPagarInsc)!==null;
         }
         if ($this->anyInsc!=null and $this->mesInsc!=null and $this->cursInsc!=null) {
            $cnsEd = "SELECT NOM_CURS, HORES, DATAI, DATAF FROM curs WHERE ANY=? AND MES=? AND CURS=?";
      		$stmt=$connexio->prepare($cnsEd);
            if ($stmt === false || !$stmt->bind_param("dss", $anyInsc, $mesInsc, $cursInsc)
                || !$stmt->execute() || !$stmt->store_result() || $stmt->num_rows !== 1
                || !$stmt->bind_result($nomCurs, $hores, $datai, $dataf)
                || $stmt->fetch() !== true || $stmt->errno !== 0
                || $stmt->fetch() !== null || $stmt->errno !== 0) {
               throw new RuntimeException('UC107_COURSE_CONFIRMATION_UNAVAILABLE', 503);
            }
            if ($nomCurs!=null and $nomCurs!='')
               $this->titol = new Text($nomCurs);
            else
               $this->titol = null;
            if ($hores!=null and $hores!='')
               $this->hores = new Numero($hores);
            else
               $this->hores = null;
            if ($datai!=null and $datai!='')
               $this->datai = new Text($datai);
            else
               $this->datai = null;
            if ($dataf!=null and $dataf!='')
               $this->dataf = new Text($dataf);
            else
               $this->dataf = null;
         }
         else {
            $this->titol = null;
            $this->hores = null;
            $this->datai = null;
            $this->dataf = null;
         }
		}
      else if ( $stmt->num_rows > 1 ) {
         throw new Exception('',1512);
		}
      else {
         throw new Exception('',1502);
		}
      } catch (mysqli_sql_exception $readFailure) {
         throw new RuntimeException('UC107_COURSE_CONFIRMATION_UNAVAILABLE', 503, $readFailure);
      } finally {
         if ($stmt !== null && $stmt !== false) {
            try { $stmt->close(); }
            catch (Throwable $closeFailure) { error_log('UC107_COURSE_CONFIRMATION_STATEMENT_CLOSE_FAILED'); }
         }
         try { $connexio->desconectarBD(); }
         catch (Throwable $closeFailure) { error_log('UC107_COURSE_CONFIRMATION_CONNECTION_CLOSE_FAILED'); }
      }
   }

   /*********************************** FUNCIONS CONSULTAR ATRIBUTS ***********************************/

   /*
   * @brief Obtens el titol del curs
   * @return Si el curs té un titol, retorna el nom del curs. Altrament, null.
   * @throws Si el curs no té un titol, envia l'excepció 1503
   */
   private function obtenirTitol() {
      if ($this->titol==null)
         throw new Exception('',1503);
      return $this->titol;
   }

   /*
   * @brief Obtens les hores del curs
   * @return Les hores del curs
   * @throws Si el curs no té unes hores, envia l'excepció 1504
   */
   private function obtenirHores() {
      if ($this->hores==null)
         throw new Exception('',1504);
      return $this->hores;
   }

   /*
   * @brief Obtens el preu del curs que s'ha de pagar
   * @return Obtens el preu del curs que s'ha de pagar
   * @throws Si el curs no té un preu, envia l'excepció 1505
   */
   private function obtenirPreuAPagar() {
      if ($this->aPagarInsc==null)
         throw new Exception('',1505);
      return $this->aPagarInsc;
   }

   /**
   * @brief Obtens el codi del curs
   * @return El codi del curs.
   * @throws Si el curs no té un codi, envia l'excepció 1506
   */
   public function obtenirCodi() {
      if ($this->cursInsc==null)
         throw new Exception('',1506);
      return $this->cursInsc;
   }

   /**
   * @brief Obtens la data d'inici de l'edició del curs que es vol pagar
   * @return Obtens la data d'inici de l'edició del curs que es vol pagar
   * @throws Si el curs no té un dati, envia l'excepció 1507
   */
   public function obtenirDataIniciEdicio() {
      if ($this->datai==null)
         throw new Exception('',1507);
      return $this->datai;
   }

   /**
   * @brief Obtens la data de fi de l'edició del curs que es vol pagar
   * @return Obtens la data de fi de l'edició del curs que es vol pagar
   * @throws Si el curs no té un dataf, envia l'excepció 1508
   */
   public function obtenirDataFiEdicio() {
      if ($this->dataf==null)
         throw new Exception('',1508);
      return $this->dataf;
   }

   /**
   * @brief Obtens el mes de l'edició del curs
   * @return Obtens el mes de l'edició del curs
   * @throws Si el curs no té una edició, envia l'excepció 1509
   */
   public function obtenirMesEdicio() {
      if ($this->mesInsc==null)
         throw new Exception('',1509);
      return $this->mesInsc;
   }

   /**
   * @brief Obtens el valor de fraccionat de la inscripció
   * @return Obtens el valor de fraccionat de la inscripció. 0 si no vol fraccionar i 1 si vol fraccionar
   * @throws Si el curs no té una edició, envia l'excepció 1510
   */
   public function obtenirFraccionat() {
      return $this->fraccInsc;
   }

   /*
   * @brief Obtens el preu del curs que s'ha pagat
   * @return Obtens el preu del curs que s'ha pagat
   * @throws Si el curs no té un preu, envia l'excepció 1511
   */
   private function obtenirPreuPagat() {
      if ($this->pagInsc==null)
         throw new Exception('',1511);
      return $this->pagInsc;
   }

   /*
   * @brief Obtens el correu de la inscripció
   * @return Obtens el correu de la inscripció
   * @throws Si la encriptacio no té un correu, envia l'excepció 1514
   */
   private function obtenirCorreu() {
      if ($this->email==null)
         throw new Exception('',1514);
      return $this->email;
   }

   /*
   * @brief Obtens el dni de la inscripció
   * @return Obtens el dni de la inscripció
   * @throws Si la encriptacio no té un dni, envia l'excepció 1515
   */
   private function obtenirDni() {
      if ($this->dni==null)
         throw new Exception('',1515);
      return $this->dni;
   }

   /*
   * @brief Obtens el idpag de la inscripció
   * @return Obtens el idpag de la inscripció
   */
   private function obtenirIdPag() {
      return $this->idpag;
   }

   /*
   * @brief Obtens el idpag de la inscripció
   * @return Obtens el idpag de la inscripció
   */
   private function obtenirIdInsc() {
      return $this->idInsc;
   }


   /** Converteix imports monetaris legacy a cèntims exactes sense float. */
   private function moneyCents($value) {
      $raw = trim(str_replace(',', '.', (string) $value));
      if (!preg_match('/^\\d{1,10}(?:\\.\\d{1,2})?$/D', $raw)) {
         throw new RuntimeException('INVALID_COURSE_PAYMENT_MONEY');
      }
      [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
      return ((int) $euros * 100) + (int) str_pad($decimals, 2, '0');
   }

   /** Formata cèntims exactes com a decimal canònic de dos decimals. */
   private function moneyAmount($cents) {
      $cents = (int) $cents;
      if ($cents < 0) {
         throw new RuntimeException('INVALID_COURSE_PAYMENT_MONEY');
      }
      return intdiv($cents, 100) . '.' .
         str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
   }

   /*********************************** FUNCIONS MODIFICAR ATRIBUTS ***********************************/

   /*
   * @brief Mostra la pàgina de pagament d'un curs
   * @return Mostra la pàgina de pagament d'un curs
   */
   public function mostrar() {
     $idInsc = $this->obtenirIdInsc();
      $titol = $this->obtenirTitol()->obtenirText();
      $dates = $this->__mostrarDatesEdicio();
      $durada = $this->obtenirHores()->obtenirNumero();
      $preuAPagarCents = $this->moneyCents($this->obtenirPreuAPagar()->obtenirNumero());
      $preuPagatCents = $this->moneyCents($this->obtenirPreuPagat()->obtenirNumero());
      $faltaPagarCents = $preuAPagarCents - $preuPagatCents;
      $preuAPagar = $this->moneyAmount($preuAPagarCents);
      $preuPagat = $this->moneyAmount($preuPagatCents);
      $faltaPagar = $this->moneyAmount(max(0, $faltaPagarCents));

      $recentTitulat = 0;
      if  ( $this->obtenirCodi()->obtenirText() == 'JASOM' ) {
        //validar si es un professor novell
        $connexio = new ConnexioBBDDSTMT('READ_ONLY');
        $connexio->connectarBD();
        $cnsInsc = "SELECT ID FROM recent_titulat WHERE ID_INSC = ?";
        $stmt=$connexio->prepare($cnsInsc);
        $stmt->bind_param("i", $idInsc);
        $stmt->execute();
        $stmt->store_result();
        if ( $stmt->num_rows == 1 ) {
          $recentTitulat = 1;
        }
        $connexio->closeStmt();
        $connexio->desconectarBD();
      }

      $titolPage = "Pagament d'inscripci&oacute";
      $vistaPag = '';

      if ($faltaPagarCents > 0) {
         if ( $this->obtenirCodi()->obtenirText() == 'JASOM' ) {
            if ( $recentTitulat == 1 )
               $vistaPag .= $this->__mostrarPagamentTargeta(1);
            else
               $vistaPag .= "<p>Tan bon punt hàgim pogut validar el títol, t’enviarem les dades per completar el pagament de la inscripció.</p>";
         }
         else {
            $vistaPag .= $this->__mostrarPagamentTargeta(1);
            // També en fraccionat: només quan el descompte és validat.
            // L'ingrés bancari no es considera cobrat fins a conciliació.
            if ($this->validDesc == 1) {
               $vistaPag .= $this->__mostrarPagamentTransferencia(1);
            }
         }
         $vistaPag .= $this->__modalError();
         $vistaPag .= $this->__modalSuccess();
      }
      else {
         $vistaPag .= "<p>L'import del curs està pagat en la seva totalitat</p>";
      }
      $vistaPag .= $this->__modalLoading();

      require_once PrismaWebLayout::path('Template.php');
      $templates = new Template();
      $msg = $templates->getTemplate_Pagament_VistaCurs( $this->obtenirFraccionat() );
      // Detect a mixed FTP deployment: new renderer with an old private template.
      // Do not change payment authorization or leak private paths to the browser.
      if (getenv('SIF_ENV') === 'development'
         && !str_contains($msg, "data-prisma-payment-ui='uc014-20261116f'")) {
         error_log('UC014_PAYMENT_UI_TEMPLATE_MISMATCH revision=uc014-20261116f');
      }
      $names_template = array("[TITOL_PAGE]", "[TITOL]", "[DATAI_FATAF]", "[DURADA]",
         "[PAY]", "[PRICE_PAY]", "[FALTA_PAY]", "[VISTA_PAY]");
      $names_function   = array($titolPage, $titol, $dates, $durada,
         $preuAPagar, $preuPagat, $faltaPagar, $vistaPag);
      $mostrar = str_replace($names_template, $names_function, $msg);
      // El resum econòmic apareix tant en pagament complet com fraccionat.
      $pct = $preuAPagarCents > 0
         ? (int) round(100 * min($preuAPagarCents, max(0, $preuPagatCents)) / $preuAPagarCents)
         : 100;
      $mostrar = str_replace(
         ['[PERCENT_PAID]', '[PERCENT_PENDING]'],
         [(string) $pct, (string) (100 - $pct)],
         $mostrar
      );

      return $mostrar;
   }

   /*
   * @brief Mostra la pàgina de confirmació d'una inscripció
   * @return Mostra la pàgina de confirmació d'una inscripció
   */
   public function mostrarPaginaConfirmacio() {
      $idInsc = $this->obtenirIdInsc();
      $titol = $this->obtenirTitol()->obtenirText();
      $dates = $this->__mostrarDatesEdicio();
      $durada = $this->obtenirHores()->obtenirNumero();
      $preuAPagarCents = $this->moneyCents($this->obtenirPreuAPagar()->obtenirNumero());
      $preuPagatCents = $this->moneyCents($this->obtenirPreuPagat()->obtenirNumero());
      $faltaPagarCents = $preuAPagarCents - $preuPagatCents;
      $preuAPagar = $this->moneyAmount($preuAPagarCents);
      $preuPagat = $this->moneyAmount($preuPagatCents);
      $faltaPagar = $this->moneyAmount(max(0, $faltaPagarCents));

      $titolPagina = "Confirmació de la inscripció";
      $rebutConfirmacio = "el missatge de confirmació de la inscripció";
      $recentTitulat = 0;
      if  ( $this->obtenirCodi()->obtenirText() == 'JASOM' ) {
         //validar si es un professor novell
         $connexio = new ConnexioBBDDSTMT('READ_ONLY');
         $connexio->connectarBD();
         $cnsInsc = "SELECT ID FROM recent_titulat WHERE ID_INSC = ?";
         $stmt=$connexio->prepare($cnsInsc);
         $stmt->bind_param("i", $idInsc);
         $stmt->execute();
         $stmt->store_result();
         if ( $stmt->num_rows == 1 ) $recentTitulat = 1;
         $connexio->closeStmt();
         $connexio->desconectarBD();
      }

      $mostrarImport = ( $this->validDesc == 1 && $faltaPagarCents > 0 ) || ( $this->obtenirCodi()->obtenirText() == 'JASOM' && $recentTitulat == 0 );

      require_once PrismaWebLayout::path('Template.php');
      $templates = new Template();
      $msg = $templates->getTemplate_Pagament_VistaPagHeader($mostrarImport);
   	$names_template = array("[EMAIL]", "[PAY]", "[TITOL_PAGE]", "[REBUT_CONF]");
   	// Only a verified fresh enrollment session may show academic email here;
      // a shared/reopened confirmation link must not disclose it pre-code.
      $freshConfirmation = $GLOBALS['prisma_fresh_confirmation_proof'] ?? null;
      $showConfirmedEmail = getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') !== '1'
         || (is_string($freshConfirmation) && preg_match('/^[a-f0-9]{64}$/D', $freshConfirmation) === 1);
      $correuVisible = $showConfirmedEmail ? $this->obtenirCorreu()->obtenirText() : 'l’adreça autoritzada';
      $names_function   = array($correuVisible, $preuAPagar, $titolPagina, $rebutConfirmacio);
   	$mostrar = str_replace($names_template, $names_function, $msg);
      // Resum informatiu amb les mateixes magnituds que la pàgina de pagament.
      if ($mostrarImport && $faltaPagarCents > 0) {
         $percent = $preuAPagarCents > 0 ? (int) round(100 * min($preuAPagarCents, max(0, $preuPagatCents)) / $preuAPagarCents) : 100;
         $percent = max(0, min(100, $percent));
         $balancePercent = 100 - $percent;
         $summary = "<section class='prisma-confirmation-payment-summary' aria-label='Estat del pagament'>"
           . "<h2>Estat del pagament</h2><div class='prisma-installment-figures'>"
           . "<div><span>Preu del curs</span><strong>" . htmlspecialchars($preuAPagar, ENT_QUOTES, 'UTF-8') . " €</strong></div>"
           . "<div><span>Pagat</span><strong>" . htmlspecialchars($preuPagat, ENT_QUOTES, 'UTF-8') . " €</strong></div>"
           . "<div><span>Pendent</span><strong>" . htmlspecialchars($faltaPagar, ENT_QUOTES, 'UTF-8') . " €</strong></div>"
           . "</div><div class='prisma-installment-track' role='progressbar' aria-label='Percentatge abonat' aria-valuemin='0' aria-valuemax='100' aria-valuenow='" . $percent . "'>"
           . "<span style='width:" . $percent . "%'></span></div>"
           . "<div class='prisma-installment-caption'><span>" . $percent . "% abonat</span><span>" . $balancePercent . "% pendent</span></div></section>";
         $oldAmount = "<p>L'import a pagar és de <span class='font-weight-bold'>" . $preuAPagar . "</span> euros.</p>";
         if (str_contains($mostrar, $oldAmount)) $mostrar = str_replace($oldAmount, $summary, $mostrar);
      }


      if ( $faltaPagarCents > 0 &&
         ( ( $this->obtenirCodi()->obtenirText() == 'JASOM' && $recentTitulat == 0 ) ||
            ( $this->obtenirCodi()->obtenirText() != 'JASOM') )
      )
        $mostrar .= $this->__mostrarPagamentTargeta(2);
      else if ($this->obtenirCodi()->obtenirText() == 'JASOM' && $recentTitulat == 1 )
        $mostrar .= "<p>Tan bon punt hàgim pogut validar el títol, t’enviarem les dades per completar el pagament de la inscripció.</p>";

      $mostrar .= $this->__modalError();

      if ( $this->obtenirCodi()->obtenirText() == 'JASOM' ) {
        if ( $recentTitulat == 0 ) {
          $mostrar .= $this->__mostrarPagamentTransferencia(2);
        }
      }
      else if ( $this->validDesc == 1 && $faltaPagarCents > 0 ) {
        $mostrar .= $this->__mostrarPagamentTransferencia(2);
      }

      // The footer template already contains the contact and thank-you message.
      // Render the shared footer once for all enrollment discount states.
      $mostrar .= "<div class='mb-5'>" . $templates->getTemplate_Pagament_VistaPagFooter() . "</div>";
      $mostrar .= $this->__modalLoading();
      return $mostrar;
   }

   /*
   * @brief Mostra la data d'inici i la data de fi de l'edicio sobre la inscripcio a pagar
   * @return Mostra la data d'inici i la data de fi de l'edicio sobre la inscripcio a pagar
   */
   private function __mostrarDatesEdicio() {
      $datai = $this->obtenirDataIniciEdicio()->obtenirText();
      $dataf = $this->obtenirDataFiEdicio()->obtenirText();

      $textDataI = new Text($datai);
      $textDataF = new Text($dataf);
      $dataFL=$textDataF->convertirDataLlarga();

      $partsDataI = explode('-',$datai);
      $partsDataF = explode('-',$dataf);
      if ( $partsDataI[0] == $partsDataF[0]) {
         if ( $partsDataI[1] == $partsDataF[1])
            $dataIL = intval($partsDataI[2]);
         else {
            $textMesLlarg = new Text($partsDataI[1]);
            $dataIL = intval($partsDataI[2])." ".$textMesLlarg->obtenirDeMesLlarg();
         }
      }
      else
         $dataIL=$textDataI->convertirDataLlarga();
      $mostrar .= "del dia ".$dataIL." al ".$dataFL."</a>";
      return $mostrar;
   }

   /*
   * @brief Mostra l'apartat del pagament amb targeta
   * @return Mostra l'apartat del pagament amb targeta. Si $vista es 1, llavors mostra
            l'apartat segons la pagina de pagament. Si $vista és 2, llavors mostra
            l'apartat segons la pagina de la confirmació de pagament
   */
   private function __mostrarPagamentTargeta( $vista ) {
      $aPagar = $this->obtenirPreuAPagar()->obtenirNumero();
      $preuPagat = $this->obtenirPreuPagat()->obtenirNumero();

      require_once PrismaWebLayout::path('Template.php');
      $templates = new Template();
      $urlEfectPagament = PrismaPayUrls::url('/efectPagAuto/');
      $cutover = filter_var(getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN);
      $drain = filter_var(getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN);
      require_once PrismaWebLayout::path('inc/TransitionalCourseLegacyGuard.php');
      if (!TransitionalCourseLegacyGuard::permitsCheckout($cutover,$drain)) {
         throw new RuntimeException('SHARED_PROJECTION_REQUIRES_CANONICAL_SIF_CHECKOUT');
      }
      $otpEnabled = getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1';
      $freshProof = $vista === 2
         ? ($GLOBALS['prisma_fresh_confirmation_proof'] ?? null) : null;
      $useFresh = $otpEnabled && is_string($freshProof)
         && preg_match('/^[a-f0-9]{64}$/D', $freshProof) === 1;
      if ($otpEnabled && !$cutover) {
         throw new RuntimeException('PAYMENT_OTP_REQUIRES_CANONICAL_SIF_CHECKOUT');
      }
      if ($cutover !== $drain) {
         throw new RuntimeException('COURSE_CHECKOUT_CUTOVER_PHASE_INVALID');
      }
      // An old IDPAG URL is never a fresh payment authorization.
      // When the revocation feature is active, the legacy checkout must be
      // disabled or it could bypass the SIF source-block ledger.
      if (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') === '1') {
         if (!$cutover || !$drain) {
            throw new RuntimeException('COURSE_PAYMENT_LINK_REQUIRES_SIF_CUTOVER');
         }
         require_once PrismaWebLayout::path('SifPaymentLinkStatusClient.php');
         (new SifPaymentLinkStatusClient())->assertUsable(
            (int) $this->obtenirIdInsc(), (int) $this->obtenirIdPag()
         );
      }
      $checkoutToken = '';
      if ($cutover) {
         require_once PrismaWebLayout::path('CourseCheckoutToken.php');
         $checkoutToken = CourseCheckoutToken::issue(
            (int) $this->obtenirIdPag(),
            (int) $this->obtenirIdInsc()
         );
         $urlEfectPagament = PrismaPayUrls::url('/confirmarFacturacioAuto/');
         $expectedHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')));
         $actualHost = strtolower((string) parse_url($urlEfectPagament, PHP_URL_HOST));
         if ($expectedHost === '' || $actualHost === ''
            || !hash_equals($expectedHost, $actualHost)
            || !str_starts_with($urlEfectPagament, 'https://')
         ) {
            throw new RuntimeException('COURSE_CHECKOUT_PAY_HOST_MISMATCH');
         }
      }

      $mostrar = '';
      $uc019DeniedView = false;
      if (in_array((int) $this->tipusDesc, [0, 1], true)
          && (int) $this->validDesc === 2) {
         // Only the active DEV SIF checkout may present a rejected USOC
         // enrollment. An usoc2 handoff was checked by the AJAX selector;
         // the WEB POST and SIF independently reread the immutable offer.
         require_once PrismaWebLayout::path('inc/Uc019DeniedWebOfferGuard.php');
         $uc019DeniedView = !$this->documentaryDenied && Uc019DeniedWebOfferGuard::mayDisplay(
            (int) $this->tipusDesc, (int) $this->validDesc
         );
      }
      if ($this->validDesc == 1 || $uc019DeniedView || $this->documentaryDenied) {
         $inputNom = $templates->getTemplate_Web_Formulari_Nom();
         $names_template = array("[NOM_LABEL]", "[ID_INPUT]", "[ID_SPAN_ERRONI]");
         $names_function   = array("Nom i cognoms de l'alumne inscrit", 'nom-titular', 'nom_cognom_titular_erroni');
         $formNom = str_replace($names_template, $names_function, $inputNom);
         // UC014: server-side PAY requires at least two characters; enforce
         // the same minimum on the enrolled-student field before handoff.
         $formNom = str_replace("name='nom-titular'", "name='nom-titular' required minlength='2' maxlength='150'", $formNom);

         $inputDni = $templates->getTemplate_Web_Formulari_Dni();
         $names_template = array("[NOM_LABEL]", "[ID_INPUT]", "[ID_SPAN_ERRONI]");
         $names_function   = array("DNI/NIE de l'alumne inscrit", 'nif', 'dni_erroni');
         $formDni = str_replace($names_template, $names_function, $inputDni);


         $input = $templates->getTemplate_Web_Formulari_Fraccionat();
         $names_template = array("[NOM_LABEL]", "[ID_INPUT]", "[ID_SPAN_ERRONI]");
         $names_function   = array("Quantitat que vull pagar ara",
         'importPagare', 'import_erroni', 'import', 'importPagat');
         $formFracc = str_replace($names_template, $names_function, $input);
         if ($this->obtenirFraccionat()) {
            // Visible label, decimal keyboard and accessible help/error.
            // Preserve the input id/name and the server-side amount gate.
            $formFracc = str_replace("<label>", "<label for='importPagare'>", $formFracc);
            $formFracc = str_replace(
               "id='importPagare' name='importPagare'",
               "id='importPagare' name='importPagare' inputmode='decimal' autocomplete='off' placeholder='0,00' aria-required='true' aria-describedby='prisma-installment-help import_erroni'",
               $formFracc
            );
            $formFracc = str_replace(
               "id='import_erroni'",
               "id='import_erroni' role='alert' aria-live='polite'",
               $formFracc
            );
            $formFracc = "<section class='prisma-installment-amount' aria-label='Pagament fraccionat'>"
               . $formFracc
               . "<p id='prisma-installment-help' class='prisma-installment-help'>Pots escriure una quantitat o seleccionar un import ràpid.</p>"
               . "<div class='prisma-installment-shortcuts' role='group' aria-label='Imports ràpids'></div></section>";
         }

         // Client-side installment entry must be bounded by the remaining
         // course balance, never by the historical full contract amount.
         // PAY and SIF still recompute and authorise amounts from the DB.
         $pendingCents = $this->moneyCents($aPagar) - $this->moneyCents($preuPagat);
         if ($pendingCents <= 0) {
            throw new RuntimeException('COURSE_PAYMENT_ALREADY_SETTLED');
         }
         $valueInputPayFalta = $this->moneyAmount($pendingCents);
         // The existing browser reads #import as the upper limit.
         $valueInputPayOrig = $this->obtenirFraccionat()
            ? $valueInputPayFalta : $aPagar;
         $valueInputPayPayed = $preuPagat;

         $textInputs = "<input type='hidden' id='idPag' name='idPag' value='".$this->obtenirIdPag()."'>";
         if ($cutover) {
            $textInputs .= "<input type='hidden' id='checkout_token' name='checkout_token' value='".htmlspecialchars($checkoutToken, ENT_QUOTES, 'UTF-8')."'>";
         }
         $textInputs .= "<input type='hidden' id='codiCurs' name='codiCurs' value='".$this->obtenirCodi()->obtenirText()."'>";
         $textInputs .= "<input type='hidden' id='titol' name='titol' value=\"".$this->obtenirTitol()->obtenirText()."\">";
         // Academic identifiers never reach an unverified browser.
         if (!$otpEnabled) {
            $textInputs .= "<input type='hidden' id='dniInscrit' name='dniInscrit' value=\"" . htmlspecialchars($this->obtenirDni()->obtenirText(), ENT_QUOTES, 'UTF-8') . "\">";
            $textInputs .= "<input type='hidden' id='email' name='email' value='" . htmlspecialchars($this->obtenirCorreu()->obtenirText(), ENT_QUOTES, 'UTF-8') . "'>";
         }

         /* #################################################################### */

         $templates = new Template();
         $urlEfectPagament = PrismaPayUrls::url($cutover ? '/confirmarFacturacioAuto/' : '/efectPagAuto/');
         // $urlEfectPagament = "https://www.prisma.cat/efectPagAutoProva/";

         $inputNom = $templates->getTemplate_Web_Formulari_Nom();
         $names_template = array("[NOM_LABEL]", "[ID_INPUT]", "[ID_SPAN_ERRONI]");
         $names_function   = array("Nom i cognoms de l'alumne inscrit", 'nom-titular', 'nom_cognom_titular_erroni');
         $formNom = str_replace($names_template, $names_function, $inputNom);
         // UC014: server-side PAY requires at least two characters; enforce
         // the same minimum on the enrolled-student field before handoff.
         $formNom = str_replace("name='nom-titular'", "name='nom-titular' required minlength='2' maxlength='150'", $formNom);

         $inputDni = $templates->getTemplate_Web_Formulari_Dni();
         $names_template = array("[NOM_LABEL]", "[ID_INPUT]", "[ID_SPAN_ERRONI]");
         $names_function   = array("DNI/NIE de l'alumne inscrit", 'nif', 'dni_erroni');
         $formDni = str_replace($names_template, $names_function, $inputDni);

         if ($otpEnabled && !$useFresh) {
            // Keep course/price/installment UI unchanged and replace only the
            // pre-fiscal student identity fields with the email challenge.
            $otpPanel = '<section class="prisma-pay-otp" aria-labelledby="prisma-pay-access-heading">'
               . '<h3 id="prisma-pay-access-heading">Verificació de l\'accés</h3>'
               . '<p class="prisma-pay-otp-description">Per continuar amb el pagament, sol·licita un codi temporal '
               . 'al correu autoritzat per a aquesta matrícula. No cal indicar el nom ni el DNI de l\'alumne.</p>'
               . '<div class="prisma-pay-otp-actions">'
               . '<button type="button" id="prisma-pay-request-code" class="prisma-pay-otp-request">'
               . 'Sol·licita codi d\'accés</button></div>'
               . '<div id="prisma-pay-code-step" class="prisma-pay-otp-code-step" hidden>'
               . '<label for="prisma-pay-code">Introdueix el codi temporal de 6 xifres</label>'
               . '<div class="prisma-pay-otp-code-fields">'
               . '<input type="text" class="form-control" id="prisma-pay-code" maxlength="6"'
               . ' inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}">'
               . '<button type="button" id="prisma-pay-verify-code" class="prisma-pay-otp-confirm">'
               . 'Verifica el codi</button></div></div>'
               . '<p id="prisma-pay-code-status" class="prisma-pay-otp-status"'
               . ' role="status" aria-live="polite"></p>'
               . '<input type="hidden" id="prisma-pay-otp-verified" value="0"></section>';
            // Hidden input slot is placed AFTER the amount selection, so the
            // payment sum is visible/editable before requesting the OTP.
            $textInputs .= $otpPanel;
            $formNom = '';
            $formDni = '';
         }

         if ($useFresh) {
            $textInputs .= "<input type='hidden' name='fresh_authorization' id='prisma-fresh-confirmation-authorization' value='"
               . htmlspecialchars($freshProof, ENT_QUOTES, 'UTF-8') . "'>";
            $formNom = '';
            $formDni = '';
         }

         $msg = $templates->getTemplate_Web_Pagaments_PagamentAmbTargeta( $vista, "N", 1, $this->obtenirFraccionat() );
      	$names_template = array("[PAY_ORIG]", "[PAY_PAGAT]", "[PAY_FALTA]",
            "[URL_PAY]", "[FORM_NOM]", "[FORM_DNI]", "[INPUT_FRACC]", "[INPUTS_HIDDEN]");
      	$names_function   = array($valueInputPayOrig, $valueInputPayPayed, $valueInputPayFalta,
            $urlEfectPagament, $formNom, $formDni, $formFracc, $textInputs);
      	$mostrar = str_replace($names_template, $names_function, $msg);
         if ($this->obtenirFraccionat()) {
            // Style only the CURS installment checkout; do not alter PACK/GRUP.
            $mostrar = str_replace(
               "<div class='form-dades'>",
               "<div class='form-dades prisma-course-installment-checkout'>",
               $mostrar
            );
         }
         if ($otpEnabled && !$useFresh) {
            // The original CTA is an anchor. Render disabled semantics even
            // before JavaScript loads; server-side OTP remains authoritative.
            $mostrar = str_replace(
               "id='form_enviar_dades' role='button'",
               "id='form_enviar_dades' role='button' aria-disabled='true' tabindex='-1' data-otp-locked='1'",
               $mostrar
            );
         }
         if (!$otpEnabled) {
            $identityNotice = "<p class='prisma-checkout-student-note'>Introdueix les dades de l'alumne inscrit per comprovar les dades de la matrícula. No cal que l'alumne sigui el titular de la targeta. Les dades de facturació es revisaran al pas següent.</p>";
            $mostrar = str_replace($formNom, $identityNotice . $formNom, $mostrar);
         }
         if ($uc019DeniedView || $this->documentaryDenied) {
            // The user sees the complete WEB price and must actively
            // reconfirm the offer during the separate billing step.
            // The browser has no authority to change the frozen price.
            $kind = (int) $this->tipusDesc === 1
               ? 'tarifa Alumne PrisMa' : 'tarifa ordinària';
            $mostrar = ($this->documentaryDenied ? '<p>La documentació no ha permès validar el descompte. ' : '<p>La sol·licitud de descompte USOC ha estat denegada. ')
               . 'Se t\'ofereix la ' . $kind
               . ' i l\'import complet és a càrrec teu. '
               . 'Revisa les dades i l\'import abans de confirmar.</p>'
               . $mostrar;
         }
      }

   	return $mostrar;
   }

   /*
   * @brief Mostra l'apartat del pagament amb targeta
   * @return Mostra l'apartat del pagament amb targeta. Si $vista es 1, llavors mostra
            l'apartat segons la pagina de pagament. Si $vista és 2, llavors mostra
            l'apartat segons la pagina de la confirmació de pagament
   */
   private function __mostrarPagamentTransferencia( $vista ) {
      require_once PrismaWebLayout::path('Template.php');
      $templates = new Template();

      $msg = $templates->getTemplate_Web_Pagaments_PagamentAmbTransferencies( $vista, 'N');
   	$names_template = array("[CODI]", "[MES]");
   	$names_function   = array($this->obtenirCodi()->obtenirText(), $this->obtenirMesEdicio()->obtenirText());
   	$mostrar = str_replace($names_template, $names_function, $msg);

      return $mostrar;
   }

   /*
   * @brief Retorna un modal d'error
   * @return Retorna un modal d'error
   */
   private function __modalError() {
      $mostrar = "<div class='modal fade in' id='modalErrors' tabindex='-1' role='dialog' aria-labelledby='modalErrorsTitle' aria-hidden='true'>
   		<div class='modal-dialog modal-dialog-centered modal-notify modal-danger' role='document'>
   			<div class='modal-content w-100'>
   				<div class='modal-header border-0 bg-danger color-white'>
   					<p class='modal-title modal-title-danger color-white float-left' id='modalErrorsTitle'>Errors</p>

   					<button role='button' class='close' data-dismiss='modal' aria-label='Close'><span aria-hidden='true' class='color-white'>×</span></button>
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
   				<div class='modal-header border-0 color-white'>
   					<p class='modal-title modal-title-success color-white float-left' id='modalSuccessTitle'>Inscripció realitzada</p>

   					<button role='button' class='close' data-dismiss='modal' aria-label='Close'><span aria-hidden='true' class='color-white'>×</span></button>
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
      $mostrar = "<div class='modal' id='modalLoading' tabindex='-1' role='dialog'
      aria-labelledby='modalLoading' style='display: none' aria-modal='true'>
         <div class='modal-dialog modal-dialog-centered' role='document'>
            <div class='modal-content w-100 border-0'>
               <div class='modal-body'>
                  <div id='loading-wrapper'>
                     <div id='loading-text'>Enviant...</div>
                     <div id='loading-content'></div>
                  </div>
               </div>
            </div>
         </div>
    	</div>";

   	return $mostrar;
   }

}
?>
