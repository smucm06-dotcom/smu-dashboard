<?php

namespace App\Dashboards\Initiatives\BoardOfRevenue;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Normalizer;

// Board of Revenue Arazi Record Centers: every figure of the "BOR Arazi Record Centers Call Center Feedback"
// design, worked out on the server from the two uploads: our call files and the department's list of citizens
// who used the centers. Only the totals go to the browser: for all of Punjab and for each district, so the
// district filter needs no new download. A date range is worked out again from the calls in it.
//
// The design's rules, which this follows:
// - Every call counts. A citizen is one CNIC (a call with no CNIC is a citizen of its own). The call files have
//   no call date, so the Service Date (the citizen's visit to the center) dates a call, and a citizen's calls go
//   in the order of their Service Dates, then their order in the files.
// - Calls, call outcomes and the monthly figures count in each call's own District. A citizen counts in the
//   District of their latest feedback call, else of their latest call.
// - A citizen gave feedback when a call to them connected and they said they had visited the center or
//   patwari ("Yes"). They are counted from their latest such call.
// - A call has an issue when the citizen said the documents were not received, the staff behaviour was not OK,
//   a bribe was demanded or paid, or the remarks name a problem. The satisfaction rate comes from the issues:
//   "Satisfied with Service?" is not used.
// - Tehsils written in English are shown in their Urdu spelling, as the design does. A mauza missing in the
//   call files is taken from the department's list (same CNIC; see AraziRecordCenterLinker).
class AraziRecordCentersDashboard
{
    // Raise when the figures are worked out differently, so browsers fetch them again.
    private const DATA_VERSION = 1;

    // Districts with fewer citizens giving feedback are greyed out by the page.
    public const FEW = 200;

    // Rows in the "Mauzas with the most issues" table of a district.
    private const TOP_MAUZAS = 12;

    private const CALLS = 'bor_arazi_record_centers';
    private const LIST = 'bor_arazi_record_centers_citizens';

    public const NO_DISTRICT = 'District not known';

    // Call Status as the design names it, in its order, and the ways the files write each (capital letters do
    // not matter). Others found in the files follow, as typed; a blank one is "Status not recorded".
    public const STATUSES = ['Connected', 'Not connected', 'Wrong number', 'Concerned person not available'];
    public const STATUS_CODES = [
        'c' => 0, 'connected' => 0,
        'nc' => 1, 'not connected' => 1,
        'w' => 2, 'wrong number' => 2,
        'concerned person not available' => 3,
    ];
    private const NO_STATUS = 'Status not recorded';

    // The survey questions: their column and the answers counted, in the design's order.
    public const QUESTIONS = [
        'Visited Arazi Center / Patwari?' => ['visited', ['Yes', 'No', 'Not applied']],
        'Staff Behaviour OK?' => ['staff_ok', ['Yes', 'No']],
        'Required Documents/Certificate Received?' => ['documents_received', ['Yes', 'No', 'Documents were not collected in person']],
        'Bribe Demanded/Paid?' => ['bribe', ['Yes', 'No']],
        'Satisfied with Service?' => ['satisfied', ['Yes', 'No']],
    ];

    // The design's seven issue groups: [key, name, what it covers].
    public const GROUPS = [
        ['docs', 'Documents not received or wrong', 'Fard / copy not received, only part received, mistake in the record'],
        ['bribe', 'Bribe or unofficial fee', 'Patwari, center staff or an agent asked for money'],
        ['staff', 'Staff behaviour', 'Rude, did not cooperate, not on seat, sent to an agent'],
        ['delay', 'Long wait or slow work', 'Long queue, many visits, work still not done, overcrowded center'],
        ['facil', 'System, electricity or facilities', 'Computer / printer / portal down, no electricity, no place to sit'],
        ['land', 'Land dispute or blocked record', 'Court case, stay order, khata blocked, bank or ID verification'],
        ['other', 'Other issue', ''],
    ];

    // The group a remarks label not listed below goes in: it still counts as an issue, under its own name.
    private const NEW_LABEL_GROUP = 'other';

