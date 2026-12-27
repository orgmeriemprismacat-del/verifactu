<?php
declare(strict_types=1);
// Generated selective PAY release. Do not edit; see sif/scripts/build-cur010-release.cjs.
require_once __DIR__.'/IntranetPrivateTemplatePath.php';
final class Template
{
	public function getTemplate_Secretaria_AnularCurs_Alumne($dates, $pagament) {
		include (IntranetPrivateTemplatePath::resolve('templates/secretaria/previ-inici-cursos/anular-curs.php'));
		return $missatge;
	}
	public function getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar(bool $cardOnly = false) {
		include (IntranetPrivateTemplatePath::resolve('templates/inscripcions/pagaments/missatgeTextManeresPagar.php'));
		return $missatge;
	}
}
