<?php

namespace App\Services\Planner;

use App\Models\Category;
use App\Models\EventType;
use Carbon\CarbonImmutable;

/**
 * The AI Planner's text reader for when Claude is unavailable (approved 2026-12-05).
 *
 * Reads a customer's description (English or Arabic) and returns the same raw shape as PlannerAi::analyze:
 * event_type, guest_count, budget, event_date, event_time, event_end_time, delivery_area, categories, theme.
 * It only recognises what is clearly written — numbers next to "guests" / "JOD", dates, times, the
 * catalogue's own occasion, service and area names plus the synonyms in config/planner_keywords.php.
 * Anything unclear stays null. PlannerRequirements::normalize() then validates every value as usual.
 */
class PlannerTextRules
{
    private const MONTHS = [
        'january' => 1, 'jan' => 1, 'february' => 2, 'feb' => 2, 'march' => 3, 'mar' => 3, 'april' => 4, 'apr' => 4,
        'may' => 5, 'june' => 6, 'jun' => 6, 'july' => 7, 'jul' => 7, 'august' => 8, 'aug' => 8,
        'september' => 9, 'sep' => 9, 'sept' => 9, 'october' => 10, 'oct' => 10, 'november' => 11, 'nov' => 11, 'december' => 12, 'dec' => 12,
        // Arabic: Levantine and Gulf/Egyptian month names
        'كانون الثاني' => 1, 'يناير' => 1, 'شباط' => 2, 'فبراير' => 2, 'آذار' => 3, 'اذار' => 3, 'مارس' => 3, 'نيسان' => 4, 'أبريل' => 4, 'ابريل' => 4,
        'أيار' => 5, 'ايار' => 5, 'مايو' => 5, 'حزيران' => 6, 'يونيو' => 6, 'تموز' => 7, 'يوليو' => 7, 'آب' => 8, 'اب' => 8, 'أغسطس' => 8, 'اغسطس' => 8,
        'أيلول' => 9, 'ايلول' => 9, 'سبتمبر' => 9, 'تشرين الأول' => 10, 'تشرين الاول' => 10, 'أكتوبر' => 10, 'اكتوبر' => 10,
        'تشرين الثاني' => 11, 'نوفمبر' => 11, 'كانون الأول' => 12, 'كانون الاول' => 12, 'ديسمبر' => 12,
    ];

    private const WEEKDAYS = [
        'sunday' => 0, 'monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6,
        'الأحد' => 0, 'الاحد' => 0, 'الإثنين' => 1, 'الاثنين' => 1, 'الثلاثاء' => 2, 'الأربعاء' => 3, 'الاربعاء' => 3, 'الخميس' => 4, 'الجمعة' => 5, 'السبت' => 6,
    ];

    /** Common Arabic prefixes (and, with, for, the …) stripped before comparing single words. */
    private const AR_PREFIXES = ['وبال', 'وال', 'بال', 'لل', 'فال', 'كال', 'ال', 'و', 'ب', 'ل', 'ف'];

    public function __construct(private readonly PlannerRequirements $requirements) {}

    public function extract(string $text): array
    {
        $plain = $this->normalizeText($text);
        [$start, $end] = $this->times($plain);

        return [
            'event_type' => $this->bestMatch($plain, $this->eventTypeWords()),
            'guest_count' => $this->guests($plain),
            'budget' => $this->budget($plain),
            'event_date' => $this->date($plain),
            'event_time' => $start,
            'event_end_time' => $end,
            'delivery_area' => $this->area($plain),
            'event_address' => null,
            'categories' => $this->allMatches($plain, $this->categoryWords()),
            'requirements' => [],
            'theme' => $this->theme($plain),
        ];
    }

    // ------------------------------------------------------------------ numbers

