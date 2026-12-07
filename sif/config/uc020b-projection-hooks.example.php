<?php
declare(strict_types=1);

// Install at config/private/uc020b-projection-hooks.php only during an
// authorized deployment. Executable policy is versioned; credentials,
// operational role maps and grants remain separate. No flag is enabled here.
// The factory supplies its trusted WEB connection in the include scope.
if(!isset($web)||!$web instanceof \PDO){
    throw new \RuntimeException('UC020b trusted WEB connection unavailable.',503);
}
return (new \Prisma\Sif\Service\SensitiveDiscountProjectionBackend($web))->hooks();