    // The design's issues, in its order, each with its group: the remarks labels and the three survey answers
    // that are an issue ("Said ...").
    public const ATOMS = [
        'Document not received yet' => 'docs',
        'Documents received late' => 'docs',
        'Land record changed / fraud' => 'docs',
        'Mistake in documents / record (name, area, etc.)' => 'docs',
        'Only some documents received' => 'docs',
        'Said required documents were not received' => 'docs',
        'Bribe named in the remarks' => 'bribe',
        'Extra / unofficial fee charged' => 'bribe',
        'Said a bribe was demanded or paid' => 'bribe',
        'Favouritism (reference cases served first)' => 'staff',
        'Patwari did not cooperate / did not do the work' => 'staff',
        'Referred to agent / outside shop' => 'staff',
        'Rude behaviour of patwari' => 'staff',
        'Rude behaviour of staff' => 'staff',
        'Said staff behaviour was not OK' => 'staff',
        'Staff / officer not on seat or absent' => 'staff',
        'Staff did not cooperate' => 'staff',
        'Lengthy process / many visits' => 'delay',
        'Long waiting time' => 'delay',
        'Overcrowded center' => 'delay',
        'Staff shortage / few counters working' => 'delay',
        'Work not done yet' => 'delay',
        'Electricity issue' => 'facil',
        'IT equipment / system issue' => 'facil',
        'No sitting place / poor facilities' => 'facil',
        'Bank / loan / payment issue' => 'land',
        'Land / khata blocked' => 'land',
        'Land dispute / division (qabza, court case, stay order, wanda)' => 'land',
        'Verification / ID card / biometric issue' => 'land',
        'Other issue' => 'other',
        'Other issue (details not written)' => 'other',
    ];

    // The survey answers that are an issue.
    private const SAID_DOCS = 'Said required documents were not received';
    private const SAID_STAFF = 'Said staff behaviour was not OK';
    private const SAID_BRIBE = 'Said a bribe was demanded or paid';

    // Remarks that name who asked for a bribe ("Patwari demanded bribe", "ARC staff and Agent demanded bribe",
    // "Bribe demanded") and an unofficial fee, each with any note in brackets after it.
    private const BRIBE_REMARK = '/^(?:(.+?) demanded bribe|Bribe demanded)(?:\s*\(.*\))?$/u';
    private const FEE_REMARK = '/^Extra \/ unofficial fee charged(?:\s*\(.*\))?$/u';
    private const BRIBE_LABEL = 'Bribe named in the remarks';
    private const FEE_LABEL = 'Extra / unofficial fee charged';

    // Who asked for the bribe, as the remarks name them, in the design's order. Others found follow, as typed.
    public const WHO = ['Patwari', 'ARC staff', 'Agent', 'Tehsildar / revenue officer', 'Police / other office'];

    // The services, in the design's order, and the Service Type values that are each. Others found in the files
    // follow, as typed. A call may name more than one service, joined by commas.
    public const SERVICES = [
        'Copy of land record (Fard / Naqal)' => ['نقل', 'Fard'],
        'Mutation (Intiqal)' => ['انتقال'],
        'Record correction (Fard Badar)' => ['فرد بدر', 'فرد بدر شجرہ'],
        'Notice, stay order or attachment' => ['انتباہ', 'حکم امتناہی', 'تنسیخ حکم امتناہی', 'قرقی', 'تنسیخ قرقی', 'تنسیخ انتباہ'],
        'Registry (ROD / e-Registry)' => ['ROD', 'ERegistry'],
    ];

