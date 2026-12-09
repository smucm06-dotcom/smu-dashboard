<?php

namespace App\Dashboards\Initiatives\HousingUrbanDevelopment;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Apni Chhat Apna Ghar: every figure of the "Apni Chhat Apna Ghar Call Center Feedback" design, worked out on the
// server from the two uploads: our call files and the department's list of loan beneficiaries. Only the totals go
// to the browser, for all of Punjab and for each district, so the district filter needs no new download. Each
// call is read once per set of files (prepared()); a date range (the Call Date) only adds up the calls in it.
//
// The design's rules, which this follows (checked against the design's own figures for all of Punjab, every
// district, every round and every answer, 4 Dec 2026):
// - Calls were made in rounds, each asking its own questions ("Survey Form": 1st, 2nd or 3rd question set). Every
//   call counts on its own; a round's figures come only from its calls.
// - A beneficiary is one CNIC. A call counts in the district of the department's list for the same CNIC; a CNIC
//   not in the list keeps the call's own district. A beneficiary counts in the district of their first call.
// - A call gave feedback when it connected, the person did not say they never applied, cancelled or did not want
//   the loan (Remarks), and the CNIC is in the department's list.
// - A feedback call has an issue when an answer names one ("No" to an installment, staff not or only partly
//   cooperative, a delay or bribe), when the remarks name one, or when the person said they were not (or only
//   partly) satisfied without naming anything else. Satisfaction = calls with no issue / feedback calls.
// - 3rd round: the 2nd installment is paid after the lintel. A "No" (or "Approved but not yet received") from
//   someone at the foundation or walls, or who has not started building, is "not yet due" and no issue. Where the
//   stage is blank, a "No" is an issue only if the remarks say the installment was not received. The round's
//   remarks about the 2nd installment are covered by that answer and not counted again.
// - 3rd round: "Details of Person Who Demanded Bribe" is read for what the person told the caller: money cut by
//   the bank or MFI, a bribe asked or paid (any text naming a person or an amount), the 1st installment not
//   received, or less money received. A "Yes" to delay or difficulty that is not a bribe or a cut is "Faced delay
//   or difficulty". The text itself is never shown.
// - Impact: each beneficiary's feedback calls in date order (then their order in the files). A problem on an
//   earlier call is "gone" when the latest call has none.
class ApniChhatApnaGharDashboard
{
    // Raise when the figures are worked out differently, so browsers fetch them again.
    private const DATA_VERSION = 1;

    // Satisfaction from fewer feedback calls than this is greyed out by the page.
    public const FEW = 200;

    private const CALLS = 'hudphe_apni_chhat_apna_ghar';
    private const LIST = 'hudphe_apni_chhat_apna_ghar_beneficiaries';

    public const NO_DISTRICT = 'District not known';

    // The start of every figure this page keeps in the cache.
    private const CACHE_PREFIX = 'apni-chhat-apna-ghar-';

    // What each call keeps in the prepared figures (see prepared()): bits of a 16-bit number.
    private const NEW_PERSON = 1;
    private const LISTED = 2;
    private const FEEDBACK = 4;
    private const HAS_ISSUE = 8;
    private const WAITING = 16;
    private const ROUND_SHIFT = 5;   // 2 bits: the round + 1 (0 = not a round)
    private const HOUSE_SHIFT = 7;   // 2 bits: 0 not said, 1 not complete, 2 complete
    private const I2_SHIFT = 9;      // 3 bits: 0 not answered, else the 2nd-installment answer + 1

    // The rounds of calls, as the Survey Form names them, in order.
    public const ROUNDS = ['1st question set', '2nd question set', '3rd question set'];

    // The design's issue groups: [key, name, what it covers]. "Other issue" holds remarks the design does not
    // list, each under its own name; it shows only when there are some.
    public const GROUPS = [
        ['inst2', '2nd installment not received', 'though the lintel was built / the MFI visit was done'],
        ['visit', 'MFI verification visit pending', 'the 2nd installment waits for this visit'],
        ['inst1', 'Loan / installment not received', ''],
        ['short', 'Money fell short', 'installment ran out before the lintel, or less amount given'],
        ['coop', 'Bank / MFI staff not cooperative', 'includes "partly cooperative"'],
        ['bribe', 'Bribe or money deducted', ''],
        ['delay', 'Delay or difficulty', ''],
        ['bank', 'Bank account / biometric / ID problem', ''],
        ['unsat', 'Said not satisfied, no reason given', 'includes "partly satisfied"'],
        ['other', 'Other issue', 'remarks the design does not list'],
    ];