    private function guests(string $t): ?int
    {
        $patterns = [
            '/(\d{1,3})\s*(?:guests?|people|persons?|pax|attendees|kids|children|adults)\b/u',
            '/(\d{1,3})\s*(?:ضيف|ضيوف|ضيفاً|ضيفا|شخص|أشخاص|اشخاص|مدعو|مدعوين|طفل|أطفال|اطفال)/u',
            '/(?:guests?|people)\s*[:\-]?\s*(\d{1,3})\b/u',
            '/(?:عدد\s+(?:الضيوف|المدعوين|الأشخاص|الاشخاص))\s*[:\-]?\s*(\d{1,3})/u',
        ];
        foreach ($patterns as $p) {
            if (preg_match($p, $t, $m) && (int) $m[1] >= 1 && (int) $m[1] <= PlannerRequirements::MAX_GUESTS) {
                return (int) $m[1];
            }
        }

        return null;
    }

    private function budget(string $t): ?float
    {
        $patterns = [
            '/(\d{1,6}(?:[.,]\d{1,3})?)\s*(?:jod|jd|dinars?|دينار|دنانير|ليرة|د\.?\s?أ)/u',
            '/(?:jod|jd)\s*(\d{1,6}(?:[.,]\d{1,3})?)/u',
            '/(?:budget|spend)[^\d]{0,25}(\d{1,6}(?:[.,]\d{1,3})?)/u',
            '/(?:ميزانية|الميزانية|ميزانيتي|بميزانية|ميزانيه)[^\d]{0,25}(\d{1,6}(?:[.,]\d{1,3})?)/u',
        ];
        foreach ($patterns as $p) {
            if (preg_match($p, $t, $m)) {
                $value = (float) str_replace(',', '.', $m[1]);
                if ($value >= 1 && $value <= PlannerRequirements::MAX_BUDGET) {
                    return $value;
                }
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ date & time

    private function date(string $t): ?string
    {
        $today = $this->requirements->today();
        $build = function (int $day, int $month, ?int $year) use ($today): ?string {
            $year ??= (int) $today->format('Y');
            if (! checkdate($month, $day, $year)) {
                return null;
            }
            $date = CarbonImmutable::create($year, $month, $day, 0, 0, 0, $today->getTimezone());
            if ($date->lt($today)) {
                $date = $date->addYear(); // "December 20" written in January means next December
            }

            return $date->toDateString();
        };

        if (preg_match('/\b(20\d{2})-(\d{1,2})-(\d{1,2})\b/u', $t, $m)) {
            return $build((int) $m[3], (int) $m[2], (int) $m[1]);
        }
        if (preg_match('/\b(\d{1,2})[\/.](\d{1,2})(?:[\/.](20\d{2}|\d{2}))?\b/u', $t, $m)) {
            $year = isset($m[3]) ? (int) (strlen($m[3]) === 2 ? '20'.$m[3] : $m[3]) : null;

            return $build((int) $m[1], (int) $m[2], $year); // day/month, as written in Jordan
        }

        $months = implode('|', array_map(fn ($k) => preg_quote($k, '/'), array_keys(self::MONTHS)));
        if (preg_match('/(\d{1,2})(?:st|nd|rd|th)?\s+(?:of\s+)?('.$months.')(?:\s+(20\d{2}))?/u', $t, $m)) {
            return $build((int) $m[1], self::MONTHS[$m[2]], isset($m[3]) ? (int) $m[3] : null);
        }
        if (preg_match('/('.$months.')\s+(\d{1,2})(?:st|nd|rd|th)?(?:,?\s+(20\d{2}))?/u', $t, $m)) {
            return $build((int) $m[2], self::MONTHS[$m[1]], isset($m[3]) ? (int) $m[3] : null);
        }

        if (preg_match('/\b(?:today|tonight)\b|اليوم|الليلة/u', $t)) {
            return $today->toDateString();
        }
        if (preg_match('/\btomorrow\b|غدا|غداً|بكرة|بكره/u', $t)) {
            return $today->addDay()->toDateString();
        }
        foreach (self::WEEKDAYS as $word => $dow) {
            if ($this->containsWord($t, $word)) {
                $days = ($dow - $today->dayOfWeek + 7) % 7 ?: 7; // the next one, never today

                return $today->addDays($days)->toDateString();
            }
        }

        return null;
    }

    private const PM = ['pm', 'p.m.', 'مساء', 'مساءا', 'المساء', 'العصر', 'عصرا', 'بالليل', 'ليلا', 'م'];
    private const TIME_SUFFIX = '(am|pm|a\.m\.|p\.m\.|صباحا|الصبح|مساءا|مساء|المساء|العصر|عصرا|بالليل|ليلا|ص(?![\p{L}])|م(?![\p{L}]))';

    /**
     * Start and end time. Ranges first ("6-10 pm", "from 6 to 10pm", "من 6 لل 10 مساء", "18:00 - 22:00"),
     * then single times; a second separate time is read as the end. An end not after the start is dropped.
     *
     * @return array{0:?string,1:?string}
     */
    private function times(string $t): array
    {
        $num = '(\d{1,2})(?::(\d{2}))?';
        $join = '\s*(?:-|–|to|till|until|إلى|الى|حتى|لغاية|لعند|لل|ل)\s*';
        if (preg_match('/(?<![\d:\/])'.$num.'\s*'.self::TIME_SUFFIX.'?'.$join.$num.'\s*'.self::TIME_SUFFIX.'/u', $t, $m)) {
            $startSuffix = ($m[3] ?? '') !== '' ? $m[3] : $m[6];
            $end = $this->clock((int) $m[4], $m[5] ?? '', $m[6]);
            $start = $this->clock((int) $m[1], $m[2] ?? '', $startSuffix);
            if ($start !== null && $end !== null && ($m[3] ?? '') === '' && $start > $end) {
                $start = $this->clock((int) $m[1], $m[2] ?? '', 'am'); // "11 - 2 pm" starts in the morning
            }

            return $this->ordered($start, $end);
        }
        if (preg_match('/\b([01]?\d|2[0-3]):([0-5]\d)'.$join.'([01]?\d|2[0-3]):([0-5]\d)\b/u', $t, $m)) {
            return $this->ordered(sprintf('%02d:%02d', (int) $m[1], (int) $m[2]), sprintf('%02d:%02d', (int) $m[3], (int) $m[4]));
        }

        $found = [];
        if (preg_match_all('/(?<![\d:\/])'.$num.'\s*'.self::TIME_SUFFIX.'/u', $t, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($all as $m) {
                $found[$m[0][1]] = $this->clock((int) $m[1][0], $m[2][0] ?? '', $m[3][0]);
            }
        }
        if (preg_match_all('/\b([01]?\d|2[0-3]):([0-5]\d)\b/u', $t, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($all as $m) {
                $found[$m[0][1]] ??= sprintf('%02d:%02d', (int) $m[1][0], (int) $m[2][0]);
            }
        }
        ksort($found);
        $found = array_values(array_unique(array_filter($found)));

        return $this->ordered($found[0] ?? null, $found[1] ?? null);
    }

    private function clock(int $hour, string $minute, string $suffix): ?string
    {
        $min = $minute !== '' ? (int) $minute : 0;
        if ($hour < 1 || $hour > 12 || $min > 59) {
            return null;
        }
        $pm = in_array($suffix, self::PM, true);
        if ($pm && $hour < 12) {
            $hour += 12;
        } elseif (! $pm && $hour === 12) {
            $hour = 0;
        }

        return sprintf('%02d:%02d', $hour, $min);
    }

    /** @return array{0:?string,1:?string} */
    private function ordered(?string $start, ?string $end): array
    {
        return [$start, $start !== null && $end !== null && $end > $start ? $end : null];
    }

    // ------------------------------------------------------------------ catalogue words

    private function area(string $t): ?string
    {
        foreach ($this->requirements->areas() as $area) {
            foreach (array_filter([$area['area'], $area['area_ar'] ?? null]) as $name) {
                if ($this->containsWord($t, $this->normalizeText($name))) {
                    return $area['area'];
                }
            }
        }

        return null; // "Amman" alone is not an area: the customer picks the district
    }

    private function theme(string $t): ?string
    {
        $found = [];
        foreach (config('planner_keywords.theme', []) as $word) {
            if ($this->containsWord($t, $this->normalizeText($word))) {
                $found[] = $word;
            }
        }

        $found = array_slice(array_unique($found), 0, 6);
        $arabic = $found && preg_match('/\p{Arabic}/u', $found[0]);

        return $found ? implode($arabic ? '، ' : ', ', $found) : null;
    }

    /** slug => [words] for occasions: config synonyms + the catalogue's English and Arabic names. */
    private function eventTypeWords(): array
    {
        return $this->withCatalogueNames(EventType::where('is_active', true)->get(['slug', 'name', 'name_ar']), config('planner_keywords.event_types', []));
    }

    private function categoryWords(): array
    {
        return $this->withCatalogueNames(Category::where('is_active', true)->get(['slug', 'name', 'name_ar']), config('planner_keywords.categories', []));
    }

    private function withCatalogueNames($rows, array $synonyms): array
    {
        $words = [];
        foreach ($rows as $row) {
            $words[$row->slug] = array_values(array_unique(array_filter([
                ...($synonyms[$row->slug] ?? []),
                $row->name,
                $row->name_ar ?? null,
            ])));
        }

        return $words;
    }

    /** The slug whose words appear earliest-longest in the text (one occasion). */
    private function bestMatch(string $t, array $words): ?string
    {
        $best = null;
        $bestLength = 0;
        foreach ($words as $slug => $list) {
            foreach ($list as $word) {
                $w = $this->normalizeText($word);
                if (mb_strlen($w) > $bestLength && $this->containsWord($t, $w)) {
                    $best = $slug;
                    $bestLength = mb_strlen($w);
                }
            }
        }

        return $best;
    }

    /** Every slug mentioned (several services). */
    private function allMatches(string $t, array $words): array
    {
        $found = [];
        foreach ($words as $slug => $list) {
            foreach ($list as $word) {
                if ($this->containsWord($t, $this->normalizeText($word))) {
                    $found[] = $slug;
                    break;
                }
            }
        }

        return $found;
    }

    // ------------------------------------------------------------------ text helpers

    private function normalizeText(string $text): string
    {
        $text = mb_strtolower($text);
        // Arabic-Indic and Persian digits → 0-9
        $text = strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '،' => ',', '’' => "'"]);
        // Remove Arabic diacritics and tatweel so "مصوّر" matches "مصور"
        $text = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $text) ?? $text;

        return preg_replace('/\s+/u', ' ', $text) ?? $text;
    }

    /**
     * Whole-word match. Latin words also match simple plurals; Arabic single words also match with the
     * usual attached prefixes (و / ب / ل / ال …), so "والتصوير" matches "تصوير".
     */
    private function containsWord(string $text, string $word): bool
    {
        $word = trim($word);
        if ($word === '') {
            return false;
        }
        $quoted = preg_quote($word, '/');

        if (preg_match('/\p{Arabic}/u', $word)) {
            if (str_contains($word, ' ')) {
                return (bool) preg_match('/(?<![\p{L}])'.$quoted.'(?![\p{L}])/u', $text);
            }
            foreach (preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $token) {
                if ($token === $word) {
                    return true;
                }
                foreach (self::AR_PREFIXES as $prefix) {
                    if (str_starts_with($token, $prefix) && mb_substr($token, mb_strlen($prefix)) === $word) {
                        return true;
                    }
                }
            }

            return false;
        }

        return (bool) preg_match('/(?<![\p{L}])'.$quoted.'(?:s|es)?(?![\p{L}])/u', $text);
    }
}