    // Tehsils the call files write in English, with the Urdu spelling the files use for the same tehsil (from
    // the design). Capital letters do not matter.
    private const TEHSILS = [
        'AHMAD PUR SIAL' => 'احمد پور سیال',
        'AHMADPUR EAST' => 'احمد پور شرقیہ',
        'ALIPUR' => 'علی پور',
        'ARIFWALA' => 'عارفوالا',
        'ATHARA HAZARI' => '۱۸ہزاری',
        'BAHAWAL NAGAR' => 'بہاولنگر',
        'BAHAWALPUR CITY' => 'بہاولپور سٹی',
        'BAHAWALPUR SADDAR' => 'بہاولپور صدر',
        'BHAKKAR' => 'بھکر',
        'BHALWAL' => 'بھلوال',
        'BHERA' => 'بھیرہ',
        'BHOWANA' => 'بھوآ نہ',
        'BUREWALA' => 'بوریوالہ',
        'CHAK JHUMRA' => 'چک جھمرہ',
        'CHAKWAL' => 'چکوال',
        'CHICHAWATNI' => 'چیچہ وطنی',
        'CHINIOT' => 'چنیو ٹ',
        'CHISHTIAN' => 'چشتتیاں',
        'CHOHA SAIDAN SHAH' => 'چوا سیدن شاہ',
        'CHUNIAN' => 'چونیاں',
        'D.G.KHAN' => 'ڈیرہ غازی خان',
        'DARYA KHAN' => 'دریاخان',
        'DASKA' => 'ڈسکہ',
        'DEPALPUR' => 'دیپالپور',
        'DINA' => 'دینہ',
        'DUNYA PUR' => 'دنیا پور',
        'FAISALABAD CITY' => 'فیصل آباد سٹی',
        'FAISALABAD SADDAR' => 'فیصل آباد صد ر',
        'FAROOQ ABAD' => 'صفدرآباد',
        'FEROZEWALA' => 'فیروزوالہ',
        'GOJRA' => 'گوجرہ',
        'GUJAR KHAN' => 'گوجر خان',
        'GUJRANWALA CITY' => 'گوجرانوالہ سٹی',
        'GUJRANWALA SADAR' => 'گوجرانوالہ صدر',
        'GUJRAT' => 'گجرات',
        'HAFIZABAD' => 'حافظ آباد',
        'HAROONABAD' => 'ہارون آباد',
        'HASILPUR' => 'حاصل پور',
        'ISA KHEL' => 'عیسی خیل',
        'JAHANIAN' => 'جہانیاں',
        'JALALPUR PIRWALA' => 'جلالپور پیر والا',
        'JAMPUR' => 'جام پور',
        'JARANWALA' => 'جڑانوالہ',
        'JATOI' => 'جتوئی',
        'JHANG' => 'جھنگ',
        'JHELUM' => 'جہلم',
        'KABIRWALA' => 'کبیر والا',
        'KAHUTA' => 'کہوٹہ',
        'KALAR SYDAN' => 'کلر سیداں',
        'KALUR KOT' => 'کلورکوٹ',
        'KAMALIA' => 'کمالیہ',
        'KAMOKE' => 'کامونکی',
        'KAROR PACCA' => 'کہروڑ پکا',
        'KASUR' => 'قصور',
        'KHAIRPUR TAMEWALI' => 'خیرپور ٹامیوالی',
        'KHAN BELA' => 'خان بیلہ',
        'KHANEWAL' => 'خانیوال',
        'KHANPUR' => 'خان پور',
        'KHARIAN' => 'کھاریاں',
        'KHUSHAB' => 'خوشاب',
        'KOT ADDU' => 'کوٹ اد و',
        'KOT CHUTTA' => 'کوٹ چھٹہ',
        'KOT MOMAN' => 'کوٹ مومن',
        'KOT RADHA KISHAN' => 'کوٹ رادھا کشن',
        'LAHORE CANTT' => 'لاہورکینٹ',
        'LAHORE CITY' => 'لاہور سٹی',
        'LALIAN' => 'لا لیا ں',
        'LAWA' => 'لاوہ',
        'LIAQATPUR' => 'لیاقت پور',
        'LODHRAN' => 'لودھراں',
        'MAILSI' => 'میلسی',
        'MALIKWAL' => 'ملکوال',
        'MANDI BAHAUDDIN' => 'منڈی بہاؤ الدین',
        'MANKERA' => 'منکیرہ',
        'MIAN CHANNU' => 'میاں چنوں',
        'MIANWALI' => 'میانوالی',
        'MINCHINABAD' => 'منچن آباد',
        'MULTAN CITY' => 'ملتان سٹی',
        'MULTAN SADDAR' => 'ملتان صدر',
        'MURIDKAY' => 'مریدکے',
        'MURREE' => 'مری',
        'MUZAFFARGARH' => 'مظفر گڑھ',
        'NANKANA SAHIB' => 'ننکانہ صاحب',
        'NAROWAL' => 'نارووال',
        'NAUSHERA' => 'نوشہرہ',
        'NAUSHERA VIRKAN' => 'نوشہرہ ورکاں',
        'NOORPUR THAL' => 'نور پور',
        'OKARA' => 'اوکاڑہ',
        'PAKPATTAN' => 'پا کپتن',
        'PASROOR' => 'پسرور',
        'PATTOKI' => 'پتوکی',
        'PEER MEHAL' => 'پیر محل',
        'PHALIA' => 'پھالیہ',
        'PIND DADAN KHAN' => 'پنڈ دادن خان',
        'PINDI BHATTIAN' => 'پنڈی بھٹیاں',
        'PIPLAN' => 'پپلاں',
        'QAIDABAD' => 'قا ئد آباد',
        'RAHIM YAR KHAN' => 'رحیم یار خان',
        'RAJA BAZAR' => 'راولپنڈی سٹی',
        'RAJANPUR' => 'راجن پور',
        'RAWALPINDI' => 'راولپنڈی',
        'RENALA KHURD' => 'رینالہ خورد',
        'SADIQABAD' => 'صادق آباد',
        'SAFDAR ABAD' => 'صفدرآباد',
        'SAHIWAL' => 'ساہیوال',
        'SAMBRIAL' => 'سمبڑیال',
        'SAMUNDRI' => 'سمندری',
        'SANGLA HILL' => 'سانگلہ ہل',
        'SARAI ALAMGIR' => 'سرائے عالمگیر',
        'SARGODHA' => 'سرگودھا',
        'SHAHKOT' => 'شاہ کوٹ',
        'SHAHPUR' => 'شاہ پور',
        'SHAKARGARH' => 'شکرگڑھ',
        'SHALIMAR TOWN' => 'شالیمار',
        'SHARAQPUR' => 'شرقپور',
        'SHEIKHUPURA' => 'شیخوپورہ',
        'SHORKOT' => 'شورکوٹ',
        'SHUJA ABAD' => 'شجاع آباد',
        'SHUJABAD 2' => 'شجاع آباد',
        'SILLANWALI' => 'سلانوالی',
        'SOHAWA' => 'سوہاوہ',
        'TALAGANG' => 'تلہ گنگ',
        'TANDALIAN WALA' => 'تاندلیانوالہ',
        'TAUNSA' => 'تونسہ',
        'TAXILA' => 'ٹیکسلا',
        'TEHSIL MODEL TOWN' => 'ماڈل ٹا ؤن',
        'TEHSIL RAIWIND' => 'رائیونڈ',
        'TOBA TEK SINGH' => 'ٹوبہ ٹیک سنگھ',
        'UCH SHARIF' => 'احمد پور شرقیہ',
        'VANIKE TARAR' => 'حافظ آباد',
        'VEHARI' => 'وہاڑی',
        'WAZIRABAD' => 'وزیرآباد',
        'YAZMAN' => 'یزمان',
        'ZAFRWAL' => 'ظفروال',
    ];