    // The design's issues, in its order, each with its group.
    public const ATOMS = [
        'MFI not cooperating' => 'coop',
        'MFI verification visit pending' => 'visit',
        '2nd installment not received after the MFI visit' => 'inst2',
        'Said not satisfied, no reason given' => 'unsat',
        'Less amount received' => 'short',
        'Said the installment was not received' => 'inst1',
        '1st installment ran out before the lintel' => 'short',
        'Bribe demanded' => 'bribe',
        'No installment received' => 'inst1',
        'LESCO team not cooperative' => 'coop',
        'Rude staff behaviour' => 'coop',
        '2nd installment not received' => 'inst2',
        'Bank not cooperating' => 'coop',
        'MFI visit pending, 2nd installment not received' => 'visit',
        'Akhuwat not cooperating' => 'coop',
        'NRSP not cooperating' => 'coop',
        'Bank account blocked' => 'bank',
        'Helpline problem' => 'delay',
        'Bank account problem' => 'bank',
        'Biometric verification problem' => 'bank',
        'ID card problem' => 'bank',
        'Cheque book problem' => 'bank',
        'Delay in getting the money' => 'delay',
        'MFI staff demanded a bribe' => 'bribe',
        'Faced delay or difficulty' => 'delay',
        '2nd installment not received though the lintel was built' => 'inst2',
        'BOP branch staff not cooperative' => 'coop',
        'BOP branch staff only partly cooperative' => 'coop',
        'MFI team not cooperative' => 'coop',
        'MFI team only partly cooperative' => 'coop',
        'Said the 1st installment was not received' => 'inst1',
        'Said only partly satisfied, no reason given' => 'unsat',
        'Bribe demanded or paid (named on the call)' => 'bribe',
        'Money cut from the installment by bank / MFI' => 'bribe',
        'Less amount approved than applied for' => 'short',
    ];

    // The issues the answers name.
    private const SAID_INST = 'Said the installment was not received';
    private const SAID_INST1 = 'Said the 1st installment was not received';
    private const SAID_UNSAT = 'Said not satisfied, no reason given';
    private const SAID_PARTLY = 'Said only partly satisfied, no reason given';
    private const LINTEL = '2nd installment not received though the lintel was built';
    private const DELAY = 'Faced delay or difficulty';
    private const BRIBE = 'Bribe demanded or paid (named on the call)';
    private const CUT = 'Money cut from the installment by bank / MFI';
    private const LESS = 'Less amount received';

    // The Remarks the design reads, as the files write them (capital letters, spaces and the kind of apostrophe do
    // not matter), and the issue each names.
    public const REMARKS = [
        'visit done and 2nd installment not received' => '2nd installment not received after the MFI visit',
        'visit pending by mfi' => 'MFI verification visit pending',
        'mfi visit pending' => 'MFI verification visit pending',
        '2nd installment not received' => '2nd installment not received',
        'no installment received' => 'No installment received',
        'first installment finished before lentil' => '1st installment ran out before the lintel',
        'installment finished before lentil stage' => '1st installment ran out before the lintel',
        'mfi not cooperating' => 'MFI not cooperating',
        'less amount approved' => 'Less amount approved than applied for',
        'biometric issue' => 'Biometric verification problem',
        'less amount received' => 'Less amount received',
        'bank account issue' => 'Bank account problem',
        'mfi demanding bribe' => 'MFI staff demanded a bribe',
        'akhuwat not cooperating' => 'Akhuwat not cooperating',
        'bank not cooperating' => 'Bank not cooperating',
        'visit pending by mfi and 2nd installment not received' => 'MFI visit pending, 2nd installment not received',
        'visit pending and 2nd installment not received' => 'MFI visit pending, 2nd installment not received',
        'demanding bribe' => 'Bribe demanded',
        'rude staff behaviour' => 'Rude staff behaviour',
        'lesco team not cooperative' => 'LESCO team not cooperative',
        'nrsp not cooperating' => 'NRSP not cooperating',
        'account blocked' => 'Bank account blocked',
        'help line issue' => 'Helpline problem',
        'id card issue' => 'ID card problem',
        'check book issue' => 'Cheque book problem',
        'delay in amount receiving process' => 'Delay in getting the money',
    ];

    // Remarks that mean the person never took the loan: the call is not counted as feedback.
    public const NOT_COUNTED = ['application cancelled', "don't want to avail", 'not taken up loan', "didn't apply"];

    // In the 3rd round these remarks are covered by the answer on the 2nd installment, and "No installment
    // received" is the 1st installment.
    private const ROUND3_REMARKS = [
        '2nd installment not received after the MFI visit' => null,
        '2nd installment not received' => null,
        'MFI visit pending, 2nd installment not received' => null,
        'No installment received' => self::SAID_INST1,
    ];

