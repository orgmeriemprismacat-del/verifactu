<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Internal providers must lock their evidence through the end of the caller's transaction. */
final class LockedCourseTermsAuthority implements CourseTermsAuthority
{
    public function __construct(private \Closure $funds, private \Closure $pay) {}

    public function verifyLocked(PDO $sif, PDO $web, string $actor, array $context, array $row, array $command): array
    {
        if (!$web->inTransaction() || !$sif->inTransaction() || trim($actor)===''
            || $row['TIPUS_INSC']!=='I' || (string)$row['INSCRIT']!=='1'
            || (int)($context['inscription']['IDPAG']??0)!==(int)($row['IDPAG']??0)
            || ($context['inscription']['DNI']??null)!==$row['DNI']
            || (int)$context['inscription']['ID']!==(int)$row['ID']) throw new \DomainException('REVIEW');
        $stmt=$web->prepare('SELECT c.NOM_CURS,p.IMPORT FROM inscripcions i
            INNER JOIN curs c ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
            INNER JOIN preu p ON p.ID=c.ID_PREU AND p.DATAI<=CURRENT_TIMESTAMP
              AND (p.DATAF IS NULL OR p.DATAF>=CURRENT_TIMESTAMP)
            WHERE i.ID=? AND i.DNI=? LIMIT 2 FOR UPDATE');
        if (!$stmt || !$stmt->execute([$row['ID'],$row['DNI']])) throw new \RuntimeException();
        $prices=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($prices)!==1 || $prices[0]['NOM_CURS']!==$context['course']['NOM_CURS']) {
            throw new \DomainException('REVIEW');
        }
        $tariff=TransitionalCourseTerms::cents((string)$prices[0]['IMPORT']);
        $funds=($this->funds)($sif,$web,$actor,$context,$row,$command);
        if (($funds['authorized']??null)!==true || ($funds['attributed']??null)!==true
            || ($funds['fiscal_clear']??null)!==true
            || !is_int($funds['confirmed_cents']??null) || $funds['confirmed_cents']<0) {
            throw new \DomainException('REVIEW');
        }
        $confirmed=CourseTermsSharedChecks::verify($sif,$row,$funds,$command);
        // Notifications already received, active OTP sessions and pricing still need PAY evidence.
        $pay=($this->pay)($sif,$web,$actor,$context,$row,$command);
        if (($pay['individual']??null)!==true || ($pay['otp_valid']??null)!==true
            || ($pay['intents_clear']??null)!==true || ($pay['sessions_safe']??null)!==true
            || ($pay['pricing_valid']??null)!==true || !$web->inTransaction() || !$sif->inTransaction()) {
            throw new \DomainException('REVIEW');
        }
        $proof=['approved'=>true,'confirmed_cents'=>$confirmed,'tariff_cents'=>$tariff];
        if (($command['send']??false)===true) {
            if (!is_string($pay['public_agreement']??null) || $pay['public_agreement']!==$row['pag_observacions']
                || !is_string($pay['recipient']??null) || $pay['recipient']!==$row['CORREU']) {
                throw new \DomainException('REVIEW');
            }
            $proof+=['recipient'=>$pay['recipient'],'agreement'=>$pay['public_agreement']];
        }
        return $proof;
    }
}