    public function data(string $from = '', string $to = ''): array
    {
        return Cache::remember(
            'arazi-record-centers-dashboard:'.$this->version().':'.$from.':'.$to,
            now()->addDay(),
            fn () => $this->build($from, $to)
        );
    }

    // Changes whenever an upload or a deleted file changes what the page shows.
    public function version(): string
    {
        $calls = DB::table(self::CALLS)
            ->selectRaw('COUNT(*) AS n, MAX(id) AS last, COALESCE(SUM(citizen_id), 0) AS listed')
            ->first();
        $list = DB::table(self::LIST)->selectRaw('COUNT(*) AS n, MAX(id) AS last')->first();

        return md5(json_encode([self::DATA_VERSION, $calls, $list]));
    }

    // The campaign's totals for the Call Center page: every call, the citizens called (each CNIC once, a call
    // with no CNIC on its own) and the latest Service Date.
    public function summary(): array
    {
        $totals = DB::table(self::CALLS)
            ->selectRaw('COUNT(*) AS calls, COUNT(DISTINCT citizen_key) AS people, SUM(CASE WHEN citizen_key IS NULL THEN 1 ELSE 0 END) AS loose, MAX(service_date) AS last')
            ->first();

        return [
            'calls' => (int) $totals->calls,
            'people' => (int) $totals->people + (int) $totals->loose,
            'peopleLabel' => 'citizens',
            'lastCall' => $totals->last === null ? null : substr((string) $totals->last, 0, 10),
        ];
    }

    private function build(string $from, string $to): array
    {
        $this->prepare();
        $months = $this->months($from, $to);
        $monthIndex = array_flip($months);

        $agg = ['ALL' => $this->group(count($months))];

        $current = null;
        $calls = [];

        foreach ($this->calls($from, $to)->cursor() as $call) {
            $call = $this->read($call, $monthIndex);

            // Each call in its own district.
            foreach (['ALL', $call->districtName] as $key) {
                $agg[$key] ??= $this->group(count($months));
                $this->addCall($agg[$key], $call);
            }

            // A citizen's calls follow one another (ordered by CNIC); a call with no CNIC is a citizen of its own.
            $key = $call->citizen_key ?? 'row'.$call->id;
            if ($key !== $current && $calls !== []) {
                $this->addCitizen($agg, $calls, count($months));
                $calls = [];
            }
            $current = $key;
            $calls[] = $call;
        }

        if ($calls !== []) {
            $this->addCitizen($agg, $calls, count($months));
        }

        foreach ($agg as $key => &$g) {
            $this->finish($g, $key === 'ALL');
        }
        unset($g);

        $dists = array_values(array_filter(array_keys($agg), fn ($d) => $d !== 'ALL' && $d !== self::NO_DISTRICT));
        sort($dists, SORT_NATURAL | SORT_FLAG_CASE);
        if (isset($agg[self::NO_DISTRICT])) {
            $dists[] = self::NO_DISTRICT;
        }

        return [
            'meta' => [
                'months' => $months,
                'round2' => $this->round2($months),
                'span_months' => $this->span($months),
                'status' => array_merge($this->statuses, [self::NO_STATUS]),
                'groups' => self::GROUPS,
                'atoms' => array_map(fn ($label) => [$label, $this->atomGroup[$label]], $this->atoms),
                'who' => $this->who,
                'svc' => $this->services,
                'ans' => array_map(fn ($q) => $q[1], self::QUESTIONS),
                'few' => self::FEW,
                'from' => $from,
                'to' => $to,
                'dated' => $this->datedRange(),
                // Every district in the calls, whatever the dates, for the district filter.
                'districts' => $this->allDistricts(),
            ],
            'dists' => $dists,
            'agg' => $agg,
        ];
    }