    // The survey questions, in the design's order: [round, question, answers, colours, column]. The 2nd
    // installment's answers are worked out (see secondInstallment()).
    public const QUESTIONS = [
        [0, 'Did you receive the installment?', ['Yes', 'No'], 'gc', 'installment_received'],
        [0, 'Are you satisfied with the programme?', ['Yes', 'No'], 'gc', 'satisfied_programme'],
        [1, 'Did you receive the installment?', ['Yes', 'No'], 'gc', 'installment_received'],
        [1, 'Is your house completed?', ['Yes', 'No'], 'gw', 'house_completed'],
        [1, 'Are you satisfied with the programme?', ['Yes', 'No'], 'gc', 'satisfied_programme'],
        [2, 'Did you receive the 1st installment?', ['Yes', 'No', 'Approved but not yet received'], 'gcw', 'first_installment_received'],
        [2, 'At what stage is the house construction?', ['Completed', 'Finishing works', 'Roof / Lentil', 'Structure / Walls', 'Foundation'], 'stage', 'construction_stage'],
        [2, 'Did you receive the 2nd installment?', ['Received', 'Not received though due', 'Approved, not yet received', 'Not yet due (lintel not built)'], 'gcwn', null],
        [2, 'Was the BOP branch staff cooperative?', ['Fully cooperative', 'Partially cooperative', 'Not cooperative'], 'gwc', 'bop_staff_cooperative'],
        [2, 'Was the MFI / institution team cooperative?', ['Fully cooperative', 'Partially cooperative', 'Not cooperative'], 'gwc', 'mfi_team_cooperative'],
        [2, 'Did you face any delay, difficulty or bribe demand?', ['No', 'Yes'], 'gc', 'faced_delay'],
        [2, 'Are you satisfied with the loan process overall?', ['Satisfied', 'Partially satisfied', 'Not satisfied'], 'gwc', 'satisfied_overall'],
    ];

    // Construction stages before the lintel, when the 2nd installment is not yet due, and from it on.
    private const BEFORE_LINTEL = ['foundation', 'structure / walls'];
    private const FROM_LINTEL = ['roof / lentil', 'finishing works', 'completed'];

    // How "Details of Person Who Demanded Bribe" is read (see the header). Checked in this order.
    private const DETAIL_CUT = '/deduct|deducation|\bcut\b|\bkat[ayi]\b|rak lay/i';
    private const DETAIL_INST1 = '/(1st|first) (installment|qist).*(not|nahi|nhi) (received|mili|mila)/i';
    private const DETAIL_LESS = '/half mil|less amount|kam mil/i';
    private const DETAIL_NOT_BRIBE = '/^(no|nil|none|n\/?a|-)$|wait|w8|installment|qist|increase|increse|loan|apply|aplly/i';

    public function data(string $from = '', string $to = ''): array
    {
        return Cache::remember(
            self::CACHE_PREFIX.'dashboard:'.$this->version().':'.$from.':'.$to,
            now()->addDay(),
            fn () => $this->build($from, $to)
        );
    }

    // Worked out once after an upload or a deleted file (ProcessCallCenterUpload), so the page opens quickly and
    // a date range needs only adding up. Figures kept for earlier sets of files are cleared.
    public function warm(): void
    {
        $this->prepared();
        $this->data();
        $this->forgetOldFigures();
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
            ->selectRaw('COUNT(*) AS calls, COUNT(DISTINCT beneficiary_key) AS people, SUM(CASE WHEN beneficiary_key IS NULL THEN 1 ELSE 0 END) AS loose, MAX(call_date) AS last')
            ->first();

        return [
            'calls' => (int) $totals->calls,
            'people' => (int) $totals->people + (int) $totals->loose,
            'peopleLabel' => 'beneficiaries',
            'lastCall' => $totals->last === null ? null : substr((string) $totals->last, 0, 10),
        ];
    }

    // The lists the figures are kept in, in the design's order, with remarks the design does not list added after.
    private array $atoms = [];
    private array $atomIndex = [];
    private array $atomGroup = [];
    private array $groupIndex = [];
    private array $remarkCache = [];
    private array $detailCache = [];

