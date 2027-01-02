<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Payment-confirmation wording and PrisMa branding retained from:
 * original/web/realitzaPagamentAutomatic.php
 * original/web/realitzaPagamentPackAutomatic.php
 * original/web/realitzaPagamentGrupAutomatic.php
 * original/web/MailSMTPComvive.php
 *
 * Only confirmed SIF payment/outbox fields may enter this template. In
 * particular, current enrollment dates, campus credentials, discounts and
 * fiscal receiver names must not be invented from mutable WEB state.
 *
 * The original wording/layout is restored while the existing fiscal PDF
 * attachment is supplied by the worker separately (not forged in HTML).
 */
final class OriginalPaymentMailTemplate
{
    /**
     * The actual original CURS/GRUP subject uses the frozen course code,
     * NEVER a sample code, a fabricated fallback, or a recipient role.
     * PACK's original variable was uninitialized: do not invent a code.
     *
     * Bank transfer HTML comes from the original, currently deployed WEB/PAY
     * payment templates (including their beneficiaries and IBANs).
     *
     * @return array{subject:string,html:string,text:string}
     */
    public static function denied(
        string $sourceType, array $snapshot, string $order, string $amount,
        string $bankResponse, string $recipientRole,
        ?string $bankDateTime = null, ?string $retryUrl = null
    ): array {
        if (!in_array($sourceType, ['CURS','PACK','GRUP'], true)
            || !in_array($recipientRole, ['COMPRADOR','RESPONSABLE_GRUP','GESTIO','RESGUARD'], true)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !CourseLegacyNoticePolicy::isFinalPaymentDenialCode($bankResponse)
            || !CourseLegacyNoticePolicy::isValidMoney($amount)
            || CourseLegacyNoticePolicy::cents($amount) <= 0
            || ($bankDateTime !== null
                && preg_match('~^[0-3][0-9]/[01][0-9]/20[0-9]{2} [0-2][0-9]:[0-5][0-9]:[0-5][0-9]$~D', $bankDateTime) !== 1)
        ) {
            throw new \InvalidArgumentException('Invalid original refused-payment email context');
        }
        if ($retryUrl !== null) {
            $path = $sourceType === 'CURS' ? 'pagament' : 'pagaments';
            if (strlen($retryUrl) > 2200 || preg_match(
                '~^https://pay-dev\.prisma\.cat/' . $path
                . '/#[A-Za-z0-9._%+/-]{25,2050}$~D', $retryUrl
            ) !== 1) {
                throw new \InvalidArgumentException('Refused-payment link does not match PAY route');
            }
        }
        $context = RedsysDeniedPaymentNoticePolicy::subjectContext($sourceType, $snapshot);
        $person = match ($sourceType) {
            'CURS' => $snapshot['inscription'] ?? [],
            'PACK' => $snapshot['items'][0]['inscription'] ?? [],
            'GRUP' => $snapshot['responsible'] ?? [],
        };
        if (!is_array($person)) {
            throw new \InvalidArgumentException('Frozen payment contact invalid');
        }
        $name = trim(self::plain($person['NOM'] ?? '')
            . ' ' . self::plain($person['COGNOMS'] ?? ''));
        $inscription = $sourceType === 'CURS'
            ? ($snapshot['inscription'] ?? [])
            : ($snapshot['items'][0]['inscription'] ?? []);
        $courseCode = is_array($inscription)
            ? self::plain($inscription['CURS'] ?? '') : '';
        // In original/web/realitzaPagamentPackAutomatic.php $codiCurs
        // is referenced but NEVER assigned. Never fabricate a pack/course code.
        if ($sourceType !== 'PACK' && $courseCode === '') {
            throw new \InvalidArgumentException('Original course code unavailable');
        }
        if (strlen($courseCode) > 50
            || preg_match('/[\x00-\x1F\x7F|]/', $courseCode) === 1) {
            throw new \InvalidArgumentException('Invalid original enrollment course code');
        }
        $suffix = $courseCode !== '' && $sourceType !== 'PACK'
            ? $courseCode . ' - ' . $order : $order;
        $subject = $recipientRole === 'GESTIO'
            ? 'Pagament TPV Denegat: ' . ($courseCode !== '' && $sourceType !== 'PACK'
                ? $courseCode . ' | ' : '') . $order
            : 'Pagament denegat - ' . $suffix;

        $edition = is_array($inscription) ? self::plain($inscription['MES'] ?? '') : '';
        $label = $sourceType === 'PACK' ? 'Pack' : 'Curs';
        $details = [
            $label => $context['title'],
            'Edició' => $edition,
            'Import' => self::displayMoney($amount) . ' €',
            'Data i hora' => $bankDateTime ?? '',
            'N. de comanda' => $order,
            'Resultat' => 'Denegat ' . $bankResponse,
        ];
        $internal = $recipientRole === 'GESTIO';
        $introHtml = $internal
            ? 'S’ha registrat un intent de pagament TPV <strong>denegat</strong>.'
            : 'Hem detectat que has intentat realitzar un pagament amb la '
                . 'targeta de crèdit, però aquest ha sigut <strong>denegat</strong>.';
        $introText = $internal
            ? 'S’ha registrat un intent de pagament TPV denegat.'
            : 'Hem detectat que has intentat realitzar un pagament amb la '
                . 'targeta de crèdit, però aquest ha sigut denegat.';

        // The same two IBANs + beneficiary names remain under the original
        // WEB templates in the private PAY checkout mirror. Never duplicate
        // or silently change those values in an independent SIF mail string.
        $idpag = $snapshot['payment']['idpag'] ?? null;
        if (!is_int($idpag) && !is_string($idpag)) {
            throw new \InvalidArgumentException('Original bank transfer concept IDPAG missing');
        }
        if (!preg_match('/^[1-9][0-9]*$/D', (string) $idpag)) {
            throw new \InvalidArgumentException('Invalid original transfer reference');
        }
        $options = self::deniedOriginalPaymentOptions(
            $sourceType, $context['title'], $courseCode,
            $edition, (string) $idpag, $retryUrl
        );
        $extraHtml = $internal
            ? '<p>Aquest intent no consta com a cobrament confirmat i '
                . 'no ha generat cap factura.</p>'
            : '<p>Pots tornar a intentar el pagament amb targeta '
                . 'o fer-lo per transferència:</p>'
                . $options
                . '<p>Recorda que per realitzar el pagament amb targeta cal '
                . 'que des de la teva entitat bancària t’hagin activat '
                . 'el servei de <strong>pagament segur</strong>.</p>'
                . '<p>Si fas el pagament per <strong>transferència</strong>, '
                . 'en dos dies laborals com a màxim t’enviarem un correu '
                . 'electrònic de confirmació del moviment bancari.</p>';
        $plainOptions = html_entity_decode(
            strip_tags((string) preg_replace('~</(?:li|p|ul|td|tr|table)>|<br\\s*/?>~i', "\n", $options)),
            ENT_QUOTES | ENT_HTML5, 'UTF-8'
        );
        // The styled button hides the bearer token from the visible HTML.
        // Keep the exact verified URL in the text/plain alternative.
        if ($retryUrl !== null) {
            $needle = 'Pagar amb targeta';
            $position = strpos($plainOptions, $needle);
            if ($position === false) {
                throw new \RuntimeException('PAY card action unavailable in denied mail template');
            }
            $plainOptions = substr_replace(
                $plainOptions, $needle . "\nEnllaç de pagament: " . $retryUrl,
                $position, strlen($needle)
            );
        }
        $extraText = $internal
            ? 'Aquest intent no consta com a cobrament confirmat i no ha generat cap factura.'
            : "Pots tornar a intentar-ho amb targeta o per transferència:\n"
                . trim($plainOptions)
                . "\n\nRecorda que cal tenir activat el pagament segur amb targeta."
                . "\nSi pagues per transferència, en dos dies laborals "
                . "com a màxim t’enviarem un correu de confirmació bancària.";
        return self::build(
            $subject, $name, $introHtml, $introText,
            $details, '', $extraHtml, $extraText, '', ''
        );
    }

