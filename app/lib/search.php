<?php
declare(strict_types=1);

/**
 * Forgiving search: partial words and small misspellings still match.
 * Scores one record's text against the typed term; 0 means no match.
 */
function search_score(string $term, string ...$fields): int
{
    $term = search_normalise($term);
    if ($term === '') {
        return 1;
    }
    $text = search_normalise(implode(' ', $fields));
    if ($text === '') {
        return 0;
    }
    if (str_contains($text, $term)) {
        return str_starts_with($text, $term) ? 100 : 90;
    }
    $words = array_values(array_filter(explode(' ', $text)));
    $total = 0;
    foreach (array_filter(explode(' ', $term)) as $token) {
        $best = 0;
        foreach ($words as $word) {
            $best = max($best, token_score($token, $word));
            if ($best === 80) {
                break;
            }
        }
        if ($best === 0) {
            return 0;          // every typed word must match something
        }
        $total += $best;
    }
    return intdiv($total, max(1, count(array_filter(explode(' ', $term)))));
}

function token_score(string $token, string $word): int
{
    if (str_starts_with($word, $token)) {
        return 80;
    }
    if (strlen($token) >= 3 && str_contains($word, $token)) {
        return 70;
    }
    if (strlen($token) < 3) {
        return 0;
    }
    // Compare against the start of the word too, so "bel" ~ "bella" and "chrlie" ~ "charlie".
    $allowed = strlen($token) <= 4 ? 1 : (strlen($token) <= 7 ? 2 : 3);
    $distance = min(levenshtein($token, $word), levenshtein($token, substr($word, 0, strlen($token))));
    if ($distance <= $allowed) {
        return 60 - $distance * 10;
    }
    if (strlen($token) >= 4 && metaphone($token) !== '' && metaphone($token) === metaphone($word)) {
        return 35;
    }
    return 0;
}

function search_normalise(string $s): string
{
    $s = mb_strtolower($s);
    $s = strtr($s, ['ñ' => 'n', 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
    $s = preg_replace('/[^a-z0-9@.\- ]+/', ' ', $s) ?? '';
    return trim(preg_replace('/\s+/', ' ', $s) ?? '');
}

/**
 * Rank rows by search_score over the chosen fields; keep only matches.
 * @param callable(array):array $fieldsOf  returns the strings to search in for one row
 */
function search_rank(array $rows, string $term, callable $fieldsOf, int $limit = 200): array
{
    if (search_normalise($term) === '') {
        return array_slice($rows, 0, $limit);
    }
    $scored = [];
    foreach ($rows as $i => $row) {
        $score = search_score($term, ...$fieldsOf($row));
        if ($score > 0) {
            $scored[] = [$score, $i, $row];
        }
    }
    usort($scored, fn($a, $b) => [$b[0], $a[1]] <=> [$a[0], $b[1]]);
    return array_map(fn($s) => $s[2], array_slice($scored, 0, $limit));
}