    // A date range is only adding up: the figures of each day's calls (per district and round) and each
    // beneficiary's calls in the dates, from what prepared() worked out once.
    private function build(string $from, string $to): array
    {
        $p = $this->prepared();
        $this->atoms = $p['atoms'];
        $this->atomGroup = $p['atomGroup'];
        $this->groupIndex = array_flip(array_column(self::GROUPS, 0));

        $agg = ['ALL' => $this->group(array_sum($p['dep']))];
        foreach ($p['districts'] as $d) {
            $agg[$d] = $this->group($p['dep'][$d] ?? 0);
        }

        // Which call dates are in the range (the first one, '', is a call with no date: only with no range).
        $in = [];
        foreach ($p['dates'] as $i => $date) {
            $in[$i] = $date === ''
                ? $from === '' && $to === ''
                : ($from === '' || strcmp($date, $from) >= 0) && ($to === '' || strcmp($date, $to) <= 0);
        }

        $rounds = array_fill(0, count(self::ROUNDS), ['first' => null, 'last' => null]);
        foreach ($p['days'] as [$di, $district, $round, $set]) {
            if (! $in[$di]) {
                continue;
            }

            $date = $p['dates'][$di];
            $r = &$rounds[$round];
            $r['first'] = $r['first'] === null || strcmp($date, $r['first']) < 0 ? $date : $r['first'];
            $r['last'] = $r['last'] === null || strcmp($date, $r['last']) > 0 ? $date : $r['last'];
            unset($r);

            foreach (['ALL', $p['names'][$district]] as $key) {
                $agg[$key] ??= $this->group(0);
                $this->addSet($agg[$key]['sets'][$round], $set);
            }
        }

        // Each call is three numbers: its date, its district and what it said (see the bits above), in the order
        // of beneficiaries (CNIC), then the files.
        $v = unpack('v*', $p['calls']);
        $count = intdiv(count($v), 3);
        $personNo = -1;
        $current = -1;
        $person = [];
        for ($i = 0, $at = 1; $i < $count; $i++, $at += 3) {
            $flags = $v[$at + 2];
            if ($flags & self::NEW_PERSON) {
                $personNo++;
            }
            if (! $in[$v[$at]]) {
                continue;
            }
            if ($personNo !== $current) {
                if ($person !== []) {
                    $this->addPreparedPerson($agg, $person, $p['names']);
                }
                $person = [];
                $current = $personNo;
            }
            $person[] = [$v[$at], $v[$at + 1], $flags];
        }
        if ($person !== []) {
            $this->addPreparedPerson($agg, $person, $p['names']);
        }

        foreach ($agg as &$g) {
            $this->finish($g);
        }
        unset($g);

        $dists = array_values(array_filter(array_keys($agg), fn ($d) => $d !== 'ALL' && $d !== self::NO_DISTRICT));
        sort($dists, SORT_NATURAL | SORT_FLAG_CASE);
        if (isset($agg[self::NO_DISTRICT])) {
            $dists[] = self::NO_DISTRICT;
        }

        $dated = array_filter(array_merge(array_column($rounds, 'first'), array_column($rounds, 'last')));

        return [
            'meta' => [
                'first' => $dated === [] ? null : min($dated),
                'last' => $dated === [] ? null : max($dated),
                'sets' => array_map(fn ($name, $r) => ['name' => $name] + $r, self::ROUNDS, $rounds),
                'groups' => self::GROUPS,
                'atoms' => array_map(fn ($label) => [$label, $this->atomGroup[$label]], $this->atoms),
                'q' => array_map(fn ($q) => array_slice($q, 0, 4), self::QUESTIONS),
                'few' => self::FEW,
                'from' => $from,
                'to' => $to,
                'dated' => $p['dated'],
            ],
            'dists' => $dists,
            'agg' => $agg,
        ];
    }

    // Every call read once for the current files and kept until the files change (see version()): the
    // figures of each day's calls per district and round, and three numbers per call for the beneficiaries'
    // figures. About 2 MB, compressed, so any date range is worked out in about a second.
    private function prepared(): array
    {
        $kept = Cache::rememberForever(
            self::CACHE_PREFIX.'prepared:'.$this->version(),
            fn () => base64_encode(gzcompress(serialize($this->prepareCalls()), 6))
        );

        return unserialize(gzuncompress(base64_decode($kept)), ['allowed_classes' => false]);
    }

    private function prepareCalls(): array
    {
        $this->prepare();

        $dep = $this->listByDistrict();
        $districts = $this->allDistricts(array_keys($dep));
        $names = $districts;
        $nameIndex = array_flip($names);

        $dates = [''];
        foreach (DB::table(self::CALLS)->whereNotNull('call_date')->distinct()->orderBy('call_date')->pluck('call_date') as $date) {
            $dates[] = substr((string) $date, 0, 10);
        }
        $dateIndex = array_flip($dates);

        $waiting = [$this->groupIndex['inst2'], $this->groupIndex['visit']];
        $emptySet = $this->group(0)['sets'][0];
        $days = [];
        $calls = '';
        $current = null;

        foreach ($this->calls('', '')->cursor() as $row) {
            $call = $this->read($row);

            if (! isset($nameIndex[$call->district])) {
                $names[] = $call->district;
                $nameIndex[$call->district] = count($names) - 1;
            }
            $di = $dateIndex[$call->date];
            $district = $nameIndex[$call->district];

            if ($call->round >= 0) {
                $day = $di.'|'.$district.'|'.$call->round;
                $days[$day] ??= [$di, $district, $call->round, $emptySet];
                $this->addCall($days[$day][3], $call);
            }

            // A beneficiary's calls follow one another (ordered by CNIC); a call with no CNIC is one of its own.
            $key = $call->key ?? 'row'.$call->id;
            $flags = ($key !== $current ? self::NEW_PERSON : 0)
                | ($call->listed ? self::LISTED : 0)
                | ($call->feedback ? self::FEEDBACK : 0)
                | ($call->atoms !== [] ? self::HAS_ISSUE : 0)
                | (array_intersect($call->groups, $waiting) !== [] ? self::WAITING : 0)
                | (($call->round + 1) << self::ROUND_SHIFT)
                | (($call->house === null ? 0 : ($call->house ? 2 : 1)) << self::HOUSE_SHIFT)
                | (($call->i2 === null ? 0 : $call->i2 + 1) << self::I2_SHIFT);
            $current = $key;
            $calls .= pack('v3', $di, $district, $flags);
        }

        $known = array_filter($dates, fn ($date) => $date !== '');

        return [
            'atoms' => $this->atoms,
            'atomGroup' => $this->atomGroup,
            'dep' => $dep,
            'districts' => $districts,
            'names' => $names,
            'dates' => $dates,
            'dated' => [
                'first' => $known === [] ? null : min($known),
                'last' => $known === [] ? null : max($known),
            ],
            'days' => array_values($days),
            'calls' => $calls,
        ];
    }