    private static function deniedOriginalPaymentOptions(
        string $sourceType, string $title, string $code,
        string $edition, string $idpag, ?string $retryUrl
    ): string {
        $filename = $sourceType === 'PACK'
            ? 'missatgeTextManeresPagar2.php'
            : 'missatgeTextManeresPagar.php';
        $file = dirname(__DIR__, 2)
            . '/private/checkout-release/templates/dades/pagaments/'
            . $filename;
        if (!is_file($file) || is_link($file)) {
            throw new \RuntimeException('Original checkout payment instructions unavailable');
        }
        // Fixed reviewed local PHP template, not a URL or user-selected file.
        $html = (static function (string $file): string {
            $missatge = '';
            require $file;
            return (string) $missatge;
        })($file);
        if (substr_count($html, '[URL_PAGAMENT]') !== 1
            || !str_contains($html, 'Opció 2. Transferència o ingrés bancari')
            || !str_contains($html, '>Pagar amb targeta</a>')
            || !str_contains($html, 'Beneficiari:')) {
            throw new \RuntimeException('Original PAY transfer template lacks payment or bank details');
        }
        $link = $retryUrl !== null
            ? self::esc($retryUrl)
            : 'Enllaç no disponible en aquesta previsualització';
        if ($retryUrl === null) {
            // No invented placeholder href if previewing with a fake PDO.
            $html = preg_replace(
                "~<a href='\[URL_PAGAMENT\]'[^>]*>Pagar amb targeta</a>~",
                $link, $html
            );
            if (!is_string($html)) {
                throw new \RuntimeException('Original payment URL placeholder invalid');
            }
        }
        $substitutions = [
            '[URL_PAGAMENT]' => $link,
            '[TITOL]' => self::esc($title),
            '[CODI_CURS]' => self::esc($code),
            '[MES]' => self::esc($edition),
            '[CODI]' => self::esc($idpag),
            '[TYPE]' => $sourceType === 'PACK' ? 'pack' : 'grup',
        ];
        $html = strtr($html, $substitutions);
        if (preg_match('/\[(?:URL_PAGAMENT|CODI_CURS|TITOL|CODI|MES|TYPE)\]/', $html)) {
            throw new \RuntimeException('Original payment mail placeholders unresolved');
        }
        return $html;
    }