    // The lists the figures are kept in, in the design's order, with whatever else the files hold added after,
    // as typed, so every district has the same places.
    private array $statuses = [];
    private array $atoms = [];
    private array $atomIndex = [];
    private array $atomGroup = [];
    private array $who = [];
    private array $whoIndex = [];
    private array $services = [];
    private array $serviceIndex = [];
    private array $remarkCache = [];
    private array $serviceCache = [];
    private array $tehsilCache = [];

    private function prepare(): void
    {
        $groupIndex = array_flip(array_column(self::GROUPS, 0));

        $this->statuses = self::STATUSES;
        foreach (DB::table(self::CALLS)->whereNotNull('call_status')->distinct()->pluck('call_status') as $status) {
            $this->statusIndex($status);
        }

        $this->atoms = array_keys(self::ATOMS);
        $this->atomIndex = array_flip($this->atoms);
        $this->atomGroup = array_map(fn ($key) => $groupIndex[$key], self::ATOMS);
        $this->who = self::WHO;
        $this->whoIndex = array_flip(self::WHO);
        $this->remarkCache = [];

        foreach (DB::table(self::CALLS)->whereNotNull('remarks')->distinct()->pluck('remarks') as $remarks) {
            $this->remarks($remarks);
        }

        $this->services = array_keys(self::SERVICES);
        $this->serviceIndex = [];
        foreach (array_values(self::SERVICES) as $i => $types) {
            foreach ($types as $type) {
                $this->serviceIndex[$type] = $i;
            }
        }
        $this->serviceCache = [];

        foreach (DB::table(self::CALLS)->whereNotNull('service_type')->distinct()->pluck('service_type') as $type) {
            $this->serviceTypes($type);
        }

        $this->tehsilCache = [];
    }

    // The issues a call's remarks name, as places in the list of issues, and who asked for a bribe.
    private function remarks(?string $remarks): array
    {
        $remarks = (string) $remarks;

        if (isset($this->remarkCache[$remarks])) {
            return $this->remarkCache[$remarks];
        }

        $atoms = [];
        $who = [];

        foreach (self::split($remarks) as $label) {
            if (preg_match(self::BRIBE_REMARK, $label, $m)) {
                $atoms[$this->atomIndex[self::BRIBE_LABEL]] = true;

                foreach (preg_split('/,\s*|\s+and\s+/u', $m[1] ?? '') as $name) {
                    $name = trim($name);
                    if ($name === '') {
                        continue;
                    }
                    if (! isset($this->whoIndex[$name])) {
                        $this->who[] = $name;
                        $this->whoIndex[$name] = count($this->who) - 1;
                    }
                    $who[$this->whoIndex[$name]] = true;
                }
            } elseif (preg_match(self::FEE_REMARK, $label)) {
                $atoms[$this->atomIndex[self::FEE_LABEL]] = true;
            } else {
                if (! isset($this->atomIndex[$label])) {
                    $this->atoms[] = $label;
                    $this->atomIndex[$label] = count($this->atoms) - 1;
                    $this->atomGroup[$label] = array_search(self::NEW_LABEL_GROUP, array_column(self::GROUPS, 0), true);
                }
                $atoms[$this->atomIndex[$label]] = true;
            }
        }

        return $this->remarkCache[$remarks] = [array_keys($atoms), array_keys($who)];
    }

    // A remarks label not in the design's list (it is counted under "Other issue", by its own name).
    public static function isNewLabel(string $label): bool
    {
        return ! isset(self::ATOMS[$label]) && ! preg_match(self::BRIBE_REMARK, $label) && ! preg_match(self::FEE_REMARK, $label);
    }

    // The services a Service Type names, as places in the list of services.
    private function serviceTypes(?string $type): array
    {
        $type = (string) $type;

        if (isset($this->serviceCache[$type])) {
            return $this->serviceCache[$type];
        }

        $found = [];
        foreach (explode(',', $type) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (! isset($this->serviceIndex[$part])) {
                $this->services[] = $part;
                $this->serviceIndex[$part] = count($this->services) - 1;
            }
            $found[$this->serviceIndex[$part]] = true;
        }

        return $this->serviceCache[$type] = array_keys($found);
    }

