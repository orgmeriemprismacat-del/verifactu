<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');


include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Text.php');

$cp = $_GET['cp'] ?? null;
if (!is_string($cp) || preg_match('/\A[0-9]{5}\z/D', $cp) !== 1) { http_response_code(422); return; }

try {
	$connexio = new ConnexioBBDDSTMT('READ_ONLY');
	$connexio->connectarBD();

	$mostrar = '';

	$stmt = $connexio->prepare("SELECT POBLE FROM poblacions WHERE CP=? ORDER BY POBLE");
	$stmt->bind_param("s", $cp);
	$stmt->execute();
	$stmt->bind_result($poble);
	while ($stmt->fetch()) {
		$textPoble = new Text($poble);
		$textPoble->obtenirNomCurt();
		$idPoble = $textPoble->obtenirText();
		$mostrar .= "<li class='border-bottom m-0' id=\"poble-".htmlspecialchars($idPoble, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."\"><a href='#'>".htmlspecialchars($poble, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."</a></li>";
	}
	$connexio->closeStmt();
	$connexio->desconectarBD();

	echo $mostrar;
}
catch(Exception $e) {
	if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}

?>
