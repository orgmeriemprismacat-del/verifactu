<?php
$color = $this->colors_destacats['msgDestacatCorreu1'];
$contacte = "Si el vols fer més endavant, pots enviar-nos un correu a
    <strong style='color:$color'>secretaria@prisma.cat</strong> a través del teu correu electrònic
    <strong style='color:$color'>[CORREU_ALUMNE]</strong>";
$traspas = "<p>$contacte per consultar les condicions per traspassar l’import de <strong style='color:$color'>[CONSERVAT]</strong> a una nova edició.</p>";
$textPag = match ($tractament) {
    'NO_PAYMENT' => "<p>$contacte o bé realitzar un altre cop la inscripció.</p>",
    'KEEP' => $traspas,
    'REFUND_TOTAL' => '<p>Hem registrat la sol·licitud de devolució de la totalitat de l’import que has pagat
        (<strong>[PAY_ALUMNE]</strong>). El retorn està pendent de tramitació.</p>',
    'REFUND_PARTIAL' => '<p>Hem registrat la sol·licitud de devolució de <strong>[RETORN]</strong>
        dels [PAY_ALUMNE] que has pagat. El retorn està pendent de tramitació.
        Conservem els [CONSERVAT] restants a la inscripció original.</p>'.$traspas,
    'REVIEW' => '<p>Conservem l’import de [PAY_ALUMNE] que has pagat mentre revisem el teu cas.
        T’informarem tan aviat com hàgim pres una decisió.</p>',
};
$comiat = $retrobar ? ' i esperem retrobar-te aviat' : '';
$missatge = "<p>Benvolgut/da [NOM_ALUMNE],</p>
    <p>Et confirmem que t’hem donat de baixa del curs <strong style='color:$color'>[TITOL]</strong>
    amb data d’inici [PRONOM]<strong>[DATAI]</strong>.</p>
    $textPag
    <p>Aprofitem per saludar-te ben cordialment$comiat,</p>";
