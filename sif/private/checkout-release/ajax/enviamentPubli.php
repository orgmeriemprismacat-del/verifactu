<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');


include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$input = $requestMethod === 'POST' ? $_POST : $_GET;
$mail = $input['mail'] ?? '';

if ($mail != '') {
	$connexio = new ConnexioBBDDSTMT('READ_ONLY');
	$connexio->connectarBD();

	$stmt = $connexio->prepare("SELECT mail FROM mailing WHERE mail=?");
	$stmt->bind_param("s", $mail);
	$stmt->execute();
   $stmt->store_result();

	if ($stmt->num_rows()<=0) {
		$mostrar = "
        <div class='prisma-mailing-consent' role='group' aria-labelledby='prisma-mailing-title' aria-describedby='prisma-mailing-description'>
            <input type='hidden' id='valmail' name='valmail' value='1'>
            <div class='prisma-mailing-copy'>
                <p class='prisma-mailing-heading' id='prisma-mailing-title'>Vols rebre novetats de PrisMa?</p>
                <p class='prisma-mailing-description' id='prisma-mailing-description'>T'enviarem informació dels nostres cursos i serveis. Et podràs donar de baixa en qualsevol moment.</p>
            </div>
            <div class='prisma-mailing-choices'>
                <label class='prisma-mailing-choice' for='radio_mailing_yes'>
                    <input type='radio' name='insc_mailing' id='radio_mailing_yes' value='mailing_consentit'>
                    <span>Sí, vull rebre'n</span>
                </label>
                <label class='prisma-mailing-choice' for='radio_mailing_no'>
                    <input type='radio' name='insc_mailing' id='radio_mailing_no' value='mailing_no_consentit'>
                    <span>No, gràcies</span>
                </label>
            </div>
            <span id='mailing_erroni' class='prisma-mailing-error' role='status' aria-live='polite'></span>
        </div>";
	}
	else {
		$mostrar = "<input type='hidden' id='valmail' name='valmail' value='0'>";
	}

	$connexio->closeStmt();
	$connexio->desconectarBD();
}
else {
	$mostrar = "<input type='hidden' id='valmail' name='valmail' value='0'>";
}

echo $mostrar;

?>
