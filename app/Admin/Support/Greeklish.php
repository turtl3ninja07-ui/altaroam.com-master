<?php

namespace App\Admin\Support;

use Illuminate\Support\Str;

/** Port of altaroam_greeklish_slug(): lowercase, Greek char map, then a URL slug. */
class Greeklish
{
    private const MAP = [
        'ά' => 'a', 'έ' => 'e', 'ή' => 'i', 'ί' => 'i', 'ό' => 'o', 'ύ' => 'y', 'ώ' => 'o',
        'ϊ' => 'i', 'ΐ' => 'i', 'ϋ' => 'y', 'ΰ' => 'y',
        'ψ' => 'ps', 'θ' => 'th',
        'α' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'ζ' => 'z', 'η' => 'i',
        'ι' => 'i', 'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n', 'ξ' => 'x', 'ο' => 'o',
        'π' => 'p', 'ρ' => 'r', 'σ' => 's', 'ς' => 's', 'τ' => 't', 'υ' => 'y', 'φ' => 'f',
        'χ' => 'x', 'ω' => 'o',
    ];

    public static function slug(string $title): string
    {
        $text = strtr(mb_strtolower($title), self::MAP);

        return Str::slug($text) ?: 'item';
    }

    /** A slug that is unique in $table.slug (ignoring $ignoreId). */
    public static function unique(string $title, string $table, ?int $ignoreId = null, string $column = 'slug'): string
    {
        $base = self::slug($title);
        $slug = $base;
        $i = 2;
        while (\DB::table($table)->where($column, $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }
}