    private function statusIndex(?string $status): int
    {
        $status = trim((string) $status);

        if ($status === '') {
            return -1;
        }

        $code = self::STATUS_CODES[mb_strtolower($status)] ?? null;
        if ($code !== null) {
            return $code;
        }

        $index = $this->find($status, $this->statuses);
        if ($index === null) {
            $this->statuses[] = $status;
            $index = count($this->statuses) - 1;
        }

        return $index;
    }

    // The months with calls (YYYY-MM of the Service Date), oldest first.
    private function months(string $from, string $to): array
    {
        $months = [];

        foreach ($this->dated(DB::table(self::CALLS), $from, $to)->whereNotNull('service_date')->distinct()->pluck('service_date') as $date) {
            $months[substr((string) $date, 0, 7)] = true;
        }

        $months = array_keys($months);
        sort($months);

        return $months;
    }

    // The second round of calls starts after the longest gap between two months with calls. The month before
    // it, or null when there is no gap.
    private function round2(array $months): ?string
    {
        $best = 1;
        $round2 = null;

        for ($i = 1; $i < count($months); $i++) {
            $gap = $this->monthNumber($months[$i]) - $this->monthNumber($months[$i - 1]);
            if ($gap > $best) {
                $best = $gap;
                $number = $this->monthNumber($months[$i]) - 1;
                $round2 = sprintf('%04d-%02d', intdiv($number, 12), $number % 12 + 1);
            }
        }

        return $round2;
    }

    // Months from the first month with calls to the latest, counting months with none.
    private function span(array $months): int
    {
        return $months === [] ? 0 : $this->monthNumber(end($months)) - $this->monthNumber($months[0]) + 1;
    }

    private function monthNumber(string $month): int
    {
        return (int) substr($month, 0, 4) * 12 + (int) substr($month, 5, 2) - 1;
    }

    private function dated($query, string $from, string $to)
    {
        return $query
            ->when($from !== '', fn ($q) => $q->where('service_date', '>=', $from))
            ->when($to !== '', fn ($q) => $q->where('service_date', '<=', $to));
    }

    // The calls in the dates, by citizen, with the mauza of the citizen's row in the department's list.
    private function calls(string $from, string $to)
    {
        return $this->dated(DB::table(self::CALLS.' as c'), $from, $to)
            ->leftJoin(self::LIST.' as l', 'l.id', '=', 'c.citizen_id')
            ->orderBy('c.citizen_key')
            ->orderBy('c.id')
            ->select([
                'c.id', 'c.citizen_key', 'c.district', 'c.tehsil', 'c.mauza', 'c.service_date', 'c.service_type',
                'c.call_status', 'c.visited', 'c.staff_ok', 'c.documents_received', 'c.bribe', 'c.satisfied', 'c.remarks',
                'l.mauza as list_mauza',
            ]);
    }

    // A call's values worked out once.
    private function read(object $call, array $monthIndex): object
    {
        $district = trim((string) $call->district);
        $call->districtName = $district === '' ? self::NO_DISTRICT : $district;
        $call->date = $call->service_date === null ? null : substr((string) $call->service_date, 0, 10);
        $call->month = $call->date === null ? null : ($monthIndex[substr($call->date, 0, 7)] ?? null);
        $call->status = $this->statusIndex($call->call_status);
        $call->connected = $call->status === 0;
        $call->feedback = $call->connected && $this->is($call->visited, 'Yes');
        $call->atoms = [];
        $call->who = [];
        $call->groups = [];

        if ($call->feedback) {
            [$atoms, $who] = $this->remarks($call->remarks);

            $said = [];
            if ($this->is($call->documents_received, 'No')) {
                $said[] = $this->atomIndex[self::SAID_DOCS];
            }
            if ($this->is($call->staff_ok, 'No')) {
                $said[] = $this->atomIndex[self::SAID_STAFF];
            }
            if ($this->is($call->bribe, 'Yes')) {
                $said[] = $this->atomIndex[self::SAID_BRIBE];
            }

            $call->atoms = array_values(array_unique(array_merge($said, $atoms)));
            $call->who = $who;
            $call->groups = array_values(array_unique(array_map(fn ($i) => $this->atomGroup[$this->atoms[$i]], $call->atoms)));
        }

        return $call;
    }

    private function addCall(array &$g, object $call): void
    {
        $g['calls']++;
        $key = $call->status === -1 ? 'none' : $call->status;
        $g['out'][$key] = ($g['out'][$key] ?? 0) + 1;

        if ($call->month === null) {
            return;
        }

        $g['mcalls'][$call->month]++;

        if ($call->feedback) {
            $g['mfb'][$call->month]++;
            if ($call->atoms !== []) {
                $g['miss'][$call->month]++;
                foreach ($call->groups as $k) {
                    $g['mcat'][$call->month][$k]++;
                }
            }
        }
    }

