<?php

namespace App\Support\Dashboard;

use App\Models\Route;
use Illuminate\Support\Str;

/** Port of altaroam_greeklish_slug (χ → x, θ → th, ψ → ps …). */
class Greeklish
{
    private const MAP = [
        'α' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'ζ' => 'z', 'η' => 'i', 'θ' => 'th',
        'ι' => 'i', 'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n', 'ξ' => 'x', 'ο' => 'o', 'π' => 'p',
        'ρ' => 'r', 'σ' => 's', 'ς' => 's', 'τ' => 't', 'υ' => 'y', 'φ' => 'f', 'χ' => 'x', 'ψ' => 'ps', 'ω' => 'o',
        'ά' => 'a', 'έ' => 'e', 'ή' => 'i', 'ί' => 'i', 'ό' => 'o', 'ύ' => 'y', 'ώ' => 'o',
        'ϊ' => 'i', 'ΐ' => 'i', 'ϋ' => 'y', 'ΰ' => 'y',
    ];

    public static function slug(?string $text): string
    {
        $text = strtr(mb_strtolower((string) $text, 'UTF-8'), self::MAP);

        return Str::slug(Str::ascii($text));
    }

    /** Unique route slug (soft-deleted rows included), ignoring $exceptId. */
    public static function uniqueRouteSlug(string $title, ?int $exceptId = null): string
    {
        $base = Str::limit(self::slug($title), 180, '') ?: 'route';
        $slug = $base;
        for ($i = 2; Route::withTrashed()->where('slug', $slug)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
