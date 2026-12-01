<?php

namespace App\Dashboards\Initiatives\IndustriesCommerceInvestment;

use App\Imports\Initiatives\IndustriesCommerceInvestment\AsaanKarobarCardLinker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// CM Punjab Asaan Karobar Card: every figure of the "Asaan Karobar Card Call Center Feedback" design, worked out
// on the server from the two uploads: the department's list of card holders and our call files. Only the totals
// go to the browser: for all of Punjab and for each district, so the district filter needs no new download. A
// date range is worked out again from the calls in it.
//
// The design's rules, which this follows:
// - Every call counts. A beneficiary is one CNIC, in the district the department's list gives it (a CNIC in the
//   list twice: its first row). A call whose CNIC is not in the list takes the district of its phone number in
//   the list, else the District in the calls file (see AsaanKarobarCardLinker).
// - A beneficiary is reached when at least one call to them connected. The reached are counted from their
//   latest connected call: the one with the latest Date, and of calls on the same day the last in the files.
// - The satisfaction rate comes from the issues: a beneficiary whose latest connected call has an issue in its
//   Remarks is not satisfied, everyone else reached is. "Satisfied with the Programme?" is not used.
// - The answers to "Loan received?", "Type of Business" and "Benefited from the Scheme?" are each
//   beneficiary's latest answer on any call.
class AsaanKarobarCardDashboard
{
    // Raise when the figures are worked out differently, so browsers fetch them again.
    private const DATA_VERSION = 1;

    // Districts with fewer beneficiaries reached are greyed out by the page.
    public const FEW = 100;

    private const CALLS = 'ind_asaan_karobar_card';
    private const LIST = 'ind_asaan_karobar_card_beneficiaries';

    public const NO_DISTRICT = 'District not known';

    // Call Status as the design names it, in its order. Others found in the files follow, as typed; a blank one
    // is "Status not recorded". Capital letters do not matter ("Wrong number" is "Wrong Number").
    private const STATUSES = ['Connected', 'Not Connected', 'Powered Off', 'Concerned Person Not Available', 'Wrong Number'];
    private const NO_STATUS = 'Status not recorded';

    // The answers counted, in the design's order.
    private const LOAN = ['Yes', 'No', 'In process'];
    private const BENEFIT = ['Yes', 'No'];

    // The design's business types, in its order. Others found in the files follow them; "Not recorded" is last.
    private const BUSINESS = ['Trading', 'Services', 'Agriculture', 'Livestock and Agriculture', 'Manufacturing'];
    private const NO_BUSINESS = 'Not recorded';

    // The design's eleven issue groups: [key, name, what it covers].
    public const GROUPS = [
        ['demand', 'Approved amount lower than demanded', 'Got less loan than they applied for, want more, or amount too low for the business'],
        ['second', '2nd installment not received', ''],
        ['less', 'Less or half amount received', 'Received less than approved, or half the amount'],
        ['activ', 'Card activation, PIN or record error', 'Card not activating, PIN/OTP, biometric, card blocked, name or date of birth wrong'],
        ['txn', 'Transaction or POS problem', 'Payment fails, no POS machine with vendors, app/SMS/network problem'],
        ['nomoney', 'Amount not in card / not received', 'Card issued but no money in it, or money never received'],
        ['nocard', 'Card not received or lost', 'Card not delivered yet, lost/stolen, wrong card'],
        ['bank', 'Bank, helpline or charges', 'Helpline not helping, bank not cooperating, deductions, fees, staff misbehaviour'],
        ['dontwant', "Doesn't want the card / loan", "Doesn't want to use the card, the 2nd installment or the loan"],
        ['repay', 'Installment too high / repayment', ''],
        ['other', 'Business loss, flood and other', 'Flood, business closed, fraud, did not apply, needs guidance'],
    ];

    // The group a new label not in the lists below goes in: it still counts as an issue, under its own name.
    private const NEW_LABEL_GROUP = 'other';

