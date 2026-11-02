<?php

class Uc108Validation {
	public static function normalitzarNifNie($document) {
		return strtoupper(preg_replace('/[\s\.\-]+/', '', trim($document)));
	}

	public static function validarNifNie($document) {
		$document = self::normalitzarNifNie($document);
		$letters = 'TRWAGMYFPDXBNJZSQVHLCKE';

		if (preg_match('/^[0-9]{8}[A-Z]$/', $document)) {
			$numero = intval(substr($document, 0, 8));
			return $letters[$numero % 23] === substr($document, -1);
		}

		if (preg_match('/^[XYZ][0-9]{7}[A-Z]$/', $document)) {
			$prefix = ['X' => '0', 'Y' => '1', 'Z' => '2'];
			$numero = intval($prefix[$document[0]].substr($document, 1, 7));
			return $letters[$numero % 23] === substr($document, -1);
		}

		return false;
	}

	public static function validarEmail($email) {
		return filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
	}

	/**
	 * Contracte de validació pur per al POST de P-TAS-03.
	 * Retorna codis estables; no accedeix a BD ni produeix efectes.
	 * La ruta, el curs i la idempotència sempre s'han de revalidar al handler.
	 */
	public static function validarContractePost(array $request) {
		$errors = [];
		$obligatoris = ['nom', 'cog', 'dni', 'email', 'email_conf', 'poblacio', 'conegut', 'tipus_doc', 'url'];
		foreach ($obligatoris as $camp) {
			if (!isset($request[$camp]) || !is_string($request[$camp]) || trim($request[$camp]) === '') {
				$errors[] = 'MISSING_'.strtoupper($camp);
			}
		}

		$email = isset($request['email']) && is_string($request['email']) ? trim($request['email']) : '';
		$emailConf = isset($request['email_conf']) && is_string($request['email_conf']) ? trim($request['email_conf']) : '';
		if ($email !== '' && !self::validarEmail($email))
			$errors[] = 'INVALID_EMAIL';
		if ($email !== '' && $emailConf !== '' && strcasecmp($email, $emailConf) !== 0)
			$errors[] = 'EMAIL_MISMATCH';

		$tipus = isset($request['tipus_doc']) && is_string($request['tipus_doc']) ? trim($request['tipus_doc']) : '';
		$document = isset($request['dni']) && is_string($request['dni']) ? trim($request['dni']) : '';
		if ($tipus !== '' && !in_array($tipus, ['NIF/NIE', 'Altres'], true))
			$errors[] = 'INVALID_DOCUMENT_TYPE';
		if ($document !== '' && $tipus === 'NIF/NIE' && !self::validarNifNie($document))
			$errors[] = 'INVALID_NIF_NIE';
		if ($document !== '' && $tipus === 'Altres' && strlen($document) < 3)
			$errors[] = 'INVALID_OTHER_DOCUMENT';

		return $errors;
	}
}

?>
