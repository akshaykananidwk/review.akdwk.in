<?php
declare(strict_types=1);

require_once __DIR__ . '/VisitService.php';
require_once __DIR__ . '/../helpers/settings_helper.php';

/**
 * All figures of Admin > Reports, for one period.
 * -------------------------------------------------------------------
 * Two words are used the same way everywhere:
 *
 *   scan    the review page of a business was opened. A refresh is one
 *           more scan.
 *   person  the same phone at the same business on the same day, however
 *           often it refreshed.
 *
 * Robots (link previews, search engines) are left out of both.
 */
final class ReportService
{
    public const PRESETS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'week' => 'Last 7 days',
        '30days' => 'Last 30 days',
        'month' => 'This month',
        'last_month' => 'Last month',
        '3months' => 'Last 3 months',
        'year' => 'This year',
        'all' => 'All time',
        'custom' => 'Own dates',
    ];

    /** Shown side by side at the top, whatever period is chosen. */
    private const AT_A_GLANCE = ['today', 'yesterday', 'week', '30days', 'month', 'year', 'all'];

    private const QUIET_DAYS = 14;

    private const PRESSED_GOOGLE = "(flow_type = 'google_redirect' AND completed_at IS NOT NULL)";
    private const PAID_AT = 'COALESCE(paid_at, updated_at)';
    private const NOTHING = ['visitors' => 0, 'views' => 0, 'scans' => 0, 'people' => 0, 'google' => 0, 'feedback' => 0, 'businesses' => 0, 'income' => 0];

    /** @var array<int,array<string,mixed>>|null one row per day and business */
    private ?array $scanDays = null;
    /** @var array<string,array<string,int>>|null all figures by day */
    private ?array $days = null;

    public function __construct(private PDO $pdo, private DateTimeImmutable $now)
    {
    }

    /**
     * The chosen period and the one before it, which ends at the same time
     * of day: today until 3 pm is compared with yesterday until 3 pm.
     * "to" is the first moment that is no longer part of it.
     *
     * @return array{key:string,label:string,from:DateTimeImmutable,to:DateTimeImmutable,before_from:?DateTimeImmutable,before_to:?DateTimeImmutable}
     */
    public function period(string $key, string $from = '', string $to = ''): array
    {
        $today = $this->now->setTime(0, 0);
        $end = $today->modify('+1 day');
        $key = isset(self::PRESETS[$key]) ? $key : '30days';
        [$start, $stop] = match ($key) {
            'today' => [$today, $end],
            'yesterday' => [$today->modify('-1 day'), $today],
            'week' => [$today->modify('-6 days'), $end],
            '30days' => [$today->modify('-29 days'), $end],
            'month' => [$today->modify('first day of this month'), $end],
            'last_month' => [$today->modify('first day of last month'), $today->modify('first day of this month')],
            '3months' => [$today->modify('first day of -2 months'), $end],
            'year' => [$today->setDate((int)$today->format('Y'), 1, 1), $end],
            'all' => [$this->firstDay(), $end],
            'custom' => $this->ownDates($from, $to),
        };

        $before = [null, null];
        if ($key !== 'all') {
            $shift = '-' . (int)$start->diff($stop)->days . ' days';
            $before = [$start->modify($shift), min($stop, $this->now)->modify($shift)];
        }
        return [
            'key' => $key,
            'label' => self::PRESETS[$key],
            'from' => $start,
            'to' => $stop,
            'before_from' => $before[0],
            'before_to' => $before[1],
        ];
    }

    /** @return array<string,int> the headline figures of one period */
    public function headline(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $sum = self::NOTHING;
        foreach ($this->days() as $day => $figures) {
            if ($day >= $from->format('Y-m-d') && $day < $to->format('Y-m-d')) {
                foreach ($figures as $name => $n) {
                    $sum[$name] += $n;
                }
            }
        }
        // The last day only until this time, for a fair comparison.
        $midnight = $to->setTime(0, 0);
        if ($to > $midnight) {
            foreach ($this->count(max($from, $midnight), $to, "'x'")['x'] ?? [] as $name => $n) {
                $sum[$name] += $n;
            }
        }
        return $sum;
    }

    /** @return array<string,array{label:string,figures:array<string,int>}> */
    public function atAGlance(): array
    {
        $out = [];
        foreach (self::AT_A_GLANCE as $key) {
            $p = $this->period($key);
            $out[$key] = ['label' => $p['label'], 'figures' => $this->headline($p['from'], $p['to'])];
        }
        return $out;
    }

    /**
     * The same figures hour by hour, day by day or month by month,
     * whichever suits the length of the period. Empty ones are included.
     *
     * @return array{unit:string,rows:array<string,array<string,int|string>>}
     */
    public function timeline(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $days = (int)$from->diff($to)->days;
        [$unit, $php, $label, $step] = match (true) {
            $days <= 1 => ['hour', 'Y-m-d H', 'g a', '+1 hour'],
            $days <= 92 => ['day', 'Y-m-d', 'j M', '+1 day'],
            default => ['month', 'Y-m', 'M y', '+1 month'],
        };

        $rows = [];
        $at = $unit === 'month' ? $from->modify('first day of this month') : $from;
        for ($end = min($to, $this->now); $at < $end; $at = $at->modify($step)) {
            $rows[$at->format($php)] = ['label' => $at->format($label)] + self::NOTHING;
        }

        $found = $unit === 'hour'
            ? $this->count($from, $to, "DATE_FORMAT(%s, '%%Y-%%m-%%d %%H')")
            : $this->days();
        foreach ($found as $when => $figures) {
            $slot = $unit === 'month' ? substr($when, 0, 7) : $when;
            if (isset($rows[$slot]) && $when >= $from->format('Y-m-d') && $when < $to->format('Y-m-d')) {
                foreach ($figures as $name => $n) {
                    $rows[$slot][$name] += $n;
                }
            }
        }
        return ['unit' => $unit, 'rows' => $rows];
    }

    /** @return array<string,mixed> who opened the public website */
    public function website(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $p = $this->bounds($from, $to);
        $in = 'created_at >= ? AND created_at < ?';

        $sources = [];
        foreach ($this->rows("
            SELECT source, COUNT(DISTINCT visitor_key) AS visitors, COUNT(*) AS views,
                   COUNT(DISTINCT CASE WHEN path = '/register.php' THEN visitor_key END) AS form
            FROM site_visits WHERE {$in} GROUP BY source ORDER BY visitors DESC, views DESC", $p) as $r) {
            $sources[(string)$r['source']] = ['visitors' => (int)$r['visitors'], 'views' => (int)$r['views'], 'form' => (int)$r['form'], 'joined' => 0, 'paid' => 0, 'income' => 0];
        }
        foreach ($this->joinedBySource($from, $to) as $source => $r) {
            $sources[$source] = array_merge($sources[$source] ?? ['visitors' => 0, 'views' => 0, 'form' => 0], $r);
        }

        $since = (string)$this->value('SELECT MIN(created_at) FROM site_visits');
        return [
            'sources' => $sources,
            'details' => $this->rows("
                SELECT source, detail, COUNT(DISTINCT visitor_key) AS visitors
                FROM site_visits WHERE {$in} AND detail IS NOT NULL
                GROUP BY source, detail ORDER BY visitors DESC LIMIT 15", $p),
            'pages' => $this->rows("
                SELECT path, COUNT(DISTINCT visitor_key) AS visitors, COUNT(*) AS views
                FROM site_visits WHERE {$in} GROUP BY path ORDER BY visitors DESC, views DESC LIMIT 15", $p),
            'devices' => $this->rows("
                SELECT device, COUNT(DISTINCT visitor_key) AS visitors
                FROM site_visits WHERE {$in} GROUP BY device ORDER BY visitors DESC", $p),
            'since' => $since === '' ? null : new DateTimeImmutable($since),
            // Before that only the home page was counted, robots included.
            'old_home_opens' => (int)$this->value('
                SELECT COALESCE(SUM(visits), 0) FROM ak_daily_visits
                WHERE visit_date >= ? AND visit_date < ? AND visit_date < ?',
                [$from->format('Y-m-d'), $to->format('Y-m-d'), $since === '' ? $to->format('Y-m-d') : substr($since, 0, 10)]),
        ];
    }

    /** @return array<string,mixed> what happened after a QR code was scanned */
    public function qr(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $stars = array_fill_keys([5, 4, 3, 2, 1], 0);
        $weekdays = array_fill(0, 7, 0); // 0 = Monday
        $people = $pressed = 0;
        foreach ($this->scanDaysWithin($from, $to) as $r) {
            $people += $r['people'];
            $pressed += $r['pressed'];
            foreach ($stars as $star => $n) {
                $stars[$star] = $n + $r['star' . $star];
            }
            $weekdays[(int)date('N', strtotime((string)$r['day'])) - 1] += $r['scans'];
        }
        $hours = array_fill(0, 24, 0);
        foreach ($this->rows('SELECT HOUR(created_at) AS h, COUNT(*) AS scans FROM review_sessions WHERE created_at >= ? AND created_at < ? AND ' . $this->notRobot() . ' GROUP BY h', $this->bounds($from, $to)) as $r) {
            $hours[(int)$r['h']] = (int)$r['scans'];
        }
        return [
            'steps' => ['people' => $people, 'rated' => array_sum($stars), 'happy' => $stars[5] + $stars[4], 'google' => $pressed],
            'stars' => $stars,
            'hours' => $hours,
            'weekdays' => $weekdays,
        ];
    }

    /** @return array<int,array<string,mixed>> every business, the busiest first */
    public function businesses(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $scans = [];
        foreach ($this->scanDaysWithin($from, $to) as $r) {
            $sum = $scans[$r['client_id']] ?? ['scans' => 0, 'people' => 0, 'google' => 0];
            $scans[$r['client_id']] = ['scans' => $sum['scans'] + $r['scans'], 'people' => $sum['people'] + $r['people'], 'google' => $sum['google'] + $r['presses']];
        }

        $p = $this->bounds($from, $to);
        $list = $this->rows('
            SELECT c.id, c.business_name, c.mobile, c.city, c.wallet_balance, c.subscription_valid_until, c.is_active, bc.category_name,
                   COALESCE(f.messages, 0) AS feedback, COALESCE(w.credits, 0) AS credits,
                   (SELECT MAX(l.created_at) FROM review_sessions l WHERE l.client_id = c.id) AS last_scan
            FROM clients c
            LEFT JOIN business_categories bc ON bc.id = c.category_id
            LEFT JOIN (
                SELECT client_id, COUNT(*) AS messages FROM internal_feedback WHERE created_at >= ? AND created_at < ? GROUP BY client_id
            ) f ON f.client_id = c.id
            LEFT JOIN (
                SELECT client_id, SUM(amount) AS credits FROM wallet_transactions
                WHERE created_at >= ? AND created_at < ? AND txn_type = \'debit\' AND source = \'review_deduction\' GROUP BY client_id
            ) w ON w.client_id = c.id
            ORDER BY c.business_name', [...$p, ...$p]);
        foreach ($list as &$business) {
            $business += $scans[(int)$business['id']] ?? ['scans' => 0, 'people' => 0, 'google' => 0];
        }
        unset($business);
        usort($list, static fn(array $a, array $b): int => [$b['people'], $b['scans']] <=> [$a['people'], $a['scans']]);
        return $list;
    }

    /** @return array<string,mixed> recharges and plans */
    public function money(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $p = $this->bounds($from, $to);
        $paid = "status = 'paid' AND " . self::PAID_AT . ' >= ? AND ' . self::PAID_AT . ' < ?';
        return [
            'plans' => $this->rows("
                SELECT COALESCE(p.name, 'Recharge') AS name, COUNT(*) AS sold, SUM(t.amount_inr) AS income
                FROM (SELECT plan_id, amount_inr FROM payment_transactions WHERE {$paid}) t
                LEFT JOIN payment_plans p ON p.id = t.plan_id
                GROUP BY name
                UNION ALL
                SELECT CONCAT(COALESCE(p.name, 'Plan'), ' (subscription)') AS name, COUNT(*) AS sold, SUM(t.amount_inr) AS income
                FROM (SELECT subscription_plan_id, amount_inr FROM subscription_orders WHERE {$paid}) t
                LEFT JOIN subscription_plans p ON p.id = t.subscription_plan_id
                GROUP BY name
                ORDER BY income DESC", [...$p, ...$p]),
            'credits_used' => (int)$this->value("SELECT COALESCE(SUM(amount), 0) FROM wallet_transactions WHERE created_at >= ? AND created_at < ? AND txn_type = 'debit' AND source = 'review_deduction'", $p),
            'credits_added' => (int)$this->value("SELECT COALESCE(SUM(amount), 0) FROM wallet_transactions WHERE created_at >= ? AND created_at < ? AND txn_type = 'credit'", $p),
        ];
    }

    /**
     * Businesses that need a phone call today. Not tied to the period.
     *
     * @return array<string,array<int,array<string,mixed>>>
     */
    public function toCall(): array
    {
        $today = $this->now->format('Y-m-d');
        $lowWallet = (int)getSystemSetting($this->pdo, 'wallet_low_balance_threshold', '0');
        if ($lowWallet <= 0) {
            $lowWallet = 5 * max(1, (int)getSystemSetting($this->pdo, 'price_per_review', '1'));
        }
        $who = 'SELECT c.id, c.business_name, c.mobile, c.city,';
        $running = 'c.is_active = 1 AND c.subscription_valid_until >= ?';

        return [
            'unfinished_payment' => $this->rows("{$who} MAX(t.created_at) AS note
                FROM clients c INNER JOIN payment_transactions t ON t.client_id = c.id
                WHERE t.status IN ('created', 'failed') AND t.created_at >= ?
                  AND NOT EXISTS (SELECT 1 FROM payment_transactions ok WHERE ok.client_id = c.id AND ok.status = 'paid' AND ok.created_at >= t.created_at)
                GROUP BY c.id, c.business_name, c.mobile, c.city ORDER BY note DESC", [$this->now->modify('-30 days')->format('Y-m-d H:i:s')]),
            'never_paid' => $this->rows("{$who} c.created_at AS note FROM clients c
                WHERE c.is_active = 1 AND c.subscription_valid_until IS NULL ORDER BY c.created_at DESC"),
            'plan_ending' => $this->rows("{$who} c.subscription_valid_until AS note FROM clients c
                WHERE c.is_active = 1 AND c.subscription_valid_until BETWEEN ? AND ? ORDER BY note",
                [$this->now->modify('-60 days')->format('Y-m-d'), $this->now->modify('+7 days')->format('Y-m-d')]),
            'low_wallet' => $this->rows("{$who} c.wallet_balance AS note FROM clients c
                WHERE {$running} AND c.wallet_balance < ? ORDER BY c.wallet_balance", [$today, $lowWallet]),
            'quiet' => $this->rows("{$who} (SELECT MAX(l.created_at) FROM review_sessions l WHERE l.client_id = c.id) AS note FROM clients c
                WHERE {$running} AND c.created_at < ?
                  AND NOT EXISTS (SELECT 1 FROM review_sessions s WHERE s.client_id = c.id AND s.created_at >= ?)
                ORDER BY note DESC",
                [$today, ...array_fill(0, 2, $this->now->modify('-' . self::QUIET_DAYS . ' days')->format('Y-m-d H:i:s'))]),
        ];
    }

    /**
     * Where to put the effort, in the owner's language. Only says what the
     * figures show, and stays silent when there are too few of them.
     *
     * @param array<string,mixed> $web  website()
     * @param array<string,mixed> $qr   qr()
     * @param array<string,array<int,mixed>> $call toCall()
     * @return array<int,array{title:string,text:string}>
     */
    public static function advice(array $web, array $qr, array $call): array
    {
        $out = [];
        $visitors = array_sum(array_column($web['sources'], 'visitors'));

        $best = null;
        $nobodyJoined = [];
        foreach ($web['sources'] as $name => $s) {
            if ($name === VisitService::DIRECT || $s['visitors'] < 20) {
                continue;
            }
            // Who paid counts first; joining alone only decides when nobody did.
            $rate = [$s['paid'] / $s['visitors'], $s['joined'] / $s['visitors']];
            if ($s['joined'] > 0 && ($best === null || $rate > $best[1])) {
                $best = [$name, $rate, $s];
            }
            if ($s['joined'] === 0 && $s['visitors'] >= 50) {
                $nobodyJoined[] = "{$name} ({$s['visitors']} લોકો)";
            }
        }
        if ($nobodyJoined !== []) {
            $out[] = ['title' => 'અહીંથી લોકો આવે છે, પણ કોઈ જોડાતું નથી', 'text' => implode(', ', $nobodyJoined) . '. ત્યાં મૂકેલી પોસ્ટ કે જાહેરાતનું લખાણ બદલી જુઓ, અને લિંક સીધી Register પેજની આપો.'];
        }
        if ($best !== null) {
            $paid = $best[2]['paid'] > 0 ? "{$best[2]['paid']} એ પૈસા ભર્યા" : 'હજી કોઈએ પૈસા ભર્યા નથી';
            array_unshift($out, ['title' => "સૌથી સારું પરિણામ: {$best[0]}", 'text' => "{$best[2]['visitors']} લોકોમાંથી {$best[2]['joined']} બિઝનેસ જોડાયા, {$paid}. વધારે મહેનત અહીં કરવા જેવી છે."]);
        }

        $form = array_sum(array_column($web['sources'], 'form'));
        // Only those who came through the website: a reseller does not fill in this form.
        $joined = array_sum(array_map(static fn(array $s): int => $s['form'] > 0 ? $s['joined'] : 0, $web['sources']));
        if ($form >= 20 && $joined / $form < 0.2) {
            $out[] = ['title' => 'Register પેજ પરથી લોકો પાછા જાય છે', 'text' => "{$form} લોકોએ Register પેજ ખોલ્યું, પણ {$joined} જ જોડાયા. આવા લોકોને ફોન કે WhatsApp થી મદદ મળે એવું કરો."];
        }

        $names = [
            'unfinished_payment' => ['%d બિઝનેસે પેમેન્ટ શરૂ કર્યું, પણ પૂરું ન કર્યું', 'આ લોકો રિચાર્જ કરવા તૈયાર હતા. સૌથી પહેલો ફોન એમને કરો.'],
            'never_paid' => ['%d બિઝનેસ જોડાયા, પણ હજી એક પણ રિચાર્જ નથી કર્યું', 'એમનો QR ચાલુ નથી. ફોન કરીને પહેલું રિચાર્જ કરાવો.'],
            'plan_ending' => ['%d બિઝનેસનો પ્લાન પૂરો થયો છે કે 7 દિવસમાં થશે', 'જૂના ગ્રાહકને ચાલુ રાખવો નવો ગ્રાહક શોધવા કરતાં સહેલો છે.'],
            'low_wallet' => ['%d બિઝનેસનું Wallet ખાલી થવા આવ્યું છે', 'Wallet ખાલી થશે એટલે એમના ગ્રાહકને લખાણ દેખાતું બંધ થઈ જશે.'],
            'quiet' => ['%d ચાલુ બિઝનેસમાં ' . self::QUIET_DAYS . ' દિવસથી એક પણ સ્કેન નથી', 'સ્ટેન્ડી કાઉન્ટર પર મૂકેલી છે કે નહીં તે પૂછો.'],
        ];
        foreach ($names as $key => [$title, $text]) {
            if (count($call[$key] ?? []) > 0) {
                $out[] = ['title' => sprintf($title, count($call[$key])), 'text' => $text . ' નામ અને નંબર નીચે "Whom to call" માં છે.'];
            }
        }

        $steps = $qr['steps'];
        if ($steps['people'] >= 30 && $steps['rated'] / $steps['people'] < 0.5) {
            $out[] = ['title' => 'QR ખોલીને અડધાથી વધારે લોકો સ્ટાર આપતા નથી', 'text' => "{$steps['people']} લોકોએ QR ખોલ્યો, {$steps['rated']} એ સ્ટાર આપ્યા. દુકાનદાર ગ્રાહકને ત્યાં જ સ્ટાર આપવાનું કહે તો ફેર પડશે."];
        }
        if ($steps['happy'] >= 30 && $steps['google'] / $steps['happy'] < 0.5) {
            $out[] = ['title' => '4-5 સ્ટાર આપનારા અડધાથી વધારે Google સુધી જતા નથી', 'text' => "{$steps['happy']} માંથી {$steps['google']} એ Google બટન દબાવ્યું. દુકાનદારને કહો કે ગ્રાહકને છેલ્લું બટન દબાવવાનું યાદ કરાવે."];
        }
        if ($visitors < 20) {
            $out[] = ['title' => 'વેબસાઈટના આંકડા હજી ઓછા છે', 'text' => "આ સમયમાં {$visitors} મુલાકાતી નોંધાયા છે. કઈ જગ્યાએ મહેનત કરવી તે કહેવા માટે થોડા દિવસ વધારે જોઈશે. ત્યાં સુધી નીચેની \"Links to share\" વાળી લિંક વાપરો."];
        }
        return $out;
    }

    /** @return array<string,array{joined:int,paid:int,income:int}> new businesses by where they came from */
    private function joinedBySource(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $out = [];
        foreach ($this->rows("
            SELECT CASE WHEN c.reseller_id IS NOT NULL THEN 'Added by a reseller' ELSE COALESCE(c.signup_source, 'Not recorded') END AS source,
                   COUNT(*) AS joined, SUM(c.income > 0) AS paid, SUM(c.income) AS income
            FROM (
                SELECT n.reseller_id, n.signup_source,
                       (SELECT COALESCE(SUM(p.amount_inr), 0) FROM payment_transactions p WHERE p.client_id = n.id AND p.status = 'paid')
                       + (SELECT COALESCE(SUM(o.amount_inr), 0) FROM subscription_orders o WHERE o.client_id = n.id AND o.status = 'paid') AS income
                FROM clients n WHERE n.created_at >= ? AND n.created_at < ?
            ) c
            GROUP BY source ORDER BY joined DESC", $this->bounds($from, $to)) as $r) {
            $out[(string)$r['source']] = ['joined' => (int)$r['joined'], 'paid' => (int)$r['paid'], 'income' => (int)$r['income']];
        }
        return $out;
    }

    /** @return array<string,array<string,int>> all figures of every day there has been */
    private function days(): array
    {
        if ($this->days === null) {
            $this->days = $this->count(new DateTimeImmutable('2000-01-01'), $this->now->setTime(0, 0)->modify('+1 day'), 'DATE(%s)', false);
            foreach ($this->scanDays() as $r) {
                $day = (string)$r['day'];
                $this->days[$day] ??= self::NOTHING;
                $this->days[$day]['scans'] += $r['scans'];
                $this->days[$day]['people'] += $r['people'];
                $this->days[$day]['google'] += $r['presses'];
            }
            ksort($this->days);
        }
        return $this->days;
    }

    /**
     * Count straight from the tables, in groups.
     *
     * @param string $slot SQL for the group; %s stands for the time column
     * @return array<string,array<string,int>>
     */
    private function count(DateTimeImmutable $from, DateTimeImmutable $to, string $slot, bool $withScans = true): array
    {
        $p = $this->bounds($from, $to);
        $created = sprintf($slot, 'created_at') . ' AS slot';
        $paid = sprintf($slot, self::PAID_AT) . ' AS slot';
        $when = 'WHERE created_at >= ? AND created_at < ?';
        $whenPaid = "WHERE status = 'paid' AND " . self::PAID_AT . ' >= ? AND ' . self::PAID_AT . ' < ?';
        $parts = [
            "SELECT {$created}, COUNT(DISTINCT visitor_key) AS visitors, COUNT(*) AS views FROM site_visits {$when} GROUP BY slot",
            "SELECT {$created}, COUNT(*) AS feedback FROM internal_feedback {$when} GROUP BY slot",
            "SELECT {$created}, COUNT(*) AS businesses FROM clients {$when} GROUP BY slot",
            "SELECT {$paid}, SUM(amount_inr) AS income FROM payment_transactions {$whenPaid} GROUP BY slot",
            "SELECT {$paid}, SUM(amount_inr) AS income FROM subscription_orders {$whenPaid} GROUP BY slot",
        ];
        if ($withScans) {
            $parts[] = "SELECT {$created}, COUNT(*) AS scans, COUNT(DISTINCT client_id, ip_address, user_agent) AS people, SUM(" . self::PRESSED_GOOGLE . ") AS google FROM review_sessions {$when} AND " . $this->notRobot() . ' GROUP BY slot';
        }

        $out = [];
        foreach ($parts as $sql) {
            foreach ($this->rows($sql, $p) as $r) {
                $key = (string)$r['slot'];
                unset($r['slot']);
                $out[$key] ??= self::NOTHING;
                foreach ($r as $name => $n) {
                    $out[$key][$name] += (int)$n;
                }
            }
        }
        return $out;
    }

    /**
     * Scans per day and business. Finished days are added up once and kept
     * in scan_days. The last two days are always counted afresh, because a
     * customer may press the Google button some hours after the scan.
     *
     * @return array<int,array<string,mixed>>
     */
    private function scanDays(): array
    {
        if ($this->scanDays !== null) {
            return $this->scanDays;
        }
        // One row per person first, so that a refresh counts as a scan but
        // never as another person or another rating.
        $count = '
            SELECT day, client_id, SUM(scans) AS scans, COUNT(*) AS people, SUM(presses) AS presses, SUM(presses > 0) AS pressed,
                   COALESCE(SUM(star = 5), 0) AS star5, COALESCE(SUM(star = 4), 0) AS star4, COALESCE(SUM(star = 3), 0) AS star3,
                   COALESCE(SUM(star = 2), 0) AS star2, COALESCE(SUM(star = 1), 0) AS star1
            FROM (
                SELECT DATE(created_at) AS day, client_id, COUNT(*) AS scans, MAX(customer_rating) AS star, SUM(' . self::PRESSED_GOOGLE . ') AS presses
                FROM review_sessions
                WHERE created_at >= ? AND created_at < ? AND ' . $this->notRobot() . '
                GROUP BY day, client_id, ip_address, user_agent
            ) person
            GROUP BY day, client_id';

        $open = $this->now->setTime(0, 0)->modify('-1 day');
        $last = (string)$this->value('SELECT MAX(day) FROM scan_days');
        $next = $last === '' ? new DateTimeImmutable('2000-01-01') : (new DateTimeImmutable($last))->modify('+1 day');
        if ($next < $open) {
            $this->pdo->prepare('INSERT IGNORE INTO scan_days (day, client_id, scans, people, presses, pressed, star5, star4, star3, star2, star1) ' . $count)
                ->execute($this->bounds($next, $open));
        }

        $rows = array_merge(
            $this->rows('SELECT * FROM scan_days WHERE day < ?', [$open->format('Y-m-d')]),
            $this->rows($count, $this->bounds($open, $open->modify('+2 days')))
        );
        foreach ($rows as &$row) {
            $day = $row['day'];
            $row = ['day' => $day] + array_map('intval', $row);
        }
        unset($row);
        return $this->scanDays = $rows;
    }

    /** @return array<int,array<string,mixed>> */
    private function scanDaysWithin(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        [$a, $b] = [$from->format('Y-m-d'), $to->format('Y-m-d')];
        return array_filter($this->scanDays(), static fn(array $r): bool => $r['day'] >= $a && $r['day'] < $b);
    }

    private function firstDay(): DateTimeImmutable
    {
        $first = array_key_first($this->days());
        return $first === null ? $this->now->setTime(0, 0) : new DateTimeImmutable($first);
    }

    /** @return array{0:DateTimeImmutable,1:DateTimeImmutable} */
    private function ownDates(string $from, string $to): array
    {
        $today = $this->now->setTime(0, 0);
        $read = static fn(string $d, DateTimeImmutable $else): DateTimeImmutable =>
            preg_match('~^\d{4}-\d{2}-\d{2}$~', $d) ? (DateTimeImmutable::createFromFormat('!Y-m-d', $d) ?: $else) : $else;
        $a = min($read($from, $today->modify('-6 days')), $today);
        $b = min($read($to, $today), $today);
        return $a <= $b ? [$a, $b->modify('+1 day')] : [$b, $a->modify('+1 day')];
    }

    private function notRobot(): string
    {
        return "COALESCE(user_agent, '') NOT REGEXP '" . VisitService::ROBOTS . "'";
    }

    /** @return array{0:string,1:string} */
    private function bounds(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')];
    }

    /** @return array<int,array<string,mixed>> */
    private function rows(string $sql, array $params = []): array
    {
        $s = $this->pdo->prepare($sql);
        $s->execute($params);
        return $s->fetchAll();
    }

    /** @return array<string,mixed> */
    private function row(string $sql, array $params = []): array
    {
        return $this->rows($sql, $params)[0] ?? [];
    }

    private function value(string $sql, array $params = []): mixed
    {
        $row = $this->row($sql, $params);
        return $row === [] ? null : reset($row);
    }
}