    // One citizen's calls: in their district and in all of Punjab.
    private function addCitizen(array &$agg, array $calls, int $months): void
    {
        // Oldest first: by Service Date, then in the order they are in the files.
        usort($calls, fn ($a, $b) => [$a->date === null ? 1 : 0, (string) $a->date, $a->id] <=> [$b->date === null ? 1 : 0, (string) $b->date, $b->id]);

        $connected = array_values(array_filter($calls, fn ($c) => $c->connected));
        $feedback = array_values(array_filter($connected, fn ($c) => $c->feedback));
        $latest = $feedback === [] ? null : end($feedback);
        $district = ($latest ?? end($calls))->districtName;

        $visit = $connected === [] ? null : $this->find((string) end($connected)->visited, self::QUESTIONS['Visited Arazi Center / Patwari?'][1]);

        foreach (['ALL', $district] as $key) {
            $agg[$key] ??= $this->group($months);
            $g = &$agg[$key];

            $g['people']++;
            $g['ncalls'][min(count($calls), 4) - 1]++;

            if ($connected !== []) {
                $g['reached']++;
                if ($visit !== null) {
                    $g['visit'][$visit]++;
                }
            }

            if ($latest === null) {
                unset($g);
                continue;
            }

            $issue = $latest->atoms !== [];
            $g['fb']++;
            $g['iss'] += (int) $issue;
            $g['anyiss'] += (int) (array_filter($feedback, fn ($c) => $c->atoms !== []) !== []);

            foreach ($latest->atoms as $i) {
                $g['atom'][$i] = ($g['atom'][$i] ?? 0) + 1;
            }
            foreach ($latest->groups as $k) {
                $g['cat'][$k]++;
            }
            foreach ($latest->who as $i) {
                $g['who'][$i] = ($g['who'][$i] ?? 0) + 1;
            }
            foreach ($this->serviceTypes($latest->service_type) as $s) {
                $g['svc'][$s] ??= [0, 0, array_fill(0, count(self::GROUPS), 0)];
                $g['svc'][$s][0]++;
                $g['svc'][$s][1] += (int) $issue;
                foreach ($latest->groups as $k) {
                    $g['svc'][$s][2][$k]++;
                }
            }
            foreach (self::QUESTIONS as $question => [$column, $answers]) {
                $a = $this->find((string) $latest->{$column}, $answers);
                if ($a !== null) {
                    $g['ans'][$question][$a]++;
                }
            }

            // Citizens who gave feedback after visits on two or more days: was a problem reported on an earlier
            // call gone by the latest one?
            if (count(array_unique(array_map(fn ($c) => (string) $c->date, $feedback))) >= 2) {
                $earlier = array_filter(array_slice($feedback, 0, -1), fn ($c) => $c->atoms !== []) !== [];
                $g['chg'][0]++;
                $g['chg'][1] += (int) $earlier;
                $g['chg'][2] += (int) ($earlier && ! $issue);
                $g['chg'][3] += (int) (! $earlier && $issue);
            }

            // The district's tehsils and mauzas.
            if ($key !== 'ALL') {
                $tehsil = $this->tehsil($latest->tehsil);
                $g['teh'][$tehsil] ??= [0, 0, array_fill(0, count(self::GROUPS), 0)];
                $g['teh'][$tehsil][0]++;
                $g['teh'][$tehsil][1] += (int) $issue;
                foreach ($latest->groups as $k) {
                    $g['teh'][$tehsil][2][$k]++;
                }

                $mauza = $this->place($latest->mauza);
                $mauza = $mauza !== '' ? $mauza : $this->place($latest->list_mauza);
                if ($mauza !== '') {
                    $g['mz_known']++;
                    $place = $mauza."\u{0}".$tehsil;
                    $g['mz'][$place] ??= [0, 0];
                    $g['mz'][$place][0]++;
                    $g['mz'][$place][1] += (int) $issue;
                }
            }

            unset($g);
        }
    }

