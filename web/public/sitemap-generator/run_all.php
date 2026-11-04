<?php
include("../ConnexioBBDD_PreparedStatment.php");

echo "Generant sitemaps...\n";

include "generate_cursos.php";
echo "✔ cursos\n";

include "generate_packs.php";
echo "✔ packs\n";

include "generate_perfils.php";
echo "✔ perfils\n";

include "generate_brand.php";
echo "✔ brand\n";

include "generate_content.php";
echo "✔ content\n";

include "generate_index.php";
echo "✔ index\n";

echo "🎉 Sitemaps generats correctament!";
