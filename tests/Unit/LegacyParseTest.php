<?php

use App\Legacy\Parse;
use App\Support\WordPressPassword;

it('parses free-text distances', function (string $raw, ?float $km) {
    expect(Parse::distanceKm($raw))->toBe($km);
})->with([
    ['10.04 km', 10.04], ['11,5', 11.5], ['14.8 χιλιόμετρα', 14.8], ['4km', 4.0], ['0', null], ['', null],
]);

it('parses free-text durations to minutes', function (string $raw, ?int $minutes) {
    expect(Parse::durationMinutes($raw))->toBe($minutes);
})->with([
    ['1:20', 80], ['2 ώρες 10 λεπτά', 130], ['1 ώρα 5 λεπτά', 65], ['5 ώρες', 300], ['1.5', 90], ['5,2', 312],
    ['5 μέρες', 7200], ['6 ημέρες', 8640], ['', null],
]);

it('parses ascent and descent', function (string $raw, array $expected) {
    expect(Parse::elevation($raw))->toBe($expected);
})->with([
    ['+302 m', [302, null]], ['+1000, -1490', [1000, 1490]], ['+3.935', [3935, null]], ['857m', [857, null]],
    ['≈ +5.777 / −5.876 (υπολογισμός GPX)', [5777, 5876]],
    ['Ανάβαση 4.400 m · Κατάβαση 4.200 m · Υψόμετρο 420–1.550 m', [4400, 4200]],
    ['+-', [null, null]],
]);

it('maps Greek difficulty labels', function () {
    expect(Parse::difficulty('Εύκολο'))->toBe('easy')
        ->and(Parse::difficulty('Μέτριο'))->toBe('moderate')
        ->and(Parse::difficulty('Μεσαίο'))->toBe('moderate')
        ->and(Parse::difficulty('Δύσκολη'))->toBe('hard')
        ->and(Parse::difficulty(''))->toBeNull();
});

it('parses action date labels', function () {
    expect(Parse::date('17-19/07/2026'))->toBe('2026-07-17')
        ->and(Parse::date('2026-05-01'))->toBe('2026-05-01')
        ->and(Parse::date('σύντομα'))->toBeNull();
});

it('unserializes without instantiating objects', function () {
    expect(Parse::unserialize('a:1:{i:0;i:3356;}'))->toBe([3356])
        ->and(Parse::unserialize('O:8:"stdClass":0:{}'))->toBeInstanceOf(__PHP_Incomplete_Class::class)
        ->and(Parse::unserialize('[{"a":1}]'))->toBe([['a' => 1]]);
});

it('verifies WordPress 6.8 and phpass password hashes', function () {
    $wp = '$wp'.password_hash(base64_encode(hash_hmac('sha384', 'secret pass', 'wp-sha384', true)), PASSWORD_BCRYPT);
    expect(WordPressPassword::check('secret pass', $wp))->toBeTrue()
        ->and(WordPressPassword::check('wrong', $wp))->toBeFalse()
        // phpass vector for "test12345" generated with WP core class-phpass
        ->and(WordPressPassword::check('test12345', '$P$B1r1RVOkHqRGLjTBjX16Xj0M8vLvmF.'))->toBeTrue()
        ->and(WordPressPassword::check('nope', '$P$B1r1RVOkHqRGLjTBjX16Xj0M8vLvmF.'))->toBeFalse();
});
