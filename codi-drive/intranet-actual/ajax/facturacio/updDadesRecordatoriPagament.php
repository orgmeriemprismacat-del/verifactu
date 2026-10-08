<?php
session_start();

include ('../../ConnexioIntranet.php');
include ('../../ConnexioWeb.php');
include ('../../ConnexioMoodle.php');
include ('../../ConnexioMoodleAntic.php');
include ('../../Text.php');
include ('../../Usuari.php');
include ('../../Intranet.php');
include ('../../inc/missatgesError.php');
include ('../../ClaimLegacyMutationGuard.php');
include ('../../ClaimLegacyMutationExecutor.php');

try {
	ClaimLegacyMutationGuard::restoreSessionObjects();

	ClaimLegacyMutationGuard::assertAllowed($_SESSION['usuari'], $_SESSION['intranet']);

	$idInsc = ClaimLegacyMutationGuard::positiveInscriptionId($_POST['idInsc'] ?? null);

	$mostrar = ClaimLegacyMutationExecutor::execute(
		$_SESSION['usuari'],
		$_SESSION['intranet'],
		$idInsc,
		'COURSE_END',
		(string) ($_POST['requestId'] ?? ''),
		'COURSE_END_PAYMENT_REMINDER',
		fn (): string => (string) $_SESSION['intranet']->updateSendMsg_Facturacio_Recordatori_Pagament($idInsc)
	);


	echo $mostrar;
}
catch(Throwable $e) {
	$code = (int) $e->getCode();
	$status = ($code >= 400 && $code <= 599) ? $code : 500;
	http_response_code($status);
	echo missatgeError($e->getCode());
}
finally {
	ClaimLegacyMutationGuard::persistSessionObjects();
}

?>