    /**
     * @return array{subject:string,html:string,text:string}
     */
    public static function course(array $payload, string $recipientName): array
    {
        $course = self::plain($payload['course_title'] ?? null);
        $order = self::plain($payload['ds_order'] ?? null);
        $amount = self::plain($payload['payment_amount'] ?? null);
        $number = self::plain($payload['num_visible'] ?? null);
        $status = $payload['payment_status'] ?? null;
        if ($course === '' || $order === '' || $amount === '' || $number === ''
            || !in_array($status, ['PAID', 'PARTIALLY_PAID'], true)) {
            throw new \InvalidArgumentException(
                'Original course mail requires frozen confirmed payment fields'
            );
        }
        $usoc = ($payload['source_type'] ?? '') === 'USOC_ALUMNE';
        if ($usoc) UsocStudentPaymentNoticeVerifier::assertPayload($payload);

        $academic = self::academic($payload);
        $dates = self::period($academic);
        $startDate = $academic['start_date'] ?? null;
        $paidAt = self::paymentTimestamp($payload['payment_datetime'] ?? null);
        $beforeStart = $dates !== null && $paidAt !== null
            && is_string($startDate) && substr($paidAt, 0, 10) < $startDate;
        $whenText = $dates === null ? '' :
            ' que es realitza del dia ' . $dates[0] . ' al dia ' . $dates[1];
        $whenHtml = $dates === null ? '' :
            ' que es realitza del dia <strong>' . self::esc($dates[0])
            . '</strong> al dia <strong>' . self::esc($dates[1]) . '</strong>';
        $paidCumulative = self::plain($payload['projected_payment'] ?? null);
        $contractTotal = self::plain($payload['contract_total'] ?? null);
        $remaining = self::plain($payload['remaining_after'] ?? null);
        $balance = $usoc
            ? ($status==='PAID'
                ? 'La teva quota d’alumne de 10,00 € ha quedat pagada.'
                : 'De la teva quota d’alumne de 10,00 € has pagat '.self::displayMoney($paidCumulative).' € i queden '.self::displayMoney($remaining).' € pendents.')
                .' Aquest rebut no acredita el pagament de la quota de l’entitat USOC ni la liquidació total del curs.'
            : ($status === 'PAID'
                ? 'A data d’aquest cobrament el curs està pagat en la seva totalitat.'
                : 'A data d’aquest cobrament estan pagats '
                    . self::displayMoney($paidCumulative === '' ? $amount : $paidCumulative) . ' €'
                    . ($contractTotal === '' ? ' de matrícula.'
                        : ' del total del curs que són ' . self::displayMoney($contractTotal) . ' €.'));

        // Keep the literal original introductory wording, not a generic
        // replacement about receiving a receipt. Academic dates are hydrated
        // from the signed, immutable intent by CoursePaymentMailEvidence.
        $htmlIntro = 'Hem rebut correctament el pagament de la matrícula del curs '
            . '<strong style="color:#496baa">' . self::esc($course)
            . '</strong>' . $whenHtml . '.';
        $textIntro = 'Hem rebut correctament el pagament de la matrícula del curs '
            . $course . $whenText . '.';

        // Same fields and sequence as the original
        // original/web/templates/dades/pagaments/dadesComanda.php; only the
        // fiscal invoice number is added, never substituted for payment time.
        // The original WEB concept was payer-document | course title, not
        // invoice-recipient NIF. The document arrives transiently from the
        // verified, frozen Redsys checkout intent (never mutable WEB).
        $payerDocument = self::plain($payload['mail_payer_document'] ?? null);
        if ($payerDocument !== ''
            && preg_match('/^[A-Z0-9.\\/\\- ]{3,30}$/D', $payerDocument) !== 1) {
            throw new \InvalidArgumentException('Unverified course mail payer document');
        }
        $concept = $payerDocument === ''
            ? 'Matrícula del curs ' . $course
            : $payerDocument . ' | ' . $course;

        $details = [
            'N. de comanda' => $order,
            'Concepte' => $concept,
            'Correu electrònic' => self::plain($payload['mail_contact_email'] ?? null),
            'Import d’aquest cobrament' => self::displayMoney($amount) . ' €',
            'Resultat' => 'Acceptat',
            'Data i hora' => $paidAt === null ? '' : self::paymentTimeForReader($paidAt),
            'Factura' => $number,
        ];

        // A single payment and each installment share the same trustworthy
        // balance snapshot. Present its narrative and amounts IN the original
        // PrisMa blue box, not in the introductory paragraph.
        $summaryHtml = '<div style="border-top:1px solid #D7DEEE;'
            . 'padding-top:12px;margin-top:12px;">'
            . '<p style="margin:5px 0 8px;"><strong>'
            . 'Estat del pagament de la matrícula</strong></p>'
            . '<p style="margin:4px 0 10px;">' . self::esc($balance) . '</p>';
        $summaryText = "Estat del pagament de la matrícula\n" . $balance;
        if (!$usoc) {
            $totalCents = self::summaryCents($contractTotal);
            $paidCents = self::summaryCents($paidCumulative);
            $pendingCents = self::summaryCents($remaining);
            if ($totalCents !== null && $totalCents > 0
                && $paidCents !== null && $pendingCents !== null
                && $paidCents <= $totalCents
                && $pendingCents === $totalCents - $paidCents) {
                $amounts = [
                    'Preu total' => self::displayMoney($contractTotal),
                    'Ja pagat' => self::displayMoney($paidCumulative),
                    'Pendent de pagar' => self::displayMoney($remaining),
                ];
                $summaryHtml .= '<table role="presentation" width="100%"'
                    . ' cellpadding="0" cellspacing="0"'
                    . ' style="border-collapse:collapse;table-layout:fixed;'
                    . 'margin-top:10px;"><tr>';
                foreach ($amounts as $label => $value) {
                    $summaryHtml .= '<td width="33%"'
                        . ' style="vertical-align:top;padding:5px 8px 5px 0;">'
                        . '<span style="font-size:12px;color:#555b68;">'
                        . self::esc($label) . '</span><br>'
                        . '<strong style="white-space:nowrap;">'
                        . self::esc($value) . ' €</strong></td>';
                    $summaryText .= "\n" . $label . ': ' . $value . ' EUR';
                }
                $summaryHtml .= '</tr></table>';
                $percent = min(100, intdiv($paidCents * 100, $totalCents));
                $summaryHtml .= '<table role="presentation" width="100%"'
                    . ' cellpadding="0" cellspacing="0"'
                    . ' style="border-collapse:collapse;margin-top:10px;">'
                    . '<tr>';
                if ($percent > 0) {
                    $summaryHtml .= '<td width="' . $percent . '%"'
                        . ' bgcolor="#496baa" style="background:#496baa;'
                        . 'height:7px;font-size:1px;line-height:7px;">&nbsp;</td>';
                }
                if ($percent < 100) {
                    $summaryHtml .= '<td width="' . (100 - $percent) . '%"'
                        . ' bgcolor="#cbd5e6" style="background:#cbd5e6;'
                        . 'height:7px;font-size:1px;line-height:7px;">&nbsp;</td>';
                }
                $summaryHtml .= '</tr></table><p'
                    . ' style="font-size:12px;margin:5px 0 0;">'
                    . $percent . ' % del curs pagat</p>';
                $summaryText .= "\n" . $percent . ' % del curs pagat';
            } elseif ($status === 'PARTIALLY_PAID' && $remaining !== '') {
                // In old immutable notices a cumulative amount may be absent;
                // retain the signed pending sum without inventing progress.
                $pendingText = self::displayMoney($remaining) . ' €';
                $summaryHtml .= '<p><strong>Pendent de pagar:</strong> '
                    . self::esc($pendingText) . '</p>';
                $summaryText .= "\nPendent de pagar: " . $pendingText;
            }
        }
        $summaryHtml .= '</div>';

        // Match the original conditional text to the payment's signed day:
        // - BEFORE_START: future course, original new/returning student list,
        //   two-working-days reading access and activation date.
        // - STARTED_OPEN: enrollment remains open per the historic WEB policy;
        //   recipients already received credentials, no false prestart notice.
        // - STARTED_CLOSED: original "24 hores laborables" for a not-yet-active
        //   inscription; established students use existing campus credentials.
        // - FINISHED: no misleading future access or activation promises.
        // The optional campus_context is derived transiently by the private
        // mail presenter, not from untrusted browser fields.
        $campus = $payload['campus_context'] ?? null;
        if (!is_array($campus)) {
            $campus = CourseCampusMailPolicy::classify($payload, null);
        }
        $state = $campus['state'] ?? 'UNKNOWN';
        $enrollmentState = $campus['enrollment_state'] ?? '';
        $resetUrl = 'https://campus.prisma.cat/login/forgot_password.php';
        $resetHtml = '<a href="' . self::esc($resetUrl) . '">aquí</a>';

        $campusHtml = '';
        $campusText = '';
        if ($state === 'BEFORE_START' || $state === 'STARTED_OPEN') {
            $firstTimerVerb = $state === 'BEFORE_START' ? 'rebreu' : 'heu rebut';
            $campusHtml = '<p>Els alumnes que:</p>'
                . '<ul style="list-style:square;margin-bottom:20px;'
                . 'margin-left:30px;padding:0;">'
                . '<li style="margin-top:8px;line-height:24px;">'
                . '<strong>Feu per primera vegada un curs amb nosaltres</strong>, '
                . $firstTimerVerb . ' un correu electrònic amb el vostre nom '
                . 'd’usuari i contrasenya per accedir al campus virtual.</li>'
                . '<li style="margin-top:8px;line-height:24px;">'
                . '<strong>Ja havíeu fet algun curs amb nosaltres</strong>, '
                . 'heu d’utilitzar el nom i la contrasenya que ja teniu. '
                . 'En cas que no els recordeu, podeu clicar '
                . $resetHtml . ' per demanar-nos-els.</li></ul>';
            $campusText = "Els alumnes que:\n"
                . "- Feu per primera vegada un curs amb nosaltres, "
                . $firstTimerVerb . " un correu electrònic amb el vostre nom d’usuari i contrasenya per accedir al campus virtual.\n"
                . "- Ja havíeu fet algun curs amb nosaltres, heu d’utilitzar el nom i la contrasenya que ja teniu. "
                . "Per recuperar la contrasenya: " . $resetUrl . '.';

            if ($state === 'BEFORE_START') {
                $campusHtml .= '<p>Dos dies laborables abans de la data d’inici '
                    . 'del curs podràs entrar a l’aula per visualitzar el '
                    . 'material de lectura.</p>'
                    . '<p>Per accedir-hi, hauràs d’entrar amb el teu '
                    . '<strong>usuari</strong> i <strong>contrasenya</strong> '
                    . 'i anar al bloc «Els meus cursos».</p>'
                    . '<p>Et recordem que aquest espai no estarà plenament actiu '
                    . 'fins a la data d’inici marcada en el calendari del '
                    . 'primer curs, que serà el dia <strong>'
                    . self::esc($dates[0]) . '</strong>.</p>';
                $campusText .= "\n\nDos dies laborables abans de la data d’inici "
                    . "del curs podràs entrar a l’aula per visualitzar el material de lectura.\n"
                    . "Per accedir-hi, hauràs d’entrar amb el teu usuari i contrasenya "
                    . "i anar al bloc «Els meus cursos».\n"
                    . "Et recordem que aquest espai no estarà plenament actiu fins "
                    . "a la data d’inici marcada en el calendari del primer curs, "
                    . "que serà el dia " . $dates[0] . '.';
            } else {
                // The historic registration window is open *after* course
                // start: don't say reading will open two days BEFORE a day
                // that has already passed.
                $campusHtml .= '<p>Per accedir al curs, entra amb el teu '
                    . '<strong>usuari</strong> i <strong>contrasenya</strong> '
                    . 'i ves al bloc «Els meus cursos».</p>';
                $campusText .= "\n\nPer accedir al curs, entra amb el teu "
                    . 'usuari i contrasenya i ves al bloc «Els meus cursos».';
                if ($enrollmentState === '0') {
                    // The original worker adds this independent notice for
                    // started courses even when registration is still open.
                    $campusHtml = '<p>En menys de 24 hores laborables '
                        . 'podreu accedir al curs.</p>' . $campusHtml;
                    $campusText = "En menys de 24 hores laborables podreu "
                        . "accedir al curs.\n\n" . $campusText;
                }
            }
        } elseif ($state === 'STARTED_CLOSED' || $state === 'STARTED_WINDOW_UNKNOWN') {
            if ($enrollmentState === '0') {
                $campusHtml = '<p>En menys de 24 hores laborables '
                    . 'podreu accedir al curs.</p>';
                $campusText = 'En menys de 24 hores laborables podreu '
                    . 'accedir al curs.';
            } else {
                $campusHtml = '<p>Si ja tens usuari, accedeix al campus virtual '
                    . 'amb les teves credencials i consulta «Els meus cursos». '
                    . 'Si no les recordes, pots ' . $resetHtml
                    . ' per recuperar-les.</p>';
                $campusText = 'Si ja tens usuari, accedeix al campus virtual '
                    . 'amb les teves credencials i consulta «Els meus cursos». '
                    . 'Pots recuperar-les a ' . $resetUrl . '.';
            }
        } elseif ($state === 'FINISHED') {
            $campusHtml = '<p>Si necessites consultar informació sobre '
                . 'l’accés al material d’aquest curs, posa’t en contacte '
                . 'amb nosaltres.</p>';
            $campusText = 'Si necessites consultar informació sobre '
                . 'l’accés al material d’aquest curs, posa’t en contacte '
                . 'amb nosaltres.';
        } else {
            // No original academic status/window can be proved: do not
            // promise credential delivery or a date of campus activation.
            $campusHtml = '<p>Per a dubtes sobre l’accés al campus virtual, '
                . 'posa’t en contacte amb nosaltres.</p>';
            $campusText = 'Per a dubtes sobre l’accés al campus virtual, '
                . 'posa’t en contacte amb nosaltres.';
        }

        // The original installment box always showed pending/contract sums;
        // now also include the correct PAY continuation link when a current
        // enrollment + revocation check proved it remains payable. This URL
        // is generated transiently, never written to the immutable outbox.
        if (!$usoc && $status === 'PARTIALLY_PAID') {
            $continueUrl = $payload['payment_continue_url'] ?? null;
            if ($continueUrl !== null) {
                if (!is_string($continueUrl) || !self::validCourseContinuationUrl($continueUrl, $payload['idpag'] ?? null)) {
                    throw new \InvalidArgumentException('Untrusted continuation payment URL');
                }
                $campusHtml = '<p>Et recordem l’enllaç per fer els '
                    . 'pagaments posteriors:</p><p style="text-align:center;">'
                    . '<a href="' . self::esc($continueUrl)
                    . '" title="Pagament del curs ' . self::esc($course) . '"'
                    . ' style="display:inline-block;background-color:#285691;color:#ffffff;'
                    . 'text-decoration:none;font-size:15px;font-weight:bold;'
                    . 'padding:13px 50px;border:0;border-radius:6px;text-align:center;">'
                    . 'Continuar el pagament amb targeta</a></p>'
                    . $campusHtml;
                $campusText = 'Et recordem l’enllaç per fer els '
                    . 'pagaments posteriors: ' . $continueUrl
                    . "\n\n" . $campusText;
            }
        }

        $subject = 'Confirmació matrícula ' . $course . ' | ' . $order;
        if ($paidAt !== null) {
            $subject .= ' | ' . self::paymentDateForReader($paidAt);
        }

        return self::build(
            $subject,
            $recipientName, $htmlIntro, $textIntro,
            $details, '',
            $campusHtml, $campusText,
            'T’adjuntem la factura corresponent a aquest cobrament.',
            'T’adjuntem la factura corresponent a aquest cobrament.',
            '', '', $summaryHtml, $summaryText
        );
    }