    // The lists grew while reading, so every district gets a place for each, in the same order. "Status not
    // recorded" comes last. A district's tehsils and mauzas become the design's table rows.
    private function finish(array &$g, bool $all): void
    {
        $groups = count(self::GROUPS);

        $out = array_fill(0, count($this->statuses) + 1, 0);
        foreach ($g['out'] as $k => $n) {
            $out[$k === 'none' ? count($this->statuses) : $k] = $n;
        }
        $g['out'] = $out;

        $g['atom'] = $this->filled($g['atom'], count($this->atoms), 0);
        $g['who'] = $this->filled($g['who'], count($this->who), 0);
        $g['svc'] = $this->filled($g['svc'], count($this->services), [0, 0, array_fill(0, $groups, 0)]);

        if ($all) {
            $g['teh'] = [];
            $g['mz'] = [];

            return;
        }

        $teh = [];
        foreach ($g['teh'] as $name => $row) {
            $teh[] = [(string) $name, $row[0], $row[1], $this->top($row[2])];
        }
        usort($teh, fn ($a, $b) => [$b[1], $a[0]] <=> [$a[1], $b[0]]);
        $g['teh'] = $teh;

        $mz = [];
        foreach ($g['mz'] as $place => $row) {
            if ($row[1] > 0) {
                [$mauza, $tehsil] = explode("\u{0}", (string) $place, 2);
                $mz[] = [$mauza, $tehsil, $row[0], $row[1]];
            }
        }
        usort($mz, fn ($a, $b) => [$b[3], $b[2], $a[0], $a[1]] <=> [$a[3], $a[2], $b[0], $b[1]]);
        $g['mz'] = array_slice($mz, 0, self::TOP_MAUZAS);
    }

    private function filled(array $values, int $size, mixed $empty): array
    {
        $list = array_fill(0, $size, $empty);
        foreach ($values as $k => $v) {
            $list[$k] = $v;
        }

        return $list;
    }

    // The place of the largest count, or -1 when every count is 0.
    private function top(array $counts): int
    {
        $best = -1;
        $value = 0;
        foreach ($counts as $i => $n) {
            if ($n > $value) {
                $value = $n;
                $best = $i;
            }
        }

        return $best;
    }

    // A tehsil as the page shows it: an English name in its Urdu spelling.
    private function tehsil(?string $name): string
    {
        $name = $this->place($name);

        if (isset($this->tehsilCache[$name])) {
            return $this->tehsilCache[$name];
        }

        $shown = preg_match('/[A-Za-z]/', $name) ? (self::TEHSILS[mb_strtoupper($name)] ?? $name) : $name;

        return $this->tehsilCache[$name] = $shown === '' ? 'Tehsil not written' : $shown;
    }

    // Urdu names written in two ways (ا with a separate madda, or آ) are the same name.
    private function place(?string $name): string
    {
        $name = trim((string) $name);

        if ($name !== '' && class_exists(Normalizer::class)) {
            $name = Normalizer::normalize($name, Normalizer::FORM_C) ?: $name;
        }

        return $name;
    }

    private function is(?string $value, string $answer): bool
    {
        return strcasecmp(trim((string) $value), $answer) === 0;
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

    // The first and last Service Dates on file, for the date filter.
    private function datedRange(): array
    {
        $range = DB::table(self::CALLS)
            ->selectRaw('MIN(service_date) AS first, MAX(service_date) AS last, SUM(CASE WHEN service_date IS NULL THEN 1 ELSE 0 END) AS undated')
            ->first();

        return [
            'first' => $range->first === null ? null : substr((string) $range->first, 0, 10),
            'last' => $range->last === null ? null : substr((string) $range->last, 0, 10),
            'undated' => (int) $range->undated,
        ];
    }

    private function allDistricts(): array
    {
        $names = DB::table(self::CALLS)->whereNotNull('district')->distinct()->pluck('district')
            ->map(fn ($d) => trim((string) $d))
            ->filter(fn ($d) => $d !== '')
            ->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();

        if (DB::table(self::CALLS)->where(fn ($q) => $q->whereNull('district')->orWhere('district', ''))->exists()) {
            $names[] = self::NO_DISTRICT;
        }

        return $names;
    }

    private function group(int $months): array
    {
        $groups = count(self::GROUPS);

        return [
            'calls' => 0, 'people' => 0, 'reached' => 0, 'fb' => 0, 'iss' => 0, 'anyiss' => 0,
            'out' => [],
            'mcalls' => array_fill(0, $months, 0),
            'mfb' => array_fill(0, $months, 0),
            'miss' => array_fill(0, $months, 0),
            'mcat' => array_fill(0, $months, array_fill(0, $groups, 0)),
            'cat' => array_fill(0, $groups, 0),
            'atom' => [],
            'who' => [],
            'svc' => [],
            'ans' => array_map(fn ($q) => array_fill(0, count($q[1]), 0), self::QUESTIONS),
            'visit' => [0, 0, 0],
            'ncalls' => [0, 0, 0, 0],
            'chg' => [0, 0, 0, 0],
            'teh' => [],
            'mz' => [],
            'mz_known' => 0,
        ];
    }

    // A call's remarks as its labels: one or more, joined by semicolons.
    public static function split(?string $remarks): array
    {
        if ($remarks === null) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(';', $remarks)), fn ($label) => $label !== ''));
    }
}
