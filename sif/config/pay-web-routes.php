<?php

// Only these legacy entry points are reachable through the PAY document root.
// PAY_WEB_ROOT is private; dependencies/classes are never served as files.
return [
    'pages' => [
        'confirmacio' => 'pagina_confirmacio_inscripcio_automatic.php',
        'pagament' => 'pagina_pagament_automatic.php',
        'packs/confirmacio' => 'pagina_confirmacio_grup_automatic.php',
        'pagaments' => 'pagina_pagament_grup_automatic.php',
        'tallers/confirmacio' => 'pagina_confirmacio_taller_automatic.php',
        'regal/confirmacio' => 'pagina_confirmacio_regal_automatic.php',
        'regal/pagament' => 'pagina_pagament_regal_automatic.php',
        'bescanvia/confirmacio' => 'pagina_confirmacio_bescanvia.php',
        'tastets/confirmacio' => 'pagina_confirmacio_tastets_automatic.php',
        'descompte-amic/confirmacio' => 'pagina_confirmacio_descompte_grup.php',
        'descompte-curs-grup/confirmacio' => 'pagina_confirmacio_descompte_grup.php',
    ],
    'post' => [
        'efectPagAuto' => 'pagina_efectuar_pagament_automatic.php',
        'efectPagGrupsAuto' => 'pagina_efectuar_pagament_grup_automatic.php',
        'tallers/efectuarPagament' => 'pagina_efectuar_pagament_taller_automatic.php',
        'regal/efectuarPagament' => 'pagina_efectuar_pagament_regal_automatic.php',
    ],
    'callbacks' => [
        'realitzaPagamentAutomatic.php',
        'realitzaPagamentGrupAutomatic.php',
        'realitzaPagamentTallerAutomatic.php',
        'realitzaPagamentRegalAutomatic.php',
    ],
    'returns' => [
        'respostaOkPagamentAutomatic.php', 'respostaKoPagamentAutomatic.php',
        'respostaOkPagamentRegal.php', 'respostaKoPagamentRegal.php',
    ],
    'ajax' => [
        'mostrar_header_2.php', 'mostrar_footer_2.php',
        'mostrar_confirmacio_inscripcio_automatic.php',
        'mostrar_pagina_pagament_automatic.php',
        'mostrar_pagina_confirmacio_pagament_grup_automatic.php',
        'mostrar_pagina_pagament_grup_automatic.php',
        'mostrar_confirmacio_taller_automatic.php',
        'mostrar_confirmacio_regal_pagament_automatic.php',
        'mostrar_pagina_pagament_regal_automatic.php',
        'mostrar_confirmacio_bescanvia.php',
        'mostrar_confirmacio_inscripcio_tastet_automatic.php',
        'mostrarErrorEfectuarPagamentAutomatic.php',
    ],
    'scripts' => [
        'prisma-pay.js',
        'lazysizes.min.js', 'obrirTancar.min.js',
        'mostrarConfirmacioInscripcioAutomatic.min.js',
        'mostrarPagamentAutomatic.min.js',
        'mostrarConfirmacioPagamentGrupAutomatic.min.js',
        'mostrarPagamentGrupAutomatic.min.js',
        'mostrarConfirmacioTallerAutomatic.min.js',
        'mostrarConfirmacioRegal.min.js', 'mostrarPagamentRegal.min.js',
        'mostrarConfirmacioBescanvia.min.js',
        'mostrarConfirmacioInscripcioTastetAutomatic.min.js',
        'mostrarEfectuarPagamentAutomatic.js',
        'mostrarEfectuarPagamentGrupAutomatic.min.js',
        'mostrarEfectuarPagamentTallerAutomatic.js',
        'mostrarEfectuarPagamentRegal.min.js',
    ],
];
