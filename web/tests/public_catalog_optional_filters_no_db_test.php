<?php
// El codi original del catàleg utilitza coerció escalar PHP (filtres[5] conté 0 numèric).

// Exercita el bloc real de normalitzacio dels filtres, sense connexions MySQL.
set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException($message, 0, $severity);
});

foreach ([
    __DIR__ . '/../app/inc/buscantCursosDisponibles.php',
    __DIR__ . '/../app/inc/buscantCursosDisponiblesSenseEdicionsEstiu.php',
] as $path) {
    $source = file_get_contents($path);
    if (!is_string($source)) {
        throw new RuntimeException('No es pot llegir el cataleg: ' . $path);
    }
    $start = strpos($source, '$temesFiltres = [];');
    $end = $start === false ? false : strpos($source, 'if ( $altresFiltres[0] == 0 )', $start);
    if ($start === false || $end === false || $start >= $end) {
        throw new RuntimeException('Falten arrays i bucles de filtres: ' . $path);
    }

    // L'evaluacio queda restringida a les assignacions i bucles de filtres.
    $filterBlock = substr($source, $start, $end - $start);
    if (str_contains($filterBlock, '$connexio') || str_contains($filterBlock, 'include ')
        || !str_contains($filterBlock, 'count($filtres[3])')
        || !str_contains($filterBlock, 'count($filtres[2])')) {
        throw new RuntimeException('Bloc de filtres inesperat: ' . $path);
    }
    foreach ([
        [[], [], [0], [], [], ['0']],
        [['5|lectoescriptura'], ['2|primaria'], [1], ['5'], ['2'], ['1']],
        [['8|autoconeixement', '3|emocions'], [], [0], ['8', '3'], [], ['0']],
    ] as [$selectedThemes, $selectedLevels, $selectedOther, $expectedThemes, $expectedLevels, $expectedOther]) {
        $filtres = [['ed|11|2026'], [], $selectedThemes, $selectedLevels, 'ordre|TITOL|ASC|1', $selectedOther];
        unset($temesFiltres, $nivellsFiltres, $altresFiltres);
        eval($filterBlock);
        if ($temesFiltres !== $expectedThemes || $nivellsFiltres !== $expectedLevels
            || $altresFiltres !== $expectedOther) {
            throw new RuntimeException('Filtre mal inicialitzat: ' . $path);
        }
        if ($selectedThemes === [] && count($temesFiltres) !== 0
            || $selectedLevels === [] && count($nivellsFiltres) !== 0) {
            throw new RuntimeException('Una seleccio buida no es opcional: ' . $path);
        }
    }

    if (!str_contains($source, '$llistatCursos = [];')
        || !str_contains($source, '$llistatCursosPacks = [];')) {
        throw new RuntimeException('El cataleg buit ha de retornar arrays: ' . $path);
    }
}

echo "WEB catalogs optional filters / PHP 8.4: PASS\n";