    // One day's figures for a district and round added to the totals.
    private function addSet(array &$s, array $day): void
    {
        foreach (['calls', 'con', 'fb', 'out', 'notdep', 'iss'] as $field) {
            $s[$field] += $day[$field];
        }
        foreach ($day['cat'] as $k => $n) {
            $s['cat'][$k] += $n;
        }
        foreach ($day['atom'] as $i => $n) {
            $s['atom'][$i] = ($s['atom'][$i] ?? 0) + $n;
        }
        foreach ($day['q'] as $qi => $answers) {
            foreach ($answers as $a => $n) {
                $s['q'][$qi][$a] += $n;
            }
        }
    }

    // One beneficiary's calls in the dates (date, district, bits): in their district (that of their first call
    // in the dates) and in all of Punjab.
    private function addPreparedPerson(array &$agg, array $calls, array $names): void
    {
        $rounds = [];
        $feedback = [];
        foreach ($calls as $call) {
            $round = (($call[2] >> self::ROUND_SHIFT) & 3) - 1;
            if ($round >= 0) {
                $rounds[$round] = ($rounds[$round] ?? 0) + 1;
            }
            if ($call[2] & self::FEEDBACK) {
                $feedback[] = $call;
            }
        }

        // Oldest first: by call date, then in the order they are in the files (the sort keeps that order).
        usort($feedback, fn ($a, $b) => $a[0] <=> $b[0]);

        $impact = $this->preparedImpact($feedback);
        $first = $calls[0];

        foreach (['ALL', $names[$first[1]]] as $key) {
            $agg[$key] ??= $this->group(0);
            $g = &$agg[$key];

            $g['people']++;
            $g['called_dep'] += (int) (bool) ($first[2] & self::LISTED);
            $g['rep'] += (int) (count($calls) > 1);
            $g['nc'][min(count($calls), 5) - 1]++;
            if ($rounds !== []) {
                $g['nsets'][min(count($rounds), 3) - 1]++;
            }
            foreach ($rounds as $r => $n) {
                $g['setp'][$r]++;
                $g['setrep'][$r] += (int) ($n > 1);
            }
            foreach ($impact as $field => $n) {
                $g[$field] += $n;
            }

            unset($g);
        }
    }

    // The design's impact figures for one beneficiary called back at least twice with feedback: a problem on an
    // earlier call and whether it was gone by the latest (in the same round or a later), a house not complete on
    // an earlier call and how far the latest says it has got, and waiting for the 2nd installment or the MFI
    // visit on an earlier call and no longer on the latest (in the 3rd round the latest must say it was received).
    private function preparedImpact(array $feedback): array
    {
        $m = ['had' => 0, 'gone' => 0, 'gone_same' => 0, 'gone_next' => 0, 'still' => 0, 'newp' => 0, 'hn' => 0, 'hdone' => 0, 'i2had' => 0, 'i2got' => 0];

        if (count($feedback) < 2) {
            return $m;
        }

        $latest = array_pop($feedback);
        $latestRound = (($latest[2] >> self::ROUND_SHIFT) & 3) - 1;
        $latestHouse = ($latest[2] >> self::HOUSE_SHIFT) & 3;

        $lastProblem = null;
        $houseNotDone = false;
        $waited = false;
        foreach ($feedback as $call) {
            if ($call[2] & self::HAS_ISSUE) {
                $lastProblem = $call;
            }
            $houseNotDone = $houseNotDone || (($call[2] >> self::HOUSE_SHIFT) & 3) === 1;
            $waited = $waited || (bool) ($call[2] & self::WAITING);
        }

        if ($lastProblem !== null) {
            $m['had'] = 1;
            if ($latest[2] & self::HAS_ISSUE) {
                $m['still'] = 1;
            } else {
                $m['gone'] = 1;
                $m[(($lastProblem[2] >> self::ROUND_SHIFT) & 3) - 1 === $latestRound ? 'gone_same' : 'gone_next'] = 1;
            }
        } elseif ($latest[2] & self::HAS_ISSUE) {
            $m['newp'] = 1;
        }

        if ($houseNotDone && $latestHouse !== 0) {
            $m['hn'] = 1;
            $m['hdone'] = (int) ($latestHouse === 2);
        }

        if ($waited) {
            $m['i2had'] = 1;
            $m['i2got'] = (int) ($latestRound === 2
                ? (($latest[2] >> self::I2_SHIFT) & 7) === 1
                : ! ($latest[2] & self::WAITING));
        }

        return $m;
    }