    /** Only the reviewed legacy fragment or the exact durable CURS locator.
     * The locator is signed by CourseCheckoutToken; never accept arbitrary
     * dotted tokens, foreign hosts, query strings or other source types. */
    private static function validCourseContinuationUrl(string $url, mixed $idpag): bool
    {
        if (preg_match('~^https://pay(?:-(?:dev|test|pre))?\.prisma\.cat/pagament/#[A-Za-z0-9%_-]{60,256}$~D', $url) === 1) {
            return true;
        }
        // The current codec emits permanent opaque ci3/ct2 invitations.
        // ct2 scope is authenticated by the private WEB-key producer before
        // rendering; its key is deliberately not copied into the mail payload.
        if (preg_match('~^https://pay(-dev|-pre)?\.prisma\.cat/pagament/#(ci3|ct2)\.([A-Za-z0-9_-]{39,63})$~D', $url, $opaque) === 1) {
            $environment = [''=>'production', '-dev'=>'development', '-pre'=>'preproduction'][$opaque[1]];
            if (!is_int($idpag) || $idpag < 1 || getenv('SIF_ENV') !== $environment) return false;
            $raw = base64_decode(strtr($opaque[3], '-_', '+/'), true);
            if (!is_string($raw) || strlen($raw) <= 28
                || rtrim(strtr(base64_encode($raw), '+/', '-_'), '=') !== $opaque[3]) return false;
            if ($opaque[2] === 'ct2') return $environment === 'development';
            try {
                CoursePaymentContinuationLink::loadPrivateCodec('CourseCheckoutToken.php');
                return \CourseCheckoutToken::verifyInvitation('ci3.' . $opaque[3]) === $idpag;
            } catch (\Throwable) {
                return false;
            }
        }
        if (preg_match('~^https://pay(-dev|-pre)?\.prisma\.cat/pagament/#(ci2|ct1)\.([1-9][0-9]{0,18})\.[a-f0-9]{64}$~D', $url, $m) !== 1) {
            return false;
        }
        return is_int($idpag) && $idpag > 0 && (string) $idpag === $m[3]
            && ($m[2] !== 'ct1' || $m[1] === '-dev');
    }

    /** @return array{subject:string,html:string,text:string} */
    public static function pack(array $payload, string $recipientName, string $amount, array $visibleInvoices): array
    {
        $title = self::plain($payload['pack_title'] ?? null);
        $order = self::plain($payload['ds_order'] ?? null);
        $amount = self::plain($amount);
        if ($title === '' || $order === '' || $amount === '') {
            throw new \InvalidArgumentException('Original pack mail requires confirmed receipt fields');
        }
        $paidAt = self::paymentTimestamp($payload['payment_datetime'] ?? null);
        $payer = self::plain($payload['mail_payer_document'] ?? null);
        if ($payer !== '' && preg_match('/^[A-Z0-9.\/\- ]{3,30}$/iD', $payer) !== 1) {
            throw new \InvalidArgumentException('Unverified pack payer document');
        }
        $email = self::plain($payload['mail_contact_email'] ?? null);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Unverified pack contact address');
        }
        $academic = self::academic($payload);
        $courses = $academic['courses'] ?? [];
        if (!is_array($courses) || !array_is_list($courses) || count($courses) > 100) {
            throw new \InvalidArgumentException('Invalid frozen pack course list');
        }
        $courseHtml = '';
        $courseText = '';
        $firstStart = '';
        $firstEnd = '';
        $firstEnrollment = '';
        $allCourseDatesKnown = $courses !== [];
        if ($courses !== []) {
            $courseHtml = '<ul style="list-style:square;margin:0 0 20px 28px;padding:0;">';
            $lines = [];
            foreach ($courses as $item) {
                if (!is_array($item)) {
                    throw new \InvalidArgumentException('Invalid frozen pack course');
                }
                $name = self::plain($item['title'] ?? null);
                if ($name === '') throw new \InvalidArgumentException('Missing frozen pack course title');
                $period = self::period($item);
                if ($period === null) $allCourseDatesKnown = false;
                $hours = self::plain($item['hours'] ?? null);
                if ($hours !== '' && preg_match('/^[1-9][0-9]{0,3}(?:,[0-9]{1,2})?$/D', $hours) !== 1) {
                    throw new \InvalidArgumentException('Invalid frozen pack course duration');
                }
                $url = self::packCourseUrl($item['course_path'] ?? null);
                $nameHtml = $url === null
                    ? '<strong style="color:#496baa;">' . self::esc($name) . '</strong>'
                    : '<a href="' . self::esc($url) . '" target="_blank"'
                        . ' style="color:#496baa;text-decoration:none;font-weight:bold;">'
                        . self::esc($name) . '</a>';
                $duration = $hours === '' ? '' : ' de ' . $hours . ' hores de durada';
                $datesText = $period === null ? '' : ' que es realitza del dia '
                    . $period[0] . ' al dia ' . $period[1];
                $datesHtml = $period === null ? '' : ' que es realitza <strong>del dia '
                    . self::esc($period[0]) . ' al dia ' . self::esc($period[1]) . '</strong>';
                $courseHtml .= '<li style="margin-top:8px;line-height:24px;">'
                    . $nameHtml . self::esc($duration) . $datesHtml . '.</li>';
                $lines[] = '• ' . $name . ($url === null ? '' : ' (' . $url . ')')
                    . $duration . $datesText . '.';
                $start = $item['start_date'] ?? null;
                $finish = $item['end_date'] ?? null;
                if (is_string($start) && is_string($finish)
                    && ($firstStart === '' || $start < $firstStart)) {
                    $firstStart = $start;
                    $firstEnd = $finish;
                    $firstEnrollment = self::plain($item['enrollment_state'] ?? null);
                }
            }
            $courseHtml .= '</ul>';
            $courseText = implode("\n", $lines);
        }
        // Only an immutable, exact-cents checkout balance can produce the
        // original full/partial payment summary; never infer it from the cron.
        $contractTotal = self::summaryCents((string) ($payload['contract_total'] ?? ''));
        $paidAfter = self::summaryCents((string) ($payload['paid_after'] ?? ''));
        $pending = self::summaryCents((string) ($payload['remaining_after'] ?? ''));
        $balance = '';
        if ($contractTotal !== null && $paidAfter !== null && $pending !== null
            && $paidAfter >= 0 && $pending >= 0 && $paidAfter + $pending === $contractTotal) {
            $balance = $pending > 0
                ? 'A data d’aquest cobrament estan pagats '
                    . self::displayMoney((string) $payload['paid_after']) . ' € del total del pack, que són '
                    . self::displayMoney((string) $payload['contract_total']) . ' €. '
                    . 'Pendent de pagar: ' . self::displayMoney((string) $payload['remaining_after']) . ' €.'
                : 'A data d’aquest cobrament el pack està pagat en la seva totalitat.';
        }
        $details = [
            'N. de comanda' => $order,
            'Concepte' => ($payer === '' ? '' : $payer . ' | ') . $title,
            'Correu electrònic' => $email,
            'Import' => self::displayMoney($amount) . ' €',
            'Resultat' => 'Acceptat',
            'Data i hora' => $paidAt === null ? '' : self::paymentTimeForReader($paidAt),
        ];
        $numberList = array_values(array_unique(array_filter(array_map(self::plain(...), $visibleInvoices))));
        // The scoped recipient may have more than ten fiscal documents.
        // Never build an unbounded header or claim that they were attached.
        if ($numberList !== []) {
            $details[count($numberList) === 1 ? 'Factura relacionada' : 'Factures relacionades'] = count($numberList) > 10
                ? 'Consulta de més de 10 factures pels canals fiscals autoritzats'
                : implode(', ', $numberList);
        }

