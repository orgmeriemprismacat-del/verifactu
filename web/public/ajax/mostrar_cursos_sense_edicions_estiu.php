<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');


// The WEB DB adapter reads environment configuration.
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('Curs.php');
include PrismaWebLayout::path('Pack.php');
include PrismaWebLayout::path('LlistatCursos.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

try {
   $filtres = json_decode($_GET['filtres']);
   $dispositiu = $_GET['dispositiu'];
   $packs = $_GET['packs'];
   $cdd = $_GET['cdd'];
   $mixtos = $_GET['mixtos'];
   $subvencio = $_GET['subvencio'];
   $nousCursos = $_GET['nousCursos'];
   $inicPagina=0;
   $elementsPerPagina=2000;

   include PrismaWebLayout::path('inc/buscantCursosDisponiblesSenseEdicionsEstiu.php');

   $random = $objOrd[3];

   $elementsTotals = count($llistatCursos) + count($llistatCursosPacks);

   $pagination =  "";
   if ($elementsTotals<=0)
      $pagination = "<div class='text-center w-100 pt-4'>No s'han trobat resultats amb els filtres marcats.</div>";
   // else
   //    $pagination .= "<div class='text-center w-100 pt-4'>Incloure cursos que només s'ofereixen a l'estiu.</div>";

   $objLlistatCursos = new LlistatCursos($llistatCursos);
   $objLlistatCursosPacks = new LlistatCursos($llistatCursosPacks);
	$list .= "<div class='sticky-body'><div class='theiaStickySidebar w-100'><div class='row'>";
   if ( $random == "1" ) {
      //s'ha triat l'opció mostra aleatoriament
      $objLlistatCursos->ordenaAleatoriament($dispositiu);
      $objLlistatCursosPacks->ordenaAleatoriament($dispositiu);
   }
   else if ($ordre=="ANY,MES ASC") {
      $objLlistatCursos->ordenaMesVisitats($dispositiu);
      $objLlistatCursosPacks->ordenaMesVisitats($dispositiu);
    }
   else if ($ordre=="TITOL ASC") {
      $objLlistatCursos->ordenaAlfabeticamentASC($dispositiu);
      $objLlistatCursosPacks->ordenaAlfabeticamentASC($dispositiu);
    }
   else if ($ordre=="TITOL DESC") {
      $objLlistatCursos->ordenaAlfabeticamentDESC($dispositiu);
      $objLlistatCursosPacks->ordenaAlfabeticamentDESC($dispositiu);
    }
   $list.= $objLlistatCursos->mostrarLlistatCursosFiltres($inicPagina,$elementsPerPagina, "h2");
   $list.= $objLlistatCursosPacks->mostrarLlistatCursosFiltres($inicPagina,$elementsPerPagina, "h2");
   $list.=$pagination;

   $list.= "</div></div></div>";

	echo $list;
}
catch(Exception $e) {
   if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}
?>
