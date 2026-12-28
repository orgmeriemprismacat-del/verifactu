<?php
declare(strict_types=1);

/** Pure calendar and navigation helpers for the original academic modal. */
final class IntranetEnrollmentCourseNavigation
{
    public static function positiveId(mixed $value): ?string
    {
        if (!is_int($value) && !is_string($value)) return null;
        $id = (string) $value;
        return preg_match('/^[1-9][0-9]{0,18}$/D', $id) === 1 ? $id : null;
    }

    private static function day(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D', $value) !== 1) return null;
        $raw = substr($value, 0, 10);
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $raw, new DateTimeZone('Europe/Madrid'));
        return $day !== false && $day->format('Y-m-d') === $raw ? $day : null;
    }

    /** Modal summary is a state, not a countdown. Keep timing() for legacy consumers. */
    public static function status(mixed $start, mixed $end, ?DateTimeImmutable $today = null): string
    {
        $i=self::day($start);$f=self::day($end);
        if ($i===null || $f===null || $i>$f) return 'No disponible';
        $now=$today===null ? new DateTimeImmutable('today',new DateTimeZone('Europe/Madrid'))
            : $today->setTimezone(new DateTimeZone('Europe/Madrid'))->setTime(0,0);
        return $now<$i?'Pendent de començar':($now>$f?'Acabat':'En curs');
    }

    public static function timing(mixed $start, mixed $end, ?DateTimeImmutable $today = null): string
    {
        $i = self::day($start);
        $f = self::day($end);
        if ($i === null || $f === null || $i > $f) return 'Dates del curs no disponibles.';
        $now = $today === null ? new DateTimeImmutable('today', new DateTimeZone('Europe/Madrid'))
            : $today->setTimezone(new DateTimeZone('Europe/Madrid'))->setTime(0, 0);
        if ($now == $i) return 'El curs comença avui.';
        if ($now == $f) return 'El curs acaba avui.';
        if ($now < $i) {
            $days = $now->diff($i)->days;
            return ($days === 1 ? 'Falta 1 dia' : 'Falten ' . $days . ' dies') . ' per començar el curs.';
        }
        if ($now < $f) {
            $days = $i->diff($now)->days;
            return ($days === 1 ? 'Ha passat 1 dia' : 'Han passat ' . $days . ' dies') . ' des que ha començat el curs.';
        }
        $d = $f->diff($now);
        $parts = [];
        if ($d->y > 0) $parts[] = $d->y . ($d->y === 1 ? ' any' : ' anys');
        if ($d->m > 0) $parts[] = $d->m . ($d->m === 1 ? ' mes' : ' mesos');
        if ($d->d > 0) $parts[] = $d->d . ($d->d === 1 ? ' dia' : ' dies');
        $last = array_pop($parts);
        $elapsed = $parts === [] ? $last : implode(', ', $parts) . ' i ' . $last;
        $singular = $parts === [] && ($last === '1 dia' || $last === '1 mes' || $last === '1 any');
        return ($singular ? 'Ha passat ' : 'Han passat ') . $elapsed . ' des que ha acabat el curs.';
    }

    /** Fixed current-campus routes from the legacy JS; no caller-supplied host. */
    public static function links(array $campus): array
    {
        $course = in_array($campus['status'] ?? null, ['course', 'ready'], true)
            ? self::positiveId($campus['course_id'] ?? null) : null;
        $user = $course !== null && ($campus['status'] ?? null) === 'ready'
            ? self::positiveId($campus['user_id'] ?? null) : null;
        $base = 'https://campus.prisma.cat';
        return [
            ['label' => 'Usuaris inscrits al Moodle', 'icon' => 'fas fa-users', 'url' => $course === null ? null : $base . '/user/index.php?id=' . $course],
            ['label' => 'Qualificacions de l’alumne', 'icon' => 'fas fa-user-graduate', 'url' => $user === null ? null : $base . '/course/user.php?mode=grade&id=' . $course . '&user=' . $user],
            ['label' => 'Participacions de l’alumne', 'icon' => 'fas fa-comments', 'url' => $user === null ? null : $base . '/report/outline/user.php?id=' . $user . '&course=' . $course . '&mode=complete'],
            ['label' => 'Accés al curs del Moodle', 'icon' => 'fas fa-graduation-cap', 'url' => $course === null ? null : $base . '/course/view.php?id=' . $course],
            // Do not link DEV to the old production Intranet page. Enable only
            // when the same-origin target is migrated and access is verified.
            ['label' => 'Dades del curs a la intranet', 'icon' => 'fas fa-book', 'url' => null],
        ];
    }
}
