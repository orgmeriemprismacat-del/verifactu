<?php
require_once __DIR__ . '/PrismaWebLayout.php';
require_once __DIR__ . '/MailConfig.php';
require_once __DIR__ . '/PrismaFormFields.php';
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('GiftCardPdfGenerator.php');
/**
* @class InscripcioCurs
* @brief Conté tota la informació relacionada amb una InscripcioCurs.
*/
class RegalCurs{
   private ?int $freshGiftReservationId = null;

   public function freshGiftReservationId(): ?int {
      return $this->freshGiftReservationId;
   }
   private $curs; /** Curs Curs del regal marcat */

   private $url; /** URL L'enllaç del regal marcat. Si no n'hi ha, valdrà null  */

   private $nomDesti; /** Text Nom Per a qui la targta regal */
   private $nomOrigen; /** Text Nom De part de qui la targta regal */
   private $dedicatoria; /** Text Dedicatoria la targta regal */

   private $estil; /** Numro Esti   l de la targta regal */

   private $hores; /** Numero Les hores del regal marcat ex: 40 */
   private $dispositiu; /** string Estat del regal */

   /*********************************** FUNCIONS CONSTRUCTORS ***********************************/

   public function __construct($dispositiu) {
      $this->dispositiu=$dispositiu;

      $this->codi = null;
      $this->titol = null;
      $this->hores = null;
   }

   /*********************************** FUNCIONS CONSULTAR ATRIBUTS ***********************************/

   /*
   * @brief Obtens el titol del curs
   * @return Si el curs té un titol, retorna el nom del curs. Altrament, null.
   * @throws Si el curs no té un titol, envia l'excepció «1701»
   */
   private function obtenirTitol() {
      if ($this->titol==null)
         throw new Exception('',1701);
      return $this->titol;
   }

   /*
   * @brief Obtens el codi del curs
   * @return Si el curs té un codi curs, retorna el codi del curs del curs. Altrament, null.
   * @throws Si el curs no té un codi curs, envia l'excepció «1702»
   */
   private function obtenirCodiCurs() {
      if ($this->codi==null)
         throw new Exception('',1702);
      return $this->codi;
   }

   /*
   * @brief Obtens les hores del curs
   * @return Si el curs té unes hores, retorna les hores del curs. Altrament, null.
   * @throws Si el curs no té unes ures, envia l'excepció «1703»
   */
   private function obtenirHores() {
      if ($this->hores==null)
         throw new Exception('',1703);
      return $this->hores;
   }

   /*********************************** FUNCIONS MODIFICAR ATRIBUTS ***********************************/

   /*
   * @brief Mostra la pàgina de regala
   * @return Retorna el contingut de la pàgina de regala
   */
   public function mostrarPaginaRegal() {
      $mostrar ="<div class='container'><div class='row'><div class='col-12'>";
      $mostrar.=$this->__mostrarTitol();
      $mostrar.=$this->__mostrarBanner();
      $mostrar.=$this->__mostrarContingutInici();
      $mostrar.=$this->__modalCercantCursos();
      $mostrar.=$this->__modalLoading();
      $mostrar.=$this->__modalError();
      $mostrar.="</div></div></div>";
      return $mostrar;
   }

   /**
   * @brief Mostra la informació del titol
   * @return Mostra la informació del titol
   */
   private function __mostrarTitol() {
      $mostrar = "<div class='titol my-4'>";
      $mostrar.="<h1>Regala un curs!</h1>"; // Normal

      /* $mostrar.="<div class='d-flex flex-column flex-sm-row align-items-start align-items-sm-end py-2'>
         <h1 class='m-0'>Regala un curs!</h1>
         <div class='text-white font-weight-bold ml-2'
            style='background: #D91313;border-radius: 4px;font-family: Roboto,sans-serif;
            line-height: 18px;padding: 3px 6px; margin-bottom: 5px'>25% DE DESCOMPTE
         </div>
      </div>";*/

      $mostrar.="<div class='d-flex flex-column flex-sm-row align-items-left'>";
      $mostrar.="<div class='subtitol flex-grow-1 py-2'>Sorprèn els teus amics, familiars o companys</div>";
      $mostrar.="<button role='button' class='mesinfo border-radius-2 text-center ";
      $mostrar.="position-relative flex-shrink-1 py-1 px-2 negreta500' ";
      $mostrar.="title='Bescanvia la teva targeta regal' ";
      $mostrar.=("onclick=\"location.href='" . PrismaPayUrls::webBase() . "/bescanvia-regal'\">");
      $mostrar.="Vols bescanviar la teva targeta regal?</button>";
      $mostrar.="</div>";
      $mostrar.="</div>";

      return $mostrar;
   }

   /**
   * @brief Mostra la imatge allargada del regal
   * @return Mostra la imatge allargada del regal
   */
   private function __mostrarBanner() {
      $altImg="Regala un curs!";
      $linkImg=("" . PrismaPayUrls::webBase() . "/img/portades/regala-curs-2025.jpg"); // Banner normal
      // $linkImg="https://www.prisma.cat/img/portades/regala-curs-nadal-2025.png"; //Banner de Nadal
      $linkImgWeb=substr($linkImg, 0, -4).".webp";

      $mostrar = "<div class='info-banner mb-4'><picture>";
      $mostrar .= "<source type='image/webp' class='w-100 border-radius-2 banner-img' ";
      $mostrar .= "data-srcset=\"".$linkImgWeb."\" alt=\"".$altImg."\"/>";
      $mostrar .= "<source type='image/jpeg' class='w-100 border-radius-2 banner-img' ";
      $mostrar .= "data-srcset=\"".$linkImg."\" alt=\"".$altImg."\"/>";
      $mostrar .= "<img role='img' class='w-100 border-radius-2 banner-img lazyload' ";
      $mostrar .= "data-src=\"".$linkImg."\"  alt=\"".$altImg."\"/>";
      $mostrar .= "</picture></div>";

      return $mostrar;
   }

   /**
   * @brief Mostra el contingut de la pàgina regala un curs
   * @return Mostra el contingut de la pàgina regala un curs
   */
   private function __mostrarContingutInici() {
      $mostrar = "<div class='separacio-peu border border-radius-2 bg-white px-4 py-2'>";
      $mostrar .= "<div id='cntPage' class='cntPage'>";
      $mostrar .= "<h2>Vols fer un regal original?</h2>";
      $mostrar .= "<p>Us oferim la possibilitat de sorprendre els vostres amics, familiars o companys regalant-los una experiència formativa: adquiriu una targeta regal personalitzada d’un dels nostres cursos perquè en gaudeixin quan ho desitgin.</p>";
      $mostrar .= "<p>Empleneu el formulari  següent i envieu-nos la comanda. Us farem arribar un correu electrònic amb les dades de pagament i, un cop l'hàgiu formalitzat, en menys d'un dia laboral rebreu la vostra targeta regal amb les  <strong>instruccions per bescanviar-la</strong>.</p>";
      /*NADAL*/
      //$mostrar .= "<p><i class='fas fa-exclamation-circle'></i> <span class='font-weight-bold'>Del 20 de novembre de 2025 fins al 6 de gener de 2026</span> (ambdós dies inclosos) podeu aprofitar-vos d'un <strong>25% de descompte</strong> sobre el preu del curs.</p>";

      $mostrar .= "<h2>Targeta regal</h2>";
      $mostrar .= "<p>Trieu el nombre d'hores corresponent al curs que voleu regalar:</p>";
      $texthores="";
      require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
      require_once PrismaWebLayout::path('Numero.php');
      $connexio = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio->connectarBD();

      require_once PrismaWebLayout::path('inc/GiftCourseCatalog.php');
      $vectHores = GiftCourseCatalog::hours($connexio);
      $connexio2 = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio2->connectarBD();

      $numCategHores = count($vectHores);

      // var_dump($vectHores);

      if ( $numCategHores > 5 ) {
         $numDivisible = round( $numCategHores / 2, 0, PHP_ROUND_HALF_UP);
      }

      $cnsPreu = "SELECT PREU, PERCENTATGE FROM descomptes WHERE ID_PREU=? AND TIPUS=? AND CURS = 'TOTS' AND
        DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR CURRENT_TIMESTAMP<=DATAF)";
      $stmtPreu=$connexio2->prepare($cnsPreu);
      $stmtPreu->bind_param("dd", $idPreu, $tipus);
      $tipus=0;

      for ($i=0; $i<$numCategHores; $i++) {
         $horesI = $vectHores[$i];
         $edition = GiftCourseCatalog::first($connexio, (string) $horesI, true);
         if ($edition !== null) {
            $idPreu = $edition[2];

            $stmtPreu->execute();
            $stmtPreu->bind_result($preu, $percentatge);
            $stmtPreu->fetch();

            $objPreu = new Numero($preu);
      		$preuFormatCorrecte = $objPreu->mostrarNumeroDecimalsSense0();

            $margleLG = "ml-lg-2 mr-lg-2";
            if ( $i==0 || ( $numCategHores > 5 && ($i == 0 || $i == $numDivisible || $i == $numDivisible*2)) ) $margleLG = "ml-lg-0 mr-lg-2";
            else if ( $i==$numCategHores-1 ||  ( $numCategHores > 5 && ( $i == ($numDivisible-1) || $i == (($numDivisible*2)-1) || $i == (($numDivisible*3)-1) || $i == count($vectHores)-1 ) ) ) $margleLG = "ml-lg-2 mr-lg-0";
            if ( $numCategHores > 5 && ($i == 0 || $i == $numDivisible || $i == $numDivisible*2) ) $texthores.="<div class='d-flex flex-column flex-sm-row w-100'>";
            $texthores.="<button id='hores-".$horesI."' onclick='mostraCursos(".$horesI.")' ";
            $texthores.="class='mesinfo position-relative font-weight-bold border-0 border-radius-2 w-100 ";
            $texthores.="flex-shrink-1 px-2 py-2 mr-0 mr-sm-2 ".$margleLG." ml-sm-0 mb-4'>";
            $texthores.=$horesI." hores (";
            if ($percentatge<=0)
               $texthores.=$preuFormatCorrecte." €";
            else {
               $preuDesc = $preu - ($preu*$percentatge/100);

               $objPreuDesc = new Numero($preuDesc);
         		$preuDescFormatCorrecte = $objPreuDesc->mostrarNumeroDecimalsSense0();

               $texthores.="<span class='tatxat font-weight-bold text-danger'>".$preuFormatCorrecte." €</span> ".$preuDescFormatCorrecte." €";
            }
            $texthores.=")</button>";
            if ( $numCategHores > 5 && ( $i == ($numDivisible-1) || $i == (($numDivisible*2)-1) || $i == (($numDivisible*3)-1) || $i == count($vectHores)-1 ) ) {
               $texthores.="</div>";
            }
         }
      }
      $connexio2->closeStmt();
      $connexio2->desconectarBD();
      $connexio->desconectarBD();

