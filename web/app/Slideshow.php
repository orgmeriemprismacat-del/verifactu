<?php
require_once __DIR__ . '/PrismaWebLayout.php';

/**
   * @class Slideshow
   * @brief Conté tota la informació relacionada amb un Slideshow.
*/
class Slideshow {

   private $nElements; /**< Int El numero d'elements del llistat de sliders */
   private $llista = []; /**< Text El llistat de sliders del slideshow */

   /*********************************** FUNCIONS CONSTRUCTORS ***********************************/
   /**
   * @brief Constructor de la classe.
   * @return S'ha creat el slideshow
   */
   public function __construct() {
      require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
      $connexio = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio->connectarBD();
      /* Es busca els ids del sliders que estan actius ordenats per ORDRE */
      $cns="SELECT ID, ORDRE FROM slider WHERE DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR CURRENT_TIMESTAMP<=DATAF) ORDER BY ORDRE";
      $stmt=$connexio->prepare($cns);
      $stmt->execute();
      $stmt->bind_result($id_slider, $ordre);
      // Copy the ordered IDs before creating Slider objects (independent DB reads).
      $rows = [];
      while ($stmt->fetch()) {
         $rows[] = [$id_slider, $ordre];
      }
      $connexio->closeStmt();
      $connexio->desconectarBD();

      require_once PrismaWebLayout::path('Slider.php');
      foreach (self::orderIds($rows) as $id) {
         $this->llista[] = new Slider($id);
      }
      $this->nElements = count($this->llista);
   }

   /** Preserve database order between groups; shuffle only equal ORDRE values. */
   private static function orderIds(array $rows): array {
      $ids = [];
      $group = [];
      $previous = null;
      foreach ($rows as [$id, $order]) {
         if ($group !== [] && $order !== $previous) {
            shuffle($group);
            array_push($ids, ...$group);
            $group = [];
         }
         $group[] = $id;
         $previous = $order;
      }
      if ($group !== []) {
         shuffle($group);
         array_push($ids, ...$group);
      }
      return $ids;
   }

   /*********************************** FUNCIONS CONSULTAR ATRIBUTS ***********************************/

   /**
   * @brief Mostres el slideshow
   */
   public function mostrarSlideShow() {
      if ($this->nElements === 0) return '';
      // A broken image record must not suppress all valid campaigns. Render first
      // so active slide and indicators correspond exactly to the visible slides.
      $slides = [];
      foreach ($this->llista as $slider) {
         try { $slides[] = $slider->obtenirSlider(count($slides)); }
         catch (Exception $e) {
            if (!in_array($e->getCode(), [1202, 1019], true)) throw $e;
            error_log('WEB_SLIDER_IMAGE_UNAVAILABLE code=' . $e->getCode());
         }
      }
      $visible = count($slides);
      if ($visible === 0) return '';
      // $mostrar ="<div id='carouselHome' class='carousel slide'  data-interval='false'>";
      $mostrar ="<div id='carouselHome' class='carousel slide' data-ride='carousel'>";
      /*$mostrar .= "<div class='band20years type2 position-absolute'>
         <span>20 ANYS!</span>
      </div>";*/
      $mostrar.="<ol class='carousel-indicators'>";
      for ($i=0; $i<$visible; $i++) {
         $mostrar .= "<li data-target='#carouselHome' data-slide-to='".$i."' class='ml-1 mr-1";
         if ($i==0) $mostrar.= " active";
         $mostrar.="'></li>";
      }
      $mostrar.="</ol><div class='carousel-inner' role='listbox' aria-label=\"Informació d'interès\">";
      $mostrar .= implode('', $slides);
      $mostrar.="</div>";
      $mostrar.="<a class='carousel-control-prev' href='#carouselHome' role='button' data-slide='prev'>";
      $mostrar.="<i class='carousel-control-prev-icon fa fa-angle-left' aria-hidden='true'></i>";
      $mostrar.="<span class='sr-only'>Previous</span></a>";
      $mostrar.="<a class='carousel-control-next' href='#carouselHome' role='button' data-slide='next'>";
      $mostrar.="<i class='carousel-control-next-icon fa fa-angle-right' aria-hidden='true'></i>";
      $mostrar.="<span class='sr-only'>Next</span></a>";
      $mostrar.="</div>";
      return $mostrar;
   }
}
?>