    // The design's Remarks labels that are issues, in its order, each with its group. A call's Remarks holds
    // one or more of these, joined by commas.
    public const ISSUE_LABELS = [
        'Amount too low for business' => 'demand',
        'Amount too low for business / Loan not used yet' => 'demand',
        'Demand and approval difference' => 'demand',
        'Wants full amount at once' => 'demand',
        'Wants more loan amount' => 'demand',
        '2nd Installment not received' => 'second',
        'Half Amount received' => 'less',
        'Less Amount received' => 'less',
        'Not satisfied with payment' => 'less',
        'Biometric issue' => 'activ',
        'Card activation issue' => 'activ',
        'Card blocked' => 'activ',
        'Card issue' => 'activ',
        'Date of Birth issue' => 'activ',
        'Name issue' => 'activ',
        'Pin code / OTP issue' => 'activ',
        'Card usable only at Bank of Punjab' => 'txn',
        'Network / App / SMS issue' => 'txn',
        'POS machine not available' => 'txn',
        'Transaction issue' => 'txn',
        'Vendor issue' => 'txn',
        'Amount not available in card' => 'nomoney',
        'Amount not received' => 'nomoney',
        'Card delivery (TCS) issue' => 'nocard',
        'Card lost / stolen' => 'nocard',
        'Card not received yet' => 'nocard',
        'Wrong card received' => 'nocard',
        'Amount deducted from account' => 'bank',
        'Bank deduction / extra charges' => 'bank',
        'Bank not cooperating' => 'bank',
        'Card fee too high' => 'bank',
        'Documentation issue' => 'bank',
        'Helpline issue' => 'bank',
        'Paid installment not showing' => 'bank',
        'Staff misbehaviour / bribery' => 'bank',
        "Don't want 2nd installment" => 'dontwant',
        "Don't want loan / cancelled" => 'dontwant',
        "Don't want to use card" => 'dontwant',
        'Moved abroad / wants to return card' => 'dontwant',
        'Installment amount too high' => 'repay',
        'Installment issue (schedule / recovery)' => 'repay',
        'Animals died / business loss' => 'other',
        'Awareness about payment method needed' => 'other',
        'Business affected by flood' => 'other',
        'Business closed / loss' => 'other',
        'Fraud / Robbery' => 'other',
        'Needs guidance on card use' => 'other',
        'No benefit yet' => 'other',
        'Not applied in the scheme' => 'other',
        'Requests flood relief' => 'other',
        'SOPs changed after applying' => 'other',
    ];

    // The design's Remarks labels that are not an issue.
    public const NOT_ISSUES = [
        'Beneficiary died', 'Business just started', 'Call not connected (not picked / busy)', 'Did not share information',
        'Doubts the call is genuine', 'Golden number', 'Loan not used yet', 'Loan used for home / personal use',
        'More amount received than approved', 'No further need', 'Other / Unclear', 'Satisfied / No issue',
    ];

    public function data(string $from = '', string $to = ''): array
    {
        return Cache::remember(
            'asaan-karobar-card-dashboard:'.$this->version().':'.$from.':'.$to,
            now()->addDay(),
            fn () => $this->build($from, $to)
        );
    }

    // Changes whenever an upload or a deleted file changes what the page shows.
    public function version(): string
    {
        $calls = DB::table(self::CALLS)
            ->selectRaw('COUNT(*) AS n, MAX(id) AS last, COALESCE(SUM(beneficiary_id), 0) AS listed')
            ->first();
        $list = DB::table(self::LIST)->selectRaw('COUNT(*) AS n, MAX(id) AS last')->first();

        return md5(json_encode([self::DATA_VERSION, $calls, $list]));
    }

    // The campaign's totals for the Call Center page: every call, the beneficiaries called (each CNIC once) and
    // the latest call date.
    public function summary(): array
    {
        $totals = DB::table(self::CALLS)
            ->selectRaw('COUNT(*) AS calls, COUNT(DISTINCT cnic) AS people, MAX(call_date) AS last')
            ->first();

        return [
            'calls' => (int) $totals->calls,
            'people' => (int) $totals->people,
            'peopleLabel' => 'beneficiaries',
            'lastCall' => $totals->last === null ? null : substr((string) $totals->last, 0, 10),
        ];
    }