    // The figures kept for earlier sets of files are never asked for again.
    private function forgetOldFigures(): void
    {
        if (config('cache.default') !== 'database') {
            return;
        }

        DB::table(config('cache.stores.database.table', 'cache'))
            ->where('key', 'like', config('cache.prefix').self::CACHE_PREFIX.'%')
            ->where('key', 'not like', '%'.$this->version().'%')
            ->delete();
    }

    private function prepare(): void
    {
        $this->groupIndex = array_flip(array_column(self::GROUPS, 0));
        $this->atoms = array_keys(self::ATOMS);
        $this->atomIndex = array_flip($this->atoms);
        $this->atomGroup = array_map(fn ($key) => $this->groupIndex[$key], self::ATOMS);
        $this->remarkCache = [];
        $this->detailCache = [];

        // Remarks the design does not list get their place now, so every district has the same places.
        foreach (DB::table(self::CALLS)->whereNotNull('remarks')->distinct()->pluck('remarks') as $remarks) {
            $this->remark($remarks);
        }
    }

    // A remark's issue (its place in the list of issues), whether it means the call is not counted, or neither.
    private function remark(?string $remarks): array
    {
        $text = self::normal($remarks);

        if (isset($this->remarkCache[$text])) {
            return $this->remarkCache[$text];
        }

        if ($text === '') {
            return $this->remarkCache[$text] = [null, false];
        }

        if (in_array($text, self::NOT_COUNTED, true)) {
            return $this->remarkCache[$text] = [null, true];
        }

        $label = self::REMARKS[$text] ?? trim((string) $remarks);
        if (! isset($this->atomIndex[$label])) {
            $this->atoms[] = $label;
            $this->atomIndex[$label] = count($this->atoms) - 1;
            $this->atomGroup[$label] = $this->groupIndex['other'];
        }

        return $this->remarkCache[$text] = [$label, false];
    }

    // What "Details of Person Who Demanded Bribe" says (see the header): cut, bribe, inst1, less or nothing.
    private function detail(?string $details): ?string
    {
        $text = trim(str_replace('_x000D_', ' ', (string) $details));

        if (array_key_exists($text, $this->detailCache)) {
            return $this->detailCache[$text];
        }

        return $this->detailCache[$text] = match (true) {
            $text === '' => null,
            (bool) preg_match(self::DETAIL_CUT, $text) => 'cut',
            (bool) preg_match(self::DETAIL_INST1, $text) => 'inst1',
            (bool) preg_match(self::DETAIL_LESS, $text) => 'less',
            (bool) preg_match(self::DETAIL_NOT_BRIBE, $text) => null,
            default => 'bribe',
        };
    }

    private function dated($query, string $from, string $to)
    {
        return $query
            ->when($from !== '', fn ($q) => $q->where('call_date', '>=', $from))
            ->when($to !== '', fn ($q) => $q->where('call_date', '<=', $to));
    }

    // The calls in the dates, by beneficiary.
    private function calls(string $from, string $to)
    {
        return $this->dated(DB::table(self::CALLS), $from, $to)
            ->orderBy('beneficiary_key')
            ->orderBy('id')
            ->select([
                'id', 'beneficiary_key', 'beneficiary_id', 'counted_district', 'call_date', 'call_status', 'survey_form',
                'installment_received', 'house_completed', 'satisfied_programme', 'first_installment_received',
                'construction_started', 'construction_stage', 'second_installment_received', 'bop_staff_cooperative',
                'mfi_team_cooperative', 'faced_delay', 'bribe_details', 'satisfied_overall', 'remarks',
            ]);
    }

