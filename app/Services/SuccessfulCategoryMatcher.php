<?php

namespace App\Services;

use App\Models\TicketCategory;
use Illuminate\Support\Collection;

class SuccessfulCategoryMatcher
{
    /**
     * Resolve which of the customer's chosen categories actually succeeded.
     *
     * The matcher deliberately returns no category when the report is
     * missing or ambiguous. Callers must send that order to admin review
     * instead of guessing the primary category, because the fee and QRIS
     * amount depend on the successful category.
     *
     * @param  Collection<int, TicketCategory>  $categories
     * @return array{category: ?TicketCategory, reason: ?string}
     */
    public function match(
        Collection $categories,
        ?string $keyword = null,
        ?string $packageName = null,
        ?string $rawReport = null,
    ): array {
        $categories = $categories
            ->filter(fn ($category) => $category instanceof TicketCategory)
            ->unique('id')
            ->values();

        if ($categories->count() === 1) {
            return ['category' => $categories->first(), 'reason' => null];
        }

        $keywordTokens = $this->tokens($keyword);
        if ($keywordTokens !== []) {
            $keywordMatches = $categories->filter(
                fn (TicketCategory $category) => $this->tokens($category->keyword) === $keywordTokens
            )->values();

            if ($keywordMatches->count() === 1) {
                return ['category' => $keywordMatches->first(), 'reason' => null];
            }

            if ($keywordMatches->count() > 1) {
                return $this->ambiguous();
            }
        }

        foreach ([$packageName, $rawReport] as $text) {
            $matches = $this->phraseMatches($categories, $text);

            if ($matches->count() === 1) {
                return ['category' => $matches->first(), 'reason' => null];
            }

            if ($matches->count() > 1) {
                return $this->ambiguous();
            }
        }

        return [
            'category' => null,
            'reason' => 'Kategori sukses tidak dikenali dari laporan bot.',
        ];
    }

    /**
     * Find category names/keywords as complete token phrases.
     *
     * Token matching prevents "CAT 1" from matching inside "CAT 10".
     * A shorter nested label such as "CAT" is ignored when the longer
     * "CAT 1" label matches the same span. Separate category mentions
     * remain ambiguous and require admin review.
     *
     * @param  Collection<int, TicketCategory>  $categories
     * @return Collection<int, TicketCategory>
     */
    private function phraseMatches(Collection $categories, ?string $text): Collection
    {
        $textTokens = $this->tokens($text);
        if ($textTokens === []) {
            return collect();
        }

        $spans = [];

        foreach ($categories as $category) {
            $labels = collect([$category->name, $category->keyword])
                ->map(fn (?string $label) => $this->tokens($label))
                ->filter(fn (array $tokens) => $tokens !== [])
                ->unique(fn (array $tokens) => implode("\0", $tokens))
                ->values();

            foreach ($labels as $labelTokens) {
                $labelLength = count($labelTokens);
                $lastStart = count($textTokens) - $labelLength;

                for ($start = 0; $start <= $lastStart; $start++) {
                    if (array_slice($textTokens, $start, $labelLength) !== $labelTokens) {
                        continue;
                    }

                    $spans[] = [
                        'category' => $category,
                        'start' => $start,
                        'end' => $start + $labelLength,
                        'length' => $labelLength,
                    ];
                }
            }
        }

        $outermostSpans = array_filter($spans, function (array $span) use ($spans) {
            foreach ($spans as $other) {
                if ($other === $span || $other['length'] <= $span['length']) {
                    continue;
                }

                if ($other['start'] <= $span['start'] && $other['end'] >= $span['end']) {
                    return false;
                }
            }

            return true;
        });

        return collect($outermostSpans)
            ->map(fn (array $span) => $span['category'])
            ->unique('id')
            ->values();
    }

    /**
     * Normalize text into comparable word/number tokens.
     *
     * Letter-number transitions are split so "cat10", "CAT-10", and
     * "Cat 10" all become ["cat", "10"].
     *
     * @return array<int, string>
     */
    private function tokens(?string $value): array
    {
        $value = mb_strtolower(trim((string) $value));
        if ($value === '') {
            return [];
        }

        $value = preg_replace(
            '/(?<=\p{L})(?=\d)|(?<=\d)(?=\p{L})/u',
            ' ',
            $value
        ) ?? $value;

        preg_match_all('/[\p{L}\p{N}]+/u', $value, $matches);

        return $matches[0] ?? [];
    }

    /** @return array{category: null, reason: string} */
    private function ambiguous(): array
    {
        return [
            'category' => null,
            'reason' => 'Kategori sukses ambigu karena laporan cocok dengan lebih dari satu pilihan kategori.',
        ];
    }
}