    private function build(string $from, string $to): array
    {
        [$dep, $amount] = $this->listCounts();
        [$labels, $labelGroup] = $this->labels();
        $statuses = self::STATUSES;
        $btypes = self::BUSINESS;

        $agg = ['ALL' => $this->group()];
        foreach ($dep as $district => $count) {
            $agg[$district] ??= $this->group();
            $agg[$district]['dep'] = $count;
        }
        $agg['ALL']['dep'] = array_sum($dep);

        foreach ($this->callsByBeneficiary($from, $to) as $calls) {
            $summary = $this->beneficiary($calls, $statuses, $btypes, $labels, $labelGroup);

            foreach (['ALL', $summary['district']] as $key) {
                $agg[$key] ??= $this->group();
                $this->add($agg[$key], $summary);
            }
        }

        // The lists grew while reading (a new status, label or business type), so every district gets a place for
        // each, in the same order. "Status not recorded" and "Not recorded" come last.
        $groups = count(self::GROUPS);
        foreach ($agg as &$g) {
            $out = array_fill(0, count($statuses) + 1, 0);
            foreach ($g['out'] as $k => $n) {
                $out[$k === 'none' ? count($statuses) : $k] = $n;
            }
            $g['out'] = $out;

            $atom = array_fill(0, count($labels), 0);
            foreach ($g['atom'] as $k => $n) {
                $atom[$k] = $n;
            }
            $g['atom'] = $atom;

            $bt = array_fill(0, count($btypes) + 1, [0, 0, array_fill(0, $groups, 0)]);
            foreach ($g['bt'] as $k => $row) {
                $bt[$k === 'none' ? count($btypes) : $k] = $row;
            }
            $g['bt'] = $bt;
        }
        unset($g);

        $dists = array_keys($agg);
        $dists = array_values(array_filter($dists, fn ($d) => $d !== 'ALL' && $d !== self::NO_DISTRICT));
        sort($dists, SORT_NATURAL | SORT_FLAG_CASE);
        if (isset($agg[self::NO_DISTRICT])) {
            $dists[] = self::NO_DISTRICT;
        }

        return [
            'meta' => [
                'status' => array_merge($statuses, [self::NO_STATUS]),
                'btypes' => array_merge($btypes, [self::NO_BUSINESS]),
                'groups' => self::GROUPS,
                'atoms' => array_map(fn ($label) => [$label, $labelGroup[$label]], $labels),
                'dep_amt_total' => $amount,
                'few' => self::FEW,
                'from' => $from,
                'to' => $to,
                'dated' => $this->datedRange(),
                // Every district in the list or the calls, whatever the dates, for the district filter.
                'districts' => $this->allDistricts(),
            ],
            'dists' => $dists,
            'agg' => $agg,
        ];
    }

    // The list's beneficiaries (each CNIC once, in its first row's district) and their approved loans in all.
    private function listCounts(): array
    {
        $seen = [];
        $dep = [];
        $amount = 0;

        foreach (DB::table(self::LIST)->orderBy('id')->select(['cnic', 'district', 'approved_loan_amount'])->cursor() as $row) {
            $cnic = AsaanKarobarCardLinker::digits($row->cnic);
            $key = $cnic !== '' ? $cnic : 'row'.count($seen);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $district = trim((string) $row->district);
            $district = $district === '' ? self::NO_DISTRICT : $district;
            $dep[$district] = ($dep[$district] ?? 0) + 1;
            $amount += (int) $row->approved_loan_amount;
        }

        return [$dep, $amount];
    }

    // The design's issue labels in its order, then any new label found in the call files, as typed.
    private function labels(): array
    {
        $labels = array_keys(self::ISSUE_LABELS);
        $group = array_map(fn ($key) => array_search($key, array_column(self::GROUPS, 0), true), self::ISSUE_LABELS);
        $other = array_search(self::NEW_LABEL_GROUP, array_column(self::GROUPS, 0), true);
        $known = array_flip(array_merge($labels, self::NOT_ISSUES));

        foreach (DB::table(self::CALLS)->whereNotNull('remarks')->distinct()->pluck('remarks') as $remarks) {
            foreach (self::split($remarks) as $label) {
                if (! isset($known[$label])) {
                    $known[$label] = true;
                    $labels[] = $label;
                    $group[$label] = $other;
                }
            }
        }

        return [$labels, $group];
    }

    // The first and last call dates on file, for the date filter.
    private function datedRange(): array
    {
        $range = DB::table(self::CALLS)
            ->selectRaw('MIN(call_date) AS first, MAX(call_date) AS last, SUM(CASE WHEN call_date IS NULL THEN 1 ELSE 0 END) AS undated')
            ->first();

        return [
            'first' => $range->first === null ? null : substr((string) $range->first, 0, 10),
            'last' => $range->last === null ? null : substr((string) $range->last, 0, 10),
            'undated' => (int) $range->undated,
        ];
    }