    // A call's values worked out once; only what the figures need is kept.
    private function read(object $row): object
    {
        $district = trim((string) $row->counted_district);
        $round = self::round($row->survey_form);
        [$label, $notCounted] = $this->remark($row->remarks);
        $connected = self::normal($row->call_status) === 'connected';
        $listed = $row->beneficiary_id !== null;

        $call = (object) [
            'id' => $row->id,
            'key' => $row->beneficiary_key,
            'listed' => $listed,
            'district' => $district === '' ? self::NO_DISTRICT : $district,
            'date' => $row->call_date === null ? '' : substr((string) $row->call_date, 0, 10),
            'round' => $round,
            'connected' => $connected,
            'out' => $connected && $notCounted,
            'feedback' => $round >= 0 && $connected && ! $notCounted && $listed,
            'atoms' => [],
            'groups' => [],
            'answers' => [],
            'i2' => null,
            'house' => null,
        ];

        if ($round === 2) {
            $call->i2 = $this->secondInstallment($row);
        }
        $call->house = $this->house($round, $row);

        if (! $call->feedback) {
            return $call;
        }

        $atoms = [];

        if ($round < 2) {
            if (self::normal($row->installment_received) === 'no') {
                $atoms[] = self::SAID_INST;
            }
            if ($label !== null) {
                $atoms[] = $label;
            }
            if ($atoms === [] && self::normal($row->satisfied_programme) === 'no') {
                $atoms[] = self::SAID_UNSAT;
            }
        } else {
            if (self::normal($row->first_installment_received) === 'no') {
                $atoms[] = self::SAID_INST1;
            }
            if ($call->i2 === 1) {
                $atoms[] = self::LINTEL;
            }
            foreach (['bop_staff_cooperative' => 'BOP branch staff', 'mfi_team_cooperative' => 'MFI team'] as $column => $who) {
                $answer = self::normal($row->{$column});
                if ($answer === 'not cooperative') {
                    $atoms[] = $who.' not cooperative';
                } elseif ($answer === 'partially cooperative') {
                    $atoms[] = $who.' only partly cooperative';
                }
            }

            $kind = $this->detail($row->bribe_details);
            $atoms[] = match ($kind) {
                'cut' => self::CUT,
                'bribe' => self::BRIBE,
                'inst1' => self::SAID_INST1,
                'less' => self::LESS,
                default => null,
            };
            if (self::normal($row->faced_delay) === 'yes' && ! in_array($kind, ['cut', 'bribe'], true)) {
                $atoms[] = self::DELAY;
            }

            if ($label !== null) {
                $atoms[] = array_key_exists($label, self::ROUND3_REMARKS) ? self::ROUND3_REMARKS[$label] : $label;
            }

            $atoms = array_filter($atoms);
            if ($atoms === []) {
                $overall = self::normal($row->satisfied_overall);
                if ($overall === 'not satisfied') {
                    $atoms[] = self::SAID_UNSAT;
                } elseif ($overall === 'partially satisfied') {
                    $atoms[] = self::SAID_PARTLY;
                }
            }
        }

        $call->atoms = array_values(array_unique(array_map(fn ($label) => $this->atomIndex[$label], array_filter($atoms))));
        $call->groups = array_values(array_unique(array_map(fn ($i) => $this->atomGroup[$this->atoms[$i]], $call->atoms)));

        // The answer to each of the round's questions, as its place in the question's answers.
        foreach (self::QUESTIONS as $qi => [$qr, , $answers, , $column]) {
            if ($qr !== $round) {
                continue;
            }
            $call->answers[$qi] = $column === null ? $call->i2 : self::find((string) $row->{$column}, $answers);
        }

        return $call;
    }

    // The 3rd round's 2nd installment, as the design reads it: 0 received, 1 not received though due, 2 approved
    // but not yet received, 3 not yet due (the lintel is not built), null not answered.
    private function secondInstallment(object $row): ?int
    {
        $answer = self::normal($row->second_installment_received);
        $stage = self::normal($row->construction_stage);
        $early = in_array($stage, self::BEFORE_LINTEL, true) || self::normal($row->construction_started) === 'no';

        return match ($answer) {
            'yes' => 0,
            'not yet eligible' => 3,
            'approved but not yet received' => $early ? 3 : 2,
            'no' => match (true) {
                $early => 3,
                in_array($stage, self::FROM_LINTEL, true) => 1,
                default => str_contains(self::normal($row->remarks), 'not received') ? 1 : 3,
            },
            default => null,
        };
    }

    // Whether the house was complete on this call: true, false, or null when the call did not say.
    private function house(int $round, object $row): ?bool
    {
        if ($round === 1) {
            return match (self::normal($row->house_completed)) {
                'yes' => true,
                'no' => false,
                default => null,
            };
        }

        if ($round === 2) {
            $stage = self::normal($row->construction_stage);
            if ($stage === '') {
                return self::normal($row->construction_started) === 'no' ? false : null;
            }

            return $stage === 'completed';
        }

        return null;
    }

    private function addCall(array &$s, object $call): void
    {
        $s['calls']++;
        $s['con'] += (int) $call->connected;
        $s['out'] += (int) $call->out;
        $s['notdep'] += (int) ($call->connected && ! $call->out && ! $call->listed);

        if (! $call->feedback) {
            return;
        }

        $s['fb']++;
        if ($call->atoms !== []) {
            $s['iss']++;
        }
        foreach ($call->atoms as $i) {
            $s['atom'][$i] = ($s['atom'][$i] ?? 0) + 1;
        }
        foreach ($call->groups as $k) {
            $s['cat'][$k]++;
        }
        foreach ($call->answers as $qi => $a) {
            if ($a !== null) {
                $s['q'][$qi][$a]++;
            }
        }
    }