        // Use the first chronological course in the frozen intent, not the
        // mail worker's clock. If dates are unknown, never promise activation.
        $campusContext = CourseCampusMailPolicy::classify([
            'mail_details' => [
                'start_date' => $allCourseDatesKnown ? $firstStart : '',
                'end_date' => $allCourseDatesKnown ? $firstEnd : '',
            ],
            'payment_datetime' => $paidAt,
            'mail_enrollment_state' => $firstEnrollment,
        ], null);
        $campusState = $campusContext['state'];
        $started = in_array($campusState,
            ['STARTED_OPEN', 'STARTED_CLOSED', 'STARTED_WINDOW_UNKNOWN'], true)
            && in_array($firstEnrollment, ['0', '1', 'M'], true);
        $future = $campusState === 'BEFORE_START';
        $campusHtml = '';
        $campusText = '';
        if ($future || $started) {
            if ($started && $firstEnrollment === '0') {
                $campusHtml .= '<p>En menys de 24 hores laborables '
                    . 'podeu accedir al primer curs.</p>';
                $campusText .= "En menys de 24 hores laborables podeu accedir al primer curs.\n\n";
            }
            $firstVerb = $future ? 'rebreu' : 'heu rebut';
            $resetUrl = 'https://www.prisma.cat/campus/login/forgot_password.php';
            $campusHtml .= '<p>Els alumnes que:</p>'
                . '<ul style="list-style:square;margin:0 0 20px 28px;padding:0;">'
                . '<li style="margin-top:8px;line-height:24px;">'
                . '<strong>Feu per primera vegada un curs amb nosaltres</strong>, '
                . $firstVerb . ' un correu electrònic amb el vostre nom d’usuari '
                . 'i contrasenya per accedir al campus virtual.</li>'
                . '<li style="margin-top:8px;line-height:24px;">'
                . '<strong>Ja havíeu fet algun curs amb nosaltres</strong>, '
                . 'heu d’utilitzar el nom i la contrasenya que ja teniu. '
                . 'Si no els recordeu, els podeu recuperar '
                . '<a href="' . self::esc($resetUrl) . '">aquí</a>.</li></ul>';
            $campusText .= "Els alumnes que:\n"
                . "- Feu per primera vegada un curs amb nosaltres, "
                . $firstVerb . " un correu electrònic amb el vostre nom d’usuari i contrasenya per accedir al campus virtual.\n"
                . "- Ja havíeu fet algun curs amb nosaltres, feu servir les credencials que ja teniu. "
                . "Si no les recordeu: " . $resetUrl . '.';
            if ($future) {
                $campusHtml .= '<p>Dos dies laborables abans de la data d’inici '
                    . 'del primer curs podràs entrar a l’aula per visualitzar el material de lectura. '
                    . 'Per accedir-hi, entra amb el teu usuari i contrasenya i ves a «Els meus cursos».</p>';
                $campusText .= "\n\nDos dies laborables abans de la data d’inici del primer curs "
                    . 'podràs entrar a l’aula per visualitzar el material de lectura. '
                    . 'Entra amb el teu usuari i contrasenya i ves a «Els meus cursos».';
            } else {
                $campusHtml .= '<p>Per accedir al primer curs, entra amb el teu '
                    . 'usuari i contrasenya i ves a «Els meus cursos».</p>';
                $campusText .= "\n\nPer accedir al primer curs, entra amb el teu "
                    . 'usuari i contrasenya i ves a «Els meus cursos».';
            }
        } else {
            // FINISHED or UNKNOWN: no invented activation or delivery promise.
            $campusHtml = '<p>Per a qualsevol dubte sobre l’accés al campus virtual, '
                . 'posa’t en contacte amb nosaltres.</p>';
            $campusText = 'Per a qualsevol dubte sobre l’accés al campus virtual, '
                . 'posa’t en contacte amb nosaltres.';
        }
        $attached = ($payload['mail_invoice_attached'] ?? null) === true;
        $invoiceHtml = $numberList === [] ? ''
            : ($attached
                ? (count($numberList) === 1
                    ? 'T’adjuntem la factura corresponent a aquest cobrament.'
                    : 'T’adjuntem les factures corresponents a aquest cobrament.')
                : (count($numberList) === 1
                    ? 'La factura relacionada es pot consultar pels canals fiscals autoritzats.'
                    : 'Les factures relacionades es poden consultar pels canals fiscals autoritzats.'));
        $invoiceText = $invoiceHtml;
        $subject = 'Confirmació matrícula ' . $title . ' | ' . $order;
        if ($paidAt !== null) $subject .= ' | ' . self::paymentDateForReader($paidAt);
        $salutationName = trim($recipientName) !== ''
            ? $recipientName : self::plain($payload['mail_contact_name'] ?? null);
        return self::build(
            $subject, $salutationName,
            'Hem rebut correctament el pagament de la matrícula del <em>pack</em> '
                . '<strong style="color:#496baa">' . self::esc($title) . '</strong>'
                . ($courses === [] ? '.' : ', que consta dels cursos següents:'),
            'Hem rebut correctament el pagament de la matrícula del pack «'
                . $title . '»' . ($courses === [] ? '.' : ', que consta dels cursos següents:'),
            $details, $balance, $campusHtml, $campusText,
            $invoiceHtml, $invoiceText, $courseHtml, $courseText
        );
    }

    /** @return array{subject:string,html:string,text:string} */
    public static function group(array $payload, string $recipientName): array
    {
        $order = self::plain($payload['ds_order'] ?? null);
        $amount = self::plain($payload['receipt_amount'] ?? null);
        if ($order === '' || $amount === '') {
            throw new \InvalidArgumentException('Original group mail requires confirmed receipt fields');
        }
        $paidAt = self::paymentTimestamp($payload['payment_datetime'] ?? null);
        $payer = self::plain($payload['mail_payer_document'] ?? null);
        if ($payer !== '' && preg_match('/^[A-Z0-9.\/\- ]{3,30}$/iD', $payer) !== 1) {
            throw new \InvalidArgumentException('Unverified group payer document');
        }
        $email = self::plain($payload['mail_contact_email'] ?? null);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Unverified group contact');
        }
        $academic = self::academic($payload);
        $title = self::plain($academic['course_title'] ?? null);
        $dates = self::period($academic);
        $whenText = $dates === null ? '' :
            ' que es realitza del dia ' . $dates[0] . ' al dia ' . $dates[1];
        $whenHtml = $dates === null ? '' :
            ' que es realitza del dia <strong>' . self::esc($dates[0])
            . '</strong> al dia <strong>' . self::esc($dates[1]) . '</strong>';
        $introHtml = $title === ''
            ? 'Hem rebut correctament el pagament de la matrícula del '
                . '<strong style="color:#496baa">grup</strong>.'
            : 'Hem rebut correctament el pagament de la matrícula del curs '
                . '<strong style="color:#496baa">' . self::esc($title)
                . '</strong>' . $whenHtml . '.';
        $introText = $title === ''
            ? 'Hem rebut correctament el pagament de la matrícula del grup.'
            : 'Hem rebut correctament el pagament de la matrícula del curs «'
                . $title . '»' . $whenText . '.';
        $numbers = $payload['mail_invoice_numbers'] ?? [];
        if (!is_array($numbers) || !array_is_list($numbers)) {
            throw new \InvalidArgumentException('Unverified group fiscal invoice list');
        }
        $numbers = array_values(array_filter(array_map(self::plain(...), $numbers)));
        $invoiceSummary = count($numbers) > 10
            ? 'Consulta de més de 10 factures pels canals fiscals autoritzats'
            : implode(', ', $numbers);
        $details = [
            'N. de comanda' => $order,
            'Concepte' => ($payer === '' ? '' : $payer . ' | ') . ($title === '' ? 'Pagament de grup' : $title),
            'Correu electrònic' => $email,
            'Import' => self::displayMoney($amount) . ' €',
            'Resultat' => 'Acceptat',
            'Data i hora' => $paidAt === null ? '' : self::paymentTimeForReader($paidAt),
        ];
        if ($numbers !== []) $details['Factures relacionades'] = $invoiceSummary;
        $subject = 'Confirmació matrícula ' . ($title === '' ? 'grup' : $title) . ' | ' . $order;
        if ($paidAt !== null) $subject .= ' | ' . self::paymentDateForReader($paidAt);
        $invoiceMessage = $numbers === [] ? ''
            : (($payload['mail_invoice_attached'] ?? null) === true
                ? 'T’adjuntem la factura corresponent al receptor fiscal confirmat'
                : 'Les factures es consulten pels canals fiscals autoritzats.');
        return self::build(
            $subject, $recipientName, $introHtml, $introText, $details,
            'Aquest missatge confirma el cobrament registrat, però no acredita necessàriament '
                . 'la liquidació de tot el deute del grup.',
            '<p>' . self::esc($invoiceMessage === '' ? 'Per consultar les dades fiscals dels participants, utilitza els canals autoritzats.' : $invoiceMessage) . '</p>',
            $invoiceMessage === '' ? 'Les dades fiscals dels participants són accessibles només als canals autoritzats.' : $invoiceMessage,
            '', ''
        );
    }


    /**
     * @param array<string,string> $details
     * @return array{subject:string,html:string,text:string}
     */
    /** Original REGAL wording; only the authenticated buyer may receive the original coded subject. */
    public static function gift(
        string $buyer, string $course, string $amount, string $order,
        string $paidAt, string $expiresAt, bool $invoiceAttached, bool $resend = false,
        string $buyerSubjectCode = ''
    ): array {
        $course = self::plain($course);
        $buyer = self::plain($buyer);
        if ($course === '' || !CourseLegacyNoticePolicy::isValidMoney($amount)
            || CourseLegacyNoticePolicy::cents($amount) <= 0
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || GiftValidityPolicy::isUnavailable($expiresAt)
            || GiftValidityPolicy::expiryFromMovement($paidAt) !== substr($expiresAt,0,19)) {
            throw new \InvalidArgumentException('Gift mail lacks verified purchase or validity');
        }
        $expiry = (new \DateTimeImmutable($expiresAt, new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone('Europe/Madrid'))->format('d/m/Y H:i:s');
        $paid = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', substr($paidAt,0,19),new \DateTimeZone('Europe/Madrid'));
        $subject = $resend ? 'Reenviament de la targeta regal'
            : self::giftBuyerSubject('Confirmació de pagament del val regal', $buyerSubjectCode);
        $intro = $resend
            ? 'T’adjuntem de nou la targeta regal que vas comprar a PrisMa.'
            : 'Hem rebut correctament el teu pagament per al val regal.';
        $attachment = $resend
            ? 'La targeta adjunta és la mateixa que es va generar amb la compra. El codi i la vigència originals no han canviat.'
            : 'En el PDF adjunt trobaràs la targeta regal, amb el disseny escollit i el codi de bescanvi.';
        $instructions = 'Per bescanviar-lo, entra a l’apartat Bescanvia del web de PrisMa i introdueix el codi que consta a la targeta.';
        $validity = 'Et recordem que el codi té una validesa d’un any des de la compra de la targeta regal.';
        $thanks = 'Gràcies per haver escollit regalar un dels nostres cursos!';
        $extra = [$attachment,$instructions,$validity,$thanks];
        $extraHtml = implode('',array_map(static fn(string $line):string=>'<p>'.self::esc($line).'</p>',$extra));
        $invoice = !$resend && $invoiceAttached ? 'També t’adjuntem la factura.' : '';
        return self::build($subject,$buyer,self::esc($intro),$intro,[
            'Curs o val regal'=>$course,
            'Import'=>self::displayMoney($amount).' €',
            'Data i hora de compra'=>$paid->format('d/m/Y H:i:s'),
            'N. de comanda'=>$order,
            'Data de caducitat'=>$expiry,
        ],'', $extraHtml,implode("\n\n",$extra),$invoice,$invoice);
    }

    /** Original subject only for the buyer; historical invalid values are never interpolated. */
    private static function giftBuyerSubject(string $prefix, mixed $code): string
    {
        if (!is_string($code)) return $prefix;
        $code = trim($code);
        return preg_match('/^[A-Za-z0-9]{10}(?:[A-Za-z0-9]{2})?$/D', $code) === 1
            ? $prefix . ' ' . $code : $prefix;
    }

    /** Only selected operational text; never render a redeemable capability. */
    public static function giftResguardField(mixed $value, mixed $giftCode): string
    {
        if (!is_string($value) && !is_int($value)) return '';
        if (!is_string($giftCode) || trim($giftCode) === '') return '';
        $text = trim((string) $value);
        // Reject markup, URLs, token fragments and the actual gift credential,
        // including HTML-entity or URL-encoded representations of it.
        $decoded = html_entity_decode(rawurldecode($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (strlen($text) > 250 || preg_match('~[\x00-\x1F\x7F<>]|://|www\.|/regal/|/targetes-regal/|(?:^|[^A-Za-z0-9])(?:v2|giftconf2)\.~i', $decoded)
            || stripos($decoded, trim($giftCode)) !== false
            || stripos($text, trim($giftCode)) !== false) {
            return '';
        }
        return $text;
    }

    /** Internal OK deliberately does not inherit the buyer's MIME or instructions. */
    public static function giftResguard(
        string $order, int $giftId, string $amount,
        string $buyer = '', string $course = '', string $paidAt = '',
        string $invoice = '', string $expiry = ''
    ): array {
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1 || $giftId <= 0
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) !== 1
            || $amount === '0.00') {
            throw new \RuntimeException('Invalid gift receipt presentation');
        }
        $intro = 'S’ha rebut correctament el pagament del val regal.';
        return self::build('Confirmació de pagament del val regal - ' . $order, 'Gestió',
            self::esc($intro), $intro, [
                'Comprador' => $buyer,
                'Curs o val regal' => $course,
                'Import' => self::displayMoney($amount) . ' €',
                'Data i hora de compra' => $paidAt,
                'N. de comanda' => $order,
                'Identificador intern del regal' => (string) $giftId,
                'Referència de factura' => $invoice,
                'Data de caducitat' => $expiry,
            ], '', '', '', '', '');
    }

    /** REGAL KO uses the original wording, but no unsupported promise of a new charge. */
    public static function giftDenied(array $snapshot,string $order,string $amount,string $response,
        ?string $bankDateTime,?string $retryUrl,string $recipientRole='COMPRADOR'): array
    {
        $context=RedsysDeniedPaymentNoticePolicy::subjectContext('REGAL',$snapshot);
        if (!in_array($recipientRole,['COMPRADOR','RESGUARD'],true)
            || ($recipientRole==='RESGUARD' && $retryUrl!==null)) {
            throw new \InvalidArgumentException('Invalid gift denial recipient or internal retry capability');
        }
        if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order)
            || !CourseLegacyNoticePolicy::isFinalPaymentDenialCode($response)
            || !CourseLegacyNoticePolicy::isValidMoney($amount) || CourseLegacyNoticePolicy::cents($amount)<=0
            || ($bankDateTime!==null && !preg_match('~^\d{2}/\d{2}/\d{4} \d{2}:\d{2}:\d{2}$~D',$bankDateTime))
            || ($retryUrl!==null && !preg_match('~^https://pay(?:-dev|-pre)?\.prisma\.cat/regal/pagament/v2\.[A-Za-z0-9_-]{20,1000}$~D',$retryUrl))) {
            throw new \InvalidArgumentException('Invalid gift denial presentation');
        }
        if ($retryUrl!==null) {
            $host=RedsysDeniedPaymentNoticePolicy::giftPayHost();
            if($host===null || parse_url($retryUrl,PHP_URL_HOST)!==$host) throw new \InvalidArgumentException('Gift retry environment mismatch');
        }
        $title=$context['title'];
        if ($recipientRole==='RESGUARD') {
            $intro='El pagament amb targeta de crèdit del val regal no s’ha completat amb èxit.';
            $giftCode = $snapshot['gift']['CODI'] ?? null;
            return self::build('Error en el pagament del val regal - '.$order,'Gestió',self::esc($intro),$intro,[
                'Comprador'=>self::giftResguardField($snapshot['gift']['NOMC']??null,$giftCode),
                'Curs o val regal'=>self::giftResguardField($title,$giftCode),'Import'=>self::displayMoney($amount).' €',
                'N. de comanda'=>$order,'Data i hora'=>$bankDateTime??'',
                'Resultat'=>'Denegat '.$response,
            ],'', '', '', '', '');
        }
        $intro='Hem detectat que el teu pagament amb targeta de crèdit del curs '.$title.' no s’ha completat amb èxit.';
        // DEC 28/11/2026 (#2101): use the stable public order reference,
        // never the redemption credential as a SIF bank transfer concept.
        $giftId = $snapshot['gift']['ID'] ?? null;
        if ((!is_int($giftId) && !is_string($giftId))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $giftId) !== 1) {
            throw new \RuntimeException('Verified gift transfer reference unavailable');
        }
        $paymentReference = 'REGAL-' . $giftId;
        if ($retryUrl === null) {
            $help = 'Posa’t en contacte amb nosaltres perquè puguem revisar l’estat del pagament abans que ho tornis a intentar.';
            return self::build(self::giftBuyerSubject('Error en el pagament del val regal', $snapshot['gift']['CODI']??null),
                self::plain($snapshot['gift']['NOMC']??''), self::esc($intro), $intro, [
                    'Curs o val regal'=>$title,'Import'=>self::displayMoney($amount).' €',
                    'N. de comanda'=>$order,'Data i hora'=>$bankDateTime??'',
                    'Resultat'=>'Denegat '.$response,
                ], '', '<p>'.self::esc($help).'</p>', $help, '', '');
        }
        $file = dirname(__DIR__, 2) . '/private/checkout-release/templates/dades/pagaments/missatgeTextManeresPagar2.php';
        if (!is_file($file) || is_link($file)) {
            throw new \RuntimeException('Original gift payment options unavailable');
        }
        $options = (static function (string $file): string {
            $giftPaymentOptions = true;
            $missatge = '';
            require $file;
            return (string) $missatge;
        })($file);
        $options = strtr($options, [
            '[URL_PAGAMENT]' => self::esc($retryUrl ?? ''),
            '[TYPE]' => 'val regal',
            '[TITOL]' => self::esc($title),
            '[CODI]' => self::esc($paymentReference),
        ]);
        if (preg_match('/\[(?:URL_PAGAMENT|TYPE|TITOL|CODI|CONCEPTE_BANCARI)\]/', $options)) {
            throw new \RuntimeException('Unresolved gift payment options');
        }
        $opening = 'Pots tornar a intentar el pagament amb targeta o fer-lo per transferència:';
        $bank='Recorda que per realitzar el pagament amb targeta cal que des de la teva entitat bancària t’hagin activat el servei de pagament segur.';
        $confirmation='Si fas el pagament per transferència, un cop l’hàgim rebut correctament, en dos dies laborables com a màxim t’enviarem un correu electrònic de confirmació del moviment bancari.';
        $html='<p>'.self::esc($opening).'</p>'.$options;
        $plainOptions = html_entity_decode(strip_tags((string) preg_replace(
            '~</(?:p|td|tr|table)>|<br\s*/?>~i', "\n", $options
        )), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($retryUrl !== null) {
            $needle = 'Pagar amb targeta';
            $position = strpos($plainOptions, $needle);
            if ($position === false) throw new \RuntimeException('Gift payment action unavailable');
            $plainOptions = substr_replace($plainOptions, $needle . "\nEnllaç de pagament: " . $retryUrl,
                $position, strlen($needle));
        }
        $text=$opening."\n\n".trim($plainOptions);
        return self::build(self::giftBuyerSubject('Error en el pagament del val regal', $snapshot['gift']['CODI']??null),
            self::plain($snapshot['gift']['NOMC']??''),
            self::esc($intro),$intro,[
                'Curs o val regal'=>$title,'Import'=>self::displayMoney($amount).' €',
                'N. de comanda'=>$order,'Data i hora'=>$bankDateTime??'',
                'Resultat'=>'Denegat '.$response,
            ],'', $html.'<p>'.self::esc($bank).'</p><p>'.self::esc($confirmation).'</p>',
            $text."\n\n".$bank."\n\n".$confirmation,'','');
    }

    private static function build(
        string $subject,
        string $recipientName,
        string $introHtml,
        string $introText,
        array $details,
        string $balance,
        string $extraHtml,
        string $extraText,
        string $invoiceHtml,
        string $invoiceText,
        string $afterIntroHtml = '',
        string $afterIntroText = '',
        string $detailsExtraHtml = '',
        string $detailsExtraText = ''
    ): array {
        $name = self::plain($recipientName);
        $salutation = $name !== '' ? 'Benvolgut/da ' . $name . ',' : 'Benvolgut/da,';
        $detailsHtml = '<div style="background:#e8ecf5;border:1px solid #D7DEEE;'
            . 'border-radius:2px;padding:5px 25px;margin-bottom:20px;">';
        $detailText = [];
        foreach ($details as $label => $value) {
            $value = self::plain($value);
            if ($value === '') continue;
            $detailsHtml .= '<p><strong>' . self::esc($label) . ':</strong> '
                . self::esc($value) . '</p>';
            // Plain text deliberately uses EUR so mail readers without HTML
            // and existing receipt tests agree on the currency.
            $detailText[] = $label . ': ' . str_replace(' €', ' EUR', $value);
        }
        $detailsHtml .= $detailsExtraHtml . '</div>';
        $html = '<!doctype html><html lang="ca"><body>'
            . '<div style="font:15px/1.6 Arial,Helvetica,sans-serif;color:#30343b;">'
            . '<p>' . self::esc($salutation) . '</p>'
            . '<p>' . $introHtml . '</p>'
            . $afterIntroHtml
            . $detailsHtml
            . ($balance === '' ? '' : '<p>' . self::esc($balance) . '</p>')
            . $extraHtml
            . ($invoiceHtml === '' ? '' : '<p>' . self::esc($invoiceHtml) . '</p>')
            . '<p>Per a qualsevol consulta, no dubtis a posar-te en contacte '
                . 'amb nosaltres.</p>'
            . '<p style="margin:0 0 4px 0;">Salutacions ben cordials,</p>'
            . self::signature()
            . '</div></body></html>';
        $text = $salutation . "\n\n" . $introText
            . ($afterIntroText === '' ? '' : "\n\n" . $afterIntroText)
            . "\n\n" . implode("\n", $detailText)
            . ($detailsExtraText === '' ? '' : "\n\n" . $detailsExtraText)
            . ($balance === '' ? '' : "\n\n" . $balance) . "\n\n" . $extraText
            . ($invoiceText === '' ? '' : "\n\n" . $invoiceText)
            . "\n\nPer a qualsevol consulta, no dubtis a posar-te en contacte amb nosaltres."
            . "\n\nSalutacions ben cordials,\n"
            . "Departament de Formació\n"
            . "Associació per al Desenvolupament Infantil i Familiar PrisMa\n"
            . "972 21 75 65 - 678 12 36 87\nhttps://www.prisma.cat\n";
        return ['subject' => $subject, 'html' => $html, 'text' => $text];
    }

    /**
     * Original Redsys time stored in Europe/Madrid, not the cron send time.
     * Missing historic values render without guessing a date.
     */
    private static function packCourseUrl(mixed $path): ?string
    {
        if (!is_string($path) || strlen($path) > 800
            || preg_match('~^/[A-Za-z0-9][A-Za-z0-9/._%+?=&,-]*$~D', $path) !== 1
            || str_contains($path, '//') || str_contains($path, '..')) {
            return null;
        }
        // Never mix checkout environments or open external redirect targets.
        $env = strtolower(trim((string) getenv('SIF_ENV')));
        $base = match ($env) {
            'development' => 'https://web-dev.prisma.cat',
            'preproduction' => 'https://web-pre.prisma.cat',
            'production' => 'https://www.prisma.cat',
            default => null,
        };
        // TEST/local have no approved WEB catalogue host. Never cross to PROD
        // or DEV when the runtime environment is unknown or unpaired.
        return $base === null ? null : $base . $path;
    }

    private static function paymentTimestamp(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') return null;
        if (!is_string($raw)
            || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $raw) !== 1) {
            throw new \InvalidArgumentException('Unverified course payment timestamp');
        }
        $date = \DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s', $raw, new \DateTimeZone('Europe/Madrid')
        );
        if (!$date instanceof \DateTimeImmutable
            || $date->format('Y-m-d H:i:s') !== $raw) {
            throw new \InvalidArgumentException('Invalid confirmed course payment timestamp');
        }
        return $raw;
    }

    private static function paymentTimeForReader(string $timestamp): string
    {
        [$date, $time] = explode(' ', $timestamp, 2);
        [$year, $month, $day] = explode('-', $date);
        return $day . '/' . $month . '/' . $year . ' ' . $time;
    }

    private static function paymentDateForReader(string $timestamp): string
    {
        return substr(self::paymentTimeForReader($timestamp), 0, 10);
    }

    /** @return array<string,mixed> */
    private static function academic(array $payload): array
    {
        $raw = $payload['mail_details'] ?? [];
        if (!is_array($raw)) {
            throw new \InvalidArgumentException('Frozen payment academic details malformed');
        }
        return $raw;
    }

    /** @return array{string,string}|null */
    private static function period(array $source): ?array
    {
        $start = self::longDate($source['start_date'] ?? null);
        $end = self::longDate($source['end_date'] ?? null);
        return $start !== '' && $end !== '' ? [$start, $end] : null;
    }

    private static function longDate(mixed $value): string
    {
        if ($value === null) return '';
        if (!is_string($value)
            || preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $match) !== 1
            || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            throw new \InvalidArgumentException('Invalid frozen academic date in payment mail');
        }
        $month = (int) $match[2];
        $months = [
            1 => 'gener', 2 => 'febrer', 3 => 'març', 4 => 'abril',
            5 => 'maig', 6 => 'juny', 7 => 'juliol', 8 => 'agost',
            9 => 'setembre', 10 => 'octubre', 11 => 'novembre', 12 => 'desembre',
        ];
        $name = $months[$month];
        return (int) $match[3] . ' '
            . (in_array($month, [4, 8, 10], true) ? 'd’' : 'de ')
            . $name . ' del ' . $match[1];
    }

    /**
     * Expose the EXACT existing corporate footer to internal SIF notices.
     * Keep this single authoritative HTML definition (legal text and the
     * five social icons) in sync with the original payment emails.
     */
    public static function corporateSignatureHtml(): string
    {
        return self::signature();
    }

    /** Plain-text equivalent of the existing payment mail signature. */
    public static function corporateSignatureText(): string
    {
        return "Departament de Formació\n"
            . "Associació per al Desenvolupament Infantil i Familiar PrisMa\n"
            . "972 21 75 65 - 678 12 36 87\n"
            . "https://www.prisma.cat\n";
    }

    /**
     * Same corporate signature as the WEB/checkout MailSMTPComvive original.
     * The full body and this contact block inherit one font and line-height;
     * only the legal paragraph deliberately uses the original small print.
     * The five icons are the real Prisma PNG assets, not word-only links.
     */
    private static function signature(): string
    {
        return '<div style="margin:0;padding:0;text-align:left;">'
            . 'Departament de Formació<br>'
            . 'Associació per al Desenvolupament Infantil i Familiar PrisMa<br>'
            . '972 21 75 65 - 678 12 36 87<br>'
            . '<a href="https://www.prisma.cat" '
            . 'style="color:#496baa;text-decoration:none;font-size:16px;">'
            . 'www.prisma.cat</a>'
            . '<div style="padding-top:6px;padding-bottom:6px;'
            . 'border-bottom:1px solid #7a7a7b;max-width:352px;'
            . 'text-align:left;">'
            . self::socialIcon(
                'Instagram', 'instagram',
                'https://www.instagram.com/prisma.educacio/'
            )
            . self::socialIcon(
                'YouTube', 'youtube',
                'https://www.youtube.com/channel/UCy5M8DYXgHm5IjI4MIUCXqg'
            )
            . self::socialIcon(
                'Facebook', 'facebook',
                'https://www.facebook.com/PrisMaFormacio'
            )
            . self::socialIcon(
                'X', 'x', 'https://x.com/PrisMaFormacio'
            )
            . self::socialIcon(
                'TikTok', 'tiktok',
                'https://www.tiktok.com/@prisma.educacio'
            )
            . '</div>'
            . '<p style="font-size:10px;line-height:1.5;'
            . 'text-align:justify;margin:8px 0 0 0;">'
            . 'Aquest missatge es dirigeix exclusivament al seu destinatari; '
            . 'si no és així, et preguem que ens ho comuniquis i l’esborris. '
            . 'La informació tractada pot ser confidencial i no està permesa '
            . 'la seva comunicació, reproducció o distribució. '
            . 'De conformitat amb el que disposa la normativa vigent en '
            . 'protecció de dades (<em>RGPD</em> i <em>LOPD</em>), '
            . 'les teves dades personals estan incorporades als nostres fitxers '
            . 'amb la finalitat de dur a terme correctament les gestions '
            . 'acadèmiques i administratives i mantenir el contacte amb tu '
            . 'per via correu electrònic. '
            . 'En qualsevol moment pots exercir els teus drets d’accés, '
            . 'rectificació, cancel·lació i oposició escrivint a '
            . 'l’Associació per al Desenvolupament Infantil i Familiar PrisMa '
            . 'a atencio.usuari@formacio.prisma.cat. '
            . 'Consulta l’<a href="https://www.prisma.cat/avis-legal" '
            . 'style="color:#496baa;">Avís legal</a> '
            . 'per a més informació.</p></div>';
    }

    /** Only code-owned, literal icons and destinations may reach this helper. */
    private static function socialIcon(
        string $label, string $imageName, string $link
    ): string {
        return '<a href="' . self::esc($link) . '" title="'
            . self::esc($label) . '" target="_blank" '
            . 'style="display:inline-block;vertical-align:middle;'
            . 'text-decoration:none;margin-right:6px;">'
            . '<img src="https://www.prisma.cat/img/social/firma/'
            . self::esc($imageName) . '.png" alt="' . self::esc($label)
            . '" border="0" height="28" '
            . 'style="height:28px;max-height:28px;border:0;'
            . 'display:inline-block;vertical-align:middle;">'
            . '</a>';
    }

    /**
     * Localized display only. Frozen ledger money remains canonical in SIF.
     */
    private static function displayMoney(string $amount): string
    {
        return preg_match('/^[0-9]{1,10}\\.[0-9]{2}$/D', $amount) === 1
            ? str_replace('.', ',', $amount) : $amount;
    }

    /** Exact cents, never floating point, and null for unverified legacy data. */
    private static function summaryCents(string $amount): ?int
    {
        if (preg_match('/^([0-9]{1,10})\\.([0-9]{2})$/D', $amount, $match) !== 1) {
            return null;
        }
        return (int) $match[1] * 100 + (int) $match[2];
    }

    private static function plain(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) return '';
        $text = trim((string) $value);
        if (strlen($text) > 500 || preg_match('/[\x00-\x1F\x7F]/', $text) === 1) {
            throw new \InvalidArgumentException('Invalid confirmed payment mail field');
        }
        return $text;
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