    private function allDistricts(): array
    {
        $names = DB::table(self::LIST)->whereNotNull('district')->distinct()->pluck('district')
            ->merge(DB::table(self::CALLS)->whereNotNull('home_district')->distinct()->pluck('home_district'))
            ->map(fn ($d) => trim((string) $d))
            ->filter(fn ($d) => $d !== '')
            ->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();

        if (DB::table(self::CALLS)->whereNull('home_district')->exists() || DB::table(self::LIST)->where(fn ($q) => $q->whereNull('district')->orWhere('district', ''))->exists()) {
            $names[] = self::NO_DISTRICT;
        }

        return $names;
    }

    // The calls in the dates, by beneficiary (CNIC, or phone number when there is no CNIC), oldest first.
    private function callsByBeneficiary(string $from, string $to): \Generator
    {
        $query = DB::table(self::CALLS)
            ->when($from !== '', fn ($q) => $q->where('call_date', '>=', $from))
            ->when($to !== '', fn ($q) => $q->where('call_date', '<=', $to))
            ->orderByRaw("COALESCE(NULLIF(cnic, ''), phone)")
            ->orderBy('id')
            ->select(['id', 'cnic', 'phone', 'call_date', 'call_status', 'loan_received', 'business_type', 'benefited', 'remarks', 'home_district']);

        $current = null;
        $calls = [];

        foreach ($query->cursor() as $call) {
            $key = AsaanKarobarCardLinker::digits($call->cnic);
            $key = $key !== '' ? $key : 'p'.AsaanKarobarCardLinker::phone($call->phone);

            if ($key !== $current && $current !== null) {
                yield $this->ordered($calls);
                $calls = [];
            }

            $current = $key;
            $calls[] = $call;
        }

        if ($calls !== []) {
            yield $this->ordered($calls);
        }
    }

    // Oldest first: by Date, then in the order they are in the files.
    private function ordered(array $calls): array
    {
        usort($calls, fn ($a, $b) => [$a->call_date === null ? 1 : 0, (string) $a->call_date, $a->id] <=> [$b->call_date === null ? 1 : 0, (string) $b->call_date, $b->id]);

        return $calls;
    }

    // One beneficiary's calls, worked out once and added to their district and to all of Punjab.
    private function beneficiary(array $calls, array &$statuses, array &$btypes, array $labels, array $labelGroup): array
    {
        $labelIndex = array_flip($labels);
        $outcomes = [];
        $connected = [];

        foreach ($calls as $call) {
            $outcomes[] = $this->status($call->call_status, $statuses);

            if (strcasecmp(trim((string) $call->call_status), 'Connected') === 0) {
                $connected[] = $call;
            }
        }

        $last = end($calls);
        $summary = [
            'district' => $last->home_district !== null && trim($last->home_district) !== '' ? trim($last->home_district) : self::NO_DISTRICT,
            'n' => count($calls),
            'outcomes' => $outcomes,
            'fb' => $connected !== [],
        ];

        if ($connected === []) {
            return $summary;
        }

        $issuesOf = function (object $call) use ($labelIndex): array {
            $found = [];
            foreach (self::split($call->remarks) as $label) {
                if (isset($labelIndex[$label]) && ! in_array($label, self::NOT_ISSUES, true)) {
                    $found[$labelIndex[$label]] = true;
                }
            }

            return array_keys($found);
        };

        $latest = $issuesOf(end($connected));
        $groups = array_values(array_unique(array_map(fn ($i) => $labelGroup[$labels[$i]], $latest)));
        $earlier = array_slice($connected, 0, -1);
        $earlierIssue = array_filter($earlier, fn ($call) => $issuesOf($call) !== []) !== [];

        // The latest answer to each question, on any call.
        $answer = function (string $column) use ($calls): ?string {
            for ($i = count($calls) - 1; $i >= 0; $i--) {
                $value = trim((string) $calls[$i]->{$column});
                if ($value !== '') {
                    return $value;
                }
            }

            return null;
        };

        $business = $answer('business_type');
        $bi = $business === null ? null : $this->find($business, $btypes);
        if ($business !== null && $bi === null) {
            $btypes[] = $business;
            $bi = count($btypes) - 1;
        }

        // "Loan received?" answers on all calls: "No" before the last answer, and whether that last answer is yes.
        $loanAnswers = array_values(array_filter(array_map(fn ($call) => $this->find((string) $call->loan_received, self::LOAN), $calls), fn ($v) => $v !== null));
        $noFirst = in_array(1, array_slice($loanAnswers, 0, -1), true);

        return $summary + [
            'multi' => count($connected) > 1,
            'atoms' => $latest,
            'groups' => $groups,
            'any' => $latest !== [] || $earlierIssue,
            'loan' => $this->find((string) $answer('loan_received'), self::LOAN),
            'benef' => $this->find((string) $answer('benefited'), self::BENEFIT),
            // null: not recorded, the last business type.
            'bt' => $bi,
            'chg' => [
                (int) ($earlier !== [] && $earlierIssue),
                (int) ($earlier !== [] && $earlierIssue && $latest === []),
                (int) ($earlier !== [] && ! $earlierIssue && $latest !== []),
                (int) $noFirst,
                (int) ($noFirst && end($loanAnswers) === 0),
            ],
        ];
    }