    // The lists grew while reading, so every district gets a place for each issue, in the same order.
    private function finish(array &$g): void
    {
        foreach ($g['sets'] as &$s) {
            $atom = array_fill(0, count($this->atoms), 0);
            foreach ($s['atom'] as $i => $n) {
                $atom[$i] = $n;
            }
            $s['atom'] = $atom;
        }
        unset($s);
    }

    // The department's list: beneficiaries (each CNIC once, its first row) per district.
    private function listByDistrict(): array
    {
        $seen = [];
        $counts = [];

        foreach (DB::table(self::LIST)->orderBy('id')->select(['cnic', 'district'])->cursor() as $row) {
            $key = preg_replace('/\D/', '', (string) $row->cnic);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $district = trim((string) $row->district);
            $district = $district === '' ? self::NO_DISTRICT : $district;
            $counts[$district] = ($counts[$district] ?? 0) + 1;
        }

        return $counts;
    }

    // Every district in the department's list and the calls, whatever the dates, for the district filter.
    private function allDistricts(array $listed): array
    {
        $names = collect($listed)
            ->merge(DB::table(self::CALLS)->whereNotNull('counted_district')->distinct()->pluck('counted_district'))
            ->map(fn ($d) => trim((string) $d))
            ->filter(fn ($d) => $d !== '' && $d !== self::NO_DISTRICT)
            ->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();

        if (in_array(self::NO_DISTRICT, $listed, true) || DB::table(self::CALLS)->whereNull('counted_district')->exists()) {
            $names[] = self::NO_DISTRICT;
        }

        return $names;
    }

    // The first and last call dates on file, for the date filter.
    private function datedRange(): array
    {
        $range = DB::table(self::CALLS)->selectRaw('MIN(call_date) AS first, MAX(call_date) AS last')->first();

        return [
            'first' => $range->first === null ? null : substr((string) $range->first, 0, 10),
            'last' => $range->last === null ? null : substr((string) $range->last, 0, 10),
        ];
    }

    private function group(int $dep): array
    {
        return [
            'dep' => $dep,
            'called_dep' => 0,
            'people' => 0,
            'rep' => 0,
            'nc' => [0, 0, 0, 0, 0],
            'nsets' => [0, 0, 0],
            'setp' => [0, 0, 0],
            'setrep' => [0, 0, 0],
            'had' => 0, 'gone' => 0, 'gone_same' => 0, 'gone_next' => 0, 'still' => 0, 'newp' => 0,
            'hn' => 0, 'hdone' => 0, 'i2had' => 0, 'i2got' => 0,
            'sets' => array_map(fn ($r) => [
                'calls' => 0, 'con' => 0, 'fb' => 0, 'out' => 0, 'notdep' => 0, 'iss' => 0,
                'cat' => array_fill(0, count(self::GROUPS), 0),
                'atom' => [],
                'q' => array_map(fn ($q) => array_fill(0, count($q[2]), 0), self::QUESTIONS),
            ], self::ROUNDS),
        ];
    }

    // The round a Survey Form names (0, 1, 2), or -1 when it is not one of them.
    public static function round(?string $form): int
    {
        $text = self::normal($form);

        foreach (self::ROUNDS as $i => $name) {
            if ($text === strtolower($name)) {
                return $i;
            }
        }

        return match (true) {
            (bool) preg_match('/^(1st|first)\b/', $text) => 0,
            (bool) preg_match('/^(2nd|second)\b/', $text) => 1,
            (bool) preg_match('/^(3rd|third)\b/', $text) => 2,
            default => -1,
        };
    }

    // Whether a remark is one the design reads (or blank); others are counted under "Other issue".
    public static function knownRemark(?string $remarks): bool
    {
        $text = self::normal($remarks);

        return $text === '' || isset(self::REMARKS[$text]) || in_array($text, self::NOT_COUNTED, true);
    }

    // Capital letters, extra spaces and the kind of apostrophe do not matter. The files write "Don't" with a
    // broken apostrophe (U+FFFD) too.
    public static function normal(?string $value): string
    {
        $text = str_replace(["\u{2019}", "\u{2018}", '`', "\u{FFFD}", '´'], "'", (string) $value);

        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));
    }

    // The place of $value in $answers, whatever its capital letters.
    private static function find(string $value, array $answers): ?int
    {
        $value = self::normal($value);

        foreach ($answers as $i => $answer) {
            if ($value === mb_strtolower($answer)) {
                return $i;
            }
        }

        return null;
    }
}