      //mostro les hores
      if ($texthores!='') {

         if ( $numCategHores <= 5 ) $flexRow = 'flex-md-row';
         else $flexRow = 'flex-xl-row';
         $mostrar .= "<div id='cnt-hores' class='d-flex flex-column ".$flexRow."'>".$texthores."</div>";
         $mostrar .= "<div id='cnt-cursos' class='d-flex flex-wrap'></div>";
      }
      $mostrar.="</div></div>";

      return $mostrar;
   }

   /**
   * @brief Mostra els cursos de $hores hores
   * @return Mostra els cursos de $hores hores
   */
   public function mostraCursos($hores) {
     require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
     $connexio = new ConnexioBBDDSTMT('READ_ONLY');
     $connexio->connectarBD();

     require_once PrismaWebLayout::path('inc/GiftCourseCatalog.php');
     require_once PrismaWebLayout::path('Curs.php');
     $mostrar = '';
     $courses = GiftCourseCatalog::courses($connexio, (int) $hores);
     if ($courses !== []) {
        $mostrar .= $this->__mostrarCursHores($hores);
        foreach ($courses as $codiCurs) {
           $curs = new Curs($codiCurs, $this->dispositiu, true);
           if ($curs->obtenirEstat() == 1) {
              $mostrar .= $curs->mostrarCursRegal();
           }
        }
     }
     $connexio->desconectarBD();
     return $mostrar;
   }

   /**
   * @brief Mostra el curs $hores en format curs regal
   * @return Mostra el curs $hores en format curs regal
   */
   private function __mostrarCursHores($hores) {
      $linkImg = ("" . PrismaPayUrls::webBase() . "/img/cursos/").$hores."_hores.jpg";
      $linkImgWeb=substr($linkImg, 0, -4).".webp";
      $dscImg = "Regala un curs de ".$hores." hores";

      $botoOnClick = "<div class='curs-regal-boto-tastet position-absolute'>
      <div class='curs-regal-text-tastet negret500 border-radius-2 bg-dark border-0 py-1 px-2 text-center'
      title=\"Selecciona el curs ".$titol."\"
      aria-label=\"Selecciona el curs ".$titol."\"
      data-keyboard='true'>Selecciona aquest curs</div></div>";

      $mostrar.="<div class='col-12 col-sm-6 col-lg-3 pl-2 pr-2 mb-4'>
      <div id='curs-regal-".$hores."' class='curs-regal border rounded'>
         <div class='curs-regal-overlay position-relative'>
            <picture>
               <source type='image/webp' data-srcset='".$linkImgWeb."' alt=\"".$dscImg."\" class='prisma-related-course-image w-100'\">
               <source type='image/jpeg' data-srcset='".$linkImg."' alt=\"".$dscImg."\" class='prisma-related-course-image w-100'\">
               <img data-src='".$linkImg."' alt=\"".$dscImg."\" class='prisma-related-course-image w-100 lazyload'></picture>
            </picture>".$botoOnClick.("
         </div>
         <div class='curs-regal-titol bg-white'>
            <div class='espai-titol-etiqueta pr-3 pl-3 pt-2'>
               <div class='titol flex-grow-1 flex-shrink-0'>
                  <a role='link' class='color-text' href='" . PrismaPayUrls::webBase() . "/cursos' title='Cursos en línea que ofereix PrisMa'>
                     <div class='font-weight-bold 500'>Qualsevol curs de ").$hores.(" hores</div>
                  </a>
               </div>
               <div class='perfil-curs-related'></div>
            </div>
         </div>
         <div class='curs-regal-footer'>
            <button class='mesinfo position-relative font-weight-bold 500 border-0 border-radius-2 w-100 flex-shrink-1 px-2 py-2' target='_self' onclick=\"mostraInfoCurs('" . PrismaPayUrls::webBase() . "/cursos')\">
            Informació del cursos<i class='fas fa-long-arrow-alt-right ml-2'></i></button>
         </div>
      </div></div>");

      return $mostrar;
   }

   /**
   * @brief Mostra el preu corresponent del regal de la pròxima edició del curs amb codi $codiCurs
   * @return Mostra el preu corresponent del regal de la pròxima edició del curs amb codi $codiCurs
   */
   public function obtenirPreuHoresNomCursRegal($codiCurs) {
      require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
      $connexio = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio->connectarBD();

      require_once PrismaWebLayout::path('inc/GiftCourseCatalog.php');
      $selection = (string) $codiCurs;
      $byHours = ctype_digit($selection) && (int) $selection > 0;
      $edition = GiftCourseCatalog::first($connexio, $selection, $byHours);
      if ($edition === null) {
         $connexio->desconectarBD();
         throw new Exception('No hi ha cap edició disponible per al regal', 1304);
      }
      [$hores, $nomCurs, $idPreu] = $edition;
      $this->estat = 1;

      //A partir del id_preu i del codicurs busco el preu a regalar
      $consDesc = "SELECT PREU, PERCENTATGE FROM descomptes WHERE DATAI<=CURRENT_TIMESTAMP AND
                  (CURRENT_TIMESTAMP<=DATAF OR DATAF IS NULL) AND ID_PREU=? AND
                  TIPUS=? AND (CURS=? OR CURS='TOTS') ORDER BY ORDRE";
      $stmtDesc = $connexio->prepare($consDesc);
      $stmtDesc->bind_param("dds", $idPreu, $tipus, $codiCurs);
      $tipus=0;
      $stmtDesc->execute();
      $stmtDesc->bind_result($preu, $percentatge);
      $stmtDesc->fetch();
      $connexio->closeStmt();

      $connexio->desconectarBD();

      $res = $preu."|".$hores."|".$nomCurs."|".$percentatge;

      return $res;
   }

   /*
   * @brief Retorna una alerta ssi existeix a la BD que ha d'apareixer aquesta alerta
   * @return Reviso si el curs té una alerta per posar a la inscripció.
   Si el curs disposa d'una alerta, es torna una alerta en un contenidor amb una
   estetica amb una exclamació i el missatge que existeix al base de dades
   */
   private function alertaInformacio($codi) {
      $textCodiCurs = new Text($codi);
      $codiCurs = $textCodiCurs->convertirMaj();

      require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
      $connexio = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio->connectarBD();

      // Cercar paramatre X per veure si el curs actual té una alerta d'inscripció
      $cnsParams="SELECT VALOR FROM params WHERE TIPUS LIKE ? AND VALOR LIKE ? AND
      DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR CURRENT_TIMESTAMP<=DATAF) ORDER BY ?";
      $stmtParam = $connexio->prepare($cnsParams);
      $stmtParam->bind_param("sss", $tipus, $valor, $orderBy);
      $tipus = 'alerta-info';
      $valor = $codiCurs.'%';
      $orderBy='VALOR';
      $stmtParam->execute();
      $stmtParam->store_result();
      // Si té una alerta d'inscripció
      if ( $stmtParam->num_rows() > 0 ) {
         $stmtParam->bind_result($valorRes);
         $stmtParam->fetch();
         $arrValors = explode('|',$valorRes);
         $mostrar = $this->__mostrarAlerta( $arrValors[1] );
      }
      else {
         $mostrar = '';
      }
      $connexio->closeStmt();

      return $mostrar;
   }

   /*
   * @brief Retorna una alerta ssi existeix a la BD que ha d'apareixer aquesta alerta
   * @return Reviso si el curs té una alerta per posar a la inscripció.
   Si el curs disposa d'una alerta, es torna una alerta en un contenidor amb una
   estetica amb una exclamació i el missatge que existeix al base de dades
   */
   private function alertaInscripcio($codi) {
      $textCodiCurs = new Text($codi);
      $codiCurs = $textCodiCurs->convertirMaj();

      require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
      $connexio = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio->connectarBD();

      // Cercar paramatre X per veure si el curs actual té una alerta d'inscripció
      $cnsParams="SELECT VALOR FROM params WHERE TIPUS LIKE ? AND VALOR LIKE ? AND
      DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR CURRENT_TIMESTAMP<=DATAF) ORDER BY ?";
      $stmtParam = $connexio->prepare($cnsParams);
      $stmtParam->bind_param("sss", $tipus, $valor, $orderBy);
      $tipus = 'alerta-inscripcio';
      $valor = $codiCurs.'%';
      $orderBy='VALOR';
      $stmtParam->execute();
      $stmtParam->store_result();
      // Si té una alerta d'inscripció
      if ( $stmtParam->num_rows() > 0 ) {
         $stmtParam->bind_result($valorRes);
         $stmtParam->fetch();
         $arrValors = explode('|',$valorRes);
         $mostrar = $this->__mostrarAlerta( $arrValors[1] );
      }
      else {
         $mostrar = '';
      }
      $connexio->closeStmt();

      return $mostrar;
   }

   /*
   * @brief Retorna una alerta amb el missatge $missatgeAlerta
   * @return Retorna una alerta en un contenidor amb una estetica amb una exclamació i el missatge $missatgeAlerta
   */
   private function __mostrarAlerta( $missatgeAlerta ) {
      $mostrar = "<div style='background: #e8ecf5 !important; border: none'
      class='prisma-contact border-radius-2 px-3 pb-1 pt-3 my-3'>";
      $mostrar .= $missatgeAlerta;
      $mostrar .= "</div>";

      return $mostrar;
   }

   /**
   * @brief Mostra el formulari amb les dades de la persona a qui li vols regalar el curs.
   * @return Mostra el formulari del curs $codiCurs amb les dades de la persona a qui li vols regalar el curs
   * on $origen es el valor de a qui li vols regalar, $desti es el valor de la persona
   * que et regala el curs, $dedicatoria es el valor de la dedicatoria del curs,
   * $hores es el nombre d'hores de la pròxima edició del curs amb codi $codiCurs,
   * $preu és el preu corresponent del regal de la pròxima edició del curs amb codi $codiCurs
   */
   public function mostrarFormulariAfortunat($codiCurs, $origen, $desti, $dedicatoria, $hores, $preu, $percentatge) {
      // UC-017: aquest formulari no confia en imports/hores/descompte del client.
      $pricing = explode('|', $this->obtenirPreuHoresNomCursRegal($codiCurs));
      if (count($pricing) !== 4
          || !is_numeric($pricing[0])
          || !is_numeric($pricing[1])
          || trim((string) $pricing[2]) === ''
          || !is_numeric($pricing[3])
          || (float) $pricing[0] <= 0
          || (int) $pricing[1] <= 0
      ) {
         throw new RuntimeException('INVALID_AUTHORITATIVE_GIFT_PRICING');
      }
      $preu = (float) $pricing[0];
      $hores = (int) $pricing[1];
      $percentatge = (float) $pricing[3];

      $safeDesti = htmlspecialchars((string) $desti, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $safeOrigen = htmlspecialchars((string) $origen, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $safeDedicatoria = htmlspecialchars((string) $dedicatoria, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

      $mostrar ="<h2>Targeta regal</h2>";

      require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
      $connexio = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio->connectarBD();

      $consultaCurs = "SELECT TITOL FROM informacio WHERE CODI_CURS=? AND ESTAT=1";
      $stmtInfo=$connexio->prepare($consultaCurs);
      $stmtInfo->bind_param("s", $codiCurs);
      $stmtInfo->execute();
      $stmtInfo->bind_result($nomCurs);
      $stmtInfo->fetch();
      $connexio->closeStmt();

      $connexio->desconectarBD();

      if (intval($codiCurs)!=0) $textNomCurs = "un <strong>curs de ".$codiCurs." hores</strong>";
      else $textNomCurs = "el curs <strong>".$nomCurs."</strong>";

      $preuReal = $preu;
      $textPreu = $preuReal." €";
      if ($percentatge>0) {
         $preuReal = $preu - ($preu*$percentatge/100);
         $textPreu = "<span class='tatxat'>".$preu." €</span> ".$preuReal." €";
      }

      $mostrar .= "<p>Has triat que vols regalar ".$textNomCurs." (".$textPreu.").</p>";
      $mostrar .= $this->alertaInformacio($codiCurs);

      $mostrar.="<p>Emplena el formulari amb les dades de la targeta.</p>";

      $mostrar.="<div class='d-flex flex-column align-items-center justify-content-center'>";

      $mostrar.="<div class='d-flex flex-column flex-md-row align-items-center justify-content-center w-100'>";
      $mostrar.="<div class='col-12 col-md-6 pl-0 pr-0 pr-md-2'><div class='form-group field-wrap position-relative'>";
      $mostrar .= PrismaFormFields::control('desti', 'Per a qui', 'text', true, 'desti_erroni', ['autofocus' => true, 'value' => (string) $desti], true);
      $mostrar.="<span id='desti_erroni' class='d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white'></span>";
      $mostrar.="</div></div>";
      $mostrar.="<div class='col-12 col-md-6 pl-0 pr-0 pr-md-2'><div class='form-group field-wrap position-relative'>";
      $mostrar .= PrismaFormFields::control('origen', 'De part de qui', 'text', false, '', ['value' => (string) $origen], true);
      $mostrar.="</div></div></div>";

      $mostrar.="<div class='d-flex flex-row align-items-center justify-content-center w-100'>";
      $mostrar.="<div class='col-12 px-0'><div class='form-group field-wrap position-relative'>";
      $mostrar .= PrismaFormFields::control('dedicatoria', 'Dedicatòria', 'textarea', false, 'text_dedicatoria_ma', ['value' => (string) $dedicatoria], true);
      $mostrar.="</div></div></div>";

      $mostrar.="<div class='d-flex w-100'><div class='form-group'>";
      $mostrar.="<font id='text_dedicatoria_ma'>Si vols escriure la dedicatòria a mà, deixa aquest camp  en blanc.</font>";
      $mostrar.="</div></div>";

      $mostrar.="<div class='d-flex flex-column flex-md-row align-items-center justify-content-center w-100 botons'>";
      $mostrar.="<button id='enrereForm' class='boto-disable position-relative border-0 border-radius-2 w-100 mr-0 mr-md-2 px-4 py-2 my-2'>Vull triar un altre curs</button>";
      $mostrar.="<button id='continuaForm' class='boto-blau position-relative text-white border-0 border-radius-2 w-100  px-4 py-2 my-2'>Previsualitza la targeta regal</button>";
      $mostrar.="</div>";

      $mostrar.="</div>";
      return $mostrar;
   }

   /**
   * @brief Previsualització de la targeta regal
   * @return Previsualització de la targeta regal amb l'estil $estil amb la informació $codiCurs, $origen, $desti i $dedicatoria
   * Si el $codiRegal és buit, es crea un $codiRegal aleatoriament.
   */
   public function mostrarPrevisualitzacio($codiCurs, $nEstil, $codiRegal, $origen, $desti, $dedicatoria) {

      //si $codiRegal=='', es genera el $codiRegal
      if ($codiRegal=='') {
         // El codi regal és un secret bearer: ha de ser impredictible.
         // Es mantenen 10 caràcters per compatibilitat amb el flux UC-018.
         $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
         $codi = '';
         $alphabetLength = strlen($alphabet);
         for ($i = 0; $i < 10; $i++) {
            $codi .= $alphabet[random_int(0, $alphabetLength - 1)];
         }
         $textCodiRegal = new Text($codi);
         $codiRegal = $textCodiRegal->convertirMaj();
      }

      //buscar el nom del curs del codi $codiCurs

      require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
      $connexio = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio->connectarBD();

      //es un curs en concret
      if (intval($codiCurs)==0) {
         $consultaCurs = "SELECT TITOL FROM informacio WHERE CODI_CURS=? AND ESTAT=1";
         $stmtInfo=$connexio->prepare($consultaCurs);
         $stmtInfo->bind_param("s", $codiCurs);
         $stmtInfo->execute();
         $stmtInfo->bind_result($nomCurs);
         $stmtInfo->fetch();
         $connexio->closeStmt();
      }
      else {
         $nomCurs = 'Curs de '.$codiCurs.' hores';
      }

      $marge = "mr-3";
      $numEstils = 3;
      $pathRegal = ("" . PrismaPayUrls::webBase() . "/img/regal");

      $mostrar = "<h2>Targeta regal</h2>";
      $mostrar .= "<p>Escolliu un estil:</p>";
      $mostrar .= "<div class='cnt-regal mb-3'>";

      if ($nEstil=='') $nEstil = "estil-4";

      $cnsParams="SELECT VALOR FROM params WHERE TIPUS LIKE ? AND
      DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR CURRENT_TIMESTAMP<=DATAF) ORDER BY ?";
      $stmtParam = $connexio->prepare($cnsParams);
      $stmtParam->bind_param("ss", $tipus, $orderBy);
      $tipus='estil-regal';
      $orderBy='ID';
      $stmtParam->execute();
      $stmtParam->store_result();
      $numEstils = $stmtParam->num_rows();
      $stmtParam->bind_result($idEstil);
      $i=1;
      $allowedStyles = [];
      $mostrar .= "<div class='d-flex mb-3'>";
      while ($stmtParam->fetch()) {
         $idEstil = trim((string) $idEstil);
         if (preg_match('/^estil-[1-9][0-9]?$/D', $idEstil) !== 1) {
            continue;
         }
         $allowedStyles[] = $idEstil;
         $safeIdEstil = htmlspecialchars($idEstil, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
         $mostrar .= "<button id='".$safeIdEstil."' class='estil mesinfo ";
         if ( $i == $numEstils) $marge = "mr-0";
         $mostrar .= $marge." border-radius-2 text-center position-relative ";
         $mostrar .= "w-100 flex-shrink-1 py-1 px-2 font-weight-bold 500'>";
         $mostrar .= "Estil ".$i."</button>";
         $i++;
      }
      $mostrar .= "</div>";
      $connexio->desconectarBD();

      if ($allowedStyles === []) {
         throw new RuntimeException('NO_GIFT_STYLES_CONFIGURED');
      }
      if (!in_array((string) $nEstil, $allowedStyles, true)) {
         $nEstil = in_array('estil-4', $allowedStyles, true) ? 'estil-4' : $allowedStyles[0];
      }

      $safeEstil = htmlspecialchars((string) $nEstil, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      try {
         $layout = GiftCardPdfGenerator::textLayout((string) $desti, (string) $dedicatoria, (string) $origen, (string) $nomCurs);
      } catch (InvalidArgumentException $exception) {
         if (!str_starts_with($exception->getMessage(), 'GIFT_CARD_TEXT_OVERFLOW_')) throw $exception;
         return "<h2>Targeta regal</h2><p role='alert'>" . GiftCardPdfGenerator::textOverflowMessage()
            . "</p><button id='enrerePrev' class='boto-disable border-0 border-radius-2 w-100 px-4 py-2 my-2'>Modifica la targeta regal</button>";
      }
      $safeDesti = GiftCardPdfGenerator::previewText($layout['recipient']);
      $safeOrigen = GiftCardPdfGenerator::previewText($layout['sender']);
      $safeDedicatoria = GiftCardPdfGenerator::previewText($layout['dedication']);
      $giftPreviewCutoverEnabled = filter_var(
         getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0',
         FILTER_VALIDATE_BOOLEAN
      );
      $displayGiftCode = $giftPreviewCutoverEnabled
         ? '••••••••'
         : (string) $codiRegal;
      $safeCodiRegal = htmlspecialchars($displayGiftCode, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $safeNomCurs = GiftCardPdfGenerator::previewText($layout['course']);
      $classNomCurs = $this->__mostrarClaseTamanyNomCurs($nomCurs);

      $mostrar .= "<div class='regalar-curs ".$safeEstil." d-flex flex-column w-100 position-relative' style='container-type:inline-size'>";
         $pathPicture = $pathRegal."/val-regal-".$safeEstil;
         $mostrar .= "<picture>";
         $mostrar .= "<source type='image/webp' class='w-100 val-regal-webp' data-srcset='".$pathPicture.".webp' srcset='".$pathPicture.".webp' alt='Val regal' />";
         $mostrar .= "<source type='image/jpeg' class='w-100 val-regal-jpg' data-srcset='".$pathPicture.".jpg' srcset='".$pathPicture.".jpg' alt='Val regal' />";
         $mostrar .= "<img class='w-100 val-regal lazyloaded' src='".$pathPicture.".jpg' alt='Val regal' />";
         $mostrar .= "</picture>";
         $mostrar .= "<div class='cnt-text-regal d-flex flex-column w-100 position-absolute h-50 px-2 py-2'>";
            $mostrar .= "<div class='cnt-nom d-flex w-100 align-items-center justify-content-center'>".$safeDesti."</div>";
            $mostrar .= "<div class='cnt-text-dedicatoria d-flex w-100 h-100 px-md-4 px-sm-3 px-2 pl-1'>";
               $mostrar .= "<div class='cnt-text d-flex flex-column w-50 align-items-center text-center' style='min-width:0;padding-top:3cqw'>";
                  $mostrar .= "<div class='cnt-dedicatoria d-flex' style='min-width:0;max-width:100%;padding-bottom:0.77cqw'>".$safeDedicatoria."</div>";
                  $mostrar .= "<div class='cnt-origen d-flex' style='min-width:0;max-width:100%'>".$safeOrigen."</div>";
               $mostrar .= "</div>";
               $mostrar .= "<div class='cnt-curs-regal d-flex flex-column w-50 pr-2'>";
                  $mostrar .= "<div class='cnt-codi-regal d-flex justify-content-center align-items-center'>".$safeCodiRegal."</div>";
                  $mostrar .= "<div class='cnt-curs d-flex justify-content-center align-items-center text-center pr-2 ".$classNomCurs."'>".$safeNomCurs."</div>";
               $mostrar .= "</div>";
            $mostrar .= "</div>";
         $mostrar .= "</div>";
      $mostrar .= "</div>";

      if ($giftPreviewCutoverEnabled) {
         $mostrar .= "<p class='text-center my-2'>El codi regal estarà disponible després del pagament.</p>";
      }
      $mostrar.="<div class='d-flex flex-column flex-md-row align-items-center ";
      $mostrar.="justify-content-center w-100 botons'>";
         $mostrar.="<button id='enrerePrev' class='boto-disable position-relative ";
         $mostrar.="border-0 border-radius-2 w-100 mr-0 mr-md-2 px-4 py-2 my-2'>";
         $mostrar.="Modifica la targeta regal</button>";
         $mostrar.="<button id='continuaPrev' class='boto-blau position-relative ";
         $mostrar.="text-white border-0 border-radius-2 w-100  px-4 py-2 my-2'>";
         $mostrar.="Continua</button>";
      $mostrar.="</div>";

      $mostrar .= "</div>";

      return $mostrar;
   }

   /**
   * @brief Mostra el formulari del comprador
   * @return Retorna el formulari del comprador
   */
   public function mostrarFormulariComprador() {
      require_once PrismaWebLayout::path('inc/Uc087StudentDocument.php');
      $documentIssuerCountries = htmlspecialchars(implode(' ', Uc087StudentDocument::issuerCountries()), ENT_QUOTES, 'UTF-8');
      $mostrar = "<h2>Dades del comprador</h2>";
      $mostrar .= "<p>Per acabar, omple el formulari amb les dades del comprador.</p>";

      $mostrar.="<div class='d-flex flex-column align-items-center justify-content-center'>";

      //Nom i cognoms
      $mostrar.="<div class='d-flex flex-column flex-md-row align-items-start justify-content-center w-100'>";
      $mostrar.="<div class='col-12 col-md-6 pl-0 pr-0 pr-md-2'><div class='form-group field-wrap position-relative'>";
      $mostrar .= PrismaFormFields::control('nom', 'Nom', 'text', true, 'nom_cognom_erroni', ['autofocus' => true], true);
      $mostrar.="<span id='nom_cognom_erroni' class='d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white'></span>";
      $mostrar.="</div></div>";
      $mostrar.="<div class='col-12 col-md-6 pl-0 pr-0 pr-md-2'><div class='form-group field-wrap position-relative'>";
      $mostrar .= PrismaFormFields::control('cog', 'Cognoms', 'text', true, 'cognom_erroni', [], true);
      $mostrar.="<span id='cognom_erroni' class='d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white'></span>";
      $mostrar.="</div></div></div>";

      //select, dni, telefon
      $mostrar .= "<div class='prisma-gift-document-row d-flex flex-column flex-md-row align-items-start justify-content-center w-100'>";
         $mostrar .= "<div class='col-12 col-md-3 pl-0 pr-0 pr-md-2'>";
            $mostrar .= "<div class='form-group field-wrap position-relative'>";
               $mostrar .= "<div id='doc' class='select d-flex flex-column justify-content-center w-100 position-relative m-0'>";
                  $mostrar .= "<span class='element-selected font-weight-normal w-100'>DNI / NIF</span>";
                  $mostrar .= "<ul class='select-list position-absolute ' style='display: none;'>";
                     $mostrar .= "<li class='border-bottom m-0' id='doc-dni'><a href='#'>DNI / NIF</a></li>";
                     $mostrar .= "<li class='border-bottom m-0' id='doc-nie'><a href='#'>NIE</a></li>";
                     $mostrar .= "<li class='border-bottom m-0' id='doc-passaport'><a href='#'>Passaport</a></li>";
                     $mostrar .= "<li class='border-bottom m-0' id='doc-estranger'><a href='#'>Document d'identitat estranger</a></li>";
                     $mostrar .= "<li class='border-bottom m-0' id='doc-altre'><a href='#'>Altre document acreditatiu</a></li>";
                  $mostrar .= "</ul>";
                  $mostrar .= "<i class='fa triangle-inferior fa-angle-down position-absolute'></i>";
               $mostrar .= "</div>";
            $mostrar .= "</div>";
         $mostrar .= "</div>";
         $mostrar .= "<div class='col-12 col-md-3 pl-0 pr-0 pr-md-2' id='input_doc'>";
            $mostrar .= "<div class='form-group field-wrap position-relative'>";
               $mostrar .= PrismaFormFields::control('nif', 'DNI amb lletra', 'text', true, 'dni_erroni', [], true);
               $mostrar .= "<span id='dni_erroni' class='d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white'></span>";
            $mostrar .= "</div>";
         $mostrar .= "</div>";
         $mostrar .= "<div class='col-12 col-md-2 prisma-issuer-column pl-0 pr-0 pr-md-2'>
  <div class='form-group field-wrap position-relative prisma-issuer-field'>
    <label class='active' for='pais_emissor_document'><span class='fons'></span><span class='camp'>País emissor</span><span class='req'>*</span></label>
    <input type='text' class='form-control' id='pais_emissor_document' name='pais_emissor_document' data-uc087-issuer-countries='".$documentIssuerCountries."' value='ES' maxlength='2' title='Codi de dues lletres del país emissor del document' required aria-required='true' aria-describedby='pais_emissor_erroni' readonly>
    <small id='pais_emissor_erroni' class='prisma-issuer-error h-auto text-break' role='status' aria-live='polite'></small>
  </div>
</div>";
         $mostrar .= "<div class='col-12 col-md-4 pl-0 pr-0 pr-md-2'>";
            $mostrar .= "<div class='form-group field-wrap position-relative'>";
               $mostrar .= PrismaFormFields::control('telf', 'Telèfon de contacte', 'tel', true, 'telf_erroni', ['pattern' => '[6-9]{1}[0-9]{8}', 'maxlength' => 9], true);
               $mostrar .= "<span id='telf_erroni' class='d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white'></span>";
            $mostrar .= "</div>";
         $mostrar .= "</div>";
      $mostrar .= "</div>";

      //correus
      $mostrar .= "<div class='d-flex flex-column flex-md-row align-items-start justify-content-center w-100'>";
         $mostrar .= "<div class='col-12 col-md-6 pl-0 pr-0 pr-md-2'>";
            $mostrar .= "<div class='form-group field-wrap position-relative'>";
               $mostrar .= PrismaFormFields::control('email', 'Correu electrònic', 'email', true, 'correu_erroni', [], true);
               $mostrar .= "<span id='correu_erroni' class='d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white'></span>";
            $mostrar .= "</div>";
         $mostrar .= "</div>";
         $mostrar .= "<div class='col-12 col-md-6 pl-0 pr-0 pr-md-2'>";
            $mostrar .= "<div class='form-group field-wrap position-relative'>";
               $mostrar .= PrismaFormFields::control('email_conf', 'Confirmació del correu electrònic', 'email', true, 'correu_conf_erroni', [], true);
               $mostrar .= "<span id='correu_conf_erroni' class='d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white'></span>";
            $mostrar .= "</div>";
         $mostrar .= "</div>";
      $mostrar .= "</div>";
      $mostrar .= $this->__modalCorreuValid();

      //adreça
      $mostrar .= "<div class='d-flex flex-column flex-md-row align-items-start justify-content-center w-100'>";
         $mostrar .= "<div class='col-12 pl-0 pr-0 pr-md-2'>";
            $mostrar .= "<div class='form-group field-wrap position-relative'>";
               $mostrar .= PrismaFormFields::control('adreca', 'Adreça (carrer, número...)', 'text', true, 'adreca_erroni', ['maxlength' => 150], true);
               $mostrar .= "<span id='adreca_erroni' class='d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white'></span>";
            $mostrar .= "</div>";
         $mostrar .= "</div>";
      $mostrar .= "</div>";

      require_once PrismaWebLayout::path('inc/PostalAddressValidation.php');
      $mostrar .= PostalAddressValidation::countrySelect();
      //cp, poblacio
      $mostrar .= "<div class='d-flex flex-column flex-md-row align-items-start justify-content-center w-100'>";
         $mostrar .= "<div class='col-12 col-md-3 pl-0 pr-0 pr-md-2'>";
            $mostrar .= "<div class='cnt-cp form-group field-wrap position-relative' id='cp_box'>";
               $mostrar .= PrismaFormFields::control('cp', 'Codi postal', 'text', true, 'cp_erroni', ['maxlength' => 50, 'autocomplete' => 'off'], true);
               $mostrar .= "<span id='cp_erroni' class='d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white'></span>";
            $mostrar .= "</div>";
         $mostrar .= "</div>";
         $mostrar .= "<div class='col-12 col-md-9 pl-0 pr-0 pr-md-2'>";
            $mostrar .= "<div class='cnt-poble form-group field-wrap' id='poble_box'>";
               $mostrar .= PrismaFormFields::control('poble', 'Població', 'text', true, 'poble_erroni', ['maxlength' => 150, 'autocomplete' => 'off'], true);
               $mostrar .= "<span id='poble_erroni' class='d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white'></span>";
               $mostrar .= "<ul id='llistat_poblacions' style='display: none' ";
               $mostrar .= "class='select-list position-absolute' role='listbox'></ul>";
            $mostrar .= "</div>";
         $mostrar .= "</div>";
      $mostrar .= "</div>";

      $mostrar .= "<div class='col-12 px-0 mb-2'><label for='provincia_comprador'>Província o regió (obligatòria si el domicili és Espanya)</label>"
          . "<input class='form-control' id='provincia_comprador' name='provincia_comprador' maxlength='100' autocomplete='address-level1'></div>";
      //Comentaris
      $mostrar.="<div class='d-flex flex-row align-items-center justify-content-center w-100'>";
      $mostrar.="<div class='col-12 px-0'><div class='form-group field-wrap position-relative'>";
      $mostrar .= PrismaFormFields::control('comentaris', 'Comentaris', 'textarea', false, '', [], true);
      $mostrar.="<span id='dedicatoria_erroni' class='d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white'></span>";
      $mostrar.="</div></div></div>";

      $mostrar.="<div class='d-flex flex-column flex-md-row align-items-center ";
      $mostrar.="justify-content-center w-100 botons'>";
         $mostrar.="<button id='enrereFormCompr' class='boto-disable position-relative ";
         $mostrar.="border-0 border-radius-2 w-100 mr-0 mr-md-2 px-4 py-2 my-2'>";
         $mostrar.="Enrere</button>";
         $mostrar.="<button id='continuaFormCompr' class='boto-blau position-relative ";
         $mostrar.="text-white border-0 border-radius-2 w-100  px-4 py-2 my-2'>";
         $mostrar.="Envia dades</button>";
      $mostrar.="</div>";

      $mostrar.="</div>";

      return $mostrar;
   }

   /**
   * @brief Insereix a la base de dades el registre del regal, envia un missatge
   *        de la confirmació de regal i es crea la targeta regal
   * @return Insereix a la base de dades el registre del regal, envia un missatge
   *        de la confirmació de regal i es crea la targeta regal
   */
   public function enviarInscripcioRegal($nom, $cog, $dni, $telf, $email, $adreca, $cp, $poblacio, $comentaris, $codiCurs, $nomCurs, $preu, $percentatge, $hores, $codiRegal, $estilRegal, $origen, $desti, $dedicatoria, $paisDomicili = null, ?array $giftDocument = null, $giftProvince = null) {
      // A reservation sends the buyer payment instructions. Do not issue
      // instructions for a V1 circuit whose entry and callback are fenced.
      require_once PrismaWebLayout::path('inc/TransitionalCourseLegacyGuard.php');
      if (!TransitionalCourseLegacyGuard::permitsCheckout(
         filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN),
         filter_var(getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN)
      )) throw new RuntimeException('SIF_GIFT_LEGACY_DRAIN_INCOMPLETE', 503);
      require_once PrismaWebLayout::path('inc/PostalAddressValidation.php');
      $postalAddress = $paisDomicili === null
         ? PostalAddressValidation::legacyReplay($cp, $poblacio, 5, 100)
         : PostalAddressValidation::validate($paisDomicili, $cp, $poblacio);
      $this->freshGiftReservationId = null;
      require_once PrismaWebLayout::path('Text.php');
      require_once PrismaWebLayout::path('Numero.php');
      require_once PrismaWebLayout::path('inc/Uc087StudentDocument.php');
      // The buyer's declared identity is not the fiscal recipient. Revalidate at the writer.
      if ($giftDocument !== null) {
         $giftDocument = Uc087StudentDocument::fromRequest([
            'dni' => $dni,
            'tipus_document' => $giftDocument['type'] ?? null,
            'pais_emissor_document' => $giftDocument['country'] ?? null,
         ]);
      }
      $buyerType = $giftDocument['type'] ?? null;
      $buyerIssuer = $giftDocument['country'] ?? null;

      // UC-017: preu, percentatge, hores i títol no són autoritat del navegador.
      $pricing = explode('|', $this->obtenirPreuHoresNomCursRegal($codiCurs));
      if (count($pricing) !== 4
          || !is_numeric($pricing[0])
          || !is_numeric($pricing[1])
          || trim((string) $pricing[2]) === ''
          || !is_numeric($pricing[3])
          || (float) $pricing[0] <= 0
          || (int) $pricing[1] <= 0
      ) {
         throw new RuntimeException('INVALID_AUTHORITATIVE_GIFT_PRICING');
      }
      $preu = (string) $pricing[0];
      $hores = (string) $pricing[1];
      $nomCurs = trim((string) $pricing[2]);
      $percentatge = (string) $pricing[3];

      $codiRegal = strtoupper(trim((string) $codiRegal));
      // Compatibilitat transitòria: main/UC-018 manté codis de 10 caràcters,
      // mentre el nou generador UC-017 emet codis de 12.
      if (preg_match('/^[A-HJ-NP-Z2-9]{10}(?:[A-HJ-NP-Z2-9]{2})?$/D', $codiRegal) !== 1) {
         throw new RuntimeException('INVALID_SERVER_GIFT_CODE');
      }
      $estilRegal = trim((string) $estilRegal);
      if (preg_match('/^estil-[1-9][0-9]?$/D', $estilRegal) !== 1) {
         throw new RuntimeException('INVALID_GIFT_STYLE');
      }

      $textNom = new Text($nom);
      $textCog = new Text($cog);
      $textDocumentacio = new Text($dni);
   	$numTelf = new Numero($telf);
   	$textEmail = new Text($email);
   	$textAdreca = new Text($adreca);
      $textComentaris = null;
      if ($comentaris!='')
   	  $textComentaris = new Text($comentaris);
   	$textTitolCurs = new Text($nomCurs);
   	$numPreu = new Numero($preu);
   	$numPercentatge = new Numero($percentatge);
   	$numHores = new Numero($hores);
   	$textCodiRegal = new Text($codiRegal);
   	$numEstil = new Numero(substr($estilRegal, strlen('estil-')));
      if ($origen!='')
   	  $textOrigen = new Text($origen);
      if ($desti!='')
   	  $textDesti = new Text($desti);
     if ($dedicatoria!='')
         $textDedicatoria = new Text($dedicatoria);

      //insereix un registre a la bd
      $textNom->arreglarParaulaBD('noms');
   	$textCog->arreglarParaulaBD('noms');
   	$textDocumentacio->arreglarParaulaBD('text');
   	$textEmail->arreglarParaulaBD('email');
   	$textAdreca->arreglarParaulaBD('text');
      $textTitolCurs->arreglarParaulaBD('text');
      $textCodiRegal->arreglarParaulaBD('text');
      if ($origen!='')
         $textOrigen->arreglarParaulaBD('text');
      if ($desti!='')
         $textDesti->arreglarParaulaBD('text');
      if ($dedicatoria!='')
         $textDedicatoria->arreglarParaulaBD('text');

      $textCodiCurs = new Text($codiCurs);
      $codiCursH = $textCodiCurs->convertirMaj();
      if (intval($codiCurs)!=0) $codiCursH=$codiCurs."H";

      $nomBD = $textNom->obtenirText();
      $cogBD = $textCog->obtenirText();
      $nomCognoms = $nomBD." ".$cogBD;
      $dniBD = $giftDocument['number'] ?? $textDocumentacio->convertirMaj();
      $telfBD = $numTelf->obtenirNumero();
      $emailBD = $textEmail->obtenirText();
      $cpBD = $postalAddress['postal'];
      $adrecaBD = $textAdreca->obtenirText();
      $pobleBD = $postalAddress['city'];
      $countryBD = $postalAddress['country'];
      $nomCursBD = $textTitolCurs->obtenirText();
      $preuBD = $numPreu->obtenirNumero();
      $percentatgeBD = $numPercentatge->obtenirNumero();
      $destiBD = '';
      if ($desti!='')
         $destiBD = $textDesti->obtenirText();
      $dedicatoriaBD='';
      if ($dedicatoria!='')
         $dedicatoriaBD = $textDedicatoria->obtenirText();
      $origenBD='';
      if ($origen!='')
         $origenBD = $textOrigen->obtenirText();
      $codiRegalBD = $textCodiRegal->obtenirText();
      $estilBD = $numEstil->obtenirNumero();
      $htmlNomBD = htmlspecialchars((string) $nomBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $htmlCogBD = htmlspecialchars((string) $cogBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $htmlDniBD = htmlspecialchars((string) $dniBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $htmlEmailBD = htmlspecialchars((string) $emailBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $htmlAdrecaBD = htmlspecialchars((string) $adrecaBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $htmlCpBD = htmlspecialchars((string) $cpBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $htmlPobleBD = htmlspecialchars((string) $pobleBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $htmlDestiBD = htmlspecialchars((string) $destiBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $htmlDedicatoriaBD = nl2br(htmlspecialchars((string) $dedicatoriaBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
      $htmlOrigenBD = htmlspecialchars((string) $origenBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $htmlCodiRegalBD = htmlspecialchars((string) $codiRegalBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $htmlNomCursBD = htmlspecialchars((string) $nomCursBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      if ($textComentaris != null)
         $observacionsBD = $textComentaris->obtenirText();
      else
         $observacionsBD = '';
      $htmlTelfBD = htmlspecialchars((string) $telfBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $htmlObservacionsBD = nl2br(
         htmlspecialchars((string) $observacionsBD, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
         false
      );

      /* ############################### CONNEXIÓ A BD ######################### */

      require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
      $connexio = new ConnexioBBDDSTMT('GIFT_RESERVATION');
      $connexio->connectarBD();

      /* ############################## KEY ENCRIPTACIÓ ######################## */
   	//consulta per buscar la key de prisma $key

   	$cnsParam = "SELECT VALOR, DATABASE() FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
   					AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2";
   	$stmt=$connexio->prepare($cnsParam);
   	$stmt->bind_param("s", $tipusParam);
   	$tipusParam = 'keyEncriptar';
   	if (!$stmt->execute() || !$stmt->store_result() || (int)$stmt->num_rows !== 1
          || !$stmt->bind_result($keyEncr, $giftDatabase) || $stmt->fetch() !== true
          || trim((string)$keyEncr) === '') {
         $connexio->closeStmt();
         throw new RuntimeException('GIFT_LINK_SECRET_NOT_CONFIGURED');
      }
      $connexio->closeStmt();

      require_once PrismaWebLayout::path('GiftLegacyLinkToken.php');
      $hashIdPag = GiftLegacyLinkToken::issue(
         (string) $codiRegal,
         (string) $keyEncr,
         'payment', (string)$giftDatabase
      );
      // Preflight both purposes before creating any reservation or sending SMTP.
      GiftLegacyLinkToken::issue('1', (string)$keyEncr, 'confirmation', (string)$giftDatabase);

	$urlIdPag = PrismaPayUrls::url('/regal/pagament/').$hashIdPag;

      /* ######################################################################### */
   	$textAlertaConfirmacioInscripcio = '';

   	// Cercar paramatre X per veure si el curs actual té una alerta d'inscripció
   	$cnsParams="SELECT VALOR FROM params WHERE TIPUS LIKE ? AND VALOR LIKE ? AND
   	DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR CURRENT_TIMESTAMP<=DATAF) ORDER BY ?";
   	$stmtParam = $connexio->prepare($cnsParams);
   	$stmtParam->bind_param("sss", $tipus, $valor, $orderBy);
   	$tipus = 'alerta-confirmació-inscripcio';
   	$valor = $codiCurs.'%';
   	$orderBy='VALOR';
   	$stmtParam->execute();
   	$stmtParam->store_result();
   	// Si té una alerta d'inscripció
   	if ( $stmtParam->num_rows() > 0 ) {
   		$stmtParam->bind_result($valorRes);
   		$stmtParam->fetch();
   		$arrValors = explode('|',$valorRes);
   		$textAlertaConfirmacioInscripcio = "<div style='background-color:#e8ecf5;border:1px solid #d7deee;
   		border-radius:2px;padding:5px 25px;margin-bottom:20px'>";
         $textAlertaConfirmacioInscripcio .= $arrValors[1];
         $textAlertaConfirmacioInscripcio .= "</div>";
   	}
   	else {
   		$textAlertaConfirmacioInscripcio = '';
   	}
   	$connexio->closeStmt();

      // Like CURS/PACK/GRUP, refuse invalid DEV delivery configuration before
      // any reservation or mail. This does not select or enable a mode.
      if (getenv('SIF_ENV') === 'development') {
         $giftDevMode = strtolower(trim((string)getenv('WEB_DEV_SMTP_MODE')));
         $giftDevInbox = trim((string)getenv('WEB_DEV_SMTP_TEST_RECIPIENT'));
         if (!in_array($giftDevMode, ['mock','sink','redirect'], true)
             || ($giftDevMode === 'redirect' && (filter_var($giftDevInbox, FILTER_VALIDATE_EMAIL) === false
                 || strpbrk($giftDevInbox, "\r\n") !== false))) {
            throw new RuntimeException('GIFT_SMTP_DEV_CONFIG_UNAVAILABLE', 503);
         }
         unset($giftDevInbox);
      }
      // Preserve the original Gestió SMTP profile; validate exactly one
      // active parameter before writing a reservation, as in PACK.
      $tipusParam = 'autentificacioInscripcio';
      $stmtSmtp = $connexio->prepare(
         "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
          AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)"
      );
      if (!$stmtSmtp || !$stmtSmtp->bind_param("s", $tipusParam)
          || !$stmtSmtp->execute() || !$stmtSmtp->store_result()
          || $stmtSmtp->num_rows !== 1 || !$stmtSmtp->bind_result($smtpValue)
          || $stmtSmtp->fetch() !== true) {
         throw new RuntimeException('GIFT_SMTP_CREDENTIALS_UNAVAILABLE', 503);
      }
      $smtpParts = \Prisma\Mail\MailConfig::parameterProfile((string)$smtpValue, $tipusParam);
      $connexio->closeStmt();
      if ($smtpParts === null) {
         throw new RuntimeException('GIFT_SMTP_CREDENTIALS_UNAVAILABLE', 503);
      }
      $username = $smtpParts[0];
      $password = $smtpParts[1];

      /* ######################## RESERVA AUTORITATIVA REGAL ##################### */
      $preuRealBD = $preuBD;
      if ($percentatgeBD>0) {
         $preuRealBD = $preuBD - ($preuBD*$percentatgeBD/100);
      }

      $insertNomCursBD = '';
      if (intval($codiCurs)!=0)
         $insertNomCursBD = "Curs de ".$codiCurs." hores";
      else
         $insertNomCursBD = $nomCursBD;

      // Serialitza dobles enviaments de la mateixa reserva de sessió.
      // Els efectes laterals (correus/PDF) només s'executen quan la fila neix ara.
      PostalAddressValidation::assertSchema($connexio->connexio, 'regal');
      require_once PrismaWebLayout::path('inc/GiftBillingScopeReader.php');
      $reservationCreated = false;
      $lockName = 'uc017_gift_' . $codiRegalBD;
      $stmtLock = $connexio->prepare("SELECT GET_LOCK(?, 5)");
      $stmtLock->bind_param("s", $lockName);
      $stmtLock->execute();
      $stmtLock->bind_result($lockAcquired);
      $stmtLock->fetch();
      $connexio->closeStmt();
      if ((int) $lockAcquired !== 1) {
         throw new RuntimeException('GIFT_RESERVATION_LOCK_TIMEOUT');
      }

      try {
         $stmtExisting = $connexio->prepare(
            "SELECT ID, NIFC, TIPUS_DOCUMENT_COMPRADOR, PAIS_EMISSOR_DOCUMENT_COMPRADOR, MAILC, CCURS, IMPORT, CPC, POBLEC, PAIS_DOMICILI, PROVINCIAC FROM regal WHERE CODI=? LIMIT 1"
         );
         $stmtExisting->bind_param("s", $codiRegalBD);
         $stmtExisting->execute();
         $stmtExisting->store_result();

         if ($stmtExisting->num_rows() > 0) {
            $stmtExisting->bind_result(
               $existingGiftId,
               $existingNif,
               $existingDocumentType,
               $existingDocumentIssuer,
               $existingMail,
               $existingCourse,
               $existingAmount, $existingCp, $existingCity, $existingCountry, $existingProvince
            );
            $stmtExisting->fetch();
            $connexio->closeStmt();

            $sameReservation = strtoupper(trim((string) $existingNif)) === strtoupper(trim((string) $dniBD))
               && $existingDocumentType === $buyerType
               && $existingDocumentIssuer === $buyerIssuer
               && strtolower(trim((string) $existingMail)) === strtolower(trim((string) $emailBD))
               && strtoupper(trim((string) $existingCourse)) === strtoupper(trim((string) $codiCursH))
               && number_format((float) $existingAmount, 2, '.', '')
                  === number_format((float) $preuRealBD, 2, '.', '');

            if ($existingCountry !== null) {
               $sameReservation = $sameReservation && $existingCountry === $countryBD && $existingCp === $cpBD && $existingCity === $pobleBD;
            } else {
               $sameReservation = $sameReservation && ($countryBD === null || $countryBD === 'ES') && $existingCp === $cpBD && $existingCity === $pobleBD;
            }
            // Exact replay: never enrich an existing historical row or replace its address.
            if ($existingProvince !== null) {
               $sameReservation = $sameReservation && $giftProvince !== null
                   && $existingProvince === GiftBillingScopeReader::buyerProvince((string)$countryBD, $giftProvince);
            }
            if (!$sameReservation) {
               throw new RuntimeException('GIFT_CODE_ALREADY_BOUND_TO_DIFFERENT_RESERVATION');
            }

            $idInserit = (int) $existingGiftId;
         }
         else {
            $connexio->closeStmt();

            if ($countryBD === null) throw new InvalidArgumentException('ADDRESS_COUNTRY_REQUIRED');
            // No untyped new reservations, including stale legacy browsers.
            if ($giftDocument === null) {
               throw new InvalidArgumentException('UC087_DOCUMENT_FIELDS_REQUIRED', 422);
            }
            // Validate card layout only for a new reservation.
            GiftCardPdfGenerator::textLayout((string) $destiBD, (string) $dedicatoriaBD, (string) $origenBD, (string) $insertNomCursBD);
            $buyerProvince = GiftBillingScopeReader::buyerProvince($countryBD, $giftProvince);
            // WEB decides documentary eligibility only; PAY/SIF validate the fiscal recipient.
            $freshDocumentEligible = GiftBillingScopeReader::supportsDirectBuyerDocument($giftDocument);
            $insertBD = "INSERT INTO regal (NOMC, NIFC, TIPUS_DOCUMENT_COMPRADOR, PAIS_EMISSOR_DOCUMENT_COMPRADOR, TELC, MAILC, CPC, ADRECAC,
                         POBLEC, DATA, CCURS, NOM_CURS, IMPORT, DESTI, DEDICATORIA,
                         ORIGEN, CODI, ESTIL, OBSERVACIONS, PAIS_DOMICILI, PROVINCIAC)
                         VALUES (?,?,?,?,?,?,?,?,?,CURRENT_DATE,?,?,?,?,?,?,?,?,?,?,?)";
            $stmtIns=$connexio->prepare($insertBD);
            if (!$stmtIns) {
               throw new RuntimeException('GIFT_RESERVATION_INSERT_FAILED');
            }
            try {
               if (!$stmtIns->bind_param(
                  "ssssdssssssdssssdsss",
                  $nomCognoms,
                  $dniBD,
                  $buyerType,
                  $buyerIssuer,
                  $telfBD,
                  $emailBD,
                  $cpBD,
                  $adrecaBD,
                  $pobleBD,
                  $codiCursH,
                  $insertNomCursBD,
                  $preuRealBD,
                  $destiBD,
                  $dedicatoriaBD,
                  $origenBD,
                  $codiRegalBD,
                  $estilBD,
                  $observacionsBD, $countryBD, $buyerProvince
               )) { throw new RuntimeException('GIFT_RESERVATION_INSERT_FAILED'); }
               // INSERT does not return a result set; fetching here fails after the row is saved.
               if (!$stmtIns->execute() || (int) $stmtIns->affected_rows !== 1) {
                  throw new RuntimeException('GIFT_RESERVATION_INSERT_FAILED');
               }
               $idInserit = $connexio->lastInsertId();
            } finally {
               $connexio->closeStmt();
            }

            if ((int) $idInserit <= 0) {
               throw new RuntimeException('GIFT_RESERVATION_INSERT_FAILED');
            }
            $reservationCreated = true;
            // Foreign/ambiguous documents use recovered OTP and fiscal confirmation in PAY.
            // A fresh ticket is not fiscal authorization.
            $this->freshGiftReservationId = $freshDocumentEligible ? (int) $idInserit : null;
         }
      }
      finally {
         $stmtUnlock = $connexio->prepare("SELECT RELEASE_LOCK(?)");
         $stmtUnlock->bind_param("s", $lockName);
         $stmtUnlock->execute();
         $connexio->closeStmt();
      }

      $giftCutoverEnabled = filter_var(
         getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0',
         FILTER_VALIDATE_BOOLEAN
      );
      $giftReservationNotificationClient = null;
      $giftReservationNotifications = [];

      $paymentReference = $giftCutoverEnabled
         ? 'REGAL-' . (int) $idInserit
         : $codiRegalBD;
      $htmlPaymentReference = htmlspecialchars(
         $paymentReference,
         ENT_QUOTES | ENT_SUBSTITUTE,
         'UTF-8'
      );

      // Reconstruct the short notice from the saved order, not the current POST.
      $noticeId = (int) $idInserit;
      $stmtNotice = $connexio->prepare(
         "SELECT NOMC, MAILC, NOM_CURS, IMPORT, DATA, DESTI, DEDICATORIA, ORIGEN, ESTIL, OBSERVACIONS, CODI, CCURS
          FROM regal WHERE ID=?"
      );
      $stmtNotice->bind_param("i", $noticeId);
      $stmtNotice->execute();
      $stmtNotice->store_result();
      if ((int) $stmtNotice->num_rows() !== 1) {
         $connexio->closeStmt();
         throw new RuntimeException('GIFT_RESERVATION_NOTICE_SNAPSHOT_MISSING');
      }
      $stmtNotice->bind_result(
         $noticeName, $noticeEmail, $noticeCourse, $noticeAmount, $noticeDate,
         $noticeDestination, $noticeDedication, $noticeOrigin, $noticeStyle, $noticeComments, $noticeGiftCode, $noticeCourseCode
      );
      $noticeFound = $stmtNotice->fetch();
      $connexio->closeStmt();
      if ($noticeFound !== true) {
         throw new RuntimeException('GIFT_RESERVATION_NOTICE_SNAPSHOT_MISSING');
      }
      // Prepare the original commercial PDF at reservation, never at the paid callback.
      // No bytes or code are returned to the browser. The SIF intent will pin the proof.
      if ($giftCutoverEnabled && getenv('SIF_GIFT_WEB_CARD_ENABLED') === '1') {
         try {
            if (!class_exists(\Prisma\Sif\Service\WebGiftCardReservationCustody::class, false)) {
               require_once __DIR__ . '/WebGiftCardReservationCustody.php';
            }
            $publicRoot = basename(__DIR__) === 'app'
               ? dirname(__DIR__) . '/public' : dirname(__DIR__, 2) . '/public';
            $custody = new \Prisma\Sif\Service\WebGiftCardReservationCustody($publicRoot);
            $card = \Prisma\Sif\Service\WebGiftCardReservationCustody::fields([
               'CCURS' => $noticeCourseCode, 'NOM_CURS' => $noticeCourse, 'ESTIL' => $noticeStyle,
               'DESTI' => $noticeDestination, 'DEDICATORIA' => $noticeDedication,
               'ORIGEN' => $noticeOrigin, 'CODI' => $noticeGiftCode,
            ]);
            $prepared = $custody->prepare($noticeId, $card, static fn(array $f): string =>
               GiftCardPdfGenerator::renderPdf($f['course_code'], $f['course_title'], $f['style'],
                  $f['recipient'], $f['dedication'], $f['sender'], $f['code'], PrismaPayUrls::webBase()),
               $reservationCreated);
            if ($prepared === null) throw new RuntimeException('GIFT_WEB_CARD_RECONCILIATION_REQUIRED');
            unset($prepared, $card);
         } catch (Throwable $e) {
            // Reservation already exists. Keep the preview session available for an
            // identical retry; never instruct the buyer to create another gift.
            throw new RuntimeException('GIFT_WEB_CARD_PREPARATION_UNAVAILABLE', 503, $e);
         }
      }
      $noticeEscape = static function($value): string {
         return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      };
      // Restore the original internal short-notice subject (owner decision 2026-12-07).
      $noticeSubject = 'Curs regal: ' . trim(str_replace(["\r", "\n"], ' ', (string) $noticeGiftCode));
      $previousNoticeSubject = 'Curs regal: REGAL-' . $noticeId;
      $noticeCommon = '<p><strong>Referència:</strong> REGAL-' . $noticeId . '</p>'
         . '<p><strong>Curs:</strong> ' . $noticeEscape($noticeCourse) . '</p>'
         . '<p><strong>Preu:</strong> ' . number_format((float) $noticeAmount, 2, ',', '.') . ' euros</p>'
         . '<p><strong>Data:</strong> ' . $noticeEscape($noticeDate) . '</p>'
         . '<p><strong>Estil:</strong> ' . $noticeEscape($noticeStyle) . '</p>';
      $noticeStatus = '<p>La comanda no acredita el cobrament. Consulta el seu estat al sistema de gestió.</p>';
      $missatgeCurtGestio = '<p><strong>Nom:</strong> ' . $noticeEscape($noticeName) . '</p>'
         . '<p><strong>Email:</strong> ' . $noticeEscape($noticeEmail) . '</p>'
         . $noticeCommon
         . '<p><strong>Per a qui:</strong> ' . $noticeEscape($noticeDestination) . '</p>'
         . (trim((string) $noticeDedication) !== ''
            ? '<p><strong>Dedicatòria:</strong> ' . $noticeEscape($noticeDedication) . '</p>'
            : '<p><strong>Dedicatòria escrita a mà</strong></p>')
         . '<p><strong>De qui:</strong> ' . $noticeEscape($noticeOrigin) . '</p>'
         . (trim((string) $noticeComments) !== ''
            ? '<p><strong>Comentaris:</strong> ' . $noticeEscape($noticeComments) . '</p>' : '')
         . $noticeStatus;
      // The technical mailbox needs order metadata, not buyer or recipient personalisation.
      $missatgeCurtWebmaster = $noticeCommon . $noticeStatus;

      // Preserve the established two/three-message main bundle renders.
      // Only a new four-message bundle uses the restored short notices.
      $subjectInternal = 'Comanda de regal · REGAL-' . $noticeId;
      $legacyWebmaster = '<p>Comanda de regal registrada.</p>'
         . '<p><strong>Referència:</strong> REGAL-' . $noticeId . '</p>'
         . '<p><strong>Data:</strong> ' . $noticeEscape($noticeDate) . '</p>'
         . '<p><strong>Curs o val regal:</strong> ' . $noticeEscape($noticeCourse) . '</p>'
         . '<p><strong>Import:</strong> ' . number_format((float) $noticeAmount, 2, ',', '.') . ' €</p>'
         . $noticeStatus;
      $legacyGestio = $legacyWebmaster
         . '<p><strong>Comprador:</strong> ' . $noticeEscape($noticeName) . '</p>'
         . '<p><strong>Correu:</strong> ' . $noticeEscape($noticeEmail) . '</p>'
         . '<p><strong>Per a:</strong> ' . $noticeEscape($noticeDestination) . '</p>'
         . '<p><strong>De part de:</strong> ' . $noticeEscape($noticeOrigin) . '</p>'
         . '<p><strong>Estil:</strong> ' . $noticeEscape($noticeStyle) . '</p>'
         . '<p><strong>Dedicatòria:</strong> ' . $noticeEscape($noticeDedication) . '</p>'
         . '<p><strong>Comentaris:</strong> ' . $noticeEscape($noticeComments) . '</p>';

      // Same SMTP transport, corporate signature and DEV isolation as CURS/PACK.
      $templates = new Template();
      $connexio->desconectarBD();

       /* ######################## ENVIAR MSG CONFIRMACIÓ ######################## */

      $nomFromHead = 'PrisMa Gestio';
    	$correuFromHead = 'gestio@prisma.cat';
    	$nomReplyHead = 'PrisMa Gestio';
    	$correuReplyHead = 'gestio@prisma.cat';
    	$nomTo = $nomCognoms;
    	$correuTo = $emailBD;
      // $correuTo = 'meriem.prisma.cat@gmail.com';

      if ( intval($codiCurs) != 0 )
         $subject = "Regala un curs de ".$codiCurs." hores. Comanda realitzada";
      else
         $subject = "Regala el curs ".$nomCursBD.". Comanda realitzada";

      $preuRealBD = $preuBD;
      if ($percentatgeBD>0) {
         $preuRealBD = $preuBD - ($preuBD*$percentatgeBD/100);
      }

      $msg = $templates->getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar2(false);
      if ($giftCutoverEnabled) {
         // The shared template still defaults to the CURS/NIF concept.
         // REGAL uses the public order reference only, never DNI or redemption code.
         $legacyConcept = '[CODI]+ el número del teu NIF/NIE/Passaport';
         if (substr_count($msg, $legacyConcept) !== 1) {
            throw new RuntimeException('GIFT_TRANSFER_CONCEPT_TEMPLATE_INVALID');
         }
         $msg = str_replace($legacyConcept, '[CODI]', $msg);
         $msg = '<p>Si ja has fet un pagament o tens una operació pendent de confirmar, no en facis un altre; contacta amb PrisMa.</p>' . $msg;
      }
   	$names_template = array("[URL_PAGAMENT]", "[TITOL]", "[CODI]", "[TYPE]");
   	$names_function   = array($urlIdPag, $htmlNomCursBD, $htmlPaymentReference, "regal");
   	$textManeresPagar = strtr($msg, array_combine($names_template, $names_function));

      $msg = $templates->getTemplate_Inscripcions_EnviamentRegal($codiCurs, $percentatgeBD, $giftCutoverEnabled);
      $names_template = array("[NOM_ALUMNE]", "[CODI_CURS]", "[TITOL]",
         "[PAY_ORIG]", "[PAY]",
         "[TEXT_ALERT_CONF_INSCR]", "[TEXT_MANERES_PAGAR]");
      $names_function   = array($htmlNomBD, $codiCurs, $htmlNomCursBD, $preuBD, $preuRealBD,
         $textAlertaConfirmacioInscripcio, $textManeresPagar);
      $missatge = strtr($msg, array_combine($names_template, $names_function));

      // Same original confirmation template, without payment capabilities
      // in the internal copy. Use the actual persisted amount and identity.
      $internalPayment = '<p>La comanda està pendent de confirmació del cobrament. '
         . 'Consulta el seu estat al sistema de gestió.</p>';
      $missatgeGestio = strtr(
         $templates->getTemplate_Inscripcions_EnviamentRegal(0, 0, true),
         [
            '[NOM_ALUMNE]' => $noticeEscape($noticeName),
            '[CODI_CURS]' => '',
            '[TITOL]' => $noticeEscape($noticeCourse),
            '[PAY_ORIG]' => '',
            '[PAY]' => number_format((float) $noticeAmount, 2, ',', '.'),
            '[TEXT_ALERT_CONF_INSCR]' => '',
            '[TEXT_MANERES_PAGAR]' => $internalPayment,
         ]
      );
      $missatgeGestio .= '<p><strong>Referència:</strong> REGAL-' . $noticeId . '</p>'
         . '<p><strong>Correu del comprador:</strong> ' . $noticeEscape($noticeEmail) . '</p>';
      if ($giftCutoverEnabled) {
         require_once PrismaWebLayout::path('inc/SifGiftReservationNotificationClient.php');
         $giftReservationNotificationClient = new SifGiftReservationNotificationClient();
         $reservationBundle = $giftReservationNotificationClient->enqueue(
            (int) $idInserit,
            $reservationCreated,
            [
               'GIFT_RESERVATION_INTERNAL_CONFIRMATION' => hash('sha256', $subject . "\0" . $missatgeGestio),
               'GIFT_RESERVATION_INTERNAL_GESTIO_SHORT' => hash('sha256', $noticeSubject . "\0" . $missatgeCurtGestio),
               'GIFT_RESERVATION_WEBMASTER_CONFIRMATION' => hash('sha256', $noticeSubject . "\0" . $missatgeCurtWebmaster),
               'GIFT_RESERVATION_INTERNAL_GESTIO_SHORT_PREVIOUS_SUBJECT' => hash('sha256', $previousNoticeSubject . "\0" . $missatgeCurtGestio),
               'GIFT_RESERVATION_WEBMASTER_CONFIRMATION_PREVIOUS_SUBJECT' => hash('sha256', $previousNoticeSubject . "\0" . $missatgeCurtWebmaster),
            ]
         );
         foreach ((array) ($reservationBundle['notifications'] ?? []) as $notification) {
            if (!is_array($notification)) {
               continue;
            }
            $messageCode = trim((string) ($notification['message_code'] ?? ''));
            $uuidNotification = trim((string) ($notification['uuid_notification'] ?? ''));
            if ($messageCode !== '' && $uuidNotification !== '') {
               $giftReservationNotifications[$messageCode] = $uuidNotification;
            }
         }
         if (!is_bool($reservationBundle['webmaster_required'] ?? null)
             || !is_bool($reservationBundle['gestio_short_required'] ?? null)) {
            throw new RuntimeException('GIFT_RESERVATION_NOTIFICATION_VERSION_MISMATCH');
         }
         // The SIF selects the exact immutable render for each previously queued short notice.
         $governedShortSubjects = [];
         if ($reservationBundle['gestio_short_required']) {
            foreach (['GIFT_RESERVATION_INTERNAL_GESTIO_SHORT', 'GIFT_RESERVATION_WEBMASTER_CONFIRMATION'] as $shortMessageCode) {
               $previousSubject = $reservationBundle['previous_short_subjects'][$shortMessageCode] ?? null;
               if (!is_bool($previousSubject)) {
                  throw new RuntimeException('GIFT_RESERVATION_NOTIFICATION_VERSION_MISMATCH');
               }
               $governedShortSubjects[$shortMessageCode] = $previousSubject ? $previousNoticeSubject : $noticeSubject;
            }
         }
         $requiredMessageCodes = [
            'GIFT_RESERVATION_BUYER_CONFIRMATION',
            'GIFT_RESERVATION_INTERNAL_CONFIRMATION',
         ];
         if ($reservationBundle['webmaster_required']) {
            $requiredMessageCodes[] = 'GIFT_RESERVATION_WEBMASTER_CONFIRMATION';
         }
         if ($reservationBundle['gestio_short_required']) {
            if (!$reservationBundle['webmaster_required']) {
               throw new RuntimeException('INCOMPLETE_GIFT_RESERVATION_NOTIFICATION_BUNDLE');
            }
            $requiredMessageCodes[] = 'GIFT_RESERVATION_INTERNAL_GESTIO_SHORT';
         }
         foreach ($requiredMessageCodes as $requiredMessageCode) {
            if (!isset($giftReservationNotifications[$requiredMessageCode])) {
               throw new RuntimeException(
                  'INCOMPLETE_GIFT_RESERVATION_NOTIFICATION_BUNDLE'
               );
            }
         }
      }

      if ($giftCutoverEnabled) {
         if (getenv('SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED') === '1'
             && getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'
             && in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)) {
            $missatge .= '<p>Per recuperar el pagament, sol·licita el codi temporal al correu autoritzat de la compra.</p>';
         }
         if (!$giftReservationNotificationClient instanceof SifGiftReservationNotificationClient) {
            throw new RuntimeException('GIFT_RESERVATION_NOTIFICATION_CLIENT_NOT_READY');
         }

         $reservationMailIssues = [];
         $sendGovernedReservationMail = static function(
            string $messageCode,
            string $recipient,
            callable $factory
         ) use (
            $giftReservationNotificationClient,
            $giftReservationNotifications,
            &$reservationMailIssues
         ): void {
            $uuidNotification = $giftReservationNotifications[$messageCode] ?? null;
            if (!is_string($uuidNotification) || trim($uuidNotification) === '') {
               $reservationMailIssues[] = $messageCode . ':MISSING_NOTIFICATION';
               return;
            }

            $claim = $giftReservationNotificationClient->claim($uuidNotification, $messageCode, $recipient);
            if (($claim['should_send'] ?? false) !== true) {
               if (strtoupper((string) ($claim['status'] ?? '')) !== 'SENT') {
                  $reservationMailIssues[] = $messageCode . ':'
                     . (string) ($claim['reason'] ?? 'NOT_SENDABLE');
               }
               return;
            }

            $uuidAttempt = trim((string) ($claim['uuid_delivery_attempt'] ?? ''));
            if ($uuidAttempt === '') {
               $reservationMailIssues[] = $messageCode . ':MISSING_ATTEMPT';
               return;
            }

            try {
               $mailer = $factory($recipient);
               $accepted = $mailer instanceof MailSMTPComvive && $mailer->enviat();
               $giftReservationNotificationClient->complete(
                  $uuidNotification,
                  $uuidAttempt,
                  $accepted
               );
               if (!$accepted) {
                  $reservationMailIssues[] = $messageCode . ':SMTP_SEND_FAILED';
               }
            }
            catch (Throwable $mailException) {
               // El claim queda SENDING i exigeix reconciliació manual.
               $reservationMailIssues[] = $messageCode . ':AMBIGUOUS_SENDING';
            }
         };

         $sendGovernedReservationMail(
            'GIFT_RESERVATION_BUYER_CONFIRMATION',
            $emailBD,
            static function(string $recipient) use (
               $username, $password, $nomFromHead, $correuFromHead,
               $nomReplyHead, $correuReplyHead, $nomCognoms,
               $subject, $missatge
            ) {
               return new MailSMTPComvive(
                  $username, $password, $nomFromHead, $correuFromHead,
                  $nomReplyHead, $correuReplyHead, $nomCognoms, $recipient,
                  $subject, $missatge
               );
            }
         );

         $confirmationInternalSubject = $reservationBundle['gestio_short_required'] ? $subject : $subjectInternal;
         $confirmationInternalBody = $reservationBundle['gestio_short_required'] ? $missatgeGestio : $legacyGestio;
         $sendGovernedReservationMail(
            'GIFT_RESERVATION_INTERNAL_CONFIRMATION',
            'gestio@prisma.cat',
            static function(string $recipient) use (
               $username, $password, $nomFromHead, $correuFromHead,
               $nomReplyHead, $correuReplyHead, $confirmationInternalSubject, $confirmationInternalBody
            ) {
               return new MailSMTPComvive(
                  $username, $password, $nomFromHead, $correuFromHead,
                  $nomReplyHead, $correuReplyHead, 'PrisMa Gestio',
                  $recipient, $confirmationInternalSubject, $confirmationInternalBody
               );
            }
         );

         // Recover both original short notices as distinct governed messages.
         foreach ([
            ['GIFT_RESERVATION_INTERNAL_GESTIO_SHORT', 'gestio@prisma.cat', 'PrisMa Gestio', $governedShortSubjects['GIFT_RESERVATION_INTERNAL_GESTIO_SHORT'] ?? $noticeSubject, $missatgeCurtGestio],
            ['GIFT_RESERVATION_WEBMASTER_CONFIRMATION', 'webmaster@formacio.prisma.cat', 'PrisMa Webmaster',
               $reservationBundle['gestio_short_required'] ? $governedShortSubjects['GIFT_RESERVATION_WEBMASTER_CONFIRMATION'] : $subjectInternal,
               $reservationBundle['gestio_short_required'] ? $missatgeCurtWebmaster : $legacyWebmaster],
         ] as [$shortCode, $shortRecipient, $shortName, $shortSubject, $shortBody]) {
            if (!isset($giftReservationNotifications[$shortCode])) {
               continue; // Historical bundle: no automatic backfill.
            }
            $sendGovernedReservationMail(
               $shortCode,
               $shortRecipient,
               static function(string $recipient) use (
                  $username, $password, $nomFromHead, $correuFromHead,
                  $nomReplyHead, $correuReplyHead, $shortName, $shortSubject, $shortBody
               ) {
                  return new MailSMTPComvive(
                     $username, $password, $nomFromHead, $correuFromHead,
                     $nomReplyHead, $correuReplyHead, $shortName,
                     $recipient, $shortSubject, $shortBody
                  );
               }
            );
         }

         if ($reservationMailIssues !== []) {
            throw new RuntimeException(
               'GIFT_RESERVATION_NOTIFICATIONS_REQUIRE_RECONCILIATION'
            );
         }
      }
      elseif ($reservationCreated) {
         $mailAlumne = new MailSMTPComvive($username, $password, $nomFromHead, $correuFromHead,
            $nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
            $subject, $missatge);

         // Legacy keeps the original four messages but uses the same
         // transport and redacted internal bodies as the governed circuit.
         foreach ([
            ['gestio@prisma.cat', 'PrisMa Gestio', $noticeSubject, $missatgeCurtGestio],
            ['webmaster@formacio.prisma.cat', 'PrisMa Webmaster', $noticeSubject, $missatgeCurtWebmaster],
            ['gestio@prisma.cat', 'PrisMa Gestio', $subject, $missatgeGestio],
         ] as [$internalRecipient, $internalName, $internalSubject, $internalBody]) {
            new MailSMTPComvive(
               $username, $password, $nomFromHead, $correuFromHead,
               $nomReplyHead, $correuReplyHead, $internalName, $internalRecipient,
               $internalSubject, $internalBody
            );
         }
      }

      /* ######################## CREAR TARGETES REGAL ######################## */

      // Compatibilitat llegat: el PDF públic només es pre-genera mentre
      // UC-017 encara NO ha fet el tall SIF. En el camí final el document
      // bescanviable s'ha de generar/servir després del cobrament confirmat.
      if (!$giftCutoverEnabled && $reservationCreated) {
         $pdf_digital = GiftCardPdfGenerator::renderPdf(
            (string) $codiCurs, (string) $nomCursBD, (string) $estilRegal,
            (string) $destiBD, (string) $dedicatoriaBD, (string) $origenBD,
            (string) $codiRegalBD, PrismaPayUrls::webBase()
         );
         $filename_digital = PrismaWebLayout::path('targetes-regal/' . $codiRegal . '_targeta_regal_versio_digital.pdf');
         file_put_contents($filename_digital, $pdf_digital);
      }

      require_once PrismaWebLayout::path('GiftLegacyLinkToken.php');
      $hashIdInserit = GiftLegacyLinkToken::issue(
         (string) $idInserit,
         (string) $keyEncr,
         'confirmation', (string)$giftDatabase
      );

      // No ticket for an existing reservation or an unsupported direct buyer document.
      if ($reservationCreated && $this->freshGiftReservationId === (int)$idInserit) {
         try {
            require_once PrismaWebLayout::path('inc/FreshConfirmationTicket.php');
            $handoff = FreshConfirmationTicket::issue(
               'REGAL', (int)$idInserit, (int)$idInserit, (string)$hashIdInserit
            );
            if (is_string($handoff)) {
               header('X-Prisma-Fresh-Confirmation-Ticket: ' . $handoff);
            }
         } catch (Throwable $ignored) {
            error_log('FRESH_CONFIRMATION_GIFT_ISSUE_UNAVAILABLE');
         }
      }
      echo $hashIdInserit;
   }

   /*
   * @brief Mostra una classe segons el tamany de $nomCurs
   * @return Mostra una classe segons el tamany de $nomCurs
   */
   private function __mostrarClaseTamanyNomCurs($nomCurs) {
      return GiftCardPdfGenerator::courseTitleSizeClass((string) $nomCurs);
   }

   /*
   * @brief Mostra un modal de càrrega "buscant"
   * @return Retorna un modal de càrrega "buscant"
   */
   private function __modalCercantCursos() {
      $mostrar = "<div class='modal carrega' id='modalCercantCursos' tabindex='-1' role='dialog'
      aria-labelledby='modalCercantCursos' style='display: none' aria-modal='true'>
         <div class='modal-dialog modal-dialog-centered' role='document'>
            <div class='modal-content w-100 border-0'>
               <div class='modal-body'>
                  <div class='loading-wrapper'>
                     <div class='loading-text'>Cercant cursos...</div>
                     <div class='loading-content'></div>
                  </div>
               </div>
            </div>
         </div>
    	</div>";

   	return $mostrar;
   }

   /*
   * @brief Mostra un modal de càrrega "Espera un moment"
   * @return Retorna un modal de càrrega "Espera un moment"
   */
   private function __modalLoading() {
      $mostrar = "<div class='modal carrega' id='modalLoading' tabindex='-1' role='dialog'
      aria-labelledby='modalLoading' style='display: none' aria-modal='true'>
         <div class='modal-dialog modal-dialog-centered' role='document'>
            <div class='modal-content w-100 border-0'>
               <div class='modal-body'>
                  <div class='loading-wrapper'>
                     <div class='loading-text'>Espera un moment...</div>
                     <div class='loading-content'></div>
                  </div>
               </div>
            </div>
         </div>
    	</div>";

   	return $mostrar;
   }

   /*
   * @brief Mostra un modal d'avis
   * @return Retorna un modal d'avis
   */
   private function __modalCorreuValid() {
      $mostrar = "<div class='modal fade in' id='modalCorreuValid' tabindex='-1' role='dialog' aria-labelledby='modalCorreuValidTitle' aria-hidden='true'>
   		<div class='modal-dialog modal-dialog-centered modal-notify modal-warning' role='document'>
   			<div class='modal-content border-0'>
   				<div class='modal-header bg-warning justify-content-center'>
   					<p class='modal-title modal-title-warning font-weight-bold m-0' id='modalCorreuValidTitle'>Avís</p>
   					<button role='button' class='close' data-dismiss='modal' aria-label='Close'><span aria-hidden='true' class='text-white'>×</span></button>
   				</div>
   				<div class='modal-body text-center' id='modalCorreuValidBody'></div>
   				<div class='modal-footer justify-content-center text-center border-0 pt-0 mb-2'>
   					<button role='button' data-dismiss='modal' class='btn btn-warning border-0 border-radius-2 text-center font-weight-bold 500 m-0 mr-3'>D'acord</button>
   				</div>
   			</div>
   		</div>
   	</div>";

   	return $mostrar;
   }

   /*
   * @brief Mostra un modal d'error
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
}

?>