    private function status(?string $status, array &$statuses): int
    {
        $status = trim((string) $status);

        if ($status === '') {
            return -1;
        }

        $index = $this->find($status, $statuses);

        if ($index === null) {
            $statuses[] = $status;
            $index = count($statuses) - 1;
        }

        return $index;
    }

    // The place of $value in $list, whatever its capital letters.
    private function find(string $value, array $list): ?int
    {
        $value = trim($value);

        foreach ($list as $i => $item) {
            if (strcasecmp($item, $value) === 0) {
                return $i;
            }
        }

        return null;
    }

    private function group(): array
    {
        $groups = count(self::GROUPS);

        return [
            'dep' => 0, 'students' => 0, 'calls' => 0, 'fb' => 0, 'iss' => 0, 'anyiss' => 0, 'multi_conn' => 0,
            'out' => [],
            'cat' => array_fill(0, $groups, 0),
            'atom' => [],
            'ncalls' => [0, 0, 0, 0, 0],
            'bt' => [],
            'loan' => [0, 0, 0],
            'benef' => [0, 0],
            'chg' => [0, 0, 0, 0, 0],
        ];
    }

    private function add(array &$g, array $summary): void
    {
        $groups = count(self::GROUPS);

        $g['students']++;
        $g['calls'] += $summary['n'];
        $g['ncalls'][min($summary['n'], 5) - 1]++;

        foreach ($summary['outcomes'] as $outcome) {
            // "Status not recorded" is placed after every status once all are known (see build()).
            $key = $outcome === -1 ? 'none' : $outcome;
            $g['out'][$key] = ($g['out'][$key] ?? 0) + 1;
        }

        if (! $summary['fb']) {
            return;
        }

        $g['fb']++;
        $g['multi_conn'] += (int) $summary['multi'];

        $issue = $summary['atoms'] !== [];
        $g['iss'] += (int) $issue;
        $g['anyiss'] += (int) $summary['any'];

        foreach ($summary['atoms'] as $i) {
            $g['atom'][$i] = ($g['atom'][$i] ?? 0) + 1;
        }
        foreach ($summary['groups'] as $k) {
            $g['cat'][$k]++;
        }

        $b = $summary['bt'] ?? 'none';
        $g['bt'][$b] ??= [0, 0, array_fill(0, $groups, 0)];
        $g['bt'][$b][0]++;
        $g['bt'][$b][1] += (int) $issue;
        foreach ($summary['groups'] as $k) {
            $g['bt'][$b][2][$k]++;
        }

        if ($summary['loan'] !== null) {
            $g['loan'][$summary['loan']]++;
        }
        if ($summary['benef'] !== null) {
            $g['benef'][$summary['benef']]++;
        }
        foreach ($summary['chg'] as $k => $v) {
            $g['chg'][$k] += $v;
        }
    }

    // A call's Remarks as its labels: one or more, joined by commas.
    public static function split(?string $remarks): array
    {
        if ($remarks === null) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $remarks)), fn ($label) => $label !== ''));
    }
}
