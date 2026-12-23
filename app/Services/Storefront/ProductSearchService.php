<?php

namespace App\Services\Storefront;

use Illuminate\Database\Eloquent\Builder;

/**
 * Server-side storefront product search (NB-025).
 *
 * Every word of the query must match somewhere on the product: its name, SKU, descriptions, flavour,
 * tags, category, its own ingredients, or - for a combo - the name and ingredients of the products
 * inside it. Words like "combo" / "bundle" also match every combo by its flag, even when the word
 * is not in its name.
 */
class ProductSearchService
{
    public const MAX_QUERY_LENGTH = 100;

    private const MAX_TERMS = 6;

    private const COMBO_WORDS = ['combo', 'combos', 'bundle', 'bundles'];

    /** @return list<string> */
    public function terms(?string $raw): array
    {
        $raw = mb_substr(trim((string) $raw), 0, self::MAX_QUERY_LENGTH);

        $terms = preg_split('/\s+/u', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique(array_map(fn (string $term) => mb_strtolower($term), $terms))), 0, self::MAX_TERMS);
    }

    public function apply(Builder $query, ?string $raw): Builder
    {
        $terms = $this->terms($raw);

        if ($terms === []) {
            return $query;
        }

        foreach ($terms as $term) {
            $like = $this->like($term);

            $query->where(function (Builder $q) use ($term, $like): void {
                $q->where('products.name', 'like', $like)
                    ->orWhere('products.sku', 'like', $like)
                    ->orWhere('products.short_description', 'like', $like)
                    ->orWhere('products.flavor', 'like', $like)
                    ->orWhere('products.tags', 'like', $like)
                    ->orWhere('products.combo_tagline', 'like', $like)
                    ->orWhere('products.combo_badge', 'like', $like)
                    ->orWhereHas('category', fn (Builder $c) => $c->where('name', 'like', $like))
                    ->orWhereHas('ingredients', fn (Builder $i) => $this->matchingIngredient($i, $like))
                    ->orWhereHas('comboItems.childVariant.product', function (Builder $child) use ($like): void {
                        $child->where(function (Builder $c) use ($like): void {
                            $c->where('products.name', 'like', $like)
                                ->orWhereHas('ingredients', fn (Builder $i) => $this->matchingIngredient($i, $like));
                        });
                    });

                if (in_array($term, self::COMBO_WORDS, true)) {
                    $q->orWhere('products.is_combo', true);
                }
            });
        }

        // Name matches first, then the rest (ingredient, tag, category matches).
        $query->orderByRaw('CASE WHEN products.name LIKE ? THEN 0 ELSE 1 END', [$this->like($terms[0])]);

        return $query;
    }

    private function matchingIngredient(Builder $query, string $like): Builder
    {
        return $query->where('ingredients.is_active', true)
            ->where(function (Builder $i) use ($like): void {
                $i->where('ingredients.main_heading', 'like', $like)
                    ->orWhere('ingredients.short_heading', 'like', $like);
            });
    }

    private function like(string $term): string
    {
        return '%'.addcslashes($term, '\\%_').'%';
    }
}
