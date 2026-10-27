<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/src/autoload.php';
\Prisma\Sif\Http\RecipientScopedCheckoutEndpoint::run('intent');
